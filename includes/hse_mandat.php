<?php
/**
 * Mandat HSE Officer per Site / Lokasi.
 *
 * HSE Manager (atau admin) menugaskan (memberi mandat kepada) HSE Officer untuk setiap site pada rentang tanggal tertentu.
 * HSE Officer yang sedang bertugas di sebuah site menjadi penanggung jawab Laporan HSE Harian / Mingguan / Bulanan site itu.
 *
 * Tabel (dibuat otomatis, atau jalankan migrate_hse_mandat.sql):
 *   hse_sites     Daftar site; `keywords` = kata kunci nama lokasi (dipisah koma) untuk menyaring data modul lain yang
 *                 hanya punya kolom lokasi bebas (insiden, PTW, inspeksi), mis. "Gudang 1, Workshop".
 *   hse_mandates  Penugasan: site, karyawan (HSE Officer), peran (Utama / Pendamping), masa tugas, status (Aktif / Dicabut).
 *                 Riwayat tidak dihapus; pencabutan hanya mengubah status.
 *
 * Aturan (dicek di server): penerima mandat harus HSE Officer aktif di departemen HSE & Kualitas (ptw_hse_eligible);
 * tanggal selesai tidak boleh sebelum tanggal mulai; maksimal satu HSE Officer *Utama* aktif per site pada tanggal yang sama.
 */

function hse_mandat_can_manage(?array $u = null): bool { return ptw_hse_can_manage($u); }

/** Tabel modul yang mendapat kolom site_id (pilih Site di formulir modul; dipakai Laporan HSE untuk menyaring per site) */
function hse_site_tables(): array
{
    return ['incidents', 'permits', 'inspections', 'capa', 'findings', 'drills', 'visits', 'waste', 'training_records', 'manhours'];
}

function hse_mandat_ensure_schema(): bool
{
    if (!empty($_SESSION['_hse_mandat_v2'])) return true;
    try {
        $pdo = db();
        $pdo->exec("CREATE TABLE IF NOT EXISTS `hse_sites` (
            id INT AUTO_INCREMENT PRIMARY KEY,
            `code` VARCHAR(40) NULL,
            `name` VARCHAR(190) NOT NULL,
            `project_name` VARCHAR(190) NULL,
            `keywords` VARCHAR(400) NULL,
            `status` VARCHAR(20) NOT NULL DEFAULT 'Aktif',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            `deleted_at` DATETIME NULL,
            `deleted_by` INT NULL,
            UNIQUE KEY uq_hse_site_name (`name`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS `hse_mandates` (
            id INT AUTO_INCREMENT PRIMARY KEY,
            `site_id` INT NOT NULL,
            `employee_id` INT NOT NULL,
            `duty` VARCHAR(20) NOT NULL DEFAULT 'Utama',
            `start_date` DATE NOT NULL,
            `end_date` DATE NULL,
            `status` VARCHAR(20) NOT NULL DEFAULT 'Aktif',
            `notes` VARCHAR(400) NULL,
            `assigned_by` INT NULL,
            `assigned_at` DATETIME NULL,
            `revoked_by` INT NULL,
            `revoked_at` DATETIME NULL,
            KEY `k_mandate_site` (`site_id`, `status`),
            KEY `k_mandate_emp` (`employee_id`),
            CONSTRAINT fk_mandate_site FOREIGN KEY (`site_id`) REFERENCES `hse_sites`(id) ON DELETE RESTRICT,
            CONSTRAINT fk_mandate_emp FOREIGN KEY (`employee_id`) REFERENCES `employees`(id) ON DELETE RESTRICT
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        // versi awal tabel hse_sites belum punya kolom ini
        $have = $pdo->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='hse_sites'")->fetchAll(PDO::FETCH_COLUMN);
        foreach (['project_name' => 'VARCHAR(190) NULL', 'deleted_at' => 'DATETIME NULL', 'deleted_by' => 'INT NULL'] as $c => $def)
            if (!in_array($c, $have, true)) { try { $pdo->exec("ALTER TABLE `hse_sites` ADD COLUMN `$c` $def"); } catch (PDOException $e) { if (stripos($e->getMessage(), 'Duplicate') === false) throw $e; } }
        // kolom site_id pada tabel modul
        $has = $pdo->query("SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND COLUMN_NAME='site_id'")->fetchAll(PDO::FETCH_COLUMN);
        $tabs = $pdo->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()")->fetchAll(PDO::FETCH_COLUMN);
        foreach (hse_site_tables() as $t) {
            if (!in_array($t, $tabs, true) || in_array($t, $has, true)) continue;
            try { $pdo->exec("ALTER TABLE `$t` ADD COLUMN `site_id` INT NULL, ADD KEY `k_{$t}_site` (`site_id`)"); }
            catch (PDOException $e) { if (stripos($e->getMessage(), 'Duplicate') === false) throw $e; }
        }
        hse_daily_ensure_schema();
        $_SESSION['_hse_mandat_v2'] = 1;
        return true;
    } catch (Throwable $e) {
        error_log('QHSES hse_mandat schema: ' . $e->getMessage());
        return false;
    }
}

function hse_sites(bool $activeOnly = true): array
{
    try { return db()->query('SELECT * FROM hse_sites WHERE deleted_at IS NULL' . ($activeOnly ? " AND status='Aktif'" : '') . ' ORDER BY name')->fetchAll(); }
    catch (Throwable $e) { return []; }
}
function hse_site(int $id): ?array
{
    try { $s = db()->prepare('SELECT * FROM hse_sites WHERE id = ? AND deleted_at IS NULL'); $s->execute([$id]); return $s->fetch() ?: null; }
    catch (Throwable $e) { return null; }
}

/** Kata kunci lokasi sebuah site -> array (nama site ikut dihitung) */
function hse_site_keywords(?array $site): array
{
    if (!$site) return [];
    $k = array_map('trim', explode(',', (string)$site['keywords']));
    $k[] = trim((string)$site['name']);
    return array_values(array_unique(array_filter($k, fn($x) => $x !== '')));
}
/** Potongan WHERE `(col LIKE ? OR ...)` + parameter untuk kata kunci site; kosong bila tanpa filter site */
function hse_loc_where(string $col, array $kw): array
{
    if (!$kw) return ['', []];
    $p = []; $parts = [];
    foreach ($kw as $w) { $parts[] = "$col LIKE ?"; $p[] = '%' . addcslashes($w, '%_\\') . '%'; }
    return [' AND (' . implode(' OR ', $parts) . ')', $p];
}

/**
 * Penyaring site untuk satu tabel: [sql, params] berawalan " AND ...", kosong bila tanpa site.
 * Memakai kolom site_id. Untuk tabel yang punya kolom lokasi bebas ($locCol), data lama tanpa site_id
 * tetap ikut bila lokasinya memuat salah satu kata kunci site.
 */
function hse_scope(?array $site, string $alias = '', ?string $locCol = null): array
{
    if (!$site) return ['', []];
    $a = $alias !== '' ? $alias . '.' : '';
    $p = [(int)$site['id']]; $sql = $a . 'site_id = ?';
    if ($locCol !== null) {
        [$lw, $lp] = hse_loc_where($a . $locCol, hse_site_keywords($site));
        if ($lw !== '') { $sql = "($sql OR ({$a}site_id IS NULL" . $lw . '))'; $p = array_merge($p, $lp); }
    }
    return [' AND ' . $sql, $p];
}

/** Akun ini punya mandat HSE Officer yang masih berlaku (hari ini atau terjadwal)? Dipakai agar Officer tetap bisa membuka Formulir HSE walau menunya belum diberikan. */
function hse_is_mandatee(?array $u = null): bool
{
    $u = $u ?? user(); if (!$u) return false;
    $e = user_employee($u); if (!$e) return false;
    try {
        $s = db()->prepare("SELECT COUNT(*) FROM hse_mandates WHERE employee_id = ? AND status = 'Aktif' AND (end_date IS NULL OR end_date >= CURDATE())");
        $s->execute([(int)$e['id']]);
        return (int)$s->fetchColumn() > 0;
    } catch (Throwable $e2) { return false; }
}

/** HSE Officer yang bertugas di site pada rentang [from, to] (mandat Aktif yang beririsan). Utama lebih dulu. */
function hse_on_duty(int $siteId, string $from, string $to): array
{
    try {
        $s = db()->prepare("SELECT m.*, e.name, e.nik, e.position FROM hse_mandates m JOIN employees e ON e.id = m.employee_id
            WHERE m.site_id = ? AND m.status = 'Aktif' AND m.start_date <= ? AND (m.end_date IS NULL OR m.end_date >= ?)
            ORDER BY m.duty = 'Utama' DESC, m.start_date");
        $s->execute([$siteId, $to, $from]);
        return $s->fetchAll();
    } catch (Throwable $e) { return []; }
}

/** Site aktif yang pada tanggal ini tidak punya HSE Officer Utama */
function hse_sites_uncovered(?string $date = null): array
{
    $date = $date ?? date('Y-m-d'); $out = [];
    foreach (hse_sites(true) as $s) {
        $has = false; foreach (hse_on_duty((int)$s['id'], $date, $date) as $m) if ($m['duty'] === 'Utama') { $has = true; break; }
        if (!$has) $out[] = $s;
    }
    return $out;
}

/** Karyawan yang boleh menerima mandat: aktif, departemen HSE & Kualitas, berjabatan HSE Officer */
function hse_officer_candidates(): array
{
    $rows = db()->query("SELECT e.id, e.nik, e.name, e.position, e.status, e.department_id, d.code AS dept_code, d.name AS dept_name
        FROM employees e LEFT JOIN departments d ON d.id = e.department_id AND d.deleted_at IS NULL
        WHERE e.deleted_at IS NULL AND COALESCE(e.status,'') <> 'Nonaktif' ORDER BY e.name")->fetchAll();
    return array_values(array_filter($rows, 'ptw_hse_eligible'));
}

/** Validasi + simpan mandat baru. Return [ok, pesan] */
function hse_mandate_create(array $in): array
{
    $site = hse_site((int)($in['site_id'] ?? 0));
    if (!$site || $site['status'] !== 'Aktif') return [false, 'Pilih site yang aktif.'];
    $eid = (int)($in['employee_id'] ?? 0);
    $cand = null; foreach (hse_officer_candidates() as $c) if ((int)$c['id'] === $eid) { $cand = $c; break; }
    if (!$cand) return [false, 'Penerima mandat harus HSE Officer aktif di departemen HSE & Kualitas.'];
    $duty = in_array($in['duty'] ?? '', ['Utama', 'Pendamping'], true) ? $in['duty'] : 'Utama';
    $d1 = (string)($in['start_date'] ?? ''); $d2 = trim((string)($in['end_date'] ?? ''));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d1) || !strtotime($d1)) return [false, 'Tanggal mulai tidak valid.'];
    if ($d2 !== '' && (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d2) || !strtotime($d2) || $d2 < $d1)) return [false, 'Tanggal selesai tidak valid atau sebelum tanggal mulai.'];
    $d2 = $d2 === '' ? null : $d2;
    $notes = mb_substr(trim((string)($in['notes'] ?? '')), 0, 400);
    $pdo = db();
    if ($duty === 'Utama') {   // satu Utama per site pada tanggal yang sama
        $s = $pdo->prepare("SELECT m.id, e.name FROM hse_mandates m JOIN employees e ON e.id = m.employee_id
            WHERE m.site_id = ? AND m.duty = 'Utama' AND m.status = 'Aktif' AND m.start_date <= COALESCE(?, '9999-12-31') AND (m.end_date IS NULL OR m.end_date >= ?) LIMIT 1");
        $s->execute([$site['id'], $d2, $d1]);
        if ($x = $s->fetch()) return [false, 'Site ini sudah punya HSE Officer Utama pada rentang itu (' . $x['name'] . '). Cabut mandat lama lebih dulu, atau pilih peran Pendamping.'];
    }
    $dup = $pdo->prepare("SELECT COUNT(*) FROM hse_mandates WHERE site_id = ? AND employee_id = ? AND status = 'Aktif' AND start_date <= COALESCE(?, '9999-12-31') AND (end_date IS NULL OR end_date >= ?)");
    $dup->execute([$site['id'], $eid, $d2, $d1]);
    if ((int)$dup->fetchColumn() > 0) return [false, 'Karyawan ini sudah punya mandat aktif di site yang sama pada rentang itu.'];
    $me = user();
    $pdo->prepare('INSERT INTO hse_mandates (site_id, employee_id, duty, start_date, end_date, notes, assigned_by, assigned_at) VALUES (?,?,?,?,?,?,?,NOW())')
        ->execute([$site['id'], $eid, $duty, $d1, $d2, $notes ?: null, (int)$me['id']]);
    $id = (int)$pdo->lastInsertId();
    audit_log('create', 'hse_mandates', $id, $site['name'] . ' · ' . $cand['name'], 'Mandat HSE Officer ' . $duty . ' diberikan: ' . $cand['name'] . ' di ' . $site['name'] . ', ' . $d1 . ' s.d. ' . ($d2 ?: 'tanpa batas'));
    return [true, 'Mandat diberikan kepada ' . $cand['name'] . ' untuk ' . $site['name'] . '.'];
}

function hse_mandate_revoke(int $id): array
{
    $pdo = db();
    $s = $pdo->prepare("SELECT m.*, s.name AS site, e.name AS emp FROM hse_mandates m JOIN hse_sites s ON s.id = m.site_id JOIN employees e ON e.id = m.employee_id WHERE m.id = ? AND m.status = 'Aktif'");
    $s->execute([$id]); $m = $s->fetch();
    if (!$m) return [false, 'Mandat tidak ditemukan atau sudah dicabut.'];
    $pdo->prepare("UPDATE hse_mandates SET status = 'Dicabut', revoked_by = ?, revoked_at = NOW() WHERE id = ?")->execute([(int)user()['id'], $id]);
    audit_log('update', 'hse_mandates', $id, $m['site'] . ' · ' . $m['emp'], 'Mandat HSE Officer DICABUT: ' . $m['emp'] . ' di ' . $m['site']);
    return [true, 'Mandat ' . $m['emp'] . ' di ' . $m['site'] . ' dicabut.'];
}

function hse_site_save(array $in): array
{
    $name = mb_substr(trim((string)($in['name'] ?? '')), 0, 190);
    if ($name === '') return [false, 'Nama site wajib diisi.'];
    $code = mb_substr(trim((string)($in['code'] ?? '')), 0, 40) ?: null;
    $kw = mb_substr(trim((string)($in['keywords'] ?? '')), 0, 400) ?: null;
    $proj = mb_substr(trim((string)($in['project_name'] ?? '')), 0, 190) ?: null;
    $pdo = db();
    try {
        $pdo->prepare('INSERT INTO hse_sites (code, name, project_name, keywords) VALUES (?,?,?,?)')->execute([$code, $name, $proj, $kw]);
    } catch (PDOException $e) {
        if ((int)($e->errorInfo[1] ?? 0) === 1062) return [false, 'Site dengan nama itu sudah ada.'];
        throw $e;
    }
    audit_log('create', 'hse_sites', (int)$pdo->lastInsertId(), $name, 'Site baru: ' . $name . ($kw ? ' (kata kunci: ' . $kw . ')' : ''));
    return [true, 'Site "' . $name . '" ditambahkan.'];
}

function hse_site_toggle(int $id): array
{
    $s = hse_site($id); if (!$s) return [false, 'Site tidak ditemukan.'];
    $new = $s['status'] === 'Aktif' ? 'Nonaktif' : 'Aktif';
    if ($new === 'Nonaktif') {
        $c = db()->prepare("SELECT COUNT(*) FROM hse_mandates WHERE site_id = ? AND status = 'Aktif' AND (end_date IS NULL OR end_date >= CURDATE())"); $c->execute([$id]);
        if ((int)$c->fetchColumn() > 0) return [false, 'Site masih punya mandat aktif. Cabut mandatnya dulu.'];
    }
    db()->prepare('UPDATE hse_sites SET status = ? WHERE id = ?')->execute([$new, $id]);
    audit_log('update', 'hse_sites', $id, $s['name'], 'Site ' . ($new === 'Aktif' ? 'diaktifkan' : 'dinonaktifkan') . ': ' . $s['name']);
    return [true, 'Site ' . $s['name'] . ' ' . ($new === 'Aktif' ? 'diaktifkan.' : 'dinonaktifkan.')];
}
