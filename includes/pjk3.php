<?php
/**
 * Register Pesawat & Instalasi Wajib Periksa (PJK3): pesawat angkat & angkut, bejana tekan, boiler, genset, lift,
 * instalasi listrik, penyalur petir; lengkap dengan riwayat pemeriksaan & pengujian (SKP), operator ber-SIO, dan jadwal uji berkala.
 *
 * Acuan (judul sudah dicek ke sumber resmi, tetapi VERIFIKASI ketentuan terbaru ke Disnaker / ahli K3 / PJK3 Anda):
 *   Permenaker 8/2020 (K3 Pesawat Angkat dan Pesawat Angkut), 37/2016 (K3 Bejana Tekanan dan Tangki Timbun),
 *   38/2016 (K3 Pesawat Tenaga dan Produksi), 6/2017 (K3 Elevator dan Eskalator), 12/2015 (K3 Listrik di Tempat Kerja).
 *   Kolom acuan tiap alat hanya usulan awal yang dapat diubah. Kode ini TIDAK menanam periode uji sebagai angka hukum.
 *
 * Tabel:
 *   reg_equipment      : register alat / instalasi (modul di modules.json). last_test_date, test_result, skp_no, valid_until,
 *                        next_due, test_status, operator_status DIHITUNG (pjk_sync_equipment), bukan diisi di form.
 *   reg_inspections    : riwayat pemeriksaan & pengujian beserta nomor SKP dan berkas laporan. BUKAN modul CRUD generik: dikelola di
 *                        pjk3_view.php (unggah berkas). Pemeriksaan dengan tanggal uji terbaru = pemeriksaan aktif; yang lama = Digantikan.
 *   equipment_operators: operator & SIO (modul di modules.json). sio_status DIHITUNG (pjk_sync_operator).
 *
 * Jatuh tempo uji berikutnya = "SKP / sertifikat berlaku sampai" bila diisi; bila kosong = tanggal uji + interval_months alat (bawaan 12 bulan,
 * placeholder kebijakan: sesuaikan dengan ketentuan jenis alat dan masa berlaku SKP). Peringatan PJK3_WARN_DAYS hari sebelumnya (bawaan 60) di .env.
 * Skema dibuat otomatis (pjk_ensure_schema) atau jalankan migrate_pjk3.sql bila user MySQL tak punya hak CREATE.
 */

/** Kategori alat: label => acuan awal (usulan) dan apakah operator ber-SIO biasanya diwajibkan. Label harus sama dengan opsi di modules.json */
const PJK_CATS = [
    'Pesawat Angkat & Angkut'            => ['reg' => 'Permenaker 8/2020', 'operator' => true],
    'Bejana Tekan & Tangki Timbun'       => ['reg' => 'Permenaker 37/2016', 'operator' => false],
    'Boiler / Pesawat Uap'               => ['reg' => 'Peraturan Uap 1930; Permenaker 37/2016 (verifikasi)', 'operator' => true],
    'Genset / Pesawat Tenaga & Produksi' => ['reg' => 'Permenaker 38/2016', 'operator' => true],
    'Lift / Elevator & Eskalator'        => ['reg' => 'Permenaker 6/2017', 'operator' => false],
    'Instalasi Listrik'                  => ['reg' => 'Permenaker 12/2015', 'operator' => false],
    'Penyalur Petir'                     => ['reg' => 'Permenaker 12/2015; Permenaker 2/1989 (verifikasi)', 'operator' => false],
    'Lainnya'                            => ['reg' => '', 'operator' => false],
];
const PJK_TEST_KINDS = ['Pertama', 'Berkala', 'Khusus (perbaikan / modifikasi / kecelakaan)', 'Ulang'];
const PJK_RESULTS    = ['Layak Operasi', 'Layak Bersyarat', 'Tidak Layak'];
const PJK_EXT        = ['pdf', 'doc', 'docx', 'png', 'jpg', 'jpeg'];   // subset DOC_EXT (includes/dokumen.php); isi berkas divalidasi doc_check_file()

function pjk_tables(): array { return ['reg_equipment', 'reg_inspections', 'equipment_operators']; }
function pjk_warn_days(): int { return max(0, (int)env('PJK3_WARN_DAYS', 60)); }

// ---------------------------------------------------------------- skema

function pjk_ddl(): array
{
    $s = [];
    $s[] = <<<'SQL'
CREATE TABLE IF NOT EXISTS `reg_equipment` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(190) NULL,
  `name` VARCHAR(190) NULL,
  `category` VARCHAR(60) NULL,
  `sub_type` VARCHAR(120) NULL,
  `manufacturer` VARCHAR(150) NULL,
  `model` VARCHAR(120) NULL,
  `serial_no` VARCHAR(120) NULL,
  `capacity` VARCHAR(120) NULL,
  `year_built` VARCHAR(8) NULL,
  `department_id` INT NULL,
  `location` VARCHAR(190) NULL,
  `regulation` VARCHAR(190) NULL,
  `needs_operator` VARCHAR(20) NULL DEFAULT 'Sesuai Kategori',
  `interval_months` INT NULL DEFAULT 12,
  `status` VARCHAR(30) NULL DEFAULT 'Beroperasi',
  `last_test_date` DATE NULL,
  `test_result` VARCHAR(30) NULL,
  `skp_no` VARCHAR(120) NULL,
  `valid_until` DATE NULL,
  `next_due` DATE NULL,
  `test_status` VARCHAR(30) NULL,
  `operator_status` VARCHAR(30) NULL,
  `notes` TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT NULL,
  KEY `k_deleted_at` (`deleted_at`),
  KEY `k_rge_status` (`status`, `test_status`),
  KEY `k_rge_due` (`next_due`),
  CONSTRAINT fk_rge_dept FOREIGN KEY (`department_id`) REFERENCES `departments`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SQL;
    $s[] = <<<'SQL'
CREATE TABLE IF NOT EXISTS `reg_inspections` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `equipment_id` INT NULL,
  `test_kind` VARCHAR(60) NULL,
  `test_date` DATE NULL,
  `pjk3_name` VARCHAR(190) NULL,
  `pjk3_license_no` VARCHAR(120) NULL,
  `inspector` VARCHAR(150) NULL,
  `report_no` VARCHAR(120) NULL,
  `cert_no` VARCHAR(120) NULL,
  `result` VARCHAR(30) NULL,
  `valid_until` DATE NULL,
  `findings` TEXT NULL,
  `followup` TEXT NULL,
  `status` VARCHAR(30) NULL,
  `file_stored` VARCHAR(64) NULL,
  `file_orig` VARCHAR(190) NULL,
  `file_size` INT NULL,
  `file_sha256` CHAR(64) NULL,
  `uploaded_by_id` INT NULL,
  `uploaded_by` VARCHAR(150) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT NULL,
  KEY `k_deleted_at` (`deleted_at`),
  KEY `k_rgi_equipment` (`equipment_id`, `test_date`),
  CONSTRAINT fk_rgi_equipment FOREIGN KEY (`equipment_id`) REFERENCES `reg_equipment`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SQL;
    $s[] = <<<'SQL'
CREATE TABLE IF NOT EXISTS `equipment_operators` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(190) NULL,
  `name` VARCHAR(190) NULL,
  `employee_id` INT NULL,
  `category` VARCHAR(60) NULL,
  `sio_class` VARCHAR(150) NULL,
  `sio_no` VARCHAR(120) NULL,
  `issued_by` VARCHAR(150) NULL,
  `issue_date` DATE NULL,
  `expiry_date` DATE NULL,
  `equipment_id` INT NULL,
  `doc_ref` VARCHAR(255) NULL,
  `status` VARCHAR(20) NULL DEFAULT 'Aktif',
  `sio_status` VARCHAR(30) NULL,
  `notes` TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT NULL,
  KEY `k_deleted_at` (`deleted_at`),
  KEY `k_eop_category` (`category`, `status`),
  CONSTRAINT fk_eop_employee FOREIGN KEY (`employee_id`) REFERENCES `employees`(id) ON DELETE SET NULL,
  CONSTRAINT fk_eop_equipment FOREIGN KEY (`equipment_id`) REFERENCES `reg_equipment`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SQL;
    return $s;
}

/** Tabel siap? Membuat tabel bila belum ada (butuh hak CREATE) dan, sekali per hari per sesi, menyelaraskan status yang bergantung tanggal. */
function pjk_ensure_schema(): bool
{
    static $ok = null;
    if ($ok !== null) return $ok;
    try {
        if (empty($_SESSION['_pjk_schema'])) {
            foreach (pjk_ddl() as $sql) db()->exec($sql);
            $_SESSION['_pjk_schema'] = 1;
        }
        if (($_SESSION['_pjk_day'] ?? '') !== date('Y-m-d')) {   // status Jatuh Tempo / Segera / Kedaluwarsa bergantung tanggal hari ini
            pjk_sync_all();
            $_SESSION['_pjk_day'] = date('Y-m-d');
        }
        return $ok = true;
    } catch (Throwable $e) {
        error_log('QHSES pjk3 schema: ' . $e->getMessage());
        return $ok = false;
    }
}
function pjk_ready(): bool { return pjk_ensure_schema(); }

function pjk_q(string $sql, array $p = []): array { $s = db()->prepare($sql); $s->execute($p); return $s->fetchAll(); }
function pjk_v(string $sql, array $p = []) { $s = db()->prepare($sql); $s->execute($p); return $s->fetchColumn(); }

// ---------------------------------------------------------------- tanggal & status

/** Tambah bulan tanpa meluap ke bulan berikutnya (31 Jan + 1 bulan = 28/29 Feb) */
function pjk_add_months(string $date, int $months): ?string
{
    try {
        $d = new DateTime($date); $day = (int)$d->format('j');
        $d->modify('first day of +' . $months . ' months');
        $d->modify('+' . (min($day, (int)$d->format('t')) - 1) . ' days');
        return $d->format('Y-m-d');
    } catch (Throwable $e) { return null; }
}

/** Jatuh tempo uji berikutnya: SKP berlaku sampai bila ada, jika tidak tanggal uji + interval */
function pjk_due(?string $testDate, ?string $validUntil, int $interval): ?string
{
    if ($validUntil) return $validUntil;
    return $testDate ? pjk_add_months($testDate, max(1, $interval)) : null;
}

function pjk_due_status(?string $due): string
{
    if (!$due) return 'Berlaku';
    if ($due < date('Y-m-d')) return 'Jatuh Tempo';
    if ($due <= date('Y-m-d', strtotime('+' . pjk_warn_days() . ' days'))) return 'Segera Jatuh Tempo';
    return 'Berlaku';
}

function pjk_sio_status(?string $expiry): string
{
    if (!$expiry) return 'Berlaku';
    if ($expiry < date('Y-m-d')) return 'Kedaluwarsa';
    if ($expiry <= date('Y-m-d', strtotime('+' . pjk_warn_days() . ' days'))) return 'Segera Kedaluwarsa';
    return 'Berlaku';
}

/** Alat ini mewajibkan operator ber-SIO? (pilihan alat, atau mengikuti kategori) */
function pjk_needs_operator(array $e): bool
{
    $n = (string)($e['needs_operator'] ?? 'Sesuai Kategori');
    if ($n === 'Ya') return true;
    if ($n === 'Tidak') return false;
    return !empty(PJK_CATS[(string)($e['category'] ?? '')]['operator']);
}

// ---------------------------------------------------------------- sinkronisasi turunan

/** Pemeriksaan aktif = tanggal uji terbaru; alat mengikuti hasil, SKP, dan jatuh temponya. Status operator dihitung dari SIO yang berlaku. */
function pjk_sync_equipment(int $id): void
{
    if ($id < 1) return;
    $e = pjk_q('SELECT * FROM reg_equipment WHERE id = ?', [$id])[0] ?? null;
    if (!$e) return;
    $interval = (int)($e['interval_months'] ?: 12);
    $rows = pjk_q('SELECT id, test_date, valid_until, result, cert_no FROM reg_inspections
        WHERE equipment_id = ? AND deleted_at IS NULL ORDER BY test_date DESC, id DESC', [$id]);
    $up = db()->prepare('UPDATE reg_inspections SET status = ? WHERE id = ?');
    foreach ($rows as $i => $r) {
        $st = $i > 0 ? 'Digantikan' : ($r['result'] === 'Tidak Layak' ? 'Tidak Layak' : pjk_due_status(pjk_due($r['test_date'], $r['valid_until'], $interval)));
        $up->execute([$st, (int)$r['id']]);
    }
    $cur = $rows[0] ?? null;
    $due = $cur ? pjk_due($cur['test_date'], $cur['valid_until'], $interval) : null;
    $ts = !$cur ? 'Belum Pernah Diuji' : ($cur['result'] === 'Tidak Layak' ? 'Tidak Layak' : pjk_due_status($due));

    $op = 'Tidak Wajib';
    if (pjk_needs_operator($e)) {
        $n = (int)pjk_v("SELECT COUNT(*) FROM equipment_operators
            WHERE deleted_at IS NULL AND status = 'Aktif' AND expiry_date >= ? AND (equipment_id = ? OR (equipment_id IS NULL AND category = ?))",
            [date('Y-m-d'), $id, (string)$e['category']]);
        $op = $n > 0 ? 'Operator Valid' : 'Tidak Ada Operator Valid';
    }
    db()->prepare('UPDATE reg_equipment SET last_test_date = ?, test_result = ?, skp_no = ?, valid_until = ?, next_due = ?, test_status = ?, operator_status = ? WHERE id = ?')
        ->execute([$cur['test_date'] ?? null, $cur['result'] ?? null, $cur['cert_no'] ?? null, $cur['valid_until'] ?? null, $due, $ts, $op, $id]);
}

function pjk_sync_operator(int $id): void
{
    if ($id < 1) return;
    $e = pjk_v('SELECT expiry_date FROM equipment_operators WHERE id = ?', [$id]);
    if ($e === false) return;
    db()->prepare('UPDATE equipment_operators SET sio_status = ? WHERE id = ?')->execute([pjk_sio_status($e ?: null), $id]);
}

/** Semua alat pada kategori (operator berlaku per kategori bila tidak ditautkan ke unit tertentu) */
function pjk_sync_category(string $cat): void
{
    foreach (pjk_q('SELECT id FROM reg_equipment WHERE category = ? AND deleted_at IS NULL', [$cat]) as $r) pjk_sync_equipment((int)$r['id']);
}

function pjk_sync_all(): void
{
    foreach (db()->query('SELECT id FROM equipment_operators WHERE deleted_at IS NULL')->fetchAll(PDO::FETCH_COLUMN) as $i) pjk_sync_operator((int)$i);
    foreach (db()->query('SELECT id FROM reg_equipment WHERE deleted_at IS NULL')->fetchAll(PDO::FETCH_COLUMN) as $i) pjk_sync_equipment((int)$i);
}

/** Dipanggil setelah data disimpan, dihapus, dipulihkan, atau pemeriksaan berubah ($before = kondisi sebelum diubah) */
function pjk_after_change(string $table, int $id, ?array $before = null): void
{
    if (!in_array($table, pjk_tables(), true) || !pjk_ensure_schema()) return;
    try {
        switch ($table) {
            case 'reg_equipment':
                pjk_sync_equipment($id);
                break;
            case 'reg_inspections':
                $r = pjk_q('SELECT equipment_id FROM reg_inspections WHERE id = ?', [$id])[0] ?? [];
                foreach (array_unique(array_filter([(int)($r['equipment_id'] ?? 0), (int)($before['equipment_id'] ?? 0)])) as $i) pjk_sync_equipment($i);
                break;
            case 'equipment_operators':
                pjk_sync_operator($id);
                $r = pjk_q('SELECT category, equipment_id FROM equipment_operators WHERE id = ?', [$id])[0] ?? [];
                $cats = array_unique(array_filter([(string)($r['category'] ?? ''), (string)($before['category'] ?? '')]));
                foreach ($cats as $c) pjk_sync_category($c);
                foreach (array_unique(array_filter([(int)($r['equipment_id'] ?? 0), (int)($before['equipment_id'] ?? 0)])) as $i) pjk_sync_equipment($i);
                break;
        }
    } catch (Throwable $e) { error_log('QHSES pjk_after_change: ' . $e->getMessage()); }
}

// ---------------------------------------------------------------- sebelum simpan, validasi, hapus

function pjk_before_save(string $table, array &$d, ?int $id): void
{
    if ($table === 'reg_equipment' && trim((string)($d['regulation'] ?? '')) === '')
        $d['regulation'] = PJK_CATS[(string)($d['category'] ?? '')]['reg'] ?? null ?: null;   // usulan awal; dapat diubah pengguna
}

/** Galat validasi sebelum simpan: [field => pesan] */
function pjk_validate(string $t, array $d, ?array $before): array
{
    $e = [];
    $blank = fn(string $k): bool => trim((string)($d[$k] ?? '')) === '';
    $bid = (int)($before['id'] ?? 0);
    switch ($t) {
        case 'reg_equipment':
            if (!$blank('serial_no')) {
                $dup = pjk_q('SELECT code, name FROM reg_equipment WHERE deleted_at IS NULL AND id <> ? AND category = ? AND LOWER(serial_no) = LOWER(?) LIMIT 1',
                    [$bid, (string)($d['category'] ?? ''), trim((string)$d['serial_no'])]);
                if ($dup) $e['serial_no'] = 'Nomor seri sudah terdaftar pada ' . $dup[0]['code'] . ' · ' . $dup[0]['name'] . '.';
            }
            if (!$blank('interval_months') && ((int)$d['interval_months'] < 1 || (int)$d['interval_months'] > 120))
                $e['interval_months'] = 'Interval uji 1 sampai 120 bulan.';
            if (!$blank('year_built') && !preg_match('/^(19|20)\d{2}$/', trim((string)$d['year_built'])))
                $e['year_built'] = 'Tahun pembuatan 4 digit (mis. 2015).';
            break;
        case 'equipment_operators':
            if (!$blank('issue_date') && !$blank('expiry_date') && (string)$d['expiry_date'] < (string)$d['issue_date'])
                $e['expiry_date'] = 'Masa berlaku SIO tidak boleh sebelum tanggal terbit.';
            if (!$blank('sio_no') && pjk_v('SELECT COUNT(*) FROM equipment_operators WHERE deleted_at IS NULL AND id <> ? AND LOWER(sio_no) = LOWER(?)', [$bid, trim((string)$d['sio_no'])]))
                $e['sio_no'] = 'Nomor SIO ini sudah terdaftar pada operator lain.';
            if (!$blank('equipment_id') && !$blank('category')) {
                $c = pjk_v('SELECT category FROM reg_equipment WHERE id = ?', [(int)$d['equipment_id']]);
                if ($c !== false && $c !== $d['category']) $e['equipment_id'] = 'Alat yang dipilih berkategori "' . $c . '", berbeda dari kategori SIO.';
            }
            break;
    }
    return $e;
}

function pjk_delete_block(string $t, int $id): ?string
{
    if ($t === 'reg_equipment' && (int)pjk_v('SELECT COUNT(*) FROM reg_inspections WHERE equipment_id = ? AND deleted_at IS NULL', [$id]))
        return 'Alat ini sudah punya riwayat pemeriksaan sehingga tidak dapat dihapus (jejak audit). Ubah statusnya menjadi Dihentikan Permanen.';
    return null;
}

// ---------------------------------------------------------------- berkas laporan / SKP

function pjk_dir(): string { return dirname(__DIR__) . '/uploads/pjk3'; }
function pjk_file_path(?string $stored): ?string
{
    return ($stored && preg_match('/^[a-f0-9]{32}\.dat$/', $stored)) ? pjk_dir() . '/' . $stored : null;
}

/** Simpan berkas laporan / SKP ke uploads/pjk3 dengan nama acak. [data kolom|null, galat|null] */
function pjk_store_file(array $f): array
{
    $ext = doc_ext($f['name']);
    if (!in_array($ext, PJK_EXT, true)) return [null, 'Jenis berkas .' . ($ext ?: '?') . ' tidak diterima. Gunakan: ' . implode(', ', PJK_EXT) . ' (disarankan PDF).'];
    [$ok, $err] = doc_check_file($f);   // ukuran, tanda tangan byte, bukan hanya ekstensi
    if (!$ok) return [null, $err];
    $dir = pjk_dir();
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) return [null, 'Folder uploads/pjk3 tidak dapat dibuat. Pastikan uploads/ dapat ditulis web server.'];
    $guard = "# Berkas laporan / SKP hanya boleh diakses lewat pjk3_file.php (wajib login). Blokir akses langsung.\n<IfModule mod_authz_core.c>\n  Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n  Order allow,deny\n  Deny from all\n</IfModule>\nOptions -Indexes\n";
    foreach (['index.html' => '', '.htaccess' => $guard] as $n => $c) if (!is_file("$dir/$n")) @file_put_contents("$dir/$n", $c);
    $stored = bin2hex(random_bytes(16)) . '.dat';
    if (!@move_uploaded_file($f['tmp'], "$dir/$stored")) return [null, 'Berkas tidak dapat disimpan. Pastikan folder uploads/pjk3 dapat ditulis web server.'];
    @chmod("$dir/$stored", 0644);
    $orig = preg_replace('/[^\p{L}\p{N}._ ()\-]+/u', '_', basename(str_replace('\\', '/', $f['name'])));
    return [[
        'file_stored' => $stored, 'file_orig' => mb_substr($orig, 0, 190), 'file_size' => (int)filesize("$dir/$stored"),
        'file_sha256' => hash_file('sha256', "$dir/$stored"),
    ], null];
}

// ---------------------------------------------------------------- pembaca data

function pjk_equipment_fetch(int $id): ?array
{
    return pjk_q('SELECT e.*, d.name AS dept_name FROM reg_equipment e LEFT JOIN departments d ON d.id = e.department_id
        WHERE e.id = ? AND e.deleted_at IS NULL', [$id])[0] ?? null;
}
function pjk_insp_list(int $eqId): array
{
    return pjk_q('SELECT * FROM reg_inspections WHERE equipment_id = ? AND deleted_at IS NULL ORDER BY test_date DESC, id DESC', [$eqId]);
}
function pjk_insp_fetch(int $id): ?array
{
    return pjk_q('SELECT * FROM reg_inspections WHERE id = ? AND deleted_at IS NULL', [$id])[0] ?? null;
}
/** Operator yang berlaku untuk alat: tertaut ke unit ini, atau satu kategori dan tidak tertaut ke unit tertentu */
function pjk_operators_for(array $e): array
{
    return pjk_q('SELECT * FROM equipment_operators WHERE deleted_at IS NULL AND status = \'Aktif\' AND (equipment_id = ? OR (equipment_id IS NULL AND category = ?))
        ORDER BY expiry_date, name', [(int)$e['id'], (string)$e['category']]);
}

// ---------------------------------------------------------------- dashboard & pengingat

function pjk_stats(): array
{
    if (!pjk_ensure_schema()) return [];
    $one = fn(string $sql, array $p = []): int => (int)pjk_v($sql, $p);
    $on = "deleted_at IS NULL AND status = 'Beroperasi'";   // alat yang sedang beroperasi (alat tidak beroperasi dikecualikan dari peringatan)
    return [
        'active'   => $one("SELECT COUNT(*) FROM reg_equipment WHERE $on"),
        'never'    => $one("SELECT COUNT(*) FROM reg_equipment WHERE $on AND test_status = 'Belum Pernah Diuji'"),
        'overdue'  => $one("SELECT COUNT(*) FROM reg_equipment WHERE $on AND test_status = 'Jatuh Tempo'"),
        'soon'     => $one("SELECT COUNT(*) FROM reg_equipment WHERE $on AND test_status = 'Segera Jatuh Tempo'"),
        'unfit'    => $one("SELECT COUNT(*) FROM reg_equipment WHERE $on AND test_status = 'Tidak Layak'"),
        'no_op'    => $one("SELECT COUNT(*) FROM reg_equipment WHERE $on AND operator_status = 'Tidak Ada Operator Valid'"),
        'sio_exp'  => $one("SELECT COUNT(*) FROM equipment_operators WHERE deleted_at IS NULL AND status = 'Aktif' AND sio_status = 'Kedaluwarsa'"),
        'sio_soon' => $one("SELECT COUNT(*) FROM equipment_operators WHERE deleted_at IS NULL AND status = 'Aktif' AND sio_status = 'Segera Kedaluwarsa'"),
        'warn_days' => pjk_warn_days(),
    ];
}

/** Data Papan: jadwal uji, alat tanpa operator valid, SIO bermasalah, ringkasan per kategori */
function pjk_overview(): array
{
    return [
        'schedule' => pjk_q("SELECT id, code, name, category, location, last_test_date, skp_no, next_due, test_status FROM reg_equipment
            WHERE deleted_at IS NULL AND status = 'Beroperasi' AND test_status IN ('Belum Pernah Diuji', 'Tidak Layak', 'Jatuh Tempo', 'Segera Jatuh Tempo')
            ORDER BY FIELD(test_status, 'Tidak Layak', 'Belum Pernah Diuji', 'Jatuh Tempo', 'Segera Jatuh Tempo'), next_due, name"),
        'no_operator' => pjk_q("SELECT id, code, name, category, location FROM reg_equipment
            WHERE deleted_at IS NULL AND status = 'Beroperasi' AND operator_status = 'Tidak Ada Operator Valid' ORDER BY category, name"),
        'sio' => pjk_q("SELECT id, code, name, category, sio_class, sio_no, expiry_date, sio_status FROM equipment_operators
            WHERE deleted_at IS NULL AND status = 'Aktif' AND sio_status IN ('Kedaluwarsa', 'Segera Kedaluwarsa') ORDER BY expiry_date, name"),
        'by_cat' => pjk_q("SELECT category, COUNT(*) AS total,
                SUM(test_status = 'Berlaku') AS ok, SUM(test_status = 'Segera Jatuh Tempo') AS soon, SUM(test_status = 'Jatuh Tempo') AS overdue,
                SUM(test_status = 'Belum Pernah Diuji') AS never, SUM(test_status = 'Tidak Layak') AS unfit
            FROM reg_equipment WHERE deleted_at IS NULL AND status = 'Beroperasi' GROUP BY category ORDER BY category"),
    ];
}

/** Baris register cetak */
function pjk_register_rows(bool $activeOnly = true): array
{
    return pjk_q('SELECT e.*, d.name AS dept_name FROM reg_equipment e LEFT JOIN departments d ON d.id = e.department_id
        WHERE e.deleted_at IS NULL' . ($activeOnly ? " AND e.status = 'Beroperasi'" : '') . ' ORDER BY e.category, e.name, e.id');
}

/** Pengingat untuk dashboard (format sama dengan reminders() di bootstrap.php) */
function pjk_reminders(): array
{
    if (!can_write() || !pjk_ensure_schema()) return [];
    $out = [];
    try {
        foreach (pjk_q("SELECT id, code, name, test_status, next_due FROM reg_equipment
            WHERE deleted_at IS NULL AND status = 'Beroperasi' AND test_status IN ('Belum Pernah Diuji', 'Tidak Layak', 'Jatuh Tempo', 'Segera Jatuh Tempo')") as $r) {
            $href = 'pjk3_view.php?id=' . (int)$r['id'] . '#uji';
            if ($r['test_status'] === 'Belum Pernah Diuji')
                $out[] = ['lvl' => 'red', 'title' => 'Alat wajib periksa belum pernah diuji · ' . $r['code'], 'sub' => $r['name'] . ': jadwalkan pemeriksaan & pengujian oleh PJK3 / pengawas', 'date' => null, 'href' => $href];
            elseif ($r['test_status'] === 'Tidak Layak')
                $out[] = ['lvl' => 'red', 'title' => 'Hasil uji Tidak Layak · ' . $r['code'], 'sub' => $r['name'] . ': hentikan pemakaian sampai diperbaiki dan diuji ulang', 'date' => null, 'href' => $href];
            elseif ($r['test_status'] === 'Jatuh Tempo')
                $out[] = ['lvl' => 'red', 'title' => 'Uji berkala jatuh tempo · ' . $r['code'], 'sub' => $r['name'] . ': perpanjang SKP / jadwalkan uji ulang', 'date' => $r['next_due'], 'href' => $href];
            else
                $out[] = ['lvl' => 'amber', 'title' => 'Uji berkala segera jatuh tempo · ' . $r['code'], 'sub' => $r['name'] . ': ≤ ' . pjk_warn_days() . ' hari', 'date' => $r['next_due'], 'href' => $href];
        }
        foreach (pjk_q("SELECT id, code, name FROM reg_equipment WHERE deleted_at IS NULL AND status = 'Beroperasi' AND operator_status = 'Tidak Ada Operator Valid'") as $r)
            $out[] = ['lvl' => 'red', 'title' => 'Tidak ada operator ber-SIO yang berlaku · ' . $r['code'], 'sub' => $r['name'] . ': daftarkan operator di menu Operator & SIO atau perpanjang SIO', 'date' => null, 'href' => 'pjk3.php#operator'];
        foreach (pjk_q("SELECT name, category, sio_no, expiry_date, sio_status FROM equipment_operators
            WHERE deleted_at IS NULL AND status = 'Aktif' AND sio_status IN ('Kedaluwarsa', 'Segera Kedaluwarsa')") as $r)
            $out[] = ['lvl' => $r['sio_status'] === 'Kedaluwarsa' ? 'red' : 'amber', 'title' => ($r['sio_status'] === 'Kedaluwarsa' ? 'SIO kedaluwarsa · ' : 'SIO segera kedaluwarsa · ') . $r['name'],
                      'sub' => $r['category'] . ($r['sio_no'] ? ' · ' . $r['sio_no'] : ''), 'date' => $r['expiry_date'], 'href' => 'pjk3.php#sio'];
    } catch (Throwable $e) { error_log('QHSES pjk_reminders: ' . $e->getMessage()); }
    return $out;
}
