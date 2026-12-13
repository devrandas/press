<?php
/**
 * Akses menu per pengguna (diatur admin di Pengaturan > Akses Menu User, halaman akses_menu.php).
 *
 * - Tiap peran punya daftar menu BAWAAN (menu_role_defaults). Admin dan HSE Manager melihat semua menu.
 * - Admin dapat memilih mode "Atur manual" untuk satu akun: menu bawaan peran tetap berlaku (tidak bisa dicabut),
 *   lalu menu TAMBAHAN diberikan lewat tanda centang. Mode "Default role" = hanya menu bawaan peran.
 * - Disimpan di users.menu_mode ('default' | 'manual') dan users.menu_extra (JSON daftar kunci menu tambahan).
 * - Kunci menu = kunci modul (mis. 'permits') atau id halaman (mis. 'analytics') di includes/modules.json.
 *   Menu admin_only dan menu berbatas peran (Jejak Audit, Data Terhapus, Poster QR Tamu) tidak termasuk daftar ini:
 *   tetap diatur oleh aturan perannya.
 * - Pembatasan dicek di server (menu_require) pada halaman modul dan halaman detailnya, bukan hanya disembunyikan di sidebar.
 *
 * Skema dibuat otomatis (users.menu_mode, users.menu_extra) atau jalankan migrate_menu_akses.sql.
 */

// ---------------------------------------------------------------- skema

function menu_ensure_schema(): bool
{
    if (!empty($_SESSION['_menu_schema_v1'])) return true;
    try {
        $pdo = db();
        $has = $pdo->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='users'
            AND COLUMN_NAME IN ('menu_mode','menu_extra')")->fetchAll(PDO::FETCH_COLUMN);
        try {
            if (!in_array('menu_mode', $has, true)) $pdo->exec("ALTER TABLE `users` ADD COLUMN `menu_mode` VARCHAR(10) NOT NULL DEFAULT 'default'");
            if (!in_array('menu_extra', $has, true)) $pdo->exec('ALTER TABLE `users` ADD COLUMN `menu_extra` TEXT NULL');
        } catch (PDOException $e) { if (stripos($e->getMessage(), 'Duplicate') === false) throw $e; }   // diproses permintaan lain bersamaan
        $_SESSION['_menu_schema_v1'] = 1;
        return true;
    } catch (Throwable $e) {
        error_log('QHSES menu akses schema: ' . $e->getMessage());
        return false;
    }
}

// ---------------------------------------------------------------- katalog menu

/** Menu yang dapat diatur: [['label' => grup, 'items' => [['key' => ..., 'label' => ...], ...]], ...] */
function menu_catalog(): array
{
    static $c = null;
    if ($c !== null) return $c;
    $cfg = cfg(); $c = [];
    foreach ($cfg['menu'] as $g) {
        $items = [];
        foreach ($g['items'] as $it) {
            if ($it['type'] === 'module') {
                $m = $cfg['modules'][$it['key']] ?? null;
                if (!$m || !empty($m['admin_only'])) continue;
                $items[] = ['key' => $it['key'], 'label' => $m['title']];
            } else {
                if (!empty($it['admin_only']) || !empty($it['roles'])) continue;
                $items[] = ['key' => $it['id'], 'label' => $it['label']];
            }
        }
        if ($items) $c[] = ['label' => $g['label'], 'items' => $items];
    }
    return $c;
}
function menu_all_keys(): array
{
    $k = [];
    foreach (menu_catalog() as $g) foreach ($g['items'] as $it) $k[] = $it['key'];
    return $k;
}
function menu_group_keys(array $groupLabels): array
{
    $k = [];
    foreach (menu_catalog() as $g) if (in_array($g['label'], $groupLabels, true)) foreach ($g['items'] as $it) $k[] = $it['key'];
    return $k;
}

// ---------------------------------------------------------------- menu bawaan tiap peran (UBAH DI SINI bila kebijakan berubah)

/** Menu yang selalu ada untuk semua peran (beranda, persetujuan, dan alat lapangan HP) */
function menu_core_keys(): array { return ['dashboard', 'persetujuan', 'home', 'lapor', 'scan']; }

function menu_role_defaults(string $role): array
{
    $all = menu_all_keys();
    switch ($role) {
        case 'admin':
        case 'hse_manager':
            return $all;
        case 'supervisor':
            $k = menu_group_keys(['Overview', 'Lapangan (HP)', 'Manajemen Risiko', 'Manajemen Insiden', 'Kontraktor & Tamu',
                'Pengelolaan Lingkungan', 'Limbah B3', 'Bahan Kimia & SDS', 'Tanggap Darurat', 'Inspeksi & Kepatuhan', 'Kepatuhan Hukum & Perizinan', 'APD & Aset HSE', 'Pesawat & Instalasi (PJK3)', 'Pelatihan & Kompetensi', 'P2K3 & Konsultasi Pekerja']);
            array_push($k, 'departments', 'employees', 'exposure');   // data medis (mcu, occ_illness) TIDAK bawaan: diberikan admin per akun lewat Akses Menu User (UU PDP, data kesehatan)
            break;
        case 'foreman':
            $k = ['hira', 'jsa', 'permits', 'incidents', 'emergency_contacts', 'asset_insp', 'p2k3', 'p2k3_committees', 'p2k3_meetings', 'kimia', 'chemicals', 'pjk3', 'reg_equipment'];   // P2K3: pekerja berhak melihat susunan dan notulen (ISO 45001 5.4); Bahan Kimia: pekerja harus dapat membaca register & SDS bahan yang mereka tangani
            break;
        default:   // viewer & peran lain
            $k = ['analytics', 'hira', 'incidents', 'capa', 'regulasi', 'regulasi_2026', 'ptw2', 'regulations', 'reg_obligations', 'dokumen_daftar', 'p2k3', 'p2k3_committees', 'p2k3_meetings', 'kimia', 'chemicals', 'pjk3', 'reg_equipment'];
    }
    return array_values(array_intersect($all, array_unique(array_merge(menu_core_keys(), $k))));   // urutan mengikuti sidebar
}

// ---------------------------------------------------------------- hak akses efektif

function menu_decode_extra($json): array
{
    $a = json_decode((string)$json, true);
    if (!is_array($a)) return [];
    $valid = array_flip(menu_all_keys());
    return array_values(array_unique(array_filter($a, fn($k) => is_string($k) && isset($valid[$k]))));
}

/** [mode, extra[]] tersimpan untuk satu akun; bila kolom belum ada: ['default', []] */
function menu_user_setting(int $userId): array
{
    try {
        $s = db()->prepare('SELECT menu_mode, menu_extra FROM users WHERE id = ?'); $s->execute([$userId]);
        $r = $s->fetch();
        if ($r && ($r['menu_mode'] ?? '') === 'manual') return ['manual', menu_decode_extra($r['menu_extra'])];
    } catch (Throwable $e) { /* kolom belum ada: perlakukan sebagai bawaan peran */ }
    return ['default', []];
}

/** Semua kunci menu yang boleh dibuka akun ini (dibaca dari database, bukan dari sesi) */
function menu_allowed_keys(?array $u = null): array
{
    static $c = [];
    $u = $u ?? user();
    if (!$u) return [];
    $id = (int)$u['id'];
    if (isset($c[$id])) return $c[$id];
    $role = (string)($u['role'] ?? '');
    $keys = menu_role_defaults($role);
    if ($role !== 'admin') {
        [$mode, $extra] = menu_user_setting($id);
        if ($mode === 'manual') $keys = array_values(array_unique(array_merge($keys, $extra)));
    }
    return $c[$id] = $keys;
}

function menu_can(string $key): bool
{
    $u = user();
    if (!$u) return false;
    if (($u['role'] ?? '') === 'admin') return true;
    return in_array($key, menu_allowed_keys(), true);
}

/** Halaman detail yang dibuka dari kotak masuk persetujuan pengguna ini tetap boleh dibuka walau menunya tidak diberikan */
function menu_via_approval_inbox(): bool
{
    try {
        $cur = basename((string)($_SERVER['SCRIPT_NAME'] ?? '')) . '?' . (string)($_SERVER['QUERY_STRING'] ?? '');
        foreach (approval_inbox() as $it) if (($it['href'] ?? '') === $cur) return true;
        foreach (ptw2_reminders() as $it) if (($it['href'] ?? '') === $cur) return true;   // PTW Kontraktor yang menunggu tanda tangan pengguna ini (juga dari pop-up)
    } catch (Throwable $e) {}
    return false;
}

/** Hentikan permintaan (403) bila akun tidak berhak atas menu ini. Panggil setelah require_login(). */
function menu_require(string $key): void
{
    if (menu_can($key) || menu_via_approval_inbox()) return;
    http_response_code(403);
    exit('<h3>Akses ditolak</h3><p>Menu ini belum termasuk hak akses akun Anda. Minta admin menambahkannya di Pengaturan &gt; Akses Menu User.</p><p><a href="index.php">Kembali ke Dashboard</a></p>');
}

// ---------------------------------------------------------------- halaman admin

/** Daftar akun + pengaturan menunya, untuk akses_menu.php */
function menu_users_list(): array
{
    menu_ensure_schema();
    $rows = db()->query("SELECT id, name, email, role, is_active, menu_mode, menu_extra FROM users WHERE deleted_at IS NULL ORDER BY FIELD(role,'admin','hse_manager','supervisor','foreman','viewer'), name")->fetchAll();
    $out = [];
    foreach ($rows as $r) {
        $def = menu_role_defaults((string)$r['role']);
        $extra = ($r['menu_mode'] ?? '') === 'manual' && $r['role'] !== 'admin' ? array_values(array_diff(menu_decode_extra($r['menu_extra']), $def)) : [];
        $out[] = ['id' => (int)$r['id'], 'name' => (string)$r['name'], 'email' => (string)$r['email'], 'role' => (string)$r['role'],
            'active' => $r['is_active'] === 'Aktif', 'mode' => $extra || ($r['menu_mode'] ?? '') === 'manual' ? 'manual' : 'default',
            'defaults' => $def, 'extra' => $extra];
    }
    return $out;
}

/** Simpan pengaturan menu satu akun. Mengembalikan pesan galat atau null bila berhasil. */
function menu_save(int $userId, string $mode, array $extra): ?string
{
    if (!menu_ensure_schema()) return 'Kolom users.menu_mode / users.menu_extra belum ada dan tidak dapat dibuat otomatis (user MySQL tanpa hak ALTER). Jalankan migrate_menu_akses.sql di phpMyAdmin.';
    $s = db()->prepare('SELECT id, email, role, menu_mode, menu_extra FROM users WHERE id = ? AND deleted_at IS NULL'); $s->execute([$userId]);
    $u = $s->fetch();
    if (!$u) return 'Akun tidak ditemukan.';
    if ($u['role'] === 'admin') return 'Admin selalu memiliki semua menu dan tidak dapat diatur.';
    if (!in_array($mode, ['default', 'manual'], true)) return 'Mode akses tidak dikenal.';

    $def = menu_role_defaults((string)$u['role']);
    $valid = array_flip(menu_all_keys());
    $new = [];
    if ($mode === 'manual')
        foreach ($extra as $k) if (is_string($k) && isset($valid[$k]) && !in_array($k, $def, true)) $new[$k] = $k;   // hanya menu di luar bawaan peran
    $new = array_values($new);

    $oldMode = ($u['menu_mode'] ?? '') === 'manual' ? 'manual' : 'default';
    $oldExtra = $oldMode === 'manual' ? array_values(array_diff(menu_decode_extra($u['menu_extra']), $def)) : [];
    sort($new); $cmpOld = $oldExtra; sort($cmpOld);
    if ($oldMode === $mode && $cmpOld === $new) return null;   // tidak ada perubahan

    db()->prepare('UPDATE users SET menu_mode = ?, menu_extra = ? WHERE id = ?')
        ->execute([$mode, $mode === 'manual' ? json_encode($new) : null, $userId]);

    $label = function (array $keys): string {
        $map = [];
        foreach (menu_catalog() as $g) foreach ($g['items'] as $it) $map[$it['key']] = $it['label'];
        return $keys ? implode(', ', array_map(fn($k) => $map[$k] ?? $k, $keys)) : '(tidak ada)';
    };
    audit_log('security', 'users', $userId, (string)$u['email'],
        $mode === 'manual' ? 'Akses menu diatur manual oleh admin: ' . count($new) . ' menu tambahan' : 'Akses menu dikembalikan ke default role oleh admin',
        ['menu_extra' => ['label' => 'Menu tambahan', 'old' => $label($oldExtra), 'new' => $label($new)]]);
    return null;
}
