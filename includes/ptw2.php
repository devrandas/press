<?php
/**
 * Izin Kerja (PTW) TIPE 2: PTW Kontraktor. Berdampingan dengan PTW Standar (tabel permits) yang tidak diubah.
 *
 * Alur:
 *   1. Pemohon = Pekerja Kontraktor (contractor_workers) berjabatan minimal supervisor / manajer / direktur / vice president /
 *      superintendent / assistant manager. Masuk lewat portal (ptw2_kontraktor.php): tautan pribadi pekerja + PIN yang diterbitkan HSE / admin.
 *   2. Inspeksi area kerja oleh Pekerja Kontraktor berjabatan Safety (kontraktor yang sama, bukan pemohon): foto lokasi dari kamera HP,
 *      centang AMAN / TIDAK AMAN, dan alasan / masukan wajib. Inspeksi tidak memutuskan izin; keputusan di HSE Officer dan Ship Repair Manager.
 *   3. Tahap HSE: HSE Officer yang sedang diberi Mandat HSE Officer per Site (hse_mandates) untuk site izin tersebut.
 *   4. Tahap akhir: Ship Repair Manager / Project Superintendent yang sedang diberi Mandat per Site (ptw2_mandates).
 *   Tanda tangan HSE dan tahap akhir berupa stempel digital (rantai sidik + kode HMAC, konfirmasi ulang password / 2FA) yang dapat diverifikasi publik.
 * Admin memilih tipe izin kerja yang berlaku (default global + pengecualian per site): hse_sites.ptw_type dan app_settings.ptw_type_default.
 *
 * Tambahan: (a) Ruang Terbatas wajib Standby Man dan Gas Testing Result (dibuat HSE Officer bermandat; tahap HSE hanya dapat disetujui bila hasil
 * terakhirnya Aman); (b) JSA bersifat opsional: boleh kosong atau memakai JSA yang sudah ada (modul JSA, status Disetujui, kontraktor yang sama);
 * (c) PTW Painting hanya berlaku 1 hari: tanggal mulai = selesai, dan kedaluwarsa paling lambat 24 jam sejak persetujuan akhir;
 * (d) notifikasi otomatis WhatsApp / email ke pihak pada tahap berikutnya (PTW2_NOTIFY=0 untuk mematikan).
 * Tabel (dibuat otomatis, atau jalankan migrate_ptw2.sql): ptw2_permits, ptw2_inspections, ptw2_photos, ptw2_signatures, ptw2_mandates, ptw2_portal, ptw2_gas_tests.
 */

require_once __DIR__ . '/ptw_cs.php';    // ptw_gas_limits() dan ptw_gas_verdict(): batas gas yang sama dengan PTW Standar
require_once __DIR__ . '/capa.php';   // capa_process_image() dan capa_upload_error() untuk foto inspeksi

const PTW2_WORK_TYPES = ['Kerja Panas', 'Painting', 'Ruang Terbatas', 'Kerja di Ketinggian', 'Listrik / LOTO', 'Penggalian', 'Pengangkatan', 'Lainnya'];
const PTW2_DUTIES = ['Ship Repair Manager', 'Project Superintendent'];
const PTW2_STATUSES = ['Menunggu Inspeksi', 'Menunggu HSE', 'Menunggu Persetujuan Akhir', 'Disetujui', 'Ditolak', 'Selesai', 'Dibatalkan'];
const PTW2_OPEN = ['Menunggu Inspeksi', 'Menunggu HSE', 'Menunggu Persetujuan Akhir'];
const PTW2_MAX_PHOTOS = 5;
const PTW2_PAINTING = 'Painting';        // hanya berlaku 1 hari (1x24 jam)
const PTW2_CONFINED = 'Ruang Terbatas';  // wajib Standby Man dan Gas Testing Result
const PTW2_REQUESTER_TEXT = 'supervisor, manajer, direktur, vice president, superintendent, atau assistant manager';

// ---------------------------------------------------------------- skema

function ptw2_ddl(): array
{
    return [
"CREATE TABLE IF NOT EXISTS `ptw2_permits` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(30) NOT NULL,
  `site_id` INT NOT NULL,
  `contractor_id` INT NOT NULL,
  `requester_worker_id` INT NOT NULL,
  `requester_name` VARCHAR(190) NOT NULL,
  `requester_position` VARCHAR(190) NULL,
  `work_type` VARCHAR(40) NOT NULL,
  `location` VARCHAR(255) NOT NULL,
  `work_desc` TEXT NOT NULL,
  `precautions` TEXT NOT NULL,
  `standby_man` VARCHAR(190) NULL,
  `jsa_id` INT NULL,
  `start_date` DATE NOT NULL,
  `end_date` DATE NOT NULL,
  `status` VARCHAR(40) NOT NULL DEFAULT 'Menunggu Inspeksi',
  `verify_token` CHAR(32) NOT NULL,
  `reject_reason` VARCHAR(500) NULL,
  `closed_at` DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `u_ptw2_code` (`code`),
  UNIQUE KEY `u_ptw2_token` (`verify_token`),
  KEY `k_ptw2_status` (`status`),
  KEY `k_ptw2_contractor` (`contractor_id`),
  KEY `k_ptw2_site` (`site_id`),
  CONSTRAINT fk_ptw2_site FOREIGN KEY (`site_id`) REFERENCES `hse_sites`(id) ON DELETE RESTRICT,
  CONSTRAINT fk_ptw2_contractor FOREIGN KEY (`contractor_id`) REFERENCES `contractors`(id) ON DELETE RESTRICT,
  CONSTRAINT fk_ptw2_worker FOREIGN KEY (`requester_worker_id`) REFERENCES `contractor_workers`(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
"CREATE TABLE IF NOT EXISTS `ptw2_inspections` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `permit_id` INT NOT NULL,
  `inspector_worker_id` INT NOT NULL,
  `inspector_name` VARCHAR(190) NOT NULL,
  `inspector_position` VARCHAR(190) NULL,
  `is_safe` TINYINT NOT NULL,
  `notes` TEXT NOT NULL,
  `lat` DECIMAL(10,7) NULL,
  `lng` DECIMAL(10,7) NULL,
  `inspected_at` DATETIME NOT NULL,
  KEY `k_ptw2_insp_permit` (`permit_id`),
  CONSTRAINT fk_ptw2_insp_permit FOREIGN KEY (`permit_id`) REFERENCES `ptw2_permits`(id) ON DELETE RESTRICT,
  CONSTRAINT fk_ptw2_insp_worker FOREIGN KEY (`inspector_worker_id`) REFERENCES `contractor_workers`(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
"CREATE TABLE IF NOT EXISTS `ptw2_photos` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `inspection_id` INT NOT NULL,
  `filename` CHAR(36) NOT NULL,
  `orig_name` VARCHAR(190) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY `k_ptw2_photo_insp` (`inspection_id`),
  CONSTRAINT fk_ptw2_photo_insp FOREIGN KEY (`inspection_id`) REFERENCES `ptw2_inspections`(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
"CREATE TABLE IF NOT EXISTS `ptw2_signatures` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `permit_id` INT NOT NULL,
  `step` TINYINT NOT NULL,
  `decision` VARCHAR(20) NOT NULL,
  `user_id` INT NOT NULL,
  `employee_id` INT NOT NULL,
  `signer_name` VARCHAR(190) NOT NULL,
  `signer_position` VARCHAR(190) NULL,
  `role_label` VARCHAR(120) NOT NULL,
  `note` VARCHAR(1000) NULL,
  `signed_at` DATETIME NOT NULL,
  `content_hash` CHAR(64) NOT NULL,
  `prev_hash` CHAR(64) NULL,
  `row_hash` CHAR(64) NOT NULL,
  `code` VARCHAR(20) NOT NULL,
  KEY `k_ptw2_sig_permit` (`permit_id`),
  CONSTRAINT fk_ptw2_sig_permit FOREIGN KEY (`permit_id`) REFERENCES `ptw2_permits`(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
"CREATE TABLE IF NOT EXISTS `ptw2_gas_tests` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `permit_id` INT NOT NULL,
  `tested_at` DATETIME NOT NULL,
  `tester_user_id` INT NULL,
  `tester_name` VARCHAR(190) NULL,
  `test_point` VARCHAR(190) NULL,
  `instrument` VARCHAR(190) NULL,
  `calibration_date` DATE NULL,
  `o2` DECIMAL(5,2) NULL,
  `lel` DECIMAL(5,2) NULL,
  `h2s` DECIMAL(7,2) NULL,
  `co` DECIMAL(7,2) NULL,
  `result` VARCHAR(20) NOT NULL DEFAULT 'Tidak Aman',
  `notes` TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY `k_ptw2_gas_permit` (`permit_id`),
  CONSTRAINT fk_ptw2_gas_permit FOREIGN KEY (`permit_id`) REFERENCES `ptw2_permits`(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
"CREATE TABLE IF NOT EXISTS `ptw2_mandates` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `site_id` INT NOT NULL,
  `employee_id` INT NOT NULL,
  `duty` VARCHAR(30) NOT NULL,
  `start_date` DATE NOT NULL,
  `end_date` DATE NULL,
  `status` VARCHAR(20) NOT NULL DEFAULT 'Aktif',
  `notes` VARCHAR(400) NULL,
  `assigned_by` INT NULL,
  `assigned_at` DATETIME NULL,
  `revoked_by` INT NULL,
  `revoked_at` DATETIME NULL,
  KEY `k_ptw2_mand_site` (`site_id`, `status`),
  KEY `k_ptw2_mand_emp` (`employee_id`),
  CONSTRAINT fk_ptw2_mand_site FOREIGN KEY (`site_id`) REFERENCES `hse_sites`(id) ON DELETE RESTRICT,
  CONSTRAINT fk_ptw2_mand_emp FOREIGN KEY (`employee_id`) REFERENCES `employees`(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
"CREATE TABLE IF NOT EXISTS `ptw2_portal` (
  `worker_id` INT NOT NULL PRIMARY KEY,
  `pin_hash` VARCHAR(255) NOT NULL,
  `active` TINYINT NOT NULL DEFAULT 1,
  `issued_by` INT NULL,
  `issued_at` DATETIME NULL,
  `last_login_at` DATETIME NULL,
  CONSTRAINT fk_ptw2_portal_worker FOREIGN KEY (`worker_id`) REFERENCES `contractor_workers`(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    ];
}

/** Tabel siap? Membuat tabel (dan kolom hse_sites.ptw_type) bila belum ada. Kegagalan tidak memblokir aplikasi. */
function ptw2_ensure_schema(): bool
{
    static $ok = null;
    if ($ok !== null) return $ok;
    try {
        if (!hse_mandat_ensure_schema() || !kont_ready()) return $ok = false;   // hse_sites dan contractor_workers wajib ada
        if (empty($_SESSION['_ptw2_schema2'])) {
            $pdo = db();
            foreach (ptw2_ddl() as $sql) $pdo->exec($sql);
            if (!$pdo->query("SHOW COLUMNS FROM hse_sites LIKE 'ptw_type'")->fetch()) $pdo->exec('ALTER TABLE hse_sites ADD COLUMN ptw_type TINYINT NULL');
            if (!$pdo->query("SHOW COLUMNS FROM ptw2_permits LIKE 'jsa_id'")->fetch()) $pdo->exec('ALTER TABLE ptw2_permits ADD COLUMN jsa_id INT NULL AFTER standby_man');
            $_SESSION['_ptw2_schema2'] = 1;
        }
        return $ok = true;
    } catch (Throwable $e) {
        error_log('QHSES ptw2 schema: ' . $e->getMessage());
        return $ok = false;
    }
}
function ptw2_ready(): bool { return ptw2_ensure_schema(); }
function ptw2_key(): string { return (string)env('APP_KEY', ''); }

function ptw2_q(string $sql, array $p = []): array { $s = db()->prepare($sql); $s->execute($p); return $s->fetchAll(); }
function ptw2_dt(?string $dt): string { return $dt ? date('d/m/Y H:i', strtotime($dt)) . ' WIB' : '—'; }

// ---------------------------------------------------------------- tipe izin kerja yang berlaku (diatur admin)

function ptw2_setting_get(string $k, string $def = ''): string
{
    try { $s = db()->prepare('SELECT v FROM app_settings WHERE k = ?'); $s->execute([$k]); $v = $s->fetchColumn(); return ($v === false || $v === null) ? $def : (string)$v; }
    catch (Throwable $e) { return $def; }
}
function ptw2_default_type(): int { return ptw2_setting_get('ptw_type_default', '1') === '2' ? 2 : 1; }

/** Tipe izin kerja yang berlaku untuk sebuah site: pengecualian per site, atau default global */
function ptw2_site_type(?int $siteId): int
{
    if ($siteId && $siteId > 0 && ptw2_ensure_schema()) {
        try {
            $s = db()->prepare('SELECT ptw_type FROM hse_sites WHERE id = ? AND deleted_at IS NULL'); $s->execute([$siteId]);
            $v = $s->fetchColumn();
            if ($v !== false && $v !== null && in_array((int)$v, [1, 2], true)) return (int)$v;
        } catch (Throwable $e) { /* pakai default */ }
    }
    return ptw2_default_type();
}

/** Simpan default global dan pengecualian per site (hanya admin; dipanggil dari ptw2_admin.php). [ok, pesan] */
function ptw2_type_save(int $default, array $siteTypes): array
{
    if (!ptw2_ready()) return [false, 'Tabel PTW Kontraktor belum ada.'];
    if (!in_array($default, [1, 2], true)) return [false, 'Tipe default tidak valid.'];
    if (!brand_ensure_table()) return [false, 'Tabel pengaturan belum bisa dibuat.'];
    $pdo = db(); $changes = [];
    $old = ptw2_default_type();
    $pdo->prepare('INSERT INTO app_settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)')->execute(['ptw_type_default', (string)$default]);
    if ($old !== $default) $changes['default'] = ['label' => 'Tipe izin kerja default', 'old' => 'Tipe ' . $old, 'new' => 'Tipe ' . $default];
    foreach (hse_sites(false) as $s) {
        $id = (int)$s['id']; $raw = (string)($siteTypes[$id] ?? '');
        $new = in_array($raw, ['1', '2'], true) ? (int)$raw : null;
        $cur = ($s['ptw_type'] ?? null) === null ? null : (int)$s['ptw_type'];
        if ($new === $cur) continue;
        $pdo->prepare('UPDATE hse_sites SET ptw_type = ? WHERE id = ?')->execute([$new, $id]);
        $changes['site' . $id] = ['label' => 'Site ' . $s['name'], 'old' => $cur === null ? 'Ikut default' : 'Tipe ' . $cur, 'new' => $new === null ? 'Ikut default' : 'Tipe ' . $new];
    }
    if (!$changes) return [true, 'Tidak ada perubahan.'];
    audit_log('update', 'app_settings', null, 'Tipe Izin Kerja (PTW)', 'Tipe izin kerja yang berlaku diubah', $changes);
    return [true, 'Tipe izin kerja disimpan.'];
}

/** Dipakai module.php: PTW Standar baru tidak boleh dibuat untuk site yang memakai Tipe 2 */
function ptw2_standard_blocked(array $d, ?array $before): ?string
{
    if ($before) return null;   // izin yang sudah ada tetap dapat diubah dan diselesaikan
    if (ptw2_site_type((int)($d['site_id'] ?? 0)) !== 2) return null;
    return 'Site ini (atau default aplikasi) memakai Izin Kerja Tipe 2 (PTW Kontraktor), jadi PTW Standar baru tidak dapat dibuat. Pengajuan dilakukan Pekerja Kontraktor lewat portal PTW Kontraktor. Admin dapat mengubah tipe di Pengaturan > Tipe Izin Kerja (PTW).';
}

// ---------------------------------------------------------------- jabatan

function ptw2_norm(?string $s): string { return trim((string)preg_replace('/\s+/u', ' ', mb_strtolower((string)$s))); }
function ptw2_words(string $envKey, array $default): array
{
    $v = trim((string)env($envKey, ''));
    if ($v === '') return $default;
    return array_values(array_filter(array_map('ptw2_norm', explode(',', $v)), fn($x) => $x !== ''));
}
function ptw2_pos_has(?string $pos, array $words): bool
{
    $p = ptw2_norm($pos);
    if ($p === '') return false;
    foreach ($words as $w) if ($w !== '' && mb_strpos($p, $w) !== false) return true;
    return false;
}
/** Jabatan pemohon: minimal supervisor, manajer, direktur, vice president, superintendent, assistant manager (ubah lewat PTW2_REQUESTER_POSITIONS di .env, dipisah koma) */
function ptw2_is_requester_position(?string $pos): bool
{
    return ptw2_pos_has($pos, ptw2_words('PTW2_REQUESTER_POSITIONS', ['supervisor', 'manajer', 'manager', 'direktur', 'director', 'vice president', 'superintendent', 'asisten manajer', 'assistant manager', 'asisten manager', 'wakil presiden']));
}
/** Jabatan inspektur area kerja: Safety (ubah lewat PTW2_SAFETY_POSITIONS di .env) */
function ptw2_is_safety_position(?string $pos): bool { return ptw2_pos_has($pos, ptw2_words('PTW2_SAFETY_POSITIONS', ['safety'])); }

// ---------------------------------------------------------------- pekerja kontraktor dan portal

function ptw2_worker(int $id): ?array
{
    $w = kont_row('contractor_workers', $id);
    if (!$w || !empty($w['deleted_at'])) return null;
    $c = kont_contractor_fetch((int)$w['contractor_id']);
    if (!$c) return null;
    $w['contractor_name'] = (string)$c['name']; $w['contractor_code'] = (string)($c['code'] ?? '');
    return $w;
}
/** Alasan pekerja tidak boleh bertindak (null = boleh) */
function ptw2_worker_block(array $w): ?string
{
    if (($w['status'] ?? '') !== 'Aktif') return 'Status pekerja ' . ($w['status'] ?: 'tidak aktif') . '.';
    if (($w['pass_status'] ?? '') === 'Tidak Boleh Masuk') return 'Status masuk pekerja: Tidak Boleh Masuk.';
    $c = kont_contractor_fetch((int)$w['contractor_id']);
    if (!$c || ($c['status'] ?? '') !== 'Aktif') return 'Kerja sama dengan kontraktor tidak aktif.';
    return csms_contractor_block((int)$w['contractor_id']);
}
function ptw2_worker_roles(array $w): array
{
    return ['requester' => ptw2_is_requester_position($w['position'] ?? ''), 'safety' => ptw2_is_safety_position($w['position'] ?? '')];
}
function ptw2_portal_url(string $token): string { return ptw_base_url() . '/ptw2_kontraktor.php?t=' . $token; }

function ptw2_portal_row(int $workerId): ?array
{
    $r = ptw2_q('SELECT * FROM ptw2_portal WHERE worker_id = ?', [$workerId]);
    return $r[0] ?? null;
}

/** Terbitkan / reset PIN portal (HSE Manager atau admin). [ok, pin|pesan] */
function ptw2_pin_issue(int $workerId): array
{
    if (!ptw2_ready()) return [false, 'Tabel PTW Kontraktor belum ada.'];
    $w = ptw2_worker($workerId);
    if (!$w) return [false, 'Pekerja tidak ditemukan.'];
    $r = ptw2_worker_roles($w);
    if (!$r['requester'] && !$r['safety']) return [false, 'Jabatan "' . ($w['position'] ?: 'kosong') . '" tidak memenuhi syarat pemohon (' . PTW2_REQUESTER_TEXT . ') maupun inspektur (Safety).'];
    if ($why = ptw2_worker_block($w)) return [false, 'Pekerja tidak dapat diberi akses: ' . $why];
    $pin = (string)random_int(100000, 999999);
    $u = user();
    db()->prepare('INSERT INTO ptw2_portal (worker_id, pin_hash, active, issued_by, issued_at) VALUES (?,?,1,?,NOW())
        ON DUPLICATE KEY UPDATE pin_hash = VALUES(pin_hash), active = 1, issued_by = VALUES(issued_by), issued_at = VALUES(issued_at)')
        ->execute([$workerId, password_hash($pin, PASSWORD_DEFAULT), $u['id'] ?? null]);
    audit_log('security', 'ptw2_permits', null, (string)($w['code'] ?? ''), 'PIN portal PTW Kontraktor diterbitkan untuk ' . $w['name'] . ' (' . $w['contractor_name'] . ')');
    return [true, $pin];
}
function ptw2_pin_revoke(int $workerId): array
{
    $w = ptw2_worker($workerId);
    if (!$w) return [false, 'Pekerja tidak ditemukan.'];
    db()->prepare('UPDATE ptw2_portal SET active = 0 WHERE worker_id = ?')->execute([$workerId]);
    audit_log('security', 'ptw2_permits', null, (string)($w['code'] ?? ''), 'Akses portal PTW Kontraktor dicabut untuk ' . $w['name']);
    return [true, 'Akses portal dicabut.'];
}

function ptw2_portal_actor(array $w): array { return ['id' => null, 'name' => mb_substr('Kontraktor: ' . $w['name'] . ' (' . $w['contractor_name'] . ')', 0, 150), 'role' => 'kontraktor']; }

/** Masuk portal dengan token pribadi + PIN. [ok, pesan] */
function ptw2_portal_login(string $token, string $pin): array
{
    $t = strtolower(trim($token));
    if (!ptw2_ready()) return [false, 'Layanan belum siap.'];
    if (sec_lock_remaining('ptw2', $t) > 0) return [false, 'Terlalu banyak percobaan. Coba lagi beberapa menit lagi atau minta HSE mereset PIN.'];
    $hit = kont_find_by_token($t);
    $w = ($hit && $hit['type'] === 'worker') ? ptw2_worker((int)$hit['row']['id']) : null;
    $p = $w ? ptw2_portal_row((int)$w['id']) : null;
    $ok = $w && $p && (int)$p['active'] === 1 && preg_match('/^\d{6}$/', $pin) && password_verify($pin, (string)$p['pin_hash']);
    if (!$ok) { sec_fail('ptw2', $t, 5); return [false, 'Tautan atau PIN salah, atau akses belum diaktifkan.']; }
    if ($why = ptw2_worker_block($w)) return [false, 'Akses ditahan: ' . $why];
    sec_clear('ptw2', $t);
    session_regenerate_id(true);
    $_SESSION['_ptw2'] = ['w' => (int)$w['id'], 'at' => time()];
    db()->prepare('UPDATE ptw2_portal SET last_login_at = NOW() WHERE worker_id = ?')->execute([(int)$w['id']]);
    audit_log('login', 'ptw2_permits', null, (string)($w['code'] ?? ''), 'Masuk portal PTW Kontraktor', null, ptw2_portal_actor($w));
    return [true, ''];
}
/** Pekerja yang sedang masuk portal (divalidasi ulang tiap permintaan; sesi habis setelah 30 menit tanpa aktivitas) */
function ptw2_portal_worker(?string $token = null): ?array
{
    $s = $_SESSION['_ptw2'] ?? null;
    if (!$s || empty($s['w'])) return null;
    if (time() - (int)($s['at'] ?? 0) > 1800) { unset($_SESSION['_ptw2']); return null; }
    $w = ptw2_worker((int)$s['w']);
    $p = $w ? ptw2_portal_row((int)$w['id']) : null;
    if (!$w || !$p || (int)$p['active'] !== 1) { unset($_SESSION['_ptw2']); return null; }
    if ($token !== null) { $hit = kont_find_by_token($token); if (!$hit || $hit['type'] !== 'worker' || (int)$hit['row']['id'] !== (int)$w['id']) return null; }
    $_SESSION['_ptw2']['at'] = time();
    return $w;
}
function ptw2_portal_logout(): void { unset($_SESSION['_ptw2']); }

// ---------------------------------------------------------------- izin: baca

function ptw2_permit(int $id): ?array
{
    $r = ptw2_q('SELECT p.*, s.name AS site_name, c.name AS contractor_name FROM ptw2_permits p
        LEFT JOIN hse_sites s ON s.id = p.site_id LEFT JOIN contractors c ON c.id = p.contractor_id WHERE p.id = ?', [$id]);
    return $r[0] ?? null;
}
function ptw2_permit_by_token(string $t): ?array
{
    if (!preg_match('/^[a-f0-9]{32}$/', $t)) return null;
    $r = ptw2_q('SELECT id FROM ptw2_permits WHERE verify_token = ?', [$t]);
    return $r ? ptw2_permit((int)$r[0]['id']) : null;
}
function ptw2_inspections(int $permitId): array
{
    $rows = ptw2_q('SELECT * FROM ptw2_inspections WHERE permit_id = ? ORDER BY id', [$permitId]);
    foreach ($rows as &$r) $r['photos'] = ptw2_q('SELECT id, orig_name FROM ptw2_photos WHERE inspection_id = ? ORDER BY id', [(int)$r['id']]);
    return $rows;
}
function ptw2_latest_inspection(int $permitId): ?array { $a = ptw2_inspections($permitId); return $a ? end($a) : null; }
function ptw2_signatures(int $permitId): array { return ptw2_q('SELECT * FROM ptw2_signatures WHERE permit_id = ? ORDER BY id', [$permitId]); }

function ptw2_badge(string $st): string
{
    $tone = ['Disetujui' => 'green', 'Selesai' => 'gray', 'Ditolak' => 'red', 'Dibatalkan' => 'gray', 'Menunggu Inspeksi' => 'amber', 'Menunggu HSE' => 'amber', 'Menunggu Persetujuan Akhir' => 'amber'];
    return '<span class="badge b-' . ($tone[$st] ?? 'gray') . '">' . e($st) . '</span>';
}

// ---------------------------------------------------------------- izin: buat, inspeksi, tutup

function ptw2_valid_date(string $d): bool
{
    return (bool)preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && checkdate((int)substr($d, 5, 2), (int)substr($d, 8, 2), (int)substr($d, 0, 4));
}

/** Pemohon (Pekerja Kontraktor) mengajukan PTW. [ok, pesan, id] */
function ptw2_create(array $w, array $in): array
{
    if (!ptw2_ready()) return [false, 'Modul PTW Kontraktor belum siap (tabel belum ada).', 0];
    if ($why = ptw2_worker_block($w)) return [false, 'Anda tidak dapat mengajukan PTW: ' . $why, 0];
    if (!ptw2_worker_roles($w)['requester'])
        return [false, 'Jabatan Anda (' . ($w['position'] ?: 'kosong') . ') belum memenuhi syarat pemohon PTW. Pemohon minimal berjabatan ' . PTW2_REQUESTER_TEXT . '.', 0];
    $siteId = (int)($in['site_id'] ?? 0);
    $site = $siteId > 0 ? hse_site($siteId) : null;
    if (!$site || ($site['status'] ?? '') !== 'Aktif') return [false, 'Pilih site yang valid.', 0];
    if (ptw2_site_type($siteId) !== 2) return [false, 'Site ini belum memakai Izin Kerja Tipe 2. Hubungi HSE atau admin.', 0];
    $wt = (string)($in['work_type'] ?? '');
    if (!in_array($wt, PTW2_WORK_TYPES, true)) return [false, 'Pilih jenis pekerjaan.', 0];
    $loc = trim((string)($in['location'] ?? ''));
    if (mb_strlen($loc) < 3 || mb_strlen($loc) > 255) return [false, 'Lokasi kerja wajib diisi (3 sampai 255 karakter).', 0];
    $desc = trim((string)($in['work_desc'] ?? '')); $prec = trim((string)($in['precautions'] ?? ''));
    if (mb_strlen($desc) < 10) return [false, 'Uraian pekerjaan minimal 10 karakter.', 0];
    if (mb_strlen($prec) < 10) return [false, 'Tindakan pencegahan minimal 10 karakter.', 0];
    $stby = trim((string)($in['standby_man'] ?? ''));
    if ($wt === PTW2_CONFINED && $stby === '') return [false, 'Standby Man wajib diisi untuk pekerjaan Ruang Terbatas. Gas Testing Result dibuat HSE Officer sebelum izin disetujui.', 0];
    $jsaId = (int)($in['jsa_id'] ?? 0);
    if ($jsaId > 0 && !ptw2_jsa_ok($jsaId, (int)$w['contractor_id'])) return [false, 'JSA yang dipilih tidak tersedia (harus berstatus Disetujui dan milik kontraktor Anda). JSA boleh dikosongkan.', 0];
    $sd = (string)($in['start_date'] ?? ''); $ed = (string)($in['end_date'] ?? '');
    if (!ptw2_valid_date($sd) || !ptw2_valid_date($ed)) return [false, 'Tanggal mulai dan selesai wajib diisi dengan benar.', 0];
    if ($sd < date('Y-m-d')) return [false, 'Tanggal mulai tidak boleh sebelum hari ini.', 0];
    if ($ed < $sd) return [false, 'Tanggal selesai tidak boleh sebelum tanggal mulai.', 0];
    if ($wt === PTW2_PAINTING && $ed !== $sd) return [false, 'PTW Painting hanya berlaku 1 hari (1x24 jam): tanggal selesai harus sama dengan tanggal mulai. Ajukan izin baru untuk hari berikutnya.', 0];
    $max = max(1, min(365, (int)env('PTW2_MAX_DAYS', '30')));
    if ((strtotime($ed) - strtotime($sd)) / 86400 + 1 > $max) return [false, 'Masa berlaku izin maksimal ' . $max . ' hari. Ajukan izin baru untuk perpanjangan.', 0];

    $pdo = db();
    $pdo->prepare('INSERT INTO ptw2_permits (code, site_id, contractor_id, requester_worker_id, requester_name, requester_position, work_type, location, work_desc, precautions, standby_man, start_date, end_date, status, verify_token, jsa_id)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
        ->execute(['TMP' . bin2hex(random_bytes(6)), $siteId, (int)$w['contractor_id'], (int)$w['id'], (string)$w['name'], $w['position'] ?: null, $wt, $loc,
            mb_substr($desc, 0, 4000), mb_substr($prec, 0, 4000), $stby !== '' ? mb_substr($stby, 0, 190) : null, $sd, $ed, 'Menunggu Inspeksi', bin2hex(random_bytes(16)), $jsaId > 0 ? $jsaId : null]);
    $id = (int)$pdo->lastInsertId();
    $code = sprintf('PTW2-%s-%04d', date('Y'), $id);
    $pdo->prepare('UPDATE ptw2_permits SET code = ? WHERE id = ?')->execute([$code, $id]);
    audit_log('create', 'ptw2_permits', $id, $code, 'PTW Kontraktor diajukan oleh ' . $w['name'] . ' (' . $w['contractor_name'] . '): ' . $wt . ', ' . $site['name'], null, ptw2_portal_actor($w));
    ptw2_notify('created', (int)$id);
    return [true, 'PTW ' . $code . ' diajukan. Langkah berikutnya: inspeksi area kerja oleh Safety kontraktor Anda.' . ($wt === PTW2_PAINTING ? ' Izin Painting berlaku 1 hari (24 jam sejak persetujuan akhir).' : ''), $id];
}

/** Alasan pekerja ini tidak boleh menginspeksi izin (null = boleh) */
function ptw2_inspect_problem(array $p, array $w): ?string
{
    if ($p['status'] !== 'Menunggu Inspeksi') return 'Izin ini tidak sedang menunggu inspeksi (status: ' . $p['status'] . ').';
    if ($why = ptw2_worker_block($w)) return $why;
    if (!ptw2_worker_roles($w)['safety']) return 'Hanya Pekerja Kontraktor berjabatan Safety yang dapat menginspeksi area kerja.';
    if ((int)$w['contractor_id'] !== (int)$p['contractor_id']) return 'Inspeksi hanya oleh Safety dari kontraktor pengaju izin.';
    if ((int)$w['id'] === (int)$p['requester_worker_id']) return 'Pemohon tidak boleh menginspeksi izinnya sendiri (pemisahan tugas).';
    return null;
}

/** Inspeksi area kerja: foto dari HP + aman / tidak aman + alasan. $files = daftar [name, tmp, error]. [ok, pesan] */
function ptw2_inspect(array $w, int $permitId, array $in, array $files): array
{
    $p = ptw2_permit($permitId);
    if (!$p) return [false, 'Izin tidak ditemukan.'];
    if ($why = ptw2_inspect_problem($p, $w)) return [false, $why];
    $safe = (string)($in['is_safe'] ?? '');
    if ($safe !== '1' && $safe !== '0') return [false, 'Pilih hasil inspeksi: AMAN atau TIDAK AMAN untuk dilakukan pekerjaan.'];
    $notes = trim((string)($in['notes'] ?? ''));
    if (mb_strlen($notes) < 5) return [false, 'Alasan atau masukan wajib diisi (minimal 5 karakter), baik untuk hasil aman maupun tidak aman.'];
    $lat = $lng = null;
    if (($in['lat'] ?? '') !== '' && ($in['lng'] ?? '') !== '' && is_numeric($in['lat']) && is_numeric($in['lng']) && abs((float)$in['lat']) <= 90 && abs((float)$in['lng']) <= 180) { $lat = round((float)$in['lat'], 7); $lng = round((float)$in['lng'], 7); }

    $files = array_values(array_filter($files, fn($f) => ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE));
    if (!$files) return [false, 'Foto lokasi wajib: ambil minimal 1 foto area kerja dengan kamera HP.'];
    if (count($files) > PTW2_MAX_PHOTOS) return [false, 'Maksimal ' . PTW2_MAX_PHOTOS . ' foto per inspeksi.'];
    $dir = dirname(__DIR__) . '/uploads/ptw2';
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) return [false, 'Folder uploads/ptw2 tidak dapat dibuat. Periksa izin tulis folder uploads.'];
    $stored = [];
    foreach ($files as $f) {
        $nm = mb_strimwidth((string)$f['name'], 0, 60, '…');
        if ($f['error'] !== UPLOAD_ERR_OK) { foreach ($stored as $s) @unlink($dir . '/' . $s[0]); return [false, $nm . ': ' . capa_upload_error($f['error'])]; }
        if (!is_uploaded_file($f['tmp'])) { foreach ($stored as $s) @unlink($dir . '/' . $s[0]); return [false, $nm . ': bukan file unggahan yang sah.']; }
        [$data, $err] = capa_process_image($f['tmp']);
        if ($err) { foreach ($stored as $s) @unlink($dir . '/' . $s[0]); return [false, $nm . ': ' . $err]; }
        $fn = bin2hex(random_bytes(16)) . '.jpg';
        if (@file_put_contents($dir . '/' . $fn, $data) === false) { foreach ($stored as $s) @unlink($dir . '/' . $s[0]); return [false, $nm . ': gagal menyimpan foto.']; }
        $stored[] = [$fn, mb_substr((string)$f['name'], 0, 190)];
    }
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $pdo->prepare('INSERT INTO ptw2_inspections (permit_id, inspector_worker_id, inspector_name, inspector_position, is_safe, notes, lat, lng, inspected_at) VALUES (?,?,?,?,?,?,?,?,NOW())')
            ->execute([$permitId, (int)$w['id'], (string)$w['name'], $w['position'] ?: null, (int)$safe, mb_substr($notes, 0, 2000), $lat, $lng]);
        $iid = (int)$pdo->lastInsertId();
        $ins = $pdo->prepare('INSERT INTO ptw2_photos (inspection_id, filename, orig_name) VALUES (?,?,?)');
        foreach ($stored as $s) $ins->execute([$iid, $s[0], $s[1]]);
        $pdo->prepare("UPDATE ptw2_permits SET status = 'Menunggu HSE' WHERE id = ? AND status = 'Menunggu Inspeksi'")->execute([$permitId]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        foreach ($stored as $s) @unlink($dir . '/' . $s[0]);
        return [false, 'Gagal menyimpan inspeksi.' . (defined('APP_DEBUG') && APP_DEBUG ? ' ' . $e->getMessage() : '')];
    }
    audit_log('update', 'ptw2_permits', $permitId, (string)$p['code'], 'Inspeksi area kerja oleh ' . $w['name'] . ': ' . ($safe === '1' ? 'AMAN' : 'TIDAK AMAN') . ', ' . count($stored) . ' foto', [
        'inspeksi' => ['label' => 'Hasil inspeksi Safety kontraktor', 'new' => ($safe === '1' ? 'Aman' : 'Tidak aman') . ' — ' . mb_strimwidth($notes, 0, 160, '…')],
        'status' => ['label' => 'Status', 'old' => 'Menunggu Inspeksi', 'new' => 'Menunggu HSE'],
    ], ptw2_portal_actor($w));
    ptw2_notify('inspected', $permitId);
    return [true, 'Inspeksi tersimpan. Izin diteruskan ke HSE Officer untuk diputuskan.' . ($safe === '0' ? ' Anda menyatakan area TIDAK AMAN; HSE akan menindaklanjuti.' : '')];
}

/** Pemohon membatalkan izin yang belum disetujui */
function ptw2_cancel(array $w, int $permitId): array
{
    $p = ptw2_permit($permitId);
    if (!$p || (int)$p['requester_worker_id'] !== (int)$w['id']) return [false, 'Izin tidak ditemukan.'];
    if (!in_array($p['status'], PTW2_OPEN, true)) return [false, 'Izin berstatus ' . $p['status'] . ' tidak dapat dibatalkan.'];
    db()->prepare("UPDATE ptw2_permits SET status = 'Dibatalkan', closed_at = NOW() WHERE id = ?")->execute([$permitId]);
    audit_log('status', 'ptw2_permits', $permitId, (string)$p['code'], 'PTW Kontraktor dibatalkan oleh pemohon', ['status' => ['label' => 'Status', 'old' => $p['status'], 'new' => 'Dibatalkan']], ptw2_portal_actor($w));
    return [true, 'Izin dibatalkan.'];
}
/** Pemohon menyatakan pekerjaan selesai (izin Disetujui menjadi Selesai) */
function ptw2_complete_by_worker(array $w, int $permitId): array
{
    $p = ptw2_permit($permitId);
    if (!$p || (int)$p['requester_worker_id'] !== (int)$w['id']) return [false, 'Izin tidak ditemukan.'];
    return ptw2_complete($p, ptw2_portal_actor($w), 'pemohon');
}
function ptw2_complete(array $p, array $actor, string $by): array
{
    if ($p['status'] !== 'Disetujui') return [false, 'Hanya izin berstatus Disetujui yang dapat ditutup.'];
    db()->prepare("UPDATE ptw2_permits SET status = 'Selesai', closed_at = NOW() WHERE id = ?")->execute([(int)$p['id']]);
    audit_log('status', 'ptw2_permits', (int)$p['id'], (string)$p['code'], 'PTW Kontraktor ditutup (pekerjaan selesai) oleh ' . $by, ['status' => ['label' => 'Status', 'old' => 'Disetujui', 'new' => 'Selesai']], $actor);
    return [true, 'Izin ditutup: pekerjaan selesai.'];
}

// ---------------------------------------------------------------- mandat Ship Repair Manager / Project Superintendent

function ptw2_srm_on_duty(int $siteId, string $from, string $to): array
{
    try {
        return ptw2_q("SELECT m.*, e.name, e.nik, e.position FROM ptw2_mandates m JOIN employees e ON e.id = m.employee_id
            WHERE m.site_id = ? AND m.status = 'Aktif' AND m.start_date <= ? AND (m.end_date IS NULL OR m.end_date >= ?) ORDER BY m.start_date", [$siteId, $to, $from]);
    } catch (Throwable $e) { return []; }
}
function ptw2_mandates_all(): array
{
    return ptw2_q('SELECT m.*, s.name AS site_name, e.name AS emp_name, e.nik, e.position, a.name AS by_name FROM ptw2_mandates m
        JOIN hse_sites s ON s.id = m.site_id JOIN employees e ON e.id = m.employee_id LEFT JOIN users a ON a.id = m.assigned_by
        ORDER BY (m.status = \'Aktif\') DESC, s.name, m.start_date DESC, m.id DESC');
}
/** Karyawan aktif yang boleh menerima mandat (punya akun aktif agar dapat menandatangani) */
function ptw2_mandate_candidates(): array
{
    return ptw2_q("SELECT e.id, e.nik, e.name, e.position, u.id AS user_id, u.role FROM employees e
        LEFT JOIN users u ON u.employee_id = e.id AND u.deleted_at IS NULL AND u.is_active = 'Aktif'
        WHERE e.deleted_at IS NULL AND COALESCE(e.status,'') <> 'Nonaktif' ORDER BY e.name");
}
function ptw2_mandate_create(array $in): array
{
    if (!ptw2_ready()) return [false, 'Tabel PTW Kontraktor belum ada.'];
    $site = hse_site((int)($in['site_id'] ?? 0)); $emp = access_employee((int)($in['employee_id'] ?? 0));
    $duty = (string)($in['duty'] ?? ''); $sd = (string)($in['start_date'] ?? ''); $ed = (string)($in['end_date'] ?? '');
    if (!$site) return [false, 'Pilih site.'];
    if (!$emp || !access_employee_active($emp)) return [false, 'Pilih karyawan aktif.'];
    if (!in_array($duty, PTW2_DUTIES, true)) return [false, 'Pilih peran mandat.'];
    if (!ptw2_valid_date($sd)) return [false, 'Tanggal mulai wajib diisi.'];
    if ($ed !== '' && (!ptw2_valid_date($ed) || $ed < $sd)) return [false, 'Tanggal selesai tidak boleh sebelum tanggal mulai.'];
    $uacc = ptw2_q("SELECT id, role FROM users WHERE employee_id = ? AND deleted_at IS NULL AND is_active = 'Aktif'", [(int)$emp['id']]);
    if (!$uacc) return [false, 'Karyawan ini belum punya akun aktif, jadi belum dapat menandatangani. Tautkan akun di Master > Pengguna & Akses.'];
    if (($uacc[0]['role'] ?? '') === 'foreman') return [false, 'Akun berperan Foreman hanya melihat dokumen miliknya dan tidak dapat menandatangani. Ubah hak akses akun terlebih dahulu.'];
    $dup = ptw2_q("SELECT id FROM ptw2_mandates WHERE site_id = ? AND employee_id = ? AND duty = ? AND status = 'Aktif' AND start_date <= COALESCE(?, '9999-12-31') AND (end_date IS NULL OR end_date >= ?)",
        [(int)$site['id'], (int)$emp['id'], $duty, $ed !== '' ? $ed : null, $sd]);
    if ($dup) return [false, 'Mandat yang sama untuk orang, site, dan peran ini sudah aktif pada rentang tanggal tersebut.'];
    db()->prepare('INSERT INTO ptw2_mandates (site_id, employee_id, duty, start_date, end_date, notes, assigned_by, assigned_at) VALUES (?,?,?,?,?,?,?,NOW())')
        ->execute([(int)$site['id'], (int)$emp['id'], $duty, $sd, $ed !== '' ? $ed : null, mb_substr(trim((string)($in['notes'] ?? '')), 0, 400) ?: null, user()['id'] ?? null]);
    audit_log('create', 'ptw2_permits', (int)db()->lastInsertId(), null, 'Mandat ' . $duty . ' diberikan: ' . $emp['name'] . ' di ' . $site['name'], ['mandat' => ['label' => 'Mandat PTW Tipe 2', 'new' => $duty . ' · ' . $site['name'] . ' · ' . $emp['name'] . ' · ' . $sd . ' s.d. ' . ($ed ?: 'tanpa batas')]]);
    return [true, 'Mandat disimpan.'];
}
function ptw2_mandate_revoke(int $id): array
{
    $r = ptw2_q("SELECT m.*, e.name AS emp_name, s.name AS site_name FROM ptw2_mandates m JOIN employees e ON e.id = m.employee_id JOIN hse_sites s ON s.id = m.site_id WHERE m.id = ?", [$id]);
    if (!$r) return [false, 'Mandat tidak ditemukan.'];
    if ($r[0]['status'] !== 'Aktif') return [false, 'Mandat sudah dicabut.'];
    db()->prepare("UPDATE ptw2_mandates SET status = 'Dicabut', revoked_by = ?, revoked_at = NOW() WHERE id = ?")->execute([user()['id'] ?? null, $id]);
    audit_log('update', 'ptw2_permits', $id, null, 'Mandat ' . $r[0]['duty'] . ' dicabut: ' . $r[0]['emp_name'] . ' di ' . $r[0]['site_name']);
    return [true, 'Mandat dicabut. Hak tanda tangan langsung berhenti.'];
}

// ---------------------------------------------------------------- tanda tangan (HSE Officer dan tahap akhir)

function ptw2_step_label(int $step): string { return $step === 1 ? 'HSE Officer' : 'Ship Repair Manager / Project Superintendent'; }

/** Hak seorang pengguna menandatangani tahap ini pada izin ini. Mengembalikan [boleh, alasan, role_label]. Dicek ulang langsung ke database tiap tanda tangan. */
function ptw2_sign_right(array $p, array $u, int $step): array
{
    $needStatus = $step === 1 ? 'Menunggu HSE' : 'Menunggu Persetujuan Akhir';
    if ($p['status'] !== $needStatus) return [false, 'Izin tidak sedang menunggu tahap ' . ptw2_step_label($step) . ' (status: ' . $p['status'] . ').', ''];
    $e = user_employee($u);
    if (!$e || !access_employee_active($e)) return [false, 'Akun Anda belum tertaut ke karyawan aktif.', ''];
    if (($u['role'] ?? '') === 'foreman') return [false, 'Peran Foreman tidak dapat menandatangani PTW.', ''];
    $today = date('Y-m-d'); $site = (int)$p['site_id'];
    if ($step === 1) {
        if (!ptw_hse_eligible($e)) return [false, 'Tahap HSE hanya untuk HSE Officer aktif di departemen HSE & Kualitas.', ''];
        $ok = false; foreach (hse_on_duty($site, $today, $today) as $m) if ((int)$m['employee_id'] === (int)$e['id']) { $ok = true; $label = 'HSE Officer (Mandat ' . $m['duty'] . ')'; break; }
        if (!$ok) return [false, 'Anda tidak sedang diberi Mandat HSE Officer untuk site ini (menu Pengaturan > Mandat HSE Officer per Site).', ''];
        return [true, null, $label];
    }
    foreach (ptw2_srm_on_duty($site, $today, $today) as $m) {
        if ((int)$m['employee_id'] !== (int)$e['id']) continue;
        foreach (ptw2_signatures((int)$p['id']) as $sg) if ((int)$sg['employee_id'] === (int)$e['id']) return [false, 'Anda sudah menandatangani tahap lain pada izin ini (pemisahan tugas).', ''];
        return [true, null, $m['duty'] . ' (Mandat per Site)'];
    }
    return [false, 'Anda tidak sedang diberi Mandat Ship Repair Manager / Project Superintendent untuk site ini (menu Pengaturan > Mandat PTW Tipe 2).', ''];
}

/** Sidik isi izin + inspeksi terakhir: berubah bila isi izin diubah di database setelah ditandatangani */
function ptw2_content_hash(array $p, ?array $insp): string
{
    $doc = [];
    foreach (['code', 'site_id', 'contractor_id', 'requester_worker_id', 'work_type', 'location', 'work_desc', 'precautions', 'standby_man', 'start_date', 'end_date'] as $k) $doc[$k] = (string)($p[$k] ?? '');
    $doc['inspection'] = $insp ? [(int)$insp['id'], (int)$insp['is_safe'], sha1((string)$insp['notes']), (string)$insp['inspected_at']] : null;
    if (!empty($p['jsa_id'])) $doc['jsa'] = (int)$p['jsa_id'];
    if (($p['work_type'] ?? '') === PTW2_CONFINED && ($g = ptw2_gas_latest((int)$p['id']))) $doc['gas'] = [(int)$g['id'], (string)$g['result'], (string)$g['o2'], (string)$g['lel'], (string)$g['h2s'], (string)$g['co']];
    return hash('sha256', 'ptw2|' . json_encode($doc, JSON_UNESCAPED_UNICODE));
}
function ptw2_row_hash(array $r): string
{
    return hash('sha256', implode('|', [(string)($r['prev_hash'] ?? ''), (int)$r['permit_id'], (int)$r['step'], (string)$r['decision'], (int)$r['user_id'], (string)$r['signed_at'], (string)$r['content_hash'], (string)($r['note'] ?? '')]));
}
function ptw2_sign_code(string $rowHash): string
{
    $h = strtoupper(substr(hash_hmac('sha256', 'ptw2-sign|' . $rowHash, ptw2_key()), 0, 12));
    return substr($h, 0, 4) . '-' . substr($h, 4, 4) . '-' . substr($h, 8, 4);
}

/** Tanda tangan HSE Officer (tahap 1) atau tahap akhir (2). $decision: Setuju | Tolak | Inspeksi Ulang (hanya tahap 1). [ok, pesan] */
function ptw2_sign(int $permitId, int $step, string $decision, string $note, string $password, string $totp): array
{
    if (!ptw2_ready()) return [false, 'Modul PTW Kontraktor belum siap.'];
    if (ptw2_key() === '') return [false, 'APP_KEY di file .env belum diisi (dipakai untuk kode verifikasi tanda tangan).'];
    $u = user(); if (!$u) return [false, 'Sesi berakhir. Masuk kembali.'];
    if (!in_array($step, [1, 2], true)) return [false, 'Tahap tidak valid.'];
    if (!in_array($decision, $step === 1 ? ['Setuju', 'Tolak', 'Inspeksi Ulang'] : ['Setuju', 'Tolak'], true)) return [false, 'Keputusan tidak valid.'];
    $p = ptw2_permit($permitId);
    if (!$p) return [false, 'Izin tidak ditemukan.'];
    [$ok, $why, $label] = ptw2_sign_right($p, $u, $step);
    if (!$ok) return [false, $why];
    $note = trim($note);
    if ($step === 1 && $decision === 'Setuju' && ($why = ptw2_gas_problem($p, $u))) return [false, $why];
    $insp = ptw2_latest_inspection($permitId);
    if ($decision !== 'Setuju' && mb_strlen($note) < 5) return [false, 'Alasan wajib diisi (minimal 5 karakter) untuk keputusan ' . $decision . '.'];
    if ($decision === 'Setuju') {
        if (!$insp) return [false, 'Belum ada inspeksi area kerja oleh Safety kontraktor.'];
        if ((int)$insp['is_safe'] === 0 && mb_strlen($note) < 10) return [false, 'Safety kontraktor menyatakan area TIDAK AMAN. Untuk tetap menyetujui, tuliskan alasan keputusan Anda (minimal 10 karakter).'];
    }
    [$rok, $rmsg] = approval_reauth((int)$u['id'], $password, trim($totp));
    if (!$rok) return [false, $rmsg];
    $e = user_employee($u);
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $prev = $pdo->prepare('SELECT row_hash FROM ptw2_signatures WHERE permit_id = ? ORDER BY id DESC LIMIT 1 FOR UPDATE'); $prev->execute([$permitId]);
        $prevHash = $prev->fetchColumn(); $prevHash = $prevHash === false ? null : (string)$prevHash;
        $row = ['permit_id' => $permitId, 'step' => $step, 'decision' => $decision, 'user_id' => (int)$u['id'], 'employee_id' => (int)$e['id'], 'signer_name' => (string)$e['name'], 'signer_position' => $e['position'] ?: null,
            'role_label' => $label, 'note' => $note !== '' ? mb_substr($note, 0, 1000) : null, 'signed_at' => date('Y-m-d H:i:s'), 'content_hash' => ptw2_content_hash($p, $insp), 'prev_hash' => $prevHash];
        $row['row_hash'] = ptw2_row_hash($row); $row['code'] = ptw2_sign_code($row['row_hash']);
        $pdo->prepare('INSERT INTO ptw2_signatures (permit_id, step, decision, user_id, employee_id, signer_name, signer_position, role_label, note, signed_at, content_hash, prev_hash, row_hash, code) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
            ->execute(array_values($row));
        $new = $decision === 'Setuju' ? ($step === 1 ? 'Menunggu Persetujuan Akhir' : 'Disetujui') : ($decision === 'Inspeksi Ulang' ? 'Menunggu Inspeksi' : 'Ditolak');
        $pdo->prepare('UPDATE ptw2_permits SET status = ?, reject_reason = ?, closed_at = ? WHERE id = ?')
            ->execute([$new, $decision === 'Tolak' ? mb_substr($note, 0, 500) : null, $new === 'Ditolak' ? date('Y-m-d H:i:s') : null, $permitId]);
        $pdo->commit();
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return [false, 'Gagal menyimpan tanda tangan.' . (defined('APP_DEBUG') && APP_DEBUG ? ' ' . $ex->getMessage() : '')];
    }
    audit_log('sign', 'ptw2_permits', $permitId, (string)$p['code'], 'Tahap ' . ptw2_step_label($step) . ': ' . $decision . ' oleh ' . $e['name'], [
        'status' => ['label' => 'Status', 'old' => $p['status'], 'new' => $new],
        'catatan' => ['label' => 'Catatan', 'new' => $note !== '' ? mb_strimwidth($note, 0, 200, '…') : '—'],
    ]);
    ptw2_notify($decision === 'Setuju' ? ($step === 1 ? 'hse_ok' : 'approved') : ($decision === 'Inspeksi Ulang' ? 'reinspect' : 'rejected'), $permitId);
    $msg = ['Setuju' => $step === 1 ? 'Tanda tangan HSE tersimpan. Izin diteruskan ke Ship Repair Manager / Project Superintendent.' : 'Izin disetujui.',
            'Tolak' => 'Izin ditolak.', 'Inspeksi Ulang' => 'Izin dikembalikan ke Safety kontraktor untuk inspeksi ulang.'][$decision];
    return [true, $msg];
}

/** Izin Disetujui ditutup oleh pihak internal (HSE Officer bermandat, admin, atau HSE Manager) */
function ptw2_complete_internal(int $permitId): array
{
    $u = user(); $p = ptw2_permit($permitId);
    if (!$u || !$p) return [false, 'Izin tidak ditemukan.'];
    $ok = in_array((string)($u['role'] ?? ''), ['admin', 'hse_manager'], true);
    if (!$ok) { [$r] = ptw2_sign_right(array_merge($p, ['status' => 'Menunggu HSE']), $u, 1); $ok = $r; }
    if (!$ok) return [false, 'Hanya admin, HSE Manager, atau HSE Officer yang bermandat di site ini yang dapat menutup izin.'];
    return ptw2_complete($p, audit_actor(), (string)($u['name'] ?? 'pengguna'));
}

// ---------------------------------------------------------------- keabsahan dan verifikasi

/** Cek rantai tanda tangan dan kecocokan isi: galat pertama atau null */
function ptw2_chain_problem(array $p, array $sigs): ?string
{
    $prev = null; $insp = ptw2_latest_inspection((int)$p['id']);
    foreach ($sigs as $i => $s) {
        if ((string)($s['prev_hash'] ?? '') !== (string)($prev ?? '')) return 'Rantai tanda tangan terputus.';
        if (!hash_equals(ptw2_row_hash($s), (string)$s['row_hash'])) return 'Isi tanda tangan tidak cocok dengan sidiknya.';
        if (ptw2_key() !== '' && !hash_equals(ptw2_sign_code((string)$s['row_hash']), (string)$s['code'])) return 'Kode verifikasi tanda tangan tidak sah.';
        $prev = (string)$s['row_hash'];
    }
    $last = $sigs ? end($sigs) : null;
    if ($last && $p['status'] === 'Disetujui' && !hash_equals(ptw2_content_hash($p, $insp), (string)$last['content_hash'])) return 'Isi izin atau hasil inspeksi berubah setelah ditandatangani.';
    return null;
}

/** Status keabsahan izin saat ini: [tone, label, headline, note, wm] */
function ptw2_validity(array $p, array $sigs): array
{
    $today = date('Y-m-d'); $st = (string)$p['status'];
    if ($st === 'Ditolak') return ['tone' => 'red', 'label' => 'Ditolak', 'headline' => 'Izin ditolak', 'note' => 'Izin ini ditolak dan tidak boleh dipakai untuk bekerja.', 'wm' => 'DITOLAK'];
    if ($st === 'Dibatalkan') return ['tone' => 'gray', 'label' => 'Dibatalkan', 'headline' => 'Izin dibatalkan', 'note' => 'Izin dibatalkan oleh pemohon.', 'wm' => 'DIBATALKAN'];
    if (in_array($st, PTW2_OPEN, true)) return ['tone' => 'amber', 'label' => $st, 'headline' => 'Belum disetujui', 'note' => 'Izin masih dalam proses. Pekerjaan belum boleh dimulai.', 'wm' => 'BELUM DISETUJUI'];
    if ($st === 'Selesai') return ['tone' => 'gray', 'label' => 'Pekerjaan selesai', 'headline' => 'Pekerjaan telah selesai', 'note' => 'Izin sudah ditutup.', 'wm' => null];
    if ($st === 'Disetujui') {
        $steps = array_map(fn($s) => (int)$s['step'] . ':' . $s['decision'], $sigs);
        if (!in_array('1:Setuju', $steps, true) || !in_array('2:Setuju', $steps, true)) return ['tone' => 'red', 'label' => 'Persetujuan tidak lengkap', 'headline' => 'Persetujuan tidak lengkap', 'note' => 'Tanda tangan HSE dan tahap akhir tidak lengkap. Izin tidak boleh dipakai sampai diperiksa HSE.', 'wm' => 'TIDAK VALID'];
        if ($bad = ptw2_chain_problem($p, $sigs)) return ['tone' => 'red', 'label' => 'Persetujuan tidak valid', 'headline' => 'Persetujuan digital tidak valid', 'note' => $bad . ' Izin tidak boleh dipakai sampai diperiksa HSE.', 'wm' => 'TIDAK VALID'];
        $until = ptw2_valid_until($p, $sigs);
        if ($today < $p['start_date']) return ['tone' => 'amber', 'label' => 'Belum berlaku', 'headline' => 'Disetujui, belum berlaku', 'note' => 'Izin baru boleh dipakai mulai ' . fdate($p['start_date']) . '.', 'wm' => null];
        if (time() > strtotime($until)) return ['tone' => 'red', 'label' => 'Masa berlaku berakhir', 'headline' => 'Disetujui, sudah kedaluwarsa', 'note' => 'Masa berlaku berakhir pada ' . ptw2_dt($until) . (ptw2_is_painting($p) ? ' (izin Painting hanya berlaku 1 hari / 24 jam).' : '.'), 'wm' => 'KEDALUWARSA'];
        return ['tone' => 'green', 'label' => 'Izin berlaku', 'headline' => 'Izin kerja valid', 'note' => 'Izin disetujui dan berlaku sampai ' . ptw2_dt($until) . (ptw2_is_painting($p) ? ' (Painting: 1 hari / 24 jam sejak persetujuan akhir).' : '.'), 'wm' => null];
    }
    return ['tone' => 'gray', 'label' => $st, 'headline' => 'Status tidak diketahui', 'note' => '', 'wm' => null];
}

// ---------------------------------------------------------------- foto

function ptw2_photo_path(string $fn): ?string { return preg_match('/^[a-f0-9]{32}\.jpg$/', $fn) ? dirname(__DIR__) . '/uploads/ptw2/' . $fn : null; }
/** Kirim foto ke browser. $permitContractorId bila perlu membatasi (portal: hanya kontraktor yang sama). */
function ptw2_photo_stream(int $photoId, ?int $onlyContractorId = null): void
{
    $r = ptw2_q('SELECT f.filename, p.contractor_id FROM ptw2_photos f JOIN ptw2_inspections i ON i.id = f.inspection_id JOIN ptw2_permits p ON p.id = i.permit_id WHERE f.id = ?', [$photoId]);
    $path = $r ? ptw2_photo_path((string)$r[0]['filename']) : null;
    if (!$path || !is_file($path) || ($onlyContractorId !== null && (int)$r[0]['contractor_id'] !== $onlyContractorId)) { http_response_code(404); exit('Foto tidak ditemukan.'); }
    while (ob_get_level()) ob_end_clean();
    header('Content-Type: image/jpeg'); header('Content-Length: ' . filesize($path));
    header('Cache-Control: private, max-age=3600'); header('X-Content-Type-Options: nosniff');
    readfile($path); exit;
}

// ---------------------------------------------------------------- tampilan rincian izin (dipakai portal, halaman internal, dan cetak)

/** $photoUrl: fn(int $photoId): string */
function ptw2_detail_html(array $p, callable $photoUrl, ?string $pdfUrl = null): void
{
    $sigs = ptw2_signatures((int)$p['id']); $insps = ptw2_inspections((int)$p['id']); $v = ptw2_validity($p, $sigs);
    $tone = ['green' => '#0f766e', 'amber' => '#b7791f', 'red' => '#dc2626', 'gray' => '#5b706c'][$v['tone']];
    ?>
    <div style="border-left:5px solid <?= $tone ?>;padding:8px 14px;margin:0 0 14px;background:#f7faf9;border-radius:6px">
      <b style="color:<?= $tone ?>"><?= e($v['headline']) ?></b> <span style="font-size:12.5px"><?= e($v['note']) ?></span>
    </div>
    <dl class="dl">
      <div><dt>Nomor izin</dt><dd><b><?= e($p['code']) ?></b> <?= ptw2_badge((string)$p['status']) ?></dd></div>
      <div><dt>Site</dt><dd><?= e((string)($p['site_name'] ?? '—')) ?></dd></div>
      <div><dt>Kontraktor</dt><dd><?= e((string)($p['contractor_name'] ?? '—')) ?></dd></div>
      <div><dt>Pemohon</dt><dd><?= e($p['requester_name']) ?><small><?= e((string)$p['requester_position']) ?></small></dd></div>
      <div><dt>Jenis pekerjaan</dt><dd><?= e($p['work_type']) ?></dd></div>
      <div><dt>Lokasi kerja</dt><dd><?= e($p['location']) ?></dd></div>
      <div><dt>Masa berlaku</dt><dd><?= e(fdate($p['start_date'])) ?> s.d. <?= e(fdate($p['end_date'])) ?></dd></div>
      <?php if (ptw2_is_painting($p)): ?><div><dt>Batas berlaku</dt><dd>Painting: 1 hari / 24 jam. <?= e(ptw2_dt(ptw2_valid_until($p, $sigs))) ?></dd></div><?php endif ?>
      <?php if (!empty($p['standby_man'])): ?><div><dt>Standby Man</dt><dd><?= e($p['standby_man']) ?></dd></div><?php endif ?>
      <?php $jsa = !empty($p['jsa_id']) ? ptw2_jsa((int)$p['jsa_id']) : null; ?>
      <div><dt>JSA</dt><dd><?= $jsa ? e($jsa['code'] . ' · ' . $jsa['job_title']) . '<small>Status JSA: ' . e((string)$jsa['status']) . '</small>' : '<span class="muted">Tidak dilampirkan (opsional)</span>' ?></dd></div>
      <div><dt>Uraian pekerjaan</dt><dd style="white-space:pre-wrap"><?= e($p['work_desc']) ?></dd></div>
      <div><dt>Tindakan pencegahan</dt><dd style="white-space:pre-wrap"><?= e($p['precautions']) ?></dd></div>
      <?php if (!empty($p['reject_reason'])): ?><div><dt>Alasan penolakan</dt><dd><?= e($p['reject_reason']) ?></dd></div><?php endif ?>
    </dl>
    <h3 style="margin:16px 0 6px">Inspeksi area kerja (Safety kontraktor)</h3>
    <?php if (!$insps): ?><p class="muted" style="margin:0">Belum ada inspeksi.</p><?php endif ?>
    <?php foreach ($insps as $i): ?>
      <div style="border:1px solid #e3eae8;border-radius:10px;padding:10px 12px;margin:0 0 10px">
        <p style="margin:0 0 6px"><span class="badge b-<?= (int)$i['is_safe'] === 1 ? 'green' : 'red' ?>"><?= (int)$i['is_safe'] === 1 ? 'AMAN untuk dikerjakan' : 'TIDAK AMAN' ?></span>
          <small class="muted"><?= e($i['inspector_name']) ?><?= $i['inspector_position'] ? ' · ' . e($i['inspector_position']) : '' ?> · <?= e(ptw2_dt($i['inspected_at'])) ?></small></p>
        <p style="margin:0 0 8px;white-space:pre-wrap"><?= e($i['notes']) ?></p>
        <?php if ($i['lat'] !== null && $i['lng'] !== null): ?><p class="muted" style="margin:0 0 8px;font-size:12px">Koordinat: <?= e((string)$i['lat']) ?>, <?= e((string)$i['lng']) ?></p><?php endif ?>
        <div style="display:flex;gap:8px;flex-wrap:wrap"><?php foreach ($i['photos'] as $f): ?><a href="<?= e($photoUrl((int)$f['id'])) ?>" target="_blank" rel="noopener"><img src="<?= e($photoUrl((int)$f['id'])) ?>" alt="Foto lokasi" style="width:120px;height:90px;object-fit:cover;border-radius:8px;border:1px solid #e3eae8"></a><?php endforeach ?></div>
      </div>
    <?php endforeach ?>
    <?php if (ptw2_is_confined($p)): $gas = ptw2_gas_list((int)$p['id']); ?>
    <h3 style="margin:16px 0 6px">Gas Testing Result (Ruang Terbatas)</h3>
    <?php if (!$gas): ?><p class="muted" style="margin:0">Belum ada hasil uji gas. HSE Officer wajib membuatnya sebelum menyetujui.</p><?php else: ?>
    <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Waktu</th><th>Titik</th><th>O2 %</th><th>LEL %</th><th>H2S ppm</th><th>CO ppm</th><th>Alat</th><th>Penguji</th><th>Hasil</th></tr></thead><tbody>
    <?php foreach ($gas as $g): ?><tr><td><?= e(ptw2_dt($g['tested_at'])) ?></td><td><?= e((string)$g['test_point']) ?></td><td><?= e((string)$g['o2']) ?></td><td><?= e((string)$g['lel']) ?></td><td><?= e((string)$g['h2s']) ?></td><td><?= e((string)$g['co']) ?></td>
      <td><?= e((string)$g['instrument']) ?><br><small class="muted">kalibrasi <?= e(fdate($g['calibration_date'])) ?></small></td><td><?= e((string)$g['tester_name']) ?></td><td><span class="badge b-<?= $g['result'] === 'Aman' ? 'green' : 'red' ?>"><?= e($g['result']) ?></span></td></tr><?php endforeach ?></tbody></table></div>
    <?php endif ?><?php endif ?>
    <h3 style="margin:16px 0 6px">Persetujuan</h3>
    <?php if (!$sigs): ?><p class="muted" style="margin:0">Belum ada tanda tangan.</p><?php endif ?>
    <?php foreach ($sigs as $s): ?>
      <div style="border:1px solid #e3eae8;border-radius:10px;padding:10px 12px;margin:0 0 8px">
        <b><?= e(ptw2_step_label((int)$s['step'])) ?></b>: <span class="badge b-<?= $s['decision'] === 'Setuju' ? 'green' : ($s['decision'] === 'Tolak' ? 'red' : 'amber') ?>"><?= e($s['decision']) ?></span><br>
        <?= e($s['signer_name']) ?><?= $s['signer_position'] ? ' · ' . e($s['signer_position']) : '' ?> · <small class="muted"><?= e($s['role_label']) ?></small><br>
        <small class="muted"><?= e(ptw2_dt($s['signed_at'])) ?> · Kode verifikasi <span class="mono"><?= e($s['code']) ?></span></small>
        <?php if (!empty($s['note'])): ?><br><span style="white-space:pre-wrap"><?= e($s['note']) ?></span><?php endif ?>
      </div>
    <?php endforeach ?>
    <?php ptw2_qr_panel_html($p, $pdfUrl); ?>
    <p class="muted" style="margin:10px 0 0;font-size:12px">Verifikasi publik: <a class="lnk" href="<?= e(ptw_base_url() . '/verify_ptw2.php?t=' . $p['verify_token']) ?>" target="_blank" rel="noopener"><?= e(ptw_base_url() . '/verify_ptw2.php?t=' . $p['verify_token']) ?></a></p>
    <?php
}


// ---------------------------------------------------------------- Painting, JSA, Gas Testing Result

function ptw2_is_painting(array $p): bool { return trim((string)($p['work_type'] ?? '')) === PTW2_PAINTING; }
function ptw2_is_confined(array $p): bool { return trim((string)($p['work_type'] ?? '')) === PTW2_CONFINED; }

/** Batas berlaku (datetime). Umum: akhir hari tanggal selesai. Painting: paling lambat 24 jam sejak persetujuan akhir. */
function ptw2_valid_until(array $p, array $sigs): string
{
    $until = $p['end_date'] . ' 23:59:59';
    if (ptw2_is_painting($p)) {
        foreach (array_reverse($sigs) as $s) {
            if ((int)$s['step'] === 2 && $s['decision'] === 'Setuju') {
                $cap = date('Y-m-d H:i:s', strtotime((string)$s['signed_at']) + 86400);
                if ($cap < $until) $until = $cap;
                break;
            }
        }
    }
    return $until;
}

/** JSA opsional: hanya JSA berstatus Disetujui milik kontraktor pemohon (modul JSA, kolom Kontraktor) */
function ptw2_jsa_ok(int $jsaId, int $contractorId): bool
{
    try { return (bool)ptw2_q("SELECT id FROM jsa WHERE id = ? AND deleted_at IS NULL AND status = 'Disetujui' AND contractor_id = ?", [$jsaId, $contractorId]); }
    catch (Throwable $e) { return false; }
}
function ptw2_jsa_options(int $contractorId): array
{
    try { return ptw2_q("SELECT id, code, job_title FROM jsa WHERE deleted_at IS NULL AND status = 'Disetujui' AND contractor_id = ? ORDER BY jsa_date DESC, id DESC LIMIT 200", [$contractorId]); }
    catch (Throwable $e) { return []; }
}
function ptw2_jsa(int $id): ?array
{
    try { $r = ptw2_q('SELECT id, code, job_title, status, steps, hazards, controls FROM jsa WHERE id = ?', [$id]); return $r[0] ?? null; }
    catch (Throwable $e) { return null; }
}

function ptw2_gas_list(int $permitId): array { return ptw2_q('SELECT * FROM ptw2_gas_tests WHERE permit_id = ? ORDER BY tested_at, id', [$permitId]); }
function ptw2_gas_latest(int $permitId): ?array { $a = ptw2_gas_list($permitId); return $a ? end($a) : null; }

/** Tahap HSE pada izin Ruang Terbatas: harus ada Gas Testing Result Aman yang dibuat penanda tangan itu sendiri */
function ptw2_gas_problem(array $p, array $u): ?string
{
    if (!ptw2_is_confined($p)) return null;
    $mine = array_values(array_filter(ptw2_gas_list((int)$p['id']), fn($r) => (int)$r['tester_user_id'] === (int)($u['id'] ?? 0)));
    if (!$mine) return 'Izin Ruang Terbatas wajib dilampiri Gas Testing Result yang dibuat oleh HSE Officer yang menyetujui. Buat dulu di bagian Gas Testing Result pada halaman izin, lalu tandatangani.';
    $last = end($mine);
    if (($last['result'] ?? '') !== 'Aman') return 'Gas Testing Result terakhir Anda "Tidak Aman". Ruang tidak boleh dimasuki dan tahap HSE tidak dapat disetujui sampai ada uji ulang yang Aman (Anda tetap dapat Menolak atau meminta Inspeksi Ulang).';
    return null;
}

/** Simpan satu Gas Testing Result. [id|null, galat|null, hasil, alasan] */
function ptw2_gas_save(array $p, array $in): array
{
    if (!ptw2_is_confined($p)) return [null, 'Gas Testing Result hanya untuk izin Ruang Terbatas.'];
    $u = user(); if (!$u) return [null, 'Sesi berakhir.'];
    [$ok, $why] = ptw2_sign_right($p, $u, 1);
    if (!$ok) return [null, 'Gas Testing Result hanya dapat dibuat oleh HSE Officer yang sedang bermandat di site ini saat izin menunggu tahap HSE. ' . $why];
    $num = function ($v): ?float { $v = trim(str_replace(',', '.', (string)$v)); return $v === '' || !is_numeric($v) ? null : (float)$v; };
    $at = trim((string)($in['tested_at'] ?? '')); $ts = $at !== '' ? strtotime(str_replace('T', ' ', $at)) : false;
    if (!$ts) return [null, 'Waktu pengujian wajib diisi.'];
    if ($ts > time() + 300) return [null, 'Waktu pengujian tidak boleh di masa depan.'];
    $point = trim((string)($in['test_point'] ?? '')); $instr = trim((string)($in['instrument'] ?? ''));
    if ($point === '') return [null, 'Titik pengujian wajib diisi (mis. pintu masuk, tengah, dasar tangki).'];
    if ($instr === '') return [null, 'Alat gas detector (merek / nomor seri) wajib diisi.'];
    $cal = trim((string)($in['calibration_date'] ?? ''));
    if ($cal === '' || !strtotime($cal)) return [null, 'Tanggal kalibrasi alat wajib diisi.'];
    if (strtotime($cal) < strtotime('-1 year', $ts)) return [null, 'Kalibrasi alat lebih dari 1 tahun sebelum pengujian; gunakan alat yang masih terkalibrasi.'];
    $v = [];
    foreach (['o2', 'lel', 'h2s', 'co'] as $k) { $v[$k] = $num($in[$k] ?? ''); if ($v[$k] !== null && ($v[$k] < 0 || $v[$k] > 100000)) return [null, 'Bacaan ' . strtoupper($k) . ' tidak masuk akal.']; }
    [$result, $reasons] = ptw_gas_verdict($v['o2'], $v['lel'], $v['h2s'], $v['co']);
    $e = user_employee($u);
    db()->prepare('INSERT INTO ptw2_gas_tests (permit_id, tested_at, tester_user_id, tester_name, test_point, instrument, calibration_date, o2, lel, h2s, co, result, notes) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)')
        ->execute([(int)$p['id'], date('Y-m-d H:i:s', $ts), (int)$u['id'], (string)($e['name'] ?? $u['name'] ?? ''), mb_substr($point, 0, 190), mb_substr($instr, 0, 190), date('Y-m-d', strtotime($cal)), $v['o2'], $v['lel'], $v['h2s'], $v['co'], $result, trim((string)($in['notes'] ?? '')) ?: null]);
    $id = (int)db()->lastInsertId();
    audit_log('create', 'ptw2_permits', (int)$p['id'], (string)$p['code'], 'Gas Testing Result ' . $result . ' (' . $point . ')', ['gas' => ['label' => 'Gas Testing Result', 'new' => $result . ' — O2 ' . $v['o2'] . '%, LEL ' . $v['lel'] . '%, H2S ' . $v['h2s'] . ' ppm, CO ' . $v['co'] . ' ppm']]);
    return [$id, null, $result, $reasons];
}

// ---------------------------------------------------------------- notifikasi otomatis (WhatsApp / email; lewat WA_TOKEN dan konfigurasi mail yang sudah ada)

function ptw2_send_contact(array $c, string $subject, string $msg): void
{
    foreach ($c['wa'] ?? [] as $n) { try { notif_send_wa((string)$n, $msg); } catch (Throwable $e) { /* abaikan */ } }
    foreach ($c['mail'] ?? [] as $m) { try { sec_send_mail((string)$m, $subject, $msg); } catch (Throwable $e) { /* abaikan */ } }
}
function ptw2_emp_contact(int $empId): array { $c = notif_contact($empId); return !empty($c['own']) ? ['wa' => $c['wa'], 'mail' => $c['mail']] : ['wa' => [], 'mail' => []]; }
function ptw2_worker_contact(array $w): array { $n = notif_wa_norm($w['phone'] ?? null); return ['wa' => $n ? [$n] : [], 'mail' => []]; }
function ptw2_safety_workers(array $p): array
{
    $rows = ptw2_q("SELECT w.* FROM contractor_workers w JOIN ptw2_portal pr ON pr.worker_id = w.id AND pr.active = 1
        WHERE w.contractor_id = ? AND w.status = 'Aktif' AND w.deleted_at IS NULL AND w.id <> ?", [(int)$p['contractor_id'], (int)$p['requester_worker_id']]);
    return array_values(array_filter($rows, fn($w) => ptw2_is_safety_position($w['position'] ?? '')));
}

/** Kabari pihak pada tahap berikutnya. Best-effort: tidak pernah menggagalkan proses. Matikan dengan PTW2_NOTIFY=0. */
function ptw2_notify(string $event, int $permitId): void
{
    if ((string)env('PTW2_NOTIFY', '1') === '0') return;
    try {
        $p = ptw2_permit($permitId); if (!$p) return;
        $today = date('Y-m-d'); $head = $p['code'] . ' · ' . $p['work_type'] . ' · ' . ($p['site_name'] ?? '') . ' · ' . $p['location'];
        $link = ptw_base_url() . '/ptw2_view.php?id=' . $permitId; $subj = 'PTW Kontraktor ' . $p['code'];
        if ($event === 'created' || $event === 'reinspect') {
            $m = ($event === 'created' ? 'PTW baru menunggu inspeksi area kerja: ' : 'HSE meminta inspeksi ulang area kerja: ') . $head . '. Buka portal PTW Kontraktor Anda: ambil foto lokasi, centang aman / tidak aman, tulis alasan.';
            foreach (ptw2_safety_workers($p) as $w) ptw2_send_contact(ptw2_worker_contact($w), $subj, $m . "\n" . ptw2_portal_url(kont_ensure_token('contractor_workers', $w)));
        } elseif ($event === 'inspected') {
            $ins = ptw2_latest_inspection($permitId); $hasil = $ins && (int)$ins['is_safe'] === 1 ? 'AMAN' : 'TIDAK AMAN';
            $m = 'PTW menunggu tanda tangan HSE Officer: ' . $head . '. Inspeksi Safety kontraktor: ' . $hasil . '. Buka: ' . $link;
            foreach (hse_on_duty((int)$p['site_id'], $today, $today) as $d) ptw2_send_contact(ptw2_emp_contact((int)$d['employee_id']), $subj, $m);
        } elseif ($event === 'hse_ok') {
            $m = 'PTW menunggu persetujuan akhir (HSE sudah menyetujui): ' . $head . '. Buka: ' . $link;
            foreach (ptw2_srm_on_duty((int)$p['site_id'], $today, $today) as $d) ptw2_send_contact(ptw2_emp_contact((int)$d['employee_id']), $subj, $m);
        } elseif ($event === 'approved' || $event === 'rejected') {
            $w = kont_row('contractor_workers', (int)$p['requester_worker_id']);
            if ($w) {
                $m = $event === 'approved' ? 'PTW DISETUJUI: ' . $head . '. Berlaku sampai ' . ptw2_dt(ptw2_valid_until($p, ptw2_signatures($permitId))) . '.'
                    : 'PTW DITOLAK: ' . $head . '. Alasan: ' . ($p['reject_reason'] ?: '-') . '.';
                ptw2_send_contact(ptw2_worker_contact($w), $subj, $m . "\n" . ptw2_portal_url(kont_ensure_token('contractor_workers', $w)));
            }
        }
    } catch (Throwable $e) { error_log('QHSES ptw2 notify: ' . $e->getMessage()); }
}

// ---------------------------------------------------------------- pengingat di lonceng aplikasi

/** PTW Kontraktor yang menunggu tanda tangan pengguna ini (tahap HSE / tahap akhir). Tampil di lonceng & Beranda, tanpa bergantung pada WhatsApp / email. */
function ptw2_reminders(): array
{
    $u = user(); if (!$u) return [];
    try {
        $rows = ptw2_q("SELECT p.id, p.code, p.work_type, p.location, p.status, p.site_id, p.start_date FROM ptw2_permits p
            WHERE p.status IN ('Menunggu HSE', 'Menunggu Persetujuan Akhir') ORDER BY p.id DESC LIMIT 100");
    } catch (Throwable $e) { return []; }   // tabel belum ada: abaikan (tidak membuat tabel dari sini)
    $out = [];
    foreach ($rows as $p) {
        $step = $p['status'] === 'Menunggu HSE' ? 1 : 2;
        try { if (!ptw2_sign_right($p, $u, $step)[0]) continue; } catch (Throwable $e) { continue; }
        $out[] = ['lvl' => 'amber', 'title' => 'PTW Kontraktor menunggu tanda tangan Anda · ' . $p['code'],
            'sub' => $p['work_type'] . ' · ' . $p['location'] . ' · tahap ' . ptw2_step_label($step), 'date' => null, 'href' => 'ptw2_view.php?id=' . (int)$p['id']];
    }
    return $out;
}

// ---------------------------------------------------------------- QR verifikasi + PDF

function ptw2_verify_url(string $token): string { return ptw_base_url() . '/verify_ptw2.php?t=' . $token; }

/** Panel QR verifikasi publik: QR, tombol "Lihat QR Code" (perbesar) dan "Unduh PDF" bila $pdfUrl diberikan. */
function ptw2_qr_panel_html(array $p, ?string $pdfUrl = null): void
{
    $url = ptw2_verify_url((string)$p['verify_token']);
    ?>
    <style>.p2-qr svg{display:block;width:100%;height:auto}.p2-qr summary{list-style:none;cursor:pointer}.p2-qr summary::-webkit-details-marker{display:none}@media print{.p2-noprint{display:none!important}}</style>
    <div class="p2-qr" id="qr-verifikasi" style="display:flex;gap:16px;align-items:center;flex-wrap:wrap;border:1px solid #e3eae8;border-radius:12px;padding:12px 14px;margin:16px 0 8px;background:#f7faf9">
      <div style="width:128px;flex:none;background:#fff;padding:6px;border:1px solid #e3eae8;border-radius:8px"><?= QrCode::svg($url, 240) ?></div>
      <div style="flex:1;min-width:200px">
        <b>QR Verifikasi PTW</b>
        <p class="muted" style="margin:4px 0 10px;font-size:12.5px">Pindai untuk memeriksa keabsahan dan status izin terkini (halaman terbuka untuk umum, tanpa login). Tempelkan atau cetak QR ini di lokasi kerja.</p>
        <div class="p2-noprint" style="display:flex;gap:8px;flex-wrap:wrap;align-items:flex-start">
          <details><summary class="btn sm">Lihat QR Code</summary>
            <div style="margin-top:10px;width:300px;max-width:100%;background:#fff;padding:12px;border:1px solid #e3eae8;border-radius:10px"><?= QrCode::svg($url, 420) ?><div class="mono" style="font-size:11px;text-align:center;margin-top:6px;word-break:break-all"><?= e($p['code']) ?></div></div>
          </details>
          <?php if ($pdfUrl): ?><a class="btn sm primary" href="<?= e($pdfUrl) ?>">Unduh PDF</a><?php endif ?>
          <a class="btn sm" href="<?= e($url) ?>" target="_blank" rel="noopener">Buka halaman verifikasi</a>
        </div>
      </div>
    </div>
    <?php
}

/** Dokumen PDF PTW Kontraktor (A4, QR verifikasi, inspeksi, gas test, tanda tangan digital). Mengembalikan isi file PDF. */
function ptw2_build_pdf(array $r, string $printedBy): string
{
    $TEAL = '#0f766e'; $INK = '#10302c'; $MUT = '#6b7f7b'; $LINE = '#e3eae8';
    $TONE = ['green' => '#0f766e', 'amber' => '#b7791f', 'red' => '#dc2626', 'gray' => '#5b706c'];
    $pid = (int)$r['id'];
    $sigs = ptw2_signatures($pid); $v = ptw2_validity($r, $sigs); $tone = $TONE[$v['tone']];
    $url = ptw2_verify_url((string)$r['verify_token']);
    $p = new SimplePdf();

    if (!empty($v['wm'])) {
        $w1 = $p->width($v['wm'], 1, true); $sz = min(44, 520 / $w1); $w = $w1 * $sz; $a = deg2rad(38);
        $p->text(297.6 - $w / 2 * cos($a), 575 + $w / 2 * sin($a), $v['wm'], $sz, true, $v['tone'] === 'red' ? '#f1d9d6' : '#f3ecd9', 0, 'l', 38);
    }
    $p->rect(0, 0, SimplePdf::W, 128, $TEAL);
    brand_pdf_mark($p, 40, 28, 34, $TEAL);
    $p->text(86, 42, mb_strtoupper(brand_company()), 11, true, '#ffffff', 1.6);
    $p->text(86, 55, mb_strtoupper(brand()['system']), 7, false, '#a7ddd5', 1.6);
    $p->text(555, 40, 'NOMOR IZIN', 7, true, '#a7ddd5', 1.4, 'r');
    $p->text(555, 58, (string)$r['code'], 15, true, '#ffffff', 0, 'r');
    $p->text(40, 102, 'Izin Kerja Kontraktor', 22, true, '#ffffff');
    $p->text(40, 118, 'PERMIT TO WORK (PTW) TIPE 2', 8, true, '#a7ddd5', 1.6);
    $pw = $p->width($v['label'], 9, true) + 36;
    $p->rect(555 - $pw, 92, $pw, 24, '#ffffff'); $p->rect(555 - $pw + 11, 101.5, 6, 6, $tone);
    $p->text(555 - $pw + 23, 108, $v['label'], 9, true, $tone);

    $jsa = !empty($r['jsa_id']) ? ptw2_jsa((int)$r['jsa_id']) : null;
    $rows = [
        ['Jenis Pekerjaan', (string)$r['work_type']], ['Site', (string)($r['site_name'] ?? '—')], ['Kontraktor', (string)($r['contractor_name'] ?? '—')],
        ['Lokasi', $r['location'] ?: '—'],
        ['Pemohon', trim((string)$r['requester_name'] . ($r['requester_position'] ? "\n" . $r['requester_position'] : '')) ?: '—'],
        ['Mulai berlaku', fdate($r['start_date'])], ['Berakhir', fdate($r['end_date'])],
    ];
    if (ptw2_is_painting($r)) $rows[] = ['Batas berlaku', 'Painting 1 hari: ' . ptw2_dt(ptw2_valid_until($r, $sigs))];
    if ($jsa) $rows[] = ['JSA', $jsa['code'] . ' - ' . $jsa['job_title']];
    if (ptw2_is_confined($r)) $rows[] = ['Standby Man', trim((string)($r['standby_man'] ?? '')) ?: '— (belum diisi)'];
    $y0 = 156;
    $p->text(40, $y0, 'INFORMASI PEKERJAAN', 7.5, true, $TEAL, 1.4); $p->line(40, $y0 + 7, 372, $y0 + 7, $LINE);
    $y = $y0 + 26;
    foreach ($rows as [$lbl, $val]) {
        $lines = $p->wrap((string)$val, 225, 10); $h = max(1, count($lines)) * 13;
        $p->text(40, $y, mb_strtoupper($lbl), 7, true, $MUT, .6);
        foreach ($lines as $i => $l) $p->text(142, $y + $i * 13, $l, 10, $i === 0 && $lbl === 'Jenis Pekerjaan', $INK);
        $y += $h + 9; $p->line(40, $y - 9 + 3.5, 372, $y - 9 + 3.5, '#eef3f2');
    }
    $infoEnd = $y;

    $p->rect(396, 150, 159, 205, '#f7faf9', $LINE);
    $p->rect(414.5, 162, 124, 124, '#ffffff', $LINE);
    $p->qr(QrCode::matrix($url), 420.5, 168, 112);
    $p->text(475.5, 306, 'PINDAI UNTUK VERIFIKASI', 7, true, $TEAL, 1, 'c');
    $yy = 318;
    foreach ($p->wrap('Halaman verifikasi terbuka untuk umum, tanpa login.', 138, 7) as $l) { $p->text(475.5, $yy, $l, 7, false, $MUT, 0, 'c'); $yy += 9; }
    foreach ($p->wrap($url, 138, 5.6) as $l) { $p->text(475.5, $yy + 2, $l, 5.6, false, '#97a8a5', 0, 'c'); $yy += 7; }

    $y = max($infoEnd, 370) + 6;
    $cont = function () use ($p, $TEAL, $r): float {
        $p->addPage();
        $p->rect(0, 0, SimplePdf::W, 34, $TEAL);
        $p->text(40, 21, mb_strtoupper(brand_company()) . ' · PTW KONTRAKTOR (LANJUTAN)', 8, true, '#ffffff', 1.2);
        $p->text(555, 21, (string)$r['code'], 9, true, '#ffffff', 0, 'r');
        return 62;
    };
    $need = function (float $h) use (&$y, $cont) { if ($y + $h > 780) $y = $cont(); };
    $section = function (string $title) use ($p, $TEAL, $LINE, &$y, $need) { $need(40); $p->text(40, $y, $title, 7.5, true, $TEAL, 1.4); $p->line(40, $y + 7, 555, $y + 7, $LINE); $y += 22; };

    if (!empty($r['work_desc'])) {
        $section('URAIAN PEKERJAAN');
        foreach ($p->wrap((string)$r['work_desc'], 515, 10) as $l) { $need(16); $p->text(40, $y, $l, 10, false, $INK); $y += 14; }
        $y += 8;
    }
    $section('TINDAKAN PENCEGAHAN (CHECKLIST)');
    $items = array_values(array_filter(array_map(fn($x) => trim((string)preg_replace('/^[\s\-\*•]+/u', '', $x)), preg_split('/\R+/', (string)$r['precautions'])))) ?: ['—'];
    $colw = 250;
    $need(intdiv(count($items) + 1, 2) * 22 + 10);
    foreach ($items as $i => $it) {
        $x = 40 + ($i % 2) * ($colw + 15); $yq = $y + intdiv($i, 2) * 22;
        $p->rect($x, $yq - 8, 9, 9, null, '#8da09c', .8);
        foreach (array_slice($p->wrap($it, $colw - 18, 9.5), 0, 2) as $k => $l) $p->text($x + 16, $yq + $k * 11, $l, 9.5, false, $INK);
    }
    $y += intdiv(count($items) + 1, 2) * 22 + 10;

    $section('INSPEKSI AREA KERJA (SAFETY KONTRAKTOR)');
    $insps = ptw2_inspections($pid);
    if (!$insps) { $p->text(40, $y, 'Belum ada inspeksi.', 9, false, $MUT); $y += 16; }
    foreach ($insps as $i) {
        $notes = $p->wrap((string)$i['notes'], 515, 9);
        $need(30 + count($notes) * 11);
        $safe = (int)$i['is_safe'] === 1;
        $p->text(40, $y, $safe ? 'AMAN' : 'TIDAK AMAN', 8.5, true, $safe ? $TEAL : '#dc2626');
        $p->text(110, $y, $i['inspector_name'] . ($i['inspector_position'] ? ' · ' . $i['inspector_position'] : '') . ' · ' . ptw2_dt($i['inspected_at']) . ' · ' . count($i['photos']) . ' foto', 8.5, false, $INK);
        $y += 12;
        foreach ($notes as $l) { $p->text(40, $y, $l, 9, false, $INK); $y += 11; }
        $y += 6;
    }

    if (ptw2_is_confined($r)) {
        $gas = ptw2_gas_list($pid);
        $section('LAMPIRAN: GAS TESTING RESULT');
        if (!$gas) { $p->text(40, $y, 'Belum ada hasil uji gas. Izin tidak boleh disetujui HSE sebelum Gas Testing Result dibuat.', 9, false, '#dc2626'); $y += 18; }
        foreach ($gas as $g) {
            $need(30);
            $p->text(40, $y, date('d/m/Y H.i', strtotime($g['tested_at'])) . ' · ' . $g['test_point'] . ' · ' . $g['tester_name'], 8.5, true, $INK);
            $p->text(555, $y, mb_strtoupper((string)$g['result']), 8.5, true, $g['result'] === 'Aman' ? $TEAL : '#dc2626', 0, 'r'); $y += 11;
            $p->text(40, $y, 'O2 ' . ($g['o2'] ?? '-') . '%  ·  LEL ' . ($g['lel'] ?? '-') . '%  ·  H2S ' . ($g['h2s'] ?? '-') . ' ppm  ·  CO ' . ($g['co'] ?? '-') . ' ppm  ·  Alat: ' . $g['instrument'], 8, false, $MUT); $y += 15;
        }
        $y += 4;
    }

    $section('PERSETUJUAN (TANDA TANGAN DIGITAL)');
    $need(104);
    $last = [];
    foreach ($sigs as $sg) $last[(int)$sg['step']] = $sg;
    foreach ([1, 2] as $k => $step) {
        $x = 40 + $k * 265; $bw = 250; $sg = $last[$step] ?? null;
        $p->rect($x, $y - 6, $bw, 92, '#ffffff', $LINE);
        $p->text($x + 10, $y + 6, mb_strtoupper(ptw2_step_label($step)), 6.5, true, $TEAL, .8);
        if ($sg) {
            $dc = $sg['decision'] === 'Setuju' ? $TEAL : ($sg['decision'] === 'Tolak' ? '#dc2626' : '#b7791f');
            $p->text($x + 10, $y + 22, mb_strtoupper((string)$sg['decision']), 10, true, $dc);
            $p->text($x + 10, $y + 37, (string)$sg['signer_name'], 9.5, true, $INK);
            $p->text($x + 10, $y + 48, trim((string)$sg['signer_position'] . ($sg['role_label'] ? ' · ' . $sg['role_label'] : '')), 7, false, $MUT);
            $p->text($x + 10, $y + 62, ptw2_dt($sg['signed_at']), 7.5, false, $INK);
            $p->text($x + 10, $y + 74, 'Kode verifikasi: ' . $sg['code'], 7.5, true, $TEAL);
        } else {
            $p->text($x + 10, $y + 30, '— menunggu tanda tangan —', 8.5, false, $MUT);
        }
    }
    $y += 100;
    foreach ($p->wrap('Izin kerja ini hanya berlaku bila statusnya Disetujui dan dalam periode berlaku. Keaslian dan status terkini dapat diperiksa dengan memindai QR pada halaman pertama atau membuka ' . $url, 515, 7.5) as $l) {
        $need(12); $p->text(40, $y, $l, 7.5, false, $MUT); $y += 10;
    }

    $n = $p->pageCount();
    for ($i = 0; $i < $n; $i++) {
        $p->setPage($i);
        $p->line(40, 805, 555, 805, $LINE);
        $p->text(40, 820, 'Dicetak oleh ' . $printedBy . ' · ' . fdate(date('Y-m-d')) . ' ' . date('H.i'), 7, false, $MUT);
        $p->text(555, 820, brand_company() . ' · QHSES ERP' . ($n > 1 ? ' · Halaman ' . ($i + 1) . ' dari ' . $n : ''), 7, false, $MUT, 0, 'r');
    }
    return $p->output((string)$r['code']);
}

/** Kirim PDF ke peramban (attachment; ?inline=1 untuk pratinjau). */
function ptw2_pdf_send(array $p, string $printedBy): void
{
    try { $pdf = ptw2_build_pdf($p, $printedBy); }
    catch (Throwable $ex) { error_log('QHSES ptw2 pdf: ' . $ex->getMessage()); http_response_code(500); exit('Gagal membuat PDF: ' . htmlspecialchars($ex->getMessage())); }
    $name = preg_replace('/[^A-Za-z0-9._-]/', '_', (string)$p['code']) . '.pdf';
    $disp = isset($_GET['inline']) ? 'inline' : 'attachment';
    while (ob_get_level()) ob_end_clean();
    header('Content-Type: application/pdf'); header('Content-Disposition: ' . $disp . '; filename="' . $name . '"');
    header('Content-Length: ' . strlen($pdf)); header('Cache-Control: private, no-store'); header('X-Content-Type-Options: nosniff');
    echo $pdf; exit;
}

