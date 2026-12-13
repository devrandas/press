<?php
/**
 * Modul Mutu (Quality): Laporan Ketidaksesuaian (NCR), Alat Ukur & Kalibrasi, Pemasok & Evaluasi Pemasok, Keluhan Pelanggan.
 *
 * Modul-modulnya sendiri didefinisikan di modules.json (CRUD generik). File ini berisi hal-hal di luar CRUD:
 *  - skema (dibuat otomatis saat login pertama setelah pembaruan, atau jalankan migrate_mutu.sql)
 *  - perhitungan otomatis: skor & grade evaluasi pemasok, tanggal jatuh tempo kalibrasi, tanggal penutupan
 *  - sinkronisasi: status kalibrasi alat ukur dan ringkasan evaluasi terakhir pemasok diturunkan dari riwayat
 *  - aturan penutupan (validasi), pencegahan hapus data yang punya riwayat, statistik dashboard, dan pengingat
 */

/** Tabel modul Mutu */
function mutu_tables(): array
{
    return ['suppliers', 'supplier_evaluations', 'measuring_instruments', 'ncr', 'calibration_records', 'complaints'];
}

/** Pernyataan CREATE TABLE IF NOT EXISTS, berurutan menurut ketergantungan kunci asing */
function mutu_ddl(): array
{
    $s = [];
    $s[] = <<<'SQL'
CREATE TABLE IF NOT EXISTS `suppliers` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(190) NULL,
  `name` VARCHAR(190) NULL,
  `category` VARCHAR(60) NULL,
  `supplies` VARCHAR(255) NULL,
  `contact_name` VARCHAR(190) NULL,
  `phone` VARCHAR(60) NULL,
  `email` VARCHAR(190) NULL,
  `address` VARCHAR(255) NULL,
  `status` VARCHAR(60) NULL DEFAULT 'Dalam Evaluasi',
  `last_eval_date` DATE NULL,
  `last_score` DECIMAL(5,1) NULL,
  `last_grade` VARCHAR(5) NULL,
  `last_result` VARCHAR(60) NULL,
  `next_eval_date` DATE NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT NULL,
  KEY `k_deleted_at` (`deleted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SQL;
    $s[] = <<<'SQL'
CREATE TABLE IF NOT EXISTS `supplier_evaluations` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(190) NULL,
  `supplier_id` INT NULL,
  `eval_date` DATE NULL,
  `evaluator_id` INT NULL,
  `score_quality` DECIMAL(5,1) NULL,
  `score_delivery` DECIMAL(5,1) NULL,
  `score_price` DECIMAL(5,1) NULL,
  `score_service` DECIMAL(5,1) NULL,
  `score_hse` DECIMAL(5,1) NULL,
  `total_score` DECIMAL(5,1) NULL,
  `grade` VARCHAR(5) NULL,
  `result` VARCHAR(60) NULL,
  `notes` TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT NULL,
  KEY `k_deleted_at` (`deleted_at`),
  KEY `k_se_supplier` (`supplier_id`),
  CONSTRAINT fk_se_supplier FOREIGN KEY (`supplier_id`) REFERENCES `suppliers`(id) ON DELETE SET NULL,
  CONSTRAINT fk_se_evaluator FOREIGN KEY (`evaluator_id`) REFERENCES `employees`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SQL;
    $s[] = <<<'SQL'
CREATE TABLE IF NOT EXISTS `measuring_instruments` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(190) NULL,
  `name` VARCHAR(190) NULL,
  `category` VARCHAR(60) NULL,
  `brand_model` VARCHAR(190) NULL,
  `serial_no` VARCHAR(190) NULL,
  `range_spec` VARCHAR(190) NULL,
  `accuracy` VARCHAR(190) NULL,
  `location` VARCHAR(190) NULL,
  `department_id` INT NULL,
  `interval_months` INT NULL DEFAULT 12,
  `usage_status` VARCHAR(60) NULL DEFAULT 'Aktif',
  `last_calibration` DATE NULL,
  `next_calibration` DATE NULL,
  `last_result` VARCHAR(60) NULL,
  `cal_status` VARCHAR(60) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT NULL,
  KEY `k_deleted_at` (`deleted_at`),
  KEY `k_mi_next` (`next_calibration`),
  CONSTRAINT fk_mi_department FOREIGN KEY (`department_id`) REFERENCES `departments`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SQL;
    $s[] = <<<'SQL'
CREATE TABLE IF NOT EXISTS `ncr` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(190) NULL,
  `ncr_date` DATE NULL,
  `source` VARCHAR(100) NULL,
  `item` VARCHAR(255) NULL,
  `reference_no` VARCHAR(190) NULL,
  `location` VARCHAR(190) NULL,
  `department_id` INT NULL,
  `supplier_id` INT NULL,
  `severity` VARCHAR(30) NULL,
  `qty_checked` DECIMAL(12,2) NULL,
  `qty_defect` DECIMAL(12,2) NULL,
  `description` TEXT NULL,
  `detected_by_id` INT NULL,
  `disposition` VARCHAR(100) NULL,
  `containment` TEXT NULL,
  `cause_category` VARCHAR(60) NULL,
  `root_cause` TEXT NULL,
  `corrective_action` TEXT NULL,
  `capa_id` INT NULL,
  `pic_id` INT NULL,
  `due_date` DATE NULL,
  `verification` TEXT NULL,
  `closed_date` DATE NULL,
  `status` VARCHAR(60) NULL DEFAULT 'Open',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT NULL,
  KEY `k_deleted_at` (`deleted_at`),
  KEY `k_ncr_status` (`status`),
  CONSTRAINT fk_ncr_department FOREIGN KEY (`department_id`) REFERENCES `departments`(id) ON DELETE SET NULL,
  CONSTRAINT fk_ncr_supplier FOREIGN KEY (`supplier_id`) REFERENCES `suppliers`(id) ON DELETE SET NULL,
  CONSTRAINT fk_ncr_detected FOREIGN KEY (`detected_by_id`) REFERENCES `employees`(id) ON DELETE SET NULL,
  CONSTRAINT fk_ncr_capa FOREIGN KEY (`capa_id`) REFERENCES `capa`(id) ON DELETE SET NULL,
  CONSTRAINT fk_ncr_pic FOREIGN KEY (`pic_id`) REFERENCES `employees`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SQL;
    $s[] = <<<'SQL'
CREATE TABLE IF NOT EXISTS `calibration_records` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(190) NULL,
  `instrument_id` INT NULL,
  `cal_date` DATE NULL,
  `due_date` DATE NULL,
  `performed_by` VARCHAR(40) NULL,
  `lab_name` VARCHAR(190) NULL,
  `certificate_no` VARCHAR(190) NULL,
  `result` VARCHAR(60) NULL,
  `deviation` TEXT NULL,
  `impact_assessment` TEXT NULL,
  `ncr_id` INT NULL,
  `pic_id` INT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT NULL,
  KEY `k_deleted_at` (`deleted_at`),
  KEY `k_cr_instrument` (`instrument_id`, `cal_date`),
  CONSTRAINT fk_cr_instrument FOREIGN KEY (`instrument_id`) REFERENCES `measuring_instruments`(id) ON DELETE SET NULL,
  CONSTRAINT fk_cr_ncr FOREIGN KEY (`ncr_id`) REFERENCES `ncr`(id) ON DELETE SET NULL,
  CONSTRAINT fk_cr_pic FOREIGN KEY (`pic_id`) REFERENCES `employees`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SQL;
    $s[] = <<<'SQL'
CREATE TABLE IF NOT EXISTS `complaints` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(190) NULL,
  `received_date` DATE NULL,
  `channel` VARCHAR(60) NULL,
  `customer_name` VARCHAR(190) NULL,
  `customer_contact` VARCHAR(190) NULL,
  `subject` VARCHAR(255) NULL,
  `reference_no` VARCHAR(190) NULL,
  `category` VARCHAR(100) NULL,
  `severity` VARCHAR(30) NULL,
  `description` TEXT NULL,
  `handler_id` INT NULL,
  `response_due` DATE NULL,
  `first_response_date` DATE NULL,
  `resolution` TEXT NULL,
  `ncr_id` INT NULL,
  `capa_id` INT NULL,
  `satisfaction` VARCHAR(60) NULL,
  `closed_date` DATE NULL,
  `status` VARCHAR(60) NULL DEFAULT 'Diterima',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT NULL,
  KEY `k_deleted_at` (`deleted_at`),
  KEY `k_cmp_status` (`status`),
  CONSTRAINT fk_cmp_handler FOREIGN KEY (`handler_id`) REFERENCES `employees`(id) ON DELETE SET NULL,
  CONSTRAINT fk_cmp_ncr FOREIGN KEY (`ncr_id`) REFERENCES `ncr`(id) ON DELETE SET NULL,
  CONSTRAINT fk_cmp_capa FOREIGN KEY (`capa_id`) REFERENCES `capa`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SQL;
    return $s;
}

/** Tabel siap? Membuat tabel bila belum ada (butuh hak CREATE) dan, sekali per hari per sesi, menyelaraskan status turunan. */
function mutu_ensure_schema(): bool
{
    static $ok = null;
    if ($ok !== null) return $ok;
    try {
        if (empty($_SESSION['_mutu_schema'])) {
            foreach (mutu_ddl() as $sql) db()->exec($sql);
            $_SESSION['_mutu_schema'] = 1;
        }
        if (($_SESSION['_mutu_day'] ?? '') !== date('Y-m-d')) {   // status kalibrasi bergantung tanggal hari ini
            mutu_sync_all();
            $_SESSION['_mutu_day'] = date('Y-m-d');
        }
        return $ok = true;
    } catch (Throwable $e) {
        error_log('QHSES mutu schema: ' . $e->getMessage());
        return $ok = false;
    }
}

// ---------------------------------------------------------------- perhitungan otomatis (hook_before_save)

/** Evaluasi pemasok: skor tertimbang Mutu 40, Pengiriman 25, Harga 15, Layanan 10, HSE 10. Grade A >= 85, B >= 70, C >= 55, D < 55. */
function mutu_eval_compute(array &$d): void
{
    $w = ['score_quality' => 40, 'score_delivery' => 25, 'score_price' => 15, 'score_service' => 10, 'score_hse' => 10];
    $t = 0.0;
    foreach ($w as $k => $wt) $t += (float)($d[$k] ?? 0) * $wt / 100;
    $t = round($t, 1);
    $d['total_score'] = $t;
    $d['grade'] = $t >= 85 ? 'A' : ($t >= 70 ? 'B' : ($t >= 55 ? 'C' : 'D'));
    $d['result'] = $t >= 70 ? 'Lulus' : ($t >= 55 ? 'Bersyarat' : 'Tidak Lulus');
}

/** Catatan kalibrasi: bila Jatuh Tempo kosong, hitung dari Tanggal Kalibrasi + interval alat ukur */
function mutu_cal_before_save(array &$d): void
{
    if (!empty($d['due_date']) || empty($d['cal_date']) || empty($d['instrument_id'])) return;
    $s = db()->prepare('SELECT interval_months FROM measuring_instruments WHERE id = ?');
    $s->execute([(int)$d['instrument_id']]);
    $m = (int)$s->fetchColumn();
    if ($m < 1) return;
    try {
        $dt = new DateTime((string)$d['cal_date']);
        $dt->modify('+' . $m . ' months');
        $d['due_date'] = $dt->format('Y-m-d');
    } catch (Throwable $e) { /* tanggal tidak valid: biarkan kosong */ }
}

function mutu_prev_value(string $table, int $id, string $col)
{
    if (!in_array($table, mutu_tables(), true) || !preg_match('/^[a-z_]+$/', $col)) return null;
    $s = db()->prepare("SELECT `$col` FROM `$table` WHERE id = ?");
    $s->execute([$id]);
    $v = $s->fetchColumn();
    return ($v === false || $v === '') ? null : $v;
}

/** NCR & keluhan pelanggan: Tanggal Ditutup terisi otomatis saat status Ditutup (tidak berubah bila disunting lagi) dan kosong bila dibuka kembali */
function mutu_close_date(string $table, array &$d, ?int $id): void
{
    if (($d['status'] ?? '') !== 'Ditutup') { $d['closed_date'] = null; return; }
    $prev = $id ? mutu_prev_value($table, $id, 'closed_date') : null;
    $d['closed_date'] = $prev ?: date('Y-m-d');
}

// ---------------------------------------------------------------- sinkronisasi turunan

/** Perbarui status kalibrasi (semua alat ukur, atau satu bila $id diberikan) */
function mutu_refresh_calibration(?int $id = null): void
{
    $sql = "UPDATE measuring_instruments SET cal_status = CASE
            WHEN usage_status = 'Dipensiunkan' THEN 'Dipensiunkan'
            WHEN last_result = 'Tidak Lulus' THEN 'Tidak Layak Pakai'
            WHEN next_calibration IS NULL THEN 'Belum Dikalibrasi'
            WHEN next_calibration < CURDATE() THEN 'Kedaluwarsa'
            WHEN next_calibration <= DATE_ADD(CURDATE(), INTERVAL 30 DAY) THEN 'Segera Jatuh Tempo'
            ELSE 'Terkalibrasi' END
        WHERE deleted_at IS NULL" . ($id !== null ? ' AND id = ?' : '');
    $s = db()->prepare($sql);
    $s->execute($id !== null ? [$id] : []);
}

/** Alat ukur mengikuti catatan kalibrasi terbaru (tanggal terbaru; bila sama, yang dibuat terakhir) */
function mutu_sync_instrument(int $id, bool $refresh = true): void
{
    if ($id < 1) return;
    $s = db()->prepare('SELECT cal_date, due_date, result FROM calibration_records
        WHERE instrument_id = ? AND deleted_at IS NULL ORDER BY cal_date DESC, id DESC LIMIT 1');
    $s->execute([$id]);
    $r = $s->fetch();
    db()->prepare('UPDATE measuring_instruments SET last_calibration = ?, next_calibration = ?, last_result = ? WHERE id = ?')
        ->execute([$r['cal_date'] ?? null, $r['due_date'] ?? null, $r['result'] ?? null, $id]);
    if ($refresh) mutu_refresh_calibration($id);
}

/** Ringkasan evaluasi terakhir pemasok (skor, grade, hasil, jadwal evaluasi ulang 12 bulan kemudian) */
function mutu_sync_supplier(int $id): void
{
    if ($id < 1) return;
    $s = db()->prepare('SELECT eval_date, total_score, grade, result FROM supplier_evaluations
        WHERE supplier_id = ? AND deleted_at IS NULL ORDER BY eval_date DESC, id DESC LIMIT 1');
    $s->execute([$id]);
    $r = $s->fetch();
    $next = null;
    if ($r && !empty($r['eval_date'])) {
        try { $dt = new DateTime((string)$r['eval_date']); $dt->modify('+12 months'); $next = $dt->format('Y-m-d'); } catch (Throwable $e) { $next = null; }
    }
    db()->prepare('UPDATE suppliers SET last_eval_date = ?, last_score = ?, last_grade = ?, last_result = ?, next_eval_date = ? WHERE id = ?')
        ->execute([$r['eval_date'] ?? null, $r['total_score'] ?? null, $r['grade'] ?? null, $r['result'] ?? null, $next, $id]);
}

function mutu_sync_all(): void
{
    $pdo = db();
    foreach ($pdo->query('SELECT id FROM measuring_instruments WHERE deleted_at IS NULL')->fetchAll(PDO::FETCH_COLUMN) as $i) mutu_sync_instrument((int)$i, false);
    mutu_refresh_calibration();
    foreach ($pdo->query('SELECT id FROM suppliers WHERE deleted_at IS NULL')->fetchAll(PDO::FETCH_COLUMN) as $i) mutu_sync_supplier((int)$i);
}

/** Dipanggil setelah data disimpan atau dihapus ($before = kondisi sebelum diubah, untuk kasus catatan dipindah ke alat / pemasok lain) */
function mutu_after_change(string $table, int $id, ?array $before = null): void
{
    if (!in_array($table, mutu_tables(), true) || !mutu_ensure_schema()) return;
    $row = function () use ($table, $id) {
        $s = db()->prepare("SELECT * FROM `$table` WHERE id = ?"); $s->execute([$id]); return $s->fetch() ?: [];
    };
    switch ($table) {
        case 'calibration_records':
            $r = $row();
            foreach (array_unique(array_filter([(int)($r['instrument_id'] ?? 0), (int)($before['instrument_id'] ?? 0)])) as $i) mutu_sync_instrument($i);
            break;
        case 'measuring_instruments':
            mutu_sync_instrument($id);      // kolom turunan ikut catatan kalibrasi; status dihitung ulang
            break;
        case 'supplier_evaluations':
            $r = $row();
            foreach (array_unique(array_filter([(int)($r['supplier_id'] ?? 0), (int)($before['supplier_id'] ?? 0)])) as $i) mutu_sync_supplier($i);
            break;
        case 'suppliers':
            mutu_sync_supplier($id);
            break;
    }
}

// ---------------------------------------------------------------- aturan (validasi & hapus)

/** Galat validasi sebelum simpan: [field => pesan] */
function mutu_validate(string $t, array $d, ?array $before): array
{
    $e = [];
    $blank = fn(string $k): bool => trim((string)($d[$k] ?? '')) === '';
    $dateBefore = function (string $a, string $b, string $field, string $msg) use ($d, &$e): void {
        if (!empty($d[$a]) && !empty($d[$b]) && (string)$d[$b] < (string)$d[$a]) $e[$field] = $msg;
    };
    switch ($t) {
        case 'ncr':
            if (!$blank('qty_checked') && !$blank('qty_defect') && (float)$d['qty_defect'] > (float)$d['qty_checked'])
                $e['qty_defect'] = 'Jumlah tidak sesuai tidak boleh melebihi jumlah yang diperiksa.';
            $dateBefore('ncr_date', 'due_date', 'due_date', 'Target penyelesaian tidak boleh sebelum tanggal NCR.');
            if (($d['status'] ?? '') === 'Ditutup') {
                foreach (['disposition' => 'Disposisi', 'root_cause' => 'Akar Penyebab', 'corrective_action' => 'Tindakan Korektif', 'verification' => 'Verifikasi Efektivitas'] as $k => $l)
                    if ($blank($k)) $e[$k] = $l . ' wajib diisi sebelum NCR ditutup.';
                if (in_array($d['severity'] ?? '', ['Major', 'Kritis'], true) && empty($d['capa_id']))
                    $e['capa_id'] = 'NCR tingkat Major / Kritis wajib ditautkan ke CAPA sebelum ditutup.';
            }
            break;
        case 'complaints':
            $dateBefore('received_date', 'first_response_date', 'first_response_date', 'Tanggal tanggapan pertama tidak boleh sebelum tanggal diterima.');
            $dateBefore('received_date', 'response_due', 'response_due', 'Target tanggapan tidak boleh sebelum tanggal diterima.');
            if (($d['status'] ?? '') === 'Ditutup') {
                if ($blank('resolution')) $e['resolution'] = 'Penyelesaian wajib diisi sebelum keluhan ditutup.';
                if ($blank('first_response_date')) $e['first_response_date'] = 'Tanggal tanggapan pertama wajib diisi sebelum keluhan ditutup.';
            }
            break;
        case 'calibration_records':
            $dateBefore('cal_date', 'due_date', 'due_date', 'Jatuh tempo tidak boleh sebelum tanggal kalibrasi.');
            if (($d['result'] ?? '') === 'Tidak Lulus' && $blank('impact_assessment'))
                $e['impact_assessment'] = 'Alat dinyatakan Tidak Lulus: nilai dampaknya pada hasil ukur sebelumnya (produk / pekerjaan yang pernah diukur) dan tautkan NCR bila ada.';
            if (($d['performed_by'] ?? '') === 'Laboratorium Eksternal' && $blank('certificate_no'))
                $e['certificate_no'] = 'Nomor sertifikat wajib diisi untuk kalibrasi oleh laboratorium eksternal.';
            break;
    }
    return $e;
}

/** Alasan data tidak boleh dihapus (sudah dipakai / punya riwayat), atau null */
function mutu_delete_block(string $t, int $id): ?string
{
    if (!in_array($t, mutu_tables(), true)) return null;
    $n = function (string $sql) use ($id): int { $s = db()->prepare($sql); $s->execute([$id]); return (int)$s->fetchColumn(); };
    if ($t === 'measuring_instruments' && $n('SELECT COUNT(*) FROM calibration_records WHERE instrument_id = ? AND deleted_at IS NULL'))
        return 'Alat ukur ini sudah punya riwayat kalibrasi sehingga tidak dapat dihapus (jejak audit). Ubah Status Penggunaan menjadi Dipensiunkan.';
    if ($t === 'suppliers' && ($n('SELECT COUNT(*) FROM supplier_evaluations WHERE supplier_id = ? AND deleted_at IS NULL') || $n('SELECT COUNT(*) FROM ncr WHERE supplier_id = ? AND deleted_at IS NULL')))
        return 'Pemasok ini sudah punya evaluasi atau NCR sehingga tidak dapat dihapus (jejak audit). Ubah statusnya menjadi Dicoret.';
    if ($t === 'ncr' && ($n('SELECT COUNT(*) FROM complaints WHERE ncr_id = ? AND deleted_at IS NULL') || $n('SELECT COUNT(*) FROM calibration_records WHERE ncr_id = ? AND deleted_at IS NULL')))
        return 'NCR ini dirujuk oleh keluhan pelanggan atau catatan kalibrasi sehingga tidak dapat dihapus. Lepaskan tautannya lebih dulu.';
    return null;
}

// ---------------------------------------------------------------- dashboard & pengingat

function mutu_stats(): array
{
    $pdo = db();
    $one = function (string $sql) use ($pdo) { return (int)$pdo->query($sql)->fetchColumn(); };
    $avg = $pdo->query("SELECT AVG(last_score) FROM suppliers WHERE deleted_at IS NULL AND last_score IS NOT NULL")->fetchColumn();
    return [
        'ncr_open'  => $one("SELECT COUNT(*) FROM ncr WHERE deleted_at IS NULL AND status <> 'Ditutup'"),
        'ncr_late'  => $one("SELECT COUNT(*) FROM ncr WHERE deleted_at IS NULL AND status <> 'Ditutup' AND due_date < CURDATE()"),
        'cal_bad'   => $one("SELECT COUNT(*) FROM measuring_instruments WHERE deleted_at IS NULL AND cal_status IN ('Kedaluwarsa','Tidak Layak Pakai')"),
        'cal_soon'  => $one("SELECT COUNT(*) FROM measuring_instruments WHERE deleted_at IS NULL AND cal_status = 'Segera Jatuh Tempo'"),
        'cmp_open'  => $one("SELECT COUNT(*) FROM complaints WHERE deleted_at IS NULL AND status <> 'Ditutup'"),
        'cmp_late'  => $one("SELECT COUNT(*) FROM complaints WHERE deleted_at IS NULL AND status <> 'Ditutup' AND first_response_date IS NULL AND response_due < CURDATE()"),
        'sup_avg'   => $avg === null || $avg === false ? null : round((float)$avg, 1),
        'sup_cond'  => $one("SELECT COUNT(*) FROM suppliers WHERE deleted_at IS NULL AND last_result IN ('Bersyarat','Tidak Lulus')"),
    ];
}

/** Pengingat untuk dashboard (format sama dengan reminders() di bootstrap.php) */
function mutu_reminders(): array
{
    if (!mutu_ensure_schema()) return [];
    $out = []; $today = date('Y-m-d'); $soon = date('Y-m-d', strtotime('+30 days'));
    try {
        $pdo = db();
        $q = function (string $sql, array $p = []) use ($pdo): array { $s = $pdo->prepare($sql); $s->execute($p); return $s->fetchAll(); };
        foreach ($q("SELECT code, item, due_date FROM ncr WHERE deleted_at IS NULL AND status <> 'Ditutup' AND due_date < ?", [$today]) as $r)
            $out[] = ['lvl' => 'red', 'title' => 'NCR melewati target · ' . $r['code'], 'sub' => mb_strimwidth((string)$r['item'], 0, 60, '…'), 'date' => $r['due_date'], 'href' => 'module.php?m=ncr'];
        foreach ($q("SELECT code, name, cal_status, next_calibration FROM measuring_instruments WHERE deleted_at IS NULL AND cal_status IN ('Kedaluwarsa','Tidak Layak Pakai','Segera Jatuh Tempo')") as $r)
            $out[] = ['lvl' => $r['cal_status'] === 'Segera Jatuh Tempo' ? 'amber' : 'red', 'title' => 'Kalibrasi · ' . $r['name'],
                      'sub' => $r['cal_status'] === 'Tidak Layak Pakai' ? 'Tidak lulus kalibrasi: jangan dipakai' : ($r['cal_status'] === 'Kedaluwarsa' ? 'Kalibrasi kedaluwarsa: jangan dipakai untuk pengukuran' : 'Jatuh tempo ≤ 30 hari'),
                      'date' => $r['next_calibration'], 'href' => 'module.php?m=measuring_instruments'];
        foreach ($q("SELECT code, customer_name, response_due FROM complaints WHERE deleted_at IS NULL AND status <> 'Ditutup' AND first_response_date IS NULL AND response_due < ?", [$today]) as $r)
            $out[] = ['lvl' => 'red', 'title' => 'Keluhan belum ditanggapi · ' . $r['code'], 'sub' => (string)$r['customer_name'], 'date' => $r['response_due'], 'href' => 'module.php?m=complaints'];
        foreach ($q("SELECT code, name, next_eval_date FROM suppliers WHERE deleted_at IS NULL AND status <> 'Dicoret' AND next_eval_date IS NOT NULL AND next_eval_date <= ?", [$soon]) as $r)
            $out[] = ['lvl' => $r['next_eval_date'] < $today ? 'red' : 'amber', 'title' => 'Evaluasi ulang pemasok · ' . $r['name'], 'sub' => $r['next_eval_date'] < $today ? 'Sudah lewat jadwal' : 'Jatuh tempo ≤ 30 hari', 'date' => $r['next_eval_date'], 'href' => 'module.php?m=suppliers'];
    } catch (Throwable $e) { error_log('QHSES mutu_reminders: ' . $e->getMessage()); }
    return $out;
}
