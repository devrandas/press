<?php
/**
 * Jejak audit (audit trail) dan hapus lunak (soft delete).
 *
 * - Tabel `audit_log` bersifat hanya-tambah: aplikasi tidak punya kode untuk mengubah atau menghapus barisnya.
 * - Data tidak pernah dihapus permanen oleh aplikasi: kolom `deleted_at` / `deleted_by` ditandai, lalu semua
 *   daftar, laporan, dasbor, dan verifikasi QR menyaring `deleted_at IS NULL`. Pemulihan lewat menu "Data Terhapus".
 * - Skema dibuat / dilengkapi otomatis (audit_ensure_schema), atau jalankan migrate_audit.sql bila user DB
 *   tidak punya hak CREATE / ALTER.
 * - Waktu memakai jam PHP (zona Asia/Jakarta, sama dengan seluruh aplikasi), bukan NOW() milik MySQL.
 */

const AUDIT_ACTIONS = [
    'create' => 'Tambah', 'update' => 'Ubah', 'delete' => 'Hapus', 'restore' => 'Pulihkan',
    'approve' => 'Setujui', 'reject' => 'Tolak', 'status' => 'Ubah status',
    'sign' => 'Tanda tangan digital', 'withdraw' => 'Tarik persetujuan',
    'photo_add' => 'Unggah foto', 'photo_delete' => 'Hapus foto',
    'inspect_finish' => 'Selesaikan inspeksi', 'qr_reissue' => 'Terbitkan ulang QR',
    'gate_in' => 'Check-in', 'gate_out' => 'Check-out', 'overstay' => 'Keterangan overtime (> 8 jam di site)', 'qr_flag' => 'Flag QR ganda', 'qr_flag_review' => 'Keputusan flag QR', 'gate_sync' => 'Sinkron gerbang offline', 'gate_roster' => 'Unduh daftar offline', 'induction' => 'Induksi selesai', 'file_add' => 'Unggah berkas', 'file_delete' => 'Hapus berkas',
    'view' => 'Akses data', 'login' => 'Login', 'login_failed' => 'Login gagal', 'logout' => 'Logout',
    'password_change' => 'Ganti password', 'security' => 'Keamanan akun', 'export' => 'Ekspor', 'import' => 'Impor Excel',
    'merge' => 'Gabung data', 'bulk' => 'Edit massal', 'backup' => 'Cadangan database',
];
const AUDIT_ACTION_TONE = [
    'create' => 'blue', 'update' => 'amber', 'status' => 'amber', 'delete' => 'red', 'restore' => 'green',
    'approve' => 'green', 'reject' => 'red', 'sign' => 'green', 'withdraw' => 'amber', 'photo_add' => 'blue', 'photo_delete' => 'red',
    'inspect_finish' => 'green', 'qr_reissue' => 'amber', 'login' => 'gray', 'login_failed' => 'red',
    'gate_in' => 'green', 'gate_out' => 'gray', 'overstay' => 'amber', 'qr_flag' => 'red', 'qr_flag_review' => 'amber', 'gate_sync' => 'blue', 'gate_roster' => 'blue', 'induction' => 'green', 'file_add' => 'blue', 'file_delete' => 'red',
    'view' => 'blue', 'logout' => 'gray', 'password_change' => 'amber', 'security' => 'amber', 'export' => 'gray', 'import' => 'blue',
    'merge' => 'amber', 'bulk' => 'amber', 'backup' => 'green',
];

// ---------------------------------------------------------------- daftar tabel yang memakai hapus lunak

/** Tabel non-modul yang juga memakai hapus lunak. 'label' = kolom pembentuk nama data, 'parent' = kolom induk. */
function audit_extra_tables(): array
{
    return [
        'asset_inspections'       => ['title' => 'Inspeksi Aset',          'label' => ['code', 'template_name']],
        'checklist_items'         => ['title' => 'Butir Checklist',        'label' => ['question'], 'parent' => ['template_id', 'Template #']],
        'capa_photos'             => ['title' => 'Foto CAPA',              'label' => ['orig_name', 'caption'], 'parent' => ['capa_id', 'CAPA #']],
        'record_photos'           => ['title' => 'Foto Insiden / RCA',     'label' => ['orig_name', 'caption'], 'parent' => ['record_id', 'Laporan #']],
        'document_revisions'      => ['title' => 'Revisi Dokumen',         'label' => ['file_orig', 'change_summary'], 'parent' => ['document_id', 'Dokumen #']],
        'reg_evaluations'         => ['title' => 'Evaluasi Kepatuhan Hukum', 'label' => ['eval_date', 'result'], 'parent' => ['obligation_id', 'Kewajiban #']],
        'reg_inspections'         => ['title' => 'Pemeriksaan & Pengujian PJK3', 'label' => ['report_no', 'cert_no'], 'parent' => ['equipment_id', 'Alat #']],
        'chemical_sds'            => ['title' => 'SDS Bahan Kimia',        'label' => ['version', 'file_orig'], 'parent' => ['chemical_id', 'Bahan #']],
        'asset_inspection_photos' => ['title' => 'Foto Inspeksi Aset',     'label' => ['orig_name'], 'parent' => ['inspection_id', 'Inspeksi #']],
    ];
}

/** Semua tabel hapus lunak: tabel modul (modules.json) + tabel tambahan di atas */
function audit_soft_tables(): array
{
    static $t = null;
    if ($t === null) $t = array_values(array_unique(array_merge(array_column(cfg()['modules'], 'table'), array_keys(audit_extra_tables()))));
    return $t;
}
function audit_is_soft(string $table): bool { return in_array($table, audit_soft_tables(), true); }

/** Tabel -> kunci modul (null bila bukan modul) */
function audit_module_of(string $table): ?string
{
    foreach (cfg()['modules'] as $k => $m) if ($m['table'] === $table) return $k;
    return null;
}
/** Judul yang mudah dibaca untuk nama entitas di log */
function audit_entity_title(string $entity): string
{
    static $fixed = ['auth' => 'Autentikasi', 'app_settings' => 'Branding & Logo', 'ptw2_permits' => 'PTW Kontraktor (Tipe 2)', 'hazard_obs' => 'Hazard Observation', 'audit_log' => 'Jejak Audit', 'users_security' => 'Keamanan Pengguna', 'hse_report' => 'Laporan HSE', 'hse_sites' => 'Site HSE', 'hse_mandates' => 'Mandat HSE Officer', 'hse_daily_reports' => 'Formulir HSE Harian'];
    if (isset($fixed[$entity])) return $fixed[$entity];
    $x = audit_extra_tables();
    if (isset($x[$entity])) return $x[$entity]['title'];
    $k = audit_module_of($entity);
    return $k ? cfg()['modules'][$k]['title'] : $entity;
}

// ---------------------------------------------------------------- skema

function audit_ensure_schema(): bool
{
    if (!empty($_SESSION['_audit_schema_v2'])) return true;
    try {
        $pdo = db();
        $pdo->exec("CREATE TABLE IF NOT EXISTS `audit_log` (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            created_at DATETIME NOT NULL,
            user_id INT NULL,
            user_name VARCHAR(150) NOT NULL DEFAULT '',
            user_role VARCHAR(30) NULL,
            ip VARCHAR(45) NULL,
            action VARCHAR(30) NOT NULL,
            entity VARCHAR(60) NOT NULL,
            record_id INT NULL,
            record_code VARCHAR(120) NULL,
            summary VARCHAR(500) NULL,
            changes MEDIUMTEXT NULL,
            KEY k_time (created_at),
            KEY k_user (user_id, created_at),
            KEY k_entity (entity, record_id),
            KEY k_action (action, created_at),
            prev_hash CHAR(64) NULL,
            row_hash CHAR(64) NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        audit_chain_schema($pdo);

        $exists = $pdo->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()")->fetchAll(PDO::FETCH_COLUMN);
        $has = [];
        foreach ($pdo->query("SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND COLUMN_NAME IN ('deleted_at','deleted_by')")->fetchAll(PDO::FETCH_NUM) as [$tn, $cn]) $has[$tn][$cn] = true;

        foreach (audit_soft_tables() as $t) {
            if (!in_array($t, $exists, true)) continue;          // tabel opsional yang belum dimigrasi: lewati
            $parts = [];
            if (empty($has[$t]['deleted_at'])) { $parts[] = 'ADD COLUMN `deleted_at` DATETIME NULL'; $parts[] = 'ADD KEY `k_deleted_at` (`deleted_at`)'; }
            if (empty($has[$t]['deleted_by'])) $parts[] = 'ADD COLUMN `deleted_by` INT NULL';
            if (!$parts) continue;
            // ADD COLUMN harus mendahului ADD KEY pada kolom yang sama: susun ulang agar kolom lebih dulu
            usort($parts, fn($a, $b) => (int)(strpos($a, 'ADD KEY') === 0) <=> (int)(strpos($b, 'ADD KEY') === 0));
            try { $pdo->exec('ALTER TABLE `' . $t . '` ' . implode(', ', $parts)); }
            catch (PDOException $e) { if (stripos($e->getMessage(), 'Duplicate') === false) throw $e; }   // diproses permintaan lain bersamaan
        }
        $_SESSION['_audit_schema_v2'] = 1;
        return true;
    } catch (Throwable $e) {
        error_log('QHSES audit schema: ' . $e->getMessage());
        return false;
    }
}

// ---------------------------------------------------------------- pencatatan

function audit_actor(): array
{
    $u = user();
    return ['id' => $u ? (int)$u['id'] : null, 'name' => $u['name'] ?? 'Sistem', 'role' => $u['role'] ?? null];
}

// ---------------------------------------------------------------- rantai sidik (tamper-evident)

const AUDIT_HASH_FIELDS = ['id', 'created_at', 'user_id', 'user_name', 'user_role', 'ip', 'action', 'entity', 'record_id', 'record_code', 'summary', 'changes', 'prev_hash'];

/**
 * Tiap baris audit_log menyimpan row_hash = HMAC-SHA256(kunci dari APP_KEY, isi baris + prev_hash). Mengubah, menyisipkan, atau menghapus
 * baris di tengah rantai memutus rantai; menghapus ekor rantai ketahuan lewat tabel audit_chain_head dan titik jangkar (cron_audit_verify.php).
 * Karena memakai HMAC, admin database yang tidak memegang APP_KEY (di .env, bukan di database) tidak bisa menghitung ulang sidiknya.
 */
function audit_chain_key(): string { return hash('sha256', 'qhses-audit-chain-v1|' . (string)env('APP_KEY', ''), true); }
function audit_row_hash(array $r): string
{
    $v = [];
    foreach (AUDIT_HASH_FIELDS as $k) $v[] = (string)($r[$k] ?? '');
    return hash_hmac('sha256', json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), audit_chain_key());
}
function audit_chain_keyed(): bool { return (string)env('APP_KEY', '') !== ''; }

/** Kolom rantai, tabel kepala rantai, dan pemicu penolak UPDATE / DELETE (pemicu butuh hak TRIGGER; bila gagal, rantai hash tetap melindungi). */
function audit_chain_schema(PDO $pdo): void
{
    $have = $pdo->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='audit_log' AND COLUMN_NAME IN ('prev_hash','row_hash')")->fetchAll(PDO::FETCH_COLUMN);
    foreach (['prev_hash', 'row_hash'] as $c)
        if (!in_array($c, $have, true)) { try { $pdo->exec("ALTER TABLE `audit_log` ADD COLUMN `$c` CHAR(64) NULL"); } catch (PDOException $e) { if (stripos($e->getMessage(), 'Duplicate') === false) throw $e; } }
    $pdo->exec("CREATE TABLE IF NOT EXISTS `audit_chain_head` (
        id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
        last_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
        last_hash CHAR(64) NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("INSERT IGNORE INTO audit_chain_head (id, last_id, last_hash) SELECT 1, COALESCE(MAX(id), 0), NULL FROM audit_log");
    try {
        $tg = $pdo->query("SELECT TRIGGER_NAME FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() AND EVENT_OBJECT_TABLE='audit_log'")->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('audit_log_no_update', $tg, true)) $pdo->exec("CREATE TRIGGER audit_log_no_update BEFORE UPDATE ON audit_log FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'audit_log hanya-tambah'");
        if (!in_array('audit_log_no_delete', $tg, true)) $pdo->exec("CREATE TRIGGER audit_log_no_delete BEFORE DELETE ON audit_log FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'audit_log hanya-tambah'");
    } catch (Throwable $e) { error_log('QHSES audit trigger tidak dibuat (butuh hak TRIGGER): ' . $e->getMessage()); }
}

/**
 * Tambahkan satu baris berantai. Kepala rantai dikunci (SELECT ... FOR UPDATE) sampai transaksi selesai, sehingga penulisan serentak
 * (termasuk dari dalam transaksi pemanggil) berurutan dan rantai tidak bercabang.
 */
function audit_chain_insert(array $r): void
{
    $pdo = db();
    $own = !$pdo->inTransaction();
    if ($own) $pdo->beginTransaction();
    try {
        $h = $pdo->query('SELECT last_id, last_hash FROM audit_chain_head WHERE id = 1 FOR UPDATE')->fetch();
        if (!$h) throw new RuntimeException('audit_chain_head kosong');
        $max = (int)$pdo->query('SELECT COALESCE(MAX(id), 0) FROM audit_log')->fetchColumn();
        $r['id'] = max((int)$h['last_id'], $max) + 1;
        $r['prev_hash'] = (string)($h['last_hash'] ?? '');
        $r['row_hash'] = audit_row_hash($r);
        $pdo->prepare('INSERT INTO audit_log (id, created_at, user_id, user_name, user_role, ip, action, entity, record_id, record_code, summary, changes, prev_hash, row_hash) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
            ->execute([$r['id'], $r['created_at'], $r['user_id'], $r['user_name'], $r['user_role'], $r['ip'], $r['action'], $r['entity'], $r['record_id'], $r['record_code'], $r['summary'], $r['changes'], $r['prev_hash'], $r['row_hash']]);
        $pdo->prepare('UPDATE audit_chain_head SET last_id = ?, last_hash = ? WHERE id = 1')->execute([$r['id'], $r['row_hash']]);
        if ($own) $pdo->commit();
    } catch (Throwable $e) {
        if ($own && $pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

/**
 * Periksa seluruh rantai. Hasil: ok, rows (berantai), legacy (baris sebelum fitur ini, tanpa sidik), break (id + alasan baris pertama yang rusak),
 * head_ok (kepala rantai cocok dengan baris terakhir), last_id, last_hash.
 */
function audit_verify(?PDO $pdo = null): array
{
    $pdo = $pdo ?? db();
    $out = ['ok' => true, 'rows' => 0, 'legacy' => 0, 'break' => null, 'head_ok' => true, 'last_id' => 0, 'last_hash' => '', 'keyed' => audit_chain_keyed()];
    $prev = null; $after = 0;
    $st = $pdo->prepare('SELECT * FROM audit_log WHERE id > ? ORDER BY id LIMIT 5000');
    while (true) {
        $st->execute([$after]); $rows = $st->fetchAll();
        if (!$rows) break;
        foreach ($rows as $r) {
            $after = (int)$r['id'];
            if ($r['row_hash'] === null || $r['row_hash'] === '') {
                if ($prev === null) { $out['legacy']++; continue; }
                $out['ok'] = false; $out['break'] ??= ['id' => $after, 'reason' => 'Baris tanpa sidik di dalam rantai (disisipkan atau sidik dihapus)']; continue;
            }
            if ($prev === null) { $expect = ''; $prev = ''; } else { $expect = $prev; }
            if ((string)($r['prev_hash'] ?? '') !== $expect) { $out['ok'] = false; $out['break'] ??= ['id' => $after, 'reason' => 'Rantai terputus (ada baris dihapus, disisipkan, atau urutan diubah)']; }
            elseif (!hash_equals(audit_row_hash($r), (string)$r['row_hash'])) { $out['ok'] = false; $out['break'] ??= ['id' => $after, 'reason' => 'Isi baris tidak cocok dengan sidiknya (data diubah)']; }
            $prev = (string)$r['row_hash']; $out['rows']++; $out['last_id'] = $after; $out['last_hash'] = $prev;
        }
    }
    try {
        $h = $pdo->query('SELECT last_id, last_hash FROM audit_chain_head WHERE id = 1')->fetch();
        if (!$h || (string)($h['last_hash'] ?? '') !== $out['last_hash']) { $out['head_ok'] = false; $out['ok'] = false; $out['break'] ??= ['id' => $out['last_id'], 'reason' => 'Kepala rantai tidak cocok dengan baris terakhir (ekor log dihapus atau kepala diubah)']; }
    } catch (Throwable $e) { $out['head_ok'] = false; }
    return $out;
}
/** Sidik baris tertentu (untuk membandingkan dengan titik jangkar di luar database). */
function audit_hash_of(int $id): ?string
{
    $s = db()->prepare('SELECT row_hash FROM audit_log WHERE id = ?'); $s->execute([$id]);
    $v = $s->fetchColumn(); return $v === false ? null : (string)$v;
}

/**
 * Catat satu kejadian. Tidak pernah melempar galat: kegagalan mencatat tidak boleh membatalkan pekerjaan pengguna,
 * tetapi ditulis ke error_log server.
 * $changes = [kunci => ['label' => ..., 'old' => ..., 'new' => ...]] atau [kunci => ['label' => ..., 'new' => ...]]
 */
function audit_log(string $action, string $entity, ?int $recordId = null, ?string $code = null, ?string $summary = null, ?array $changes = null, ?array $actor = null): void
{
    try {
        $a = $actor ?? audit_actor();
        $json = null;
        if ($changes) {
            $json = json_encode($changes, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR);
            if ($json === false) $json = null;
            elseif (strlen($json) > 60000) $json = json_encode(['_' => ['label' => 'Rincian terlalu panjang (dipotong)', 'new' => mb_substr($json, 0, 3000)]], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        }
        $row = [
            'created_at' => date('Y-m-d H:i:s'), 'user_id' => $a['id'], 'user_name' => mb_substr((string)$a['name'], 0, 150), 'user_role' => $a['role'], 'ip' => sec_ip(),
            'action' => $action, 'entity' => mb_substr($entity, 0, 60), 'record_id' => $recordId,
            'record_code' => $code !== null && $code !== '' ? mb_substr($code, 0, 120) : null,
            'summary' => $summary !== null && $summary !== '' ? mb_substr($summary, 0, 500) : null, 'changes' => $json,
        ];
        try {
            audit_chain_insert($row);
        } catch (Throwable $e) {   // rantai belum siap (mis. skema belum dimigrasi): tetap catat tanpa sidik, jangan hilangkan kejadiannya
            error_log('QHSES audit rantai gagal, dicatat tanpa sidik: ' . $e->getMessage());
            db()->prepare('INSERT INTO audit_log (created_at, user_id, user_name, user_role, ip, action, entity, record_id, record_code, summary, changes) VALUES (?,?,?,?,?,?,?,?,?,?,?)')
                ->execute([$row['created_at'], $row['user_id'], $row['user_name'], $row['user_role'], $row['ip'], $row['action'], $row['entity'], $row['record_id'], $row['record_code'], $row['summary'], $row['changes']]);
        }
    } catch (Throwable $e) {
        error_log('QHSES audit_log gagal: ' . $e->getMessage());
    }
}

// ---------------------------------------------------------------- perbandingan nilai & label data

function audit_ref_label(string $refTable, $id): string
{
    if ($id === null || $id === '') return '';
    $expr = cfg()['refs'][$refTable] ?? null;
    if (!$expr) return '#' . $id;
    try {
        $s = db()->prepare("SELECT $expr FROM `$refTable` r WHERE r.id=?"); $s->execute([(int)$id]);
        $l = $s->fetchColumn();
        return ($l !== false && $l !== null) ? $l . ' (#' . (int)$id . ')' : '#' . (int)$id;
    } catch (Throwable $e) { return '#' . (int)$id; }
}
/** Nilai field untuk ditampilkan di log (password tidak pernah ditulis) */
function audit_show(array $f, $v): ?string
{
    if ($v === null || $v === '') return null;
    if (($f['type'] ?? '') === 'password') return '(diubah)';
    if (($f['type'] ?? '') === 'ref') return audit_ref_label((string)$f['ref'], $v);
    return mb_strimwidth((string)$v, 0, 400, '…');
}
/**
 * Selisih sebelum / sesudah untuk field modul. $before = null berarti data baru (hanya field terisi dicatat).
 */
function audit_changes(array $F, ?array $before, array $after): array
{
    $out = [];
    foreach ($F as $f) {
        $n = $f['name'];
        if (!array_key_exists($n, $after)) continue;
        $o = $before[$n] ?? null; $v = $after[$n];
        $oo = $o === null ? '' : (string)$o; $nn = $v === null ? '' : (string)$v;
        if ($before === null) {
            if ($nn === '') continue;
            $out[$n] = ['label' => $f['label'] ?? $n, 'new' => audit_show($f, $v)];
            continue;
        }
        $same = in_array($f['type'] ?? '', ['int', 'num'], true) && is_numeric($oo) && is_numeric($nn) ? ((float)$oo === (float)$nn) : ($oo === $nn);
        if ($same) continue;
        $out[$n] = ['label' => $f['label'] ?? $n, 'old' => audit_show($f, $o), 'new' => audit_show($f, $v)];
    }
    return $out;
}

/** Nama singkat sebuah data (kode / nama / tanggal), dipakai di log dan menu Data Terhapus */
function audit_record_label(string $table, array $row): string
{
    $parts = [];
    $x = audit_extra_tables();
    if (isset($x[$table])) {
        foreach ($x[$table]['label'] as $c) if (!empty($row[$c])) $parts[] = mb_strimwidth((string)$row[$c], 0, 70, '…');
    } elseif (($k = audit_module_of($table)) !== null) {
        foreach (cfg()['modules'][$k]['fields'] as $f) {
            if (empty($f['list']) || in_array($f['type'], ['select', 'textarea', 'password'], true)) continue;
            $v = $row[$f['name']] ?? null;
            if ($v === null || $v === '') continue;
            if ($f['type'] === 'ref') { $v = audit_ref_label((string)$f['ref'], $v); $v = preg_replace('/ \(#\d+\)$/', '', $v); }
            $parts[] = mb_strimwidth((string)$v, 0, 70, '…');
            if (count($parts) >= 2) break;
        }
    }
    return $parts ? implode(' · ', array_slice($parts, 0, 2)) : ('#' . (int)($row['id'] ?? 0));
}
/** Baris data (hanya yang belum dihapus) */
function audit_fetch(string $table, int $id): ?array
{
    if (!audit_is_soft($table)) return null;
    $s = db()->prepare("SELECT * FROM `$table` WHERE id=? AND deleted_at IS NULL"); $s->execute([$id]);
    return $s->fetch() ?: null;
}
/** Label data tanpa peduli sudah dihapus atau belum (untuk log induk foto, dsb.) */
function audit_code_of(string $table, int $id): ?string
{
    if (!audit_is_soft($table)) return null;
    try {
        $s = db()->prepare("SELECT * FROM `$table` WHERE id=?"); $s->execute([$id]);
        $r = $s->fetch();
        return $r ? audit_record_label($table, $r) : null;
    } catch (Throwable $e) { return null; }
}

/**
 * Dipanggil module.php setelah simpan berhasil. Menentukan jenis kejadian:
 * data baru = create; status berubah menjadi Disetujui / Ditolak = approve / reject; status lain = status; sisanya update.
 */
function audit_after_save(array $M, string $table, int $id, ?array $before, ?array $after): void
{
    if (!$after) return;
    $ch = audit_changes($M['fields'], $before, $after);
    $label = audit_record_label($table, $after);
    $st = $after['status'] ?? null;
    if ($before === null) {
        audit_log('create', $table, $id, $label, 'Data baru ditambahkan', $ch);
        if (in_array($st, ['Disetujui', 'Ditolak'], true))
            audit_log($st === 'Disetujui' ? 'approve' : 'reject', $table, $id, $label, ($st === 'Disetujui' ? 'Disetujui' : 'Ditolak') . ' saat data dibuat', ['status' => ['label' => 'Status', 'new' => $st]]);
        return;
    }
    if (!$ch) return;   // disimpan tanpa perubahan
    $action = 'update'; $summary = 'Data diubah: ' . implode(', ', array_map(fn($c) => $c['label'], array_slice($ch, 0, 6))) . (count($ch) > 6 ? ', …' : '');
    if (isset($ch['status'])) {
        $new = $after['status'];
        $action = $new === 'Disetujui' ? 'approve' : ($new === 'Ditolak' ? 'reject' : 'status');
        $summary = 'Status: ' . ($before['status'] ?? '—') . ' → ' . $new . (count($ch) > 1 ? ' (disertai perubahan lain)' : '');
    }
    audit_log($action, $table, $id, $label, $summary, $ch);
}

// ---------------------------------------------------------------- hapus lunak & pemulihan

/** Parameter standar penandaan hapus: [waktu, id pengguna] */
function audit_del_params(): array { return [date('Y-m-d H:i:s'), (int)(user()['id'] ?? 0) ?: null]; }

function audit_restore(string $table, int $id): bool
{
    if (!audit_is_soft($table)) return false;
    $s = db()->prepare("UPDATE `$table` SET deleted_at=NULL, deleted_by=NULL WHERE id=? AND deleted_at IS NOT NULL");
    $s->execute([$id]);
    if ($s->rowCount() < 1) return false;
    audit_log('restore', $table, $id, audit_code_of($table, $id), 'Data dipulihkan dari Data Terhapus');
    return true;
}

/** Sumber data untuk menu Data Terhapus: tabel => [judul, kolom induk|null] */
function audit_trash_sources(): array
{
    $o = [];
    foreach (cfg()['modules'] as $m) $o[$m['table']] = ['title' => $m['title'], 'parent' => null];
    foreach (audit_extra_tables() as $t => $x) $o[$t] = ['title' => $x['title'], 'parent' => $x['parent'] ?? null];
    return $o;
}
