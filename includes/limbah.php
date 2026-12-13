<?php
/**
 * Pengelolaan Limbah B3 (penghasil): kode & karakteristik, tanggal masuk TPS & batas simpan, izin pihak ketiga,
 * logbook, neraca, dan paket pelaporan SIMPEL.
 *
 * Rujukan: PP 22/2021 (Lampiran IX: daftar limbah B3 beserta kode & kategori bahaya) dan Permen LHK 6/2021
 * (tata cara & persyaratan; format pencatatan / neraca di lampirannya). Verifikasi ketentuan terbaru dengan DLH setempat:
 * angka batas simpan di bawah ditulis dari aturan, sedangkan angka kebijakan internal ada di `.env`.
 *
 * Tabel (semua hapus lunak, semua modul CRUD generik di modules.json):
 *   lb3_codes      : daftar kode limbah B3 yang dihasilkan (kode, jenis, sumber, kategori bahaya, 6 karakteristik, estimasi timbulan).
 *   lb3_partners   : pihak ketiga (pengangkut, pengumpul, pemanfaat, pengolah, penimbun) + perusahaan sendiri (dokumen TPS / SLO).
 *   lb3_permits    : izin / rekomendasi per pihak: nomor, masa berlaku, kode limbah yang tercakup, berkas scan (limbah_berkas.php).
 *   lb3_entries    : LOGBOOK MASUK: tanggal dihasilkan & masuk TPS, jumlah, batas simpan (dihitung), sisa di TPS (dihitung, FIFO).
 *   lb3_shipments  : LOGBOOK KELUAR: penyerahan ke pihak ketiga / dikelola sendiri, nomor manifes; izin pihak diperiksa saat simpan.
 *   lb3_reports    : catatan pelaporan ke SIMPEL per periode (bukti kirim). Periode berstatus Terkirim mengunci data di dalamnya.
 *
 * Kolom turunan (JANGAN diisi dari form): lb3_entries.{waste_name, hazard_cat, characteristics, max_days, max_store_date, limit_basis,
 * out_kg, remain_kg, status}, lb3_shipments.{waste_name, permit_snapshot}, lb3_partners.{permit_status, permit_expiry},
 * lb3_permits.status, lb3_reports.due_date.
 *
 * Aturan batas simpan (sejak limbah dihasilkan): >= 50 kg/hari: 90 hari; < 50 kg/hari: kategori 1 = 180 hari, kategori 2
 * (sumber tidak spesifik / spesifik umum) = 365 hari; kategori 2 sumber spesifik khusus = 365 hari. Timbulan harian yang belum diisi
 * diperlakukan konservatif (90 hari). Sisa di TPS dihitung FIFO: penyerahan mengurangi lot tertua lebih dulu.
 *
 * Opsi .env: LB3_WARN_DAYS (peringatan sebelum batas simpan, bawaan 14), LB3_PERMIT_WARN_DAYS (peringatan izin segera berakhir,
 * bawaan 60), LB3_REPORT_PERIOD (triwulan | semester, bawaan triwulan), LB3_REPORT_DUE_DAYS (batas kirim internal setelah periode
 * berakhir, bawaan 30). Ketiga angka terakhir adalah KEBIJAKAN INTERNAL: sesuaikan dengan ketentuan DLH / SIMPEL yang berlaku.
 *
 * Skema dibuat otomatis (lb3_ensure_schema) atau jalankan migrate_limbah.sql bila user MySQL tak punya hak CREATE.
 */

const LB3_SELF = 'Perusahaan Sendiri (Penghasil LB3)';
const LB3_DAILY_KG = 50;   // ambang timbulan per hari (kg) pada aturan batas simpan
const LB3_SRC  = ['Sumber Tidak Spesifik', 'Sumber Spesifik Umum', 'Sumber Spesifik Khusus'];
const LB3_CAT  = ['Kategori 1', 'Kategori 2'];
const LB3_CHARS = ['ch_meledak' => 'Mudah Meledak', 'ch_menyala' => 'Mudah Menyala', 'ch_reaktif' => 'Reaktif', 'ch_infeksius' => 'Infeksius', 'ch_korosif' => 'Korosif', 'ch_beracun' => 'Beracun'];
const LB3_UNITS = ['kg', 'ton', 'liter', 'm3', 'pcs'];
const LB3_DEST  = ['Pengumpul', 'Pemanfaat', 'Pengolah', 'Penimbun', 'Dikelola Sendiri'];
const LB3_PERIODS = ['Triwulan I', 'Triwulan II', 'Triwulan III', 'Triwulan IV', 'Semester I', 'Semester II', 'Tahunan', 'Khusus'];
const LB3_DOC_OWN = ['Rincian / Persetujuan Teknis Penyimpanan LB3', 'Surat Kelayakan Operasional (SLO)'];
/** Syarat izin pihak ketiga: peran => daftar kelompok; tiap kelompok butuh minimal satu dokumen berlaku yang mencakup kode limbah. Sesuaikan bila ketentuan berubah. */
const LB3_REQ = [
    'Pengangkut' => [['Rekomendasi Pengangkutan LB3 (KLHK)'], ['Izin Pengangkutan LB3 (Kemenhub)']],
    'Pengumpul'  => [['Izin / Persetujuan Pengumpulan LB3']],
    'Pemanfaat'  => [['Izin / Persetujuan Pemanfaatan LB3']],
    'Pengolah'   => [['Izin / Persetujuan Pengolahan LB3']],
    'Penimbun'   => [['Izin / Persetujuan Penimbunan LB3']],
];

function lb3_tables(): array { return ['lb3_codes', 'lb3_partners', 'lb3_permits', 'lb3_entries', 'lb3_shipments', 'lb3_reports']; }
function lb3_warn_days(): int { return max(0, (int)env('LB3_WARN_DAYS', 14)); }
function lb3_permit_warn_days(): int { return max(0, (int)env('LB3_PERMIT_WARN_DAYS', 60)); }
function lb3_report_due_days(): int { return max(0, (int)env('LB3_REPORT_DUE_DAYS', 30)); }
function lb3_report_semester(): bool { return strtolower(trim((string)env('LB3_REPORT_PERIOD', 'triwulan'))) === 'semester'; }

// ---------------------------------------------------------------- skema

function lb3_ddl(): array
{
    $soft = "  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,\n  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,\n  `deleted_at` DATETIME NULL,\n  `deleted_by` INT NULL,\n  KEY `k_deleted_at` (`deleted_at`)";
    $s = [];
    $s[] = "CREATE TABLE IF NOT EXISTS `lb3_codes` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(20) NULL,
  `name` VARCHAR(255) NULL,
  `source_type` VARCHAR(30) NULL DEFAULT 'Sumber Tidak Spesifik',
  `hazard_cat` VARCHAR(12) NULL,
  `ch_meledak` VARCHAR(5) NULL DEFAULT 'Tidak',
  `ch_menyala` VARCHAR(5) NULL DEFAULT 'Tidak',
  `ch_reaktif` VARCHAR(5) NULL DEFAULT 'Tidak',
  `ch_infeksius` VARCHAR(5) NULL DEFAULT 'Tidak',
  `ch_korosif` VARCHAR(5) NULL DEFAULT 'Tidak',
  `ch_beracun` VARCHAR(5) NULL DEFAULT 'Tidak',
  `char_text` VARCHAR(190) NULL,
  `est_daily_kg` DECIMAL(12,2) NULL,
  `packaging` VARCHAR(190) NULL,
  `short_kg` DECIMAL(14,2) NULL,
  `status` VARCHAR(20) NULL DEFAULT 'Aktif',
  `notes` TEXT NULL,
$soft,
  KEY `k_lb3c_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";
    $s[] = "CREATE TABLE IF NOT EXISTS `lb3_partners` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(190) NULL,
  `name` VARCHAR(190) NULL,
  `address` VARCHAR(255) NULL,
  `pic` VARCHAR(120) NULL,
  `phone` VARCHAR(60) NULL,
  `email` VARCHAR(150) NULL,
  `status` VARCHAR(20) NULL DEFAULT 'Aktif',
  `permit_status` VARCHAR(30) NULL,
  `permit_expiry` DATE NULL,
  `notes` TEXT NULL,
$soft
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";
    $s[] = "CREATE TABLE IF NOT EXISTS `lb3_permits` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `partner_id` INT NULL,
  `doc_type` VARCHAR(80) NULL,
  `doc_no` VARCHAR(120) NULL,
  `issuer` VARCHAR(190) NULL,
  `issue_date` DATE NULL,
  `expiry_date` DATE NULL,
  `scope_codes` TEXT NULL,
  `status` VARCHAR(30) NULL,
  `file_stored` VARCHAR(64) NULL,
  `file_orig` VARCHAR(190) NULL,
  `file_size` INT NULL,
  `file_sha256` CHAR(64) NULL,
  `notes` TEXT NULL,
$soft,
  KEY `k_lb3p_partner` (`partner_id`, `doc_type`),
  CONSTRAINT fk_lb3p_partner FOREIGN KEY (`partner_id`) REFERENCES `lb3_partners`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";
    $s[] = "CREATE TABLE IF NOT EXISTS `lb3_entries` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(190) NULL,
  `waste_date` DATE NULL,
  `tps_in_date` DATE NULL,
  `lb3_code_id` INT NULL,
  `waste_name` VARCHAR(255) NULL,
  `hazard_cat` VARCHAR(12) NULL,
  `characteristics` VARCHAR(190) NULL,
  `department_id` INT NULL,
  `source_desc` VARCHAR(255) NULL,
  `tps_name` VARCHAR(120) NULL,
  `quantity` DECIMAL(14,2) NULL,
  `unit` VARCHAR(10) NULL DEFAULT 'kg',
  `weight_kg` DECIMAL(14,2) NULL,
  `daily_rate_kg` DECIMAL(12,2) NULL,
  `max_days` INT NULL,
  `max_store_date` DATE NULL,
  `limit_basis` VARCHAR(255) NULL,
  `out_kg` DECIMAL(14,2) NULL,
  `remain_kg` DECIMAL(14,2) NULL,
  `status` VARCHAR(30) NULL,
  `notes` TEXT NULL,
$soft,
  KEY `k_lb3e_code` (`lb3_code_id`, `waste_date`),
  KEY `k_lb3e_status` (`status`, `max_store_date`),
  CONSTRAINT fk_lb3e_code FOREIGN KEY (`lb3_code_id`) REFERENCES `lb3_codes`(id) ON DELETE SET NULL,
  CONSTRAINT fk_lb3e_dept FOREIGN KEY (`department_id`) REFERENCES `departments`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";
    $s[] = "CREATE TABLE IF NOT EXISTS `lb3_shipments` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(190) NULL,
  `ship_date` DATE NULL,
  `lb3_code_id` INT NULL,
  `waste_name` VARCHAR(255) NULL,
  `quantity` DECIMAL(14,2) NULL,
  `unit` VARCHAR(10) NULL DEFAULT 'kg',
  `weight_kg` DECIMAL(14,2) NULL,
  `dest_type` VARCHAR(30) NULL,
  `transporter_id` INT NULL,
  `receiver_id` INT NULL,
  `manifest_type` VARCHAR(40) NULL,
  `manifest_no` VARCHAR(120) NULL,
  `vehicle_no` VARCHAR(40) NULL,
  `driver` VARCHAR(120) NULL,
  `permit_snapshot` TEXT NULL,
  `notes` TEXT NULL,
$soft,
  KEY `k_lb3s_code` (`lb3_code_id`, `ship_date`),
  CONSTRAINT fk_lb3s_code FOREIGN KEY (`lb3_code_id`) REFERENCES `lb3_codes`(id) ON DELETE SET NULL,
  CONSTRAINT fk_lb3s_trans FOREIGN KEY (`transporter_id`) REFERENCES `lb3_partners`(id) ON DELETE SET NULL,
  CONSTRAINT fk_lb3s_recv FOREIGN KEY (`receiver_id`) REFERENCES `lb3_partners`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";
    $s[] = "CREATE TABLE IF NOT EXISTS `lb3_reports` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(190) NULL,
  `period_type` VARCHAR(20) NULL,
  `rpt_year` INT NULL,
  `period_start` DATE NULL,
  `period_end` DATE NULL,
  `due_date` DATE NULL,
  `submit_date` DATE NULL,
  `receipt_no` VARCHAR(120) NULL,
  `status` VARCHAR(20) NULL DEFAULT 'Draft',
  `notes` TEXT NULL,
$soft,
  KEY `k_lb3r_period` (`period_start`, `period_end`, `status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";
    return $s;
}

/** Kode limbah umum (sumber tidak spesifik, Lampiran IX PP 22/2021). Karakteristik = acuan umum; sesuaikan dengan hasil identifikasi / uji limbah Anda. */
function lb3_seed_codes(): array
{
    // [kode, jenis, kategori, karakteristik...]
    return [
        ['A101d', 'Limbah yang mengandung senyawa POPs dan UPOPs (antara lain PCB, DDT, PCDD, PCDF)', 'Kategori 1', ['ch_beracun']],
        ['A102d', 'Aki / baterai bekas', 'Kategori 1', ['ch_korosif', 'ch_beracun']],
        ['A104d', 'Air lindi dari fasilitas penimbusan akhir (landfill) limbah B3', 'Kategori 1', ['ch_beracun']],
        ['A105d', 'Limbah / buangan produk yang terkontaminasi atau mengandung merkuri (Hg) dan/atau senyawanya', 'Kategori 1', ['ch_beracun']],
        ['A106d', 'Limbah dari laboratorium yang mengandung B3', 'Kategori 1', ['ch_beracun']],
        ['A107d', 'Pelarut bekas lainnya yang belum dikodifikasi', 'Kategori 1', ['ch_menyala', 'ch_beracun']],
        ['A108d', 'Limbah terkontaminasi B3 (antara lain majun / kain, sarung tangan, kemasan, tanah terkontaminasi)', 'Kategori 1', ['ch_beracun']],
        ['A109d', 'Limbah asam lainnya yang belum dikodifikasi', 'Kategori 1', ['ch_korosif']],
        ['A110d', 'Limbah karbon aktif yang mengandung zat pencemar', 'Kategori 1', ['ch_beracun']],
        ['B104d', 'Kemasan bekas B3 (jerigen, drum, kaleng, karung bekas bahan berbahaya)', 'Kategori 2', ['ch_beracun']],
        ['B105d', 'Minyak pelumas bekas (hidrolik, mesin, gear, lubrikasi, insulasi, heat transmission, separator) dan/atau campurannya', 'Kategori 2', ['ch_menyala', 'ch_beracun']],
        ['B107d', 'Limbah elektronik (termasuk CRT, lampu TL, printed circuit board, karet kawat)', 'Kategori 2', ['ch_beracun']],
        ['B109d', 'Filter bekas dari fasilitas pengendalian pencemaran udara', 'Kategori 2', ['ch_beracun']],
        ['B110d', 'Kain majun bekas (used rags) dan yang sejenis', 'Kategori 2', ['ch_menyala', 'ch_beracun']],
    ];
}

function lb3_seed(): void
{
    $pdo = db();
    if ((int)$pdo->query('SELECT COUNT(*) FROM lb3_codes')->fetchColumn() === 0) {   // hitung termasuk yang terhapus agar tidak diisi ulang setelah dihapus pengguna
        $ins = $pdo->prepare("INSERT INTO lb3_codes (`code`, `name`, `source_type`, `hazard_cat`, `ch_meledak`, `ch_menyala`, `ch_reaktif`, `ch_infeksius`, `ch_korosif`, `ch_beracun`, `char_text`, `status`, `notes`)
            VALUES (?, ?, 'Sumber Tidak Spesifik', ?, ?, ?, ?, ?, ?, ?, ?, 'Aktif', 'Contoh awal dari daftar Lampiran IX PP 22/2021; verifikasi kode, kategori, dan karakteristik terhadap hasil identifikasi limbah Anda.')");
        foreach (lb3_seed_codes() as [$code, $name, $cat, $chars]) {
            $f = []; foreach (array_keys(LB3_CHARS) as $k) $f[$k] = in_array($k, $chars, true) ? 'Ya' : 'Tidak';
            $ins->execute([$code, $name, $cat, $f['ch_meledak'], $f['ch_menyala'], $f['ch_reaktif'], $f['ch_infeksius'], $f['ch_korosif'], $f['ch_beracun'], lb3_char_text($f)]);
        }
    }
    $has = $pdo->prepare('SELECT COUNT(*) FROM lb3_partners WHERE name = ?'); $has->execute([LB3_SELF]);
    if ((int)$has->fetchColumn() === 0) {
        $pdo->prepare("INSERT INTO lb3_partners (`name`, `status`, `notes`) VALUES (?, 'Aktif', 'Dipakai untuk dokumen TPS milik sendiri (rincian teknis / SLO). Jangan dihapus.')")->execute([LB3_SELF]);
        $id = (int)$pdo->lastInsertId();
        $pdo->prepare('UPDATE lb3_partners SET `code` = ? WHERE id = ?')->execute([sprintf('LBP-%s-%04d', date('Y'), $id), $id]);
    }
}

/** Tabel siap? Membuat tabel bila belum ada (butuh hak CREATE) dan, sekali per hari per sesi, menyelaraskan status yang bergantung tanggal. */
function lb3_ensure_schema(): bool
{
    static $ok = null;
    if ($ok !== null) return $ok;
    try {
        if (empty($_SESSION['_lb3_schema'])) {
            foreach (lb3_ddl() as $sql) db()->exec($sql);
            lb3_seed();
            $_SESSION['_lb3_schema'] = 1;
        }
        if (($_SESSION['_lb3_day'] ?? '') !== date('Y-m-d')) {   // batas simpan & masa berlaku izin bergantung tanggal hari ini
            lb3_sync_all();
            $_SESSION['_lb3_day'] = date('Y-m-d');
        }
        return $ok = true;
    } catch (Throwable $e) {
        error_log('QHSES limbah B3 schema: ' . $e->getMessage());
        return $ok = false;
    }
}
function lb3_ready(): bool { return lb3_ensure_schema(); }

// ---------------------------------------------------------------- utilitas

function lb3_q(string $sql, array $p = []): array { $s = db()->prepare($sql); $s->execute($p); return $s->fetchAll(); }
function lb3_v(string $sql, array $p = []) { $s = db()->prepare($sql); $s->execute($p); return $s->fetchColumn(); }
/** Jumlah tanpa nol di belakang koma: 12,50 -> "12,5"; 1000,00 -> "1.000" */
function lb3_qty($v): string { return rtrim(rtrim(number_format((float)$v, 2, ',', '.'), '0'), ','); }
/** Angka tetap 2 desimal (tabel neraca) atau 3 desimal bila ton */
function lb3_num($v, int $dec = 2): string { return number_format((float)$v, $dec, ',', '.'); }
function lb3_add_days(string $date, int $days): ?string
{
    try { $d = new DateTime($date); $d->modify(($days >= 0 ? '+' : '') . $days . ' days'); return $d->format('Y-m-d'); }
    catch (Throwable $e) { return null; }
}
function lb3_char_text(array $c): string
{
    $o = [];
    foreach (LB3_CHARS as $k => $label) if (($c[$k] ?? '') === 'Ya') $o[] = $label;
    return implode(', ', $o);
}
/** Berat efektif (kg) dari jumlah + satuan: kg dan ton dikonversi otomatis; liter / m3 / pcs memakai berat yang diisi pengguna */
function lb3_eff_weight(array $d): ?float
{
    $u = (string)($d['unit'] ?? 'kg'); $q = (isset($d['quantity']) && $d['quantity'] !== '' && $d['quantity'] !== null) ? (float)$d['quantity'] : null;
    if ($u === 'kg') return $q;
    if ($u === 'ton') return $q === null ? null : round($q * 1000, 2);
    return (isset($d['weight_kg']) && $d['weight_kg'] !== '' && $d['weight_kg'] !== null) ? (float)$d['weight_kg'] : null;
}
function lb3_code_row(int $id): ?array { return lb3_q('SELECT * FROM lb3_codes WHERE id = ?', [$id])[0] ?? null; }
function lb3_scope_has(string $scope, string $code): bool
{
    $parts = preg_split('/[\s,;]+/', strtolower(trim($scope)), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    return in_array('*', $parts, true) || in_array(strtolower(trim($code)), $parts, true);
}
function lb3_period_range(string $type, int $year, ?string $s = null, ?string $e = null): array
{
    $m = ['Triwulan I' => ['01-01', '03-31'], 'Triwulan II' => ['04-01', '06-30'], 'Triwulan III' => ['07-01', '09-30'], 'Triwulan IV' => ['10-01', '12-31'],
          'Semester I' => ['01-01', '06-30'], 'Semester II' => ['07-01', '12-31'], 'Tahunan' => ['01-01', '12-31']];
    if (isset($m[$type])) return [sprintf('%04d-%s', $year, $m[$type][0]), sprintf('%04d-%s', $year, $m[$type][1])];
    return [$s ?: null, $e ?: null];
}
/** Periode laporan terakhir yang sudah berakhir: [jenis periode, tahun] menurut LB3_REPORT_PERIOD */
function lb3_last_period(): array
{
    $m = (int)date('n'); $y = (int)date('Y');
    if (lb3_report_semester()) { return $m <= 6 ? ['Semester II', $y - 1] : ['Semester I', $y]; }
    $q = intdiv($m - 1, 3);   // jumlah triwulan yang sudah selesai tahun ini
    if ($q === 0) { $y--; $q = 4; }
    return [['', 'Triwulan I', 'Triwulan II', 'Triwulan III', 'Triwulan IV'][$q], $y];
}

// ---------------------------------------------------------------- batas simpan

/** Batas simpan (hari) menurut PP 22/2021: [hari, dasar]. $entryRate = timbulan kg/hari pada entri (null = pakai estimasi kode). */
function lb3_limit_for(array $code, $entryRate): array
{
    $cat = (string)($code['hazard_cat'] ?? ''); $src = (string)($code['source_type'] ?? '');
    $rate = ($entryRate !== null && $entryRate !== '') ? (float)$entryRate
        : ((isset($code['est_daily_kg']) && $code['est_daily_kg'] !== null && $code['est_daily_kg'] !== '') ? (float)$code['est_daily_kg'] : null);
    if ($cat === 'Kategori 2' && $src === 'Sumber Spesifik Khusus') return [365, 'Kategori 2 sumber spesifik khusus: 365 hari'];
    if ($rate === null) return [90, 'Timbulan per hari belum diisi: dipakai batas terketat 90 hari'];
    if ($rate >= LB3_DAILY_KG) return [90, 'Timbulan ' . lb3_qty($rate) . ' kg/hari (≥ 50): 90 hari'];
    if ($cat === 'Kategori 1') return [180, 'Kategori 1, timbulan ' . lb3_qty($rate) . ' kg/hari (< 50): 180 hari'];
    if ($cat === 'Kategori 2') return [365, 'Kategori 2, timbulan ' . lb3_qty($rate) . ' kg/hari (< 50): 365 hari'];
    return [90, 'Kategori bahaya kode limbah belum diisi: dipakai batas 90 hari'];
}

function lb3_entry_status(float $remain, ?string $max, string $today): string
{
    if ($remain <= 0.005) return 'Sudah Dikelola';
    if (!$max) return 'Di TPS';
    if ($today > $max) return 'Melebihi Batas';
    if ($today >= date('Y-m-d', strtotime($max . ' -' . lb3_warn_days() . ' days'))) return 'Mendekati Batas';
    return 'Di TPS';
}

/**
 * Simulasi FIFO satu kode limbah sampai tanggal $asOf (termasuk): penyerahan mengurangi lot (entri masuk) tertua yang sudah ada.
 * Hasil: ['lots' => [entryId => ['entry' => baris, 'out' => kg, 'remain' => kg, 'allocs' => [[shipId, kg], ...]]], 'short' => kg penyerahan tanpa stok tercatat]
 */
function lb3_fifo(int $codeId, string $asOf): array
{
    $ent = lb3_q('SELECT id, waste_date, weight_kg, max_store_date FROM lb3_entries WHERE lb3_code_id = ? AND deleted_at IS NULL AND waste_date <= ? ORDER BY waste_date, id', [$codeId, $asOf]);
    $shp = lb3_q('SELECT id, ship_date, weight_kg FROM lb3_shipments WHERE lb3_code_id = ? AND deleted_at IS NULL AND ship_date <= ? ORDER BY ship_date, id', [$codeId, $asOf]);
    $ev = [];
    foreach ($ent as $r) $ev[] = [(string)$r['waste_date'], 0, (int)$r['id'], $r];
    foreach ($shp as $r) $ev[] = [(string)$r['ship_date'], 1, (int)$r['id'], $r];
    usort($ev, fn($a, $b) => [$a[0], $a[1], $a[2]] <=> [$b[0], $b[1], $b[2]]);   // di tanggal sama: masuk dulu, baru keluar
    $lots = []; $queue = []; $short = 0.0;
    foreach ($ev as [$d, $k, $id, $r]) {
        if ($k === 0) { $lots[$id] = ['entry' => $r, 'out' => 0.0, 'remain' => (float)$r['weight_kg'], 'allocs' => []]; $queue[] = $id; continue; }
        $need = (float)$r['weight_kg'];
        while ($need > 0.00001 && $queue) {
            $lid = $queue[0]; $take = min($lots[$lid]['remain'], $need);
            if ($take > 0) { $lots[$lid]['remain'] -= $take; $lots[$lid]['out'] += $take; $lots[$lid]['allocs'][] = [$id, $take]; $need -= $take; }
            if ($lots[$lid]['remain'] <= 0.00001) array_shift($queue);
        }
        if ($need > 0.00001) $short += $need;
    }
    return ['lots' => $lots, 'short' => $short];
}

/** Hitung ulang semua entri satu kode: snapshot kode, batas simpan, jumlah diserahkan, sisa, status */
function lb3_sync_code(int $codeId): void
{
    if ($codeId < 1) return;
    $code = lb3_code_row($codeId);
    if (!$code) return;
    $today = date('Y-m-d');
    $fifo = lb3_fifo($codeId, $today);
    $up = db()->prepare('UPDATE lb3_entries SET waste_name = ?, hazard_cat = ?, characteristics = ?, max_days = ?, max_store_date = ?, limit_basis = ?, out_kg = ?, remain_kg = ?, status = ? WHERE id = ?');
    foreach (lb3_q('SELECT id, waste_date, weight_kg, daily_rate_kg FROM lb3_entries WHERE lb3_code_id = ? AND deleted_at IS NULL', [$codeId]) as $e) {
        [$days, $basis] = lb3_limit_for($code, $e['daily_rate_kg']);
        $max = $e['waste_date'] ? lb3_add_days((string)$e['waste_date'], $days) : null;
        $lot = $fifo['lots'][(int)$e['id']] ?? null;
        $out = $lot ? $lot['out'] : 0.0; $remain = $lot ? $lot['remain'] : (float)$e['weight_kg'];
        $up->execute([$code['name'], $code['hazard_cat'], $code['char_text'] ?: lb3_char_text($code), $days, $max, $basis, round($out, 2), round(max(0, $remain), 2), lb3_entry_status($remain, $max, $today), (int)$e['id']]);
    }
    db()->prepare('UPDATE lb3_shipments SET waste_name = ? WHERE lb3_code_id = ? AND deleted_at IS NULL')->execute([$code['name'], $codeId]);
    db()->prepare('UPDATE lb3_codes SET short_kg = ? WHERE id = ?')->execute([round($fifo['short'], 2), $codeId]);   // penyerahan melebihi stok tercatat (cek integritas murah untuk dasbor)
}

// ---------------------------------------------------------------- izin pihak ketiga

function lb3_permit_status(?string $expiry): string
{
    if (!$expiry) return 'Berlaku';
    if ($expiry < date('Y-m-d')) return 'Kedaluwarsa';
    if ($expiry <= date('Y-m-d', strtotime('+' . lb3_permit_warn_days() . ' days'))) return 'Segera Kedaluwarsa';
    return 'Berlaku';
}

/** Status tiap izin & ringkasan izin pihak: dokumen terbaru per jenis dianggap berlaku sekarang; yang lebih lama dan sudah lewat = Digantikan */
function lb3_sync_partner(int $id): void
{
    if ($id < 1) return;
    $rows = lb3_q('SELECT id, doc_type, expiry_date FROM lb3_permits WHERE partner_id = ? AND deleted_at IS NULL ORDER BY doc_type, COALESCE(expiry_date, \'9999-12-31\') DESC, id DESC', [$id]);
    $up = db()->prepare('UPDATE lb3_permits SET status = ? WHERE id = ?');
    $seen = []; $worst = 0; $minExp = null; $rank = ['Berlaku' => 1, 'Segera Kedaluwarsa' => 2, 'Kedaluwarsa' => 3];
    foreach ($rows as $r) {
        $st = lb3_permit_status($r['expiry_date'] ?: null);
        if (isset($seen[$r['doc_type']])) { $up->execute([$st === 'Kedaluwarsa' ? 'Digantikan' : $st, (int)$r['id']]); continue; }
        $seen[$r['doc_type']] = true;
        $up->execute([$st, (int)$r['id']]);
        $worst = max($worst, $rank[$st]);
        if ($r['expiry_date'] && $st !== 'Kedaluwarsa' && ($minExp === null || $r['expiry_date'] < $minExp)) $minExp = $r['expiry_date'];
    }
    $label = !$rows ? 'Belum Ada Izin' : ($worst === 3 ? 'Kedaluwarsa' : ($worst === 2 ? 'Segera Kedaluwarsa' : 'Berlaku'));
    db()->prepare('UPDATE lb3_partners SET permit_status = ?, permit_expiry = ? WHERE id = ?')->execute([$label, $minExp, $id]);
}

/** Izin pihak pada tanggal tertentu untuk kode limbah: [dokumen yang kurang[], catatan dokumen yang dipakai[]] */
function lb3_check_party(int $partnerId, string $role, string $codeStr, string $date): array
{
    $rows = lb3_q('SELECT * FROM lb3_permits WHERE partner_id = ? AND deleted_at IS NULL', [$partnerId]);
    $miss = []; $notes = [];
    foreach (LB3_REQ[$role] ?? [] as $group) {
        $hit = null;
        foreach ($rows as $p) {
            if (!in_array($p['doc_type'], $group, true)) continue;
            if ($p['issue_date'] && $date < $p['issue_date']) continue;
            if ($p['expiry_date'] && $date > $p['expiry_date']) continue;
            if (!lb3_scope_has((string)$p['scope_codes'], $codeStr)) continue;
            $hit = $p; break;
        }
        if (!$hit) $miss[] = implode(' / ', $group);
        else $notes[] = $hit['doc_type'] . ' No. ' . $hit['doc_no'] . ($hit['expiry_date'] ? ' (s.d. ' . fdate($hit['expiry_date']) . ')' : '');
    }
    return [$miss, $notes];
}

/** Pemeriksaan izin untuk satu penyerahan: [galat per field, catatan snapshot] */
function lb3_check_shipment(array $d): array
{
    $err = []; $snap = [];
    $dest = (string)($d['dest_type'] ?? '');
    if ($dest === '' || $dest === 'Dikelola Sendiri') return [$err, $snap];
    $code = !empty($d['lb3_code_id']) ? lb3_code_row((int)$d['lb3_code_id']) : null;
    $date = (string)($d['ship_date'] ?? '');
    if (!$code || $date === '') return [$err, $snap];
    foreach ([['transporter_id', 'Pengangkut', 'Pengangkut'], ['receiver_id', $dest, 'Penerima (' . $dest . ')']] as [$f, $role, $label]) {
        $pid = (int)($d[$f] ?? 0);
        if (!$pid) continue;
        $name = (string)lb3_v('SELECT name FROM lb3_partners WHERE id = ?', [$pid]);
        [$miss, $notes] = lb3_check_party($pid, $role, (string)$code['code'], $date);
        if ($miss) $err[$f] = $name . ' belum punya dokumen berlaku pada ' . fdate($date) . ' yang mencakup kode ' . $code['code'] . ': ' . implode('; ', $miss) . '. Catat dulu di menu Izin Pengangkut / Pengolah / Pemanfaat (isi kolom kode limbah yang tercakup).';
        else $snap[] = $label . ' ' . $name . ': ' . implode('; ', $notes);
    }
    return [$err, $snap];
}

// ---------------------------------------------------------------- sinkronisasi

function lb3_sync_all(): void
{
    foreach (db()->query('SELECT id FROM lb3_codes WHERE deleted_at IS NULL')->fetchAll(PDO::FETCH_COLUMN) as $i) lb3_sync_code((int)$i);
    foreach (db()->query('SELECT id FROM lb3_partners WHERE deleted_at IS NULL')->fetchAll(PDO::FETCH_COLUMN) as $i) lb3_sync_partner((int)$i);
}

/** Dipanggil setelah data disimpan, dihapus, atau dipulihkan ($before = kondisi sebelum diubah, untuk kasus kode / pihak dipindah) */
function lb3_after_change(string $table, int $id, ?array $before = null): void
{
    if (!in_array($table, lb3_tables(), true) || !lb3_ensure_schema()) return;
    try {
        switch ($table) {
            case 'lb3_codes':
                lb3_sync_code($id);
                break;
            case 'lb3_entries': case 'lb3_shipments':
                $r = lb3_q("SELECT lb3_code_id FROM `$table` WHERE id = ?", [$id])[0] ?? [];
                foreach (array_unique(array_filter([(int)($r['lb3_code_id'] ?? 0), (int)($before['lb3_code_id'] ?? 0)])) as $i) lb3_sync_code($i);
                break;
            case 'lb3_permits':
                $r = lb3_q('SELECT partner_id FROM lb3_permits WHERE id = ?', [$id])[0] ?? [];
                foreach (array_unique(array_filter([(int)($r['partner_id'] ?? 0), (int)($before['partner_id'] ?? 0)])) as $i) lb3_sync_partner($i);
                break;
        }
    } catch (Throwable $e) { error_log('QHSES lb3_after_change: ' . $e->getMessage()); }
}

// ---------------------------------------------------------------- perhitungan sebelum simpan (hook_before_save)

function lb3_before_save(string $table, array &$d, ?int $id): void
{
    switch ($table) {
        case 'lb3_codes':
            $d['code'] = trim((string)($d['code'] ?? ''));
            $d['char_text'] = lb3_char_text($d);
            break;
        case 'lb3_partners':
            $d['name'] = trim((string)($d['name'] ?? ''));
            break;
        case 'lb3_permits':
            $d['status'] = lb3_permit_status(!empty($d['expiry_date']) ? (string)$d['expiry_date'] : null);   // dihitung ulang di lb3_sync_partner
            if (isset($d['scope_codes'])) $d['scope_codes'] = trim((string)$d['scope_codes']);
            break;
        case 'lb3_entries': case 'lb3_shipments':
            $d['weight_kg'] = lb3_eff_weight($d);
            $c = !empty($d['lb3_code_id']) ? lb3_code_row((int)$d['lb3_code_id']) : null;
            if ($c) {
                $d['waste_name'] = $c['name'];
                if ($table === 'lb3_entries') {
                    $d['hazard_cat'] = $c['hazard_cat']; $d['characteristics'] = $c['char_text'] ?: lb3_char_text($c);
                    [$days, $basis] = lb3_limit_for($c, $d['daily_rate_kg'] ?? null);
                    $d['max_days'] = $days; $d['limit_basis'] = $basis;
                    $d['max_store_date'] = !empty($d['waste_date']) ? lb3_add_days((string)$d['waste_date'], $days) : null;
                    $d['remain_kg'] = $d['weight_kg'] ?? null;   // dihitung ulang (FIFO) di lb3_after_change
                }
            }
            if ($table === 'lb3_shipments') {
                [, $snap] = lb3_check_shipment($d);
                $d['permit_snapshot'] = $snap ? implode("\n", $snap) : null;
            }
            break;
        case 'lb3_reports':
            [$s, $e] = lb3_period_range((string)($d['period_type'] ?? ''), (int)($d['rpt_year'] ?? 0), $d['period_start'] ?? null, $d['period_end'] ?? null);
            $d['period_start'] = $s; $d['period_end'] = $e;
            $d['due_date'] = $e ? lb3_add_days($e, lb3_report_due_days()) : null;
            break;
    }
}

// ---------------------------------------------------------------- aturan (validasi & hapus)

/** Pesan bila tanggal berada pada periode yang sudah Terkirim ke SIMPEL, atau null */
function lb3_lock_msg(?string $date, string $what): ?string
{
    if (!$date) return null;
    $r = lb3_q("SELECT code, period_type, rpt_year FROM lb3_reports WHERE deleted_at IS NULL AND status = 'Terkirim' AND period_start <= ? AND period_end >= ? LIMIT 1", [$date, $date])[0] ?? null;
    return $r ? sprintf('%s tanggal %s berada pada periode %s %d yang sudah berstatus Terkirim ke SIMPEL (laporan %s). Ubah status laporan itu menjadi Direvisi lebih dulu bila data memang harus dikoreksi, lalu laporkan ulang.',
        $what, fdate($date), $r['period_type'], $r['rpt_year'], $r['code']) : null;
}

/** Stok tercatat (kg) satu kode sampai tanggal tertentu: masuk dikurangi keluar */
function lb3_stock_kg(int $codeId, string $asOf, int $excludeShipId = 0): float
{
    return (float)lb3_v('SELECT COALESCE(SUM(weight_kg), 0) FROM lb3_entries WHERE lb3_code_id = ? AND deleted_at IS NULL AND waste_date <= ?', [$codeId, $asOf])
         - (float)lb3_v('SELECT COALESCE(SUM(weight_kg), 0) FROM lb3_shipments WHERE lb3_code_id = ? AND deleted_at IS NULL AND ship_date <= ? AND id <> ?', [$codeId, $asOf, $excludeShipId]);
}

/** Galat validasi sebelum simpan: [field => pesan] ('waste' = modul Pengelolaan Limbah lama) */
function lb3_validate(string $t, array $d, ?array $before): array
{
    $e = [];
    $blank = fn(string $k): bool => trim((string)($d[$k] ?? '')) === '';
    $bid = (int)($before['id'] ?? 0); $today = date('Y-m-d');
    switch ($t) {
        case 'waste':   // limbah B3 baru dicatat di Logbook Limbah B3 (data B3 lama tetap bisa diubah)
            if (($d['category'] ?? '') === 'B3' && (($before['category'] ?? '') !== 'B3'))
                $e['category'] = 'Limbah B3 dicatat di menu Logbook Limbah B3 (masuk TPS) dan Penyerahan & Manifes, bukan di sini. Menu ini untuk limbah Non-B3.';
            break;
        case 'lb3_codes':
            $code = trim((string)($d['code'] ?? ''));
            if (!preg_match('/^[AB]\d{3}(?:[a-d]|-\d{1,2})$/i', $code)) $e['code'] = 'Format kode limbah B3 tidak dikenal (contoh: A102d, B105d, B337-1).';
            elseif ((int)lb3_v('SELECT COUNT(*) FROM lb3_codes WHERE deleted_at IS NULL AND LOWER(code) = LOWER(?) AND id <> ?', [$code, $bid])) $e['code'] = 'Kode ' . $code . ' sudah terdaftar.';
            if (!array_filter(array_keys(LB3_CHARS), fn($k) => ($d[$k] ?? '') === 'Ya')) $e['ch_beracun'] = 'Pilih minimal satu karakteristik "Ya" (mudah meledak, menyala, reaktif, infeksius, korosif, atau beracun).';
            if (!$blank('est_daily_kg') && (float)$d['est_daily_kg'] < 0) $e['est_daily_kg'] = 'Estimasi timbulan tidak boleh negatif.';
            if (($d['status'] ?? '') === 'Nonaktif' && $bid && (float)lb3_v("SELECT COALESCE(SUM(remain_kg), 0) FROM lb3_entries WHERE lb3_code_id = ? AND deleted_at IS NULL", [$bid]) > 0)
                $e['status'] = 'Kode ini masih punya sisa limbah di TPS. Serahkan / catat penyerahannya dulu sebelum dinonaktifkan.';
            break;
        case 'lb3_permits':
            $ex = !$blank('expiry_date') && !$blank('issue_date') && (string)$d['expiry_date'] < (string)$d['issue_date'];
            if ($ex) $e['expiry_date'] = 'Tanggal berakhir tidak boleh sebelum tanggal terbit.';
            $own = in_array((string)($d['doc_type'] ?? ''), LB3_DOC_OWN, true);
            if (!$own && ($d['doc_type'] ?? '') !== 'Lainnya' && $blank('scope_codes')) $e['scope_codes'] = 'Isi kode limbah yang tercakup izin ini (pisahkan koma), atau * bila mencakup semua kode.';
            foreach (preg_split('/[\s,;]+/', trim((string)($d['scope_codes'] ?? '')), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $tok)
                if ($tok !== '*' && !preg_match('/^[AB]\d{3}(?:[a-d]|-\d{1,2})$/i', $tok)) { $e['scope_codes'] = 'Kode "' . $tok . '" tidak dikenal formatnya. Pisahkan dengan koma (contoh: A102d, B104d, B105d) atau tulis *.'; break; }
            break;
        case 'lb3_entries':
            if (!$blank('quantity') && (float)$d['quantity'] <= 0) $e['quantity'] = 'Jumlah harus lebih dari 0.';
            if (!empty($d['waste_date']) && (string)$d['waste_date'] > $today) $e['waste_date'] = 'Tanggal dihasilkan tidak boleh di masa depan.';
            if (!empty($d['waste_date']) && !empty($d['tps_in_date']) && (string)$d['tps_in_date'] < (string)$d['waste_date']) $e['tps_in_date'] = 'Tanggal masuk TPS tidak boleh sebelum tanggal dihasilkan.';
            if (in_array((string)($d['unit'] ?? ''), ['liter', 'm3', 'pcs'], true) && ($blank('weight_kg') || (float)$d['weight_kg'] <= 0))
                $e['weight_kg'] = 'Isi berat setara dalam kg (logbook dan neraca dihitung dalam kg / ton). Timbang atau pakai konversi yang Anda tetapkan.';
            if (!$blank('daily_rate_kg') && (float)$d['daily_rate_kg'] < 0) $e['daily_rate_kg'] = 'Timbulan per hari tidak boleh negatif.';
            if (!empty($d['lb3_code_id']) && (int)$d['lb3_code_id'] !== (int)($before['lb3_code_id'] ?? 0) && lb3_v('SELECT status FROM lb3_codes WHERE id = ?', [(int)$d['lb3_code_id']]) === 'Nonaktif')
                $e['lb3_code_id'] = 'Kode limbah ini Nonaktif. Pilih kode aktif atau aktifkan kembali kodenya.';
            if (!$e && ($m = lb3_lock_msg(!empty($d['waste_date']) ? (string)$d['waste_date'] : null, 'Entri limbah')) ) $e['waste_date'] = $m;
            if (!$e && $before && ($m = lb3_lock_msg(!empty($before['waste_date']) ? (string)$before['waste_date'] : null, 'Entri limbah'))) $e['waste_date'] = $m;
            break;
        case 'lb3_shipments':
            $third = !in_array((string)($d['dest_type'] ?? ''), ['', 'Dikelola Sendiri'], true);
            if (!$blank('quantity') && (float)$d['quantity'] <= 0) $e['quantity'] = 'Jumlah harus lebih dari 0.';
            if (!empty($d['ship_date']) && (string)$d['ship_date'] > $today) $e['ship_date'] = 'Tanggal penyerahan tidak boleh di masa depan. Catat setelah limbah benar-benar diserahkan.';
            if (in_array((string)($d['unit'] ?? ''), ['liter', 'm3', 'pcs'], true) && ($blank('weight_kg') || (float)$d['weight_kg'] <= 0))
                $e['weight_kg'] = 'Isi berat setara dalam kg sesuai timbangan / manifes.';
            if ($third) {
                if ($blank('transporter_id')) $e['transporter_id'] = 'Pengangkut wajib diisi untuk penyerahan ke pihak ketiga.';
                if ($blank('receiver_id')) $e['receiver_id'] = 'Penerima wajib diisi untuk penyerahan ke pihak ketiga.';
                if (($d['manifest_type'] ?? '') === 'Manifes Internal') $e['manifest_type'] = 'Manifes internal hanya untuk penyerahan di dalam perusahaan. Pakai Manifes Elektronik (Festronik) atau manifes kertas untuk pihak ketiga.';
            }
            foreach (['transporter_id', 'receiver_id'] as $f)
                if (!empty($d[$f]) && (int)$d[$f] !== (int)($before[$f] ?? 0) && lb3_v('SELECT status FROM lb3_partners WHERE id = ?', [(int)$d[$f]]) === 'Nonaktif') $e[$f] = 'Pihak ini Nonaktif. Pilih pihak aktif atau aktifkan kembali.';
            if (!$e) { [$perr] = lb3_check_shipment($d); $e += $perr; }
            $w = lb3_eff_weight($d);
            if (!$e && !empty($d['lb3_code_id']) && !empty($d['ship_date']) && $w !== null && $w > 0) {
                $stock = lb3_stock_kg((int)$d['lb3_code_id'], (string)$d['ship_date'], $bid);
                if ($w > $stock + 0.005)
                    $e['quantity'] = 'Stok tercatat kode ini sampai ' . fdate((string)$d['ship_date']) . ' hanya ' . lb3_qty(max(0, $stock)) . ' kg, padahal diserahkan ' . lb3_qty($w) . ' kg. Catat dulu limbah yang masuk TPS di menu Logbook Limbah B3 (Masuk TPS).';
            }
            if (!$e && ($m = lb3_lock_msg(!empty($d['ship_date']) ? (string)$d['ship_date'] : null, 'Penyerahan'))) $e['ship_date'] = $m;
            if (!$e && $before && ($m = lb3_lock_msg(!empty($before['ship_date']) ? (string)$before['ship_date'] : null, 'Penyerahan'))) $e['ship_date'] = $m;
            break;
        case 'lb3_reports':
            $type = (string)($d['period_type'] ?? ''); $yr = (int)($d['rpt_year'] ?? 0);
            [$s, $en] = lb3_period_range($type, $yr, $d['period_start'] ?? null, $d['period_end'] ?? null);
            if ($type === 'Khusus' && (!$s || !$en)) $e['period_start'] = 'Periode Khusus wajib diisi tanggal mulai dan tanggal akhir.';
            elseif ($s && $en && $en < $s) $e['period_end'] = 'Tanggal akhir tidak boleh sebelum tanggal mulai.';
            elseif ($type !== 'Khusus' && (int)lb3_v('SELECT COUNT(*) FROM lb3_reports WHERE deleted_at IS NULL AND period_type = ? AND rpt_year = ? AND id <> ?', [$type, $yr, $bid]))
                $e['period_type'] = 'Laporan ' . $type . ' ' . $yr . ' sudah ada.';
            if (($d['status'] ?? '') === 'Terkirim' && !$e) {
                if ($blank('submit_date')) $e['submit_date'] = 'Tanggal kirim wajib diisi bila status Terkirim.';
                if ($blank('receipt_no')) $e['receipt_no'] = 'Isi nomor / bukti tanda terima pengiriman dari SIMPEL.';
                if ($en && $en > $today) $e['period_end'] = 'Periode belum berakhir; laporan belum dapat ditandai Terkirim.';
                if (!$e && $s && $en) {
                    $bad = array_filter(lb3_readiness($s, $en), fn($x) => $x['lvl'] === 'red');
                    if ($bad) $e['status'] = 'Masih ada ' . count($bad) . ' masalah data pada periode ini. Selesaikan dulu (lihat Paket Pelaporan SIMPEL), baru tandai Terkirim.';
                }
            }
            break;
    }
    return $e;
}

/** Alasan data tidak boleh dihapus, atau null */
function lb3_delete_block(string $t, int $id): ?string
{
    if (!in_array($t, lb3_tables(), true)) return null;
    $n = fn(string $sql): int => (int)lb3_v($sql, [$id]);
    $row = lb3_q("SELECT * FROM `$t` WHERE id = ?", [$id])[0] ?? [];
    if ($t === 'lb3_codes' && ($n('SELECT COUNT(*) FROM lb3_entries WHERE lb3_code_id = ? AND deleted_at IS NULL') || $n('SELECT COUNT(*) FROM lb3_shipments WHERE lb3_code_id = ? AND deleted_at IS NULL')))
        return 'Kode ini sudah dipakai di logbook sehingga tidak dapat dihapus (jejak audit). Ubah statusnya menjadi Nonaktif.';
    if ($t === 'lb3_partners') {
        if (($row['name'] ?? '') === LB3_SELF) return 'Data perusahaan sendiri dipakai untuk dokumen TPS dan tidak dapat dihapus.';
        $used = (int)lb3_v('SELECT COUNT(*) FROM lb3_permits WHERE partner_id = ? AND deleted_at IS NULL', [$id])
              + (int)lb3_v('SELECT COUNT(*) FROM lb3_shipments WHERE (transporter_id = ? OR receiver_id = ?) AND deleted_at IS NULL', [$id, $id]);
        if ($used > 0)
            return 'Pihak ini sudah punya izin atau riwayat penyerahan sehingga tidak dapat dihapus (jejak audit). Ubah statusnya menjadi Nonaktif.';
    }
    if ($t === 'lb3_entries' && ($m = lb3_lock_msg(!empty($row['waste_date']) ? (string)$row['waste_date'] : null, 'Entri limbah'))) return $m;
    if ($t === 'lb3_shipments' && ($m = lb3_lock_msg(!empty($row['ship_date']) ? (string)$row['ship_date'] : null, 'Penyerahan'))) return $m;
    if ($t === 'lb3_reports' && ($row['status'] ?? '') === 'Terkirim') return 'Laporan yang sudah Terkirim tidak dapat dihapus. Ubah statusnya menjadi Direvisi bila perlu dikoreksi.';
    return null;
}

// ---------------------------------------------------------------- neraca & logbook

/** Neraca per kode limbah untuk periode [$from, $to] (kg): saldo awal, dihasilkan, diserahkan per tujuan, sisa akhir, belum terkelola */
function lb3_neraca(string $from, string $to): array
{
    $sum = function (string $sql, array $p): array { $o = []; foreach (lb3_q($sql, $p) as $r) $o[(int)$r['k']] = (float)$r['w']; return $o; };
    $inB  = $sum('SELECT lb3_code_id AS k, SUM(weight_kg) AS w FROM lb3_entries WHERE deleted_at IS NULL AND waste_date < ? GROUP BY lb3_code_id', [$from]);
    $outB = $sum('SELECT lb3_code_id AS k, SUM(weight_kg) AS w FROM lb3_shipments WHERE deleted_at IS NULL AND ship_date < ? GROUP BY lb3_code_id', [$from]);
    $gen  = $sum('SELECT lb3_code_id AS k, SUM(weight_kg) AS w FROM lb3_entries WHERE deleted_at IS NULL AND waste_date BETWEEN ? AND ? GROUP BY lb3_code_id', [$from, $to]);
    $dest = [];
    foreach (lb3_q('SELECT lb3_code_id AS k, dest_type, SUM(weight_kg) AS w FROM lb3_shipments WHERE deleted_at IS NULL AND ship_date BETWEEN ? AND ? GROUP BY lb3_code_id, dest_type', [$from, $to]) as $r)
        $dest[(int)$r['k']][(string)$r['dest_type']] = (float)$r['w'];
    $tot = ['open' => 0.0, 'gen' => 0.0, 'out' => array_fill_keys(LB3_DEST, 0.0), 'out_sum' => 0.0, 'close' => 0.0, 'unmanaged' => 0.0];
    $rows = [];
    foreach (lb3_q('SELECT id, code, name, hazard_cat, source_type FROM lb3_codes WHERE deleted_at IS NULL ORDER BY code, id') as $c) {
        $id = (int)$c['id'];
        $open = ($inB[$id] ?? 0.0) - ($outB[$id] ?? 0.0); $g = $gen[$id] ?? 0.0;
        $out = array_fill_keys(LB3_DEST, 0.0); foreach ($dest[$id] ?? [] as $k => $w) $out[$k] = ($out[$k] ?? 0.0) + $w;
        $outSum = array_sum($out);
        if (abs($open) < 0.005 && $g < 0.005 && $outSum < 0.005) continue;
        $close = $open + $g - $outSum;
        $fifo = lb3_fifo($id, $to); $unm = 0.0;
        foreach ($fifo['lots'] as $l) if ($l['remain'] > 0.005 && !empty($l['entry']['max_store_date']) && $l['entry']['max_store_date'] < $to) $unm += $l['remain'];
        $rows[] = ['code' => $c, 'open' => $open, 'gen' => $g, 'out' => $out, 'out_sum' => $outSum, 'close' => $close, 'unmanaged' => $unm, 'short' => $fifo['short']];
        $tot['open'] += $open; $tot['gen'] += $g; $tot['out_sum'] += $outSum; $tot['close'] += $close; $tot['unmanaged'] += $unm;
        foreach ($out as $k => $w) $tot['out'][$k] += $w;
    }
    return ['from' => $from, 'to' => $to, 'rows' => $rows, 'tot' => $tot];
}

/** Logbook kronologis per kode (format Lampiran IX Permen LHK 6/2021: masuk, keluar, sisa) */
function lb3_logbook(string $from, string $to, int $codeId = 0): array
{
    $out = [];
    foreach (lb3_q('SELECT * FROM lb3_codes WHERE deleted_at IS NULL' . ($codeId ? ' AND id = ' . (int)$codeId : '') . ' ORDER BY code, id') as $c) {
        $id = (int)$c['id'];
        $open = (float)lb3_v('SELECT COALESCE(SUM(weight_kg), 0) FROM lb3_entries WHERE lb3_code_id = ? AND deleted_at IS NULL AND waste_date < ?', [$id, $from])
              - (float)lb3_v('SELECT COALESCE(SUM(weight_kg), 0) FROM lb3_shipments WHERE lb3_code_id = ? AND deleted_at IS NULL AND ship_date < ?', [$id, $from]);
        $ent = lb3_q('SELECT e.*, d.name AS dept_name FROM lb3_entries e LEFT JOIN departments d ON d.id = e.department_id WHERE e.lb3_code_id = ? AND e.deleted_at IS NULL AND e.waste_date BETWEEN ? AND ?', [$id, $from, $to]);
        $shp = lb3_q('SELECT s.*, t.name AS trans_name, r.name AS recv_name FROM lb3_shipments s LEFT JOIN lb3_partners t ON t.id = s.transporter_id LEFT JOIN lb3_partners r ON r.id = s.receiver_id
            WHERE s.lb3_code_id = ? AND s.deleted_at IS NULL AND s.ship_date BETWEEN ? AND ?', [$id, $from, $to]);
        if (!$ent && !$shp && abs($open) < 0.005) continue;
        $ev = [];
        foreach ($ent as $r) $ev[] = ['d' => (string)$r['waste_date'], 'k' => 0, 'id' => (int)$r['id'], 'r' => $r];
        foreach ($shp as $r) $ev[] = ['d' => (string)$r['ship_date'], 'k' => 1, 'id' => (int)$r['id'], 'r' => $r];
        usort($ev, fn($a, $b) => [$a['d'], $a['k'], $a['id']] <=> [$b['d'], $b['k'], $b['id']]);
        $bal = $open;
        foreach ($ev as &$x) { $bal += $x['k'] === 0 ? (float)$x['r']['weight_kg'] : -(float)$x['r']['weight_kg']; $x['bal'] = $bal; }
        unset($x);
        $out[] = ['code' => $c, 'open' => $open, 'ev' => $ev, 'close' => $bal];
    }
    return $out;
}

// ---------------------------------------------------------------- kesiapan pelaporan SIMPEL

/** Periksa kelengkapan data satu periode: [['lvl' => 'red'|'amber', 'msg' => ..., 'href' => ...], ...]. 'red' = harus diperbaiki sebelum dilaporkan. */
function lb3_readiness(string $from, string $to): array
{
    $o = [];
    $add = function (string $lvl, string $msg, string $href = '') use (&$o) { $o[] = ['lvl' => $lvl, 'msg' => $msg, 'href' => $href]; };
    $n = fn(string $sql, array $p): int => (int)lb3_v($sql, $p);

    $c = $n('SELECT COUNT(*) FROM lb3_entries WHERE deleted_at IS NULL AND waste_date BETWEEN ? AND ? AND (lb3_code_id IS NULL OR weight_kg IS NULL OR weight_kg <= 0)', [$from, $to]);
    if ($c) $add('red', $c . ' entri Masuk TPS belum punya kode limbah atau berat (kg).', 'module.php?m=lb3_entries');
    $c = $n("SELECT COUNT(*) FROM lb3_shipments WHERE deleted_at IS NULL AND ship_date BETWEEN ? AND ? AND (manifest_no IS NULL OR manifest_no = '')", [$from, $to]);
    if ($c) $add('red', $c . ' penyerahan belum punya nomor dokumen / manifes.', 'module.php?m=lb3_shipments');
    $c = $n("SELECT COUNT(*) FROM lb3_shipments WHERE deleted_at IS NULL AND ship_date BETWEEN ? AND ? AND dest_type <> 'Dikelola Sendiri' AND (permit_snapshot IS NULL OR permit_snapshot = '')", [$from, $to]);
    if ($c) $add('red', $c . ' penyerahan ke pihak ketiga tanpa catatan izin pengangkut / penerima (simpan ulang data tersebut).', 'module.php?m=lb3_shipments');
    $c = $n("SELECT COUNT(*) FROM lb3_shipments WHERE deleted_at IS NULL AND ship_date BETWEEN ? AND ? AND dest_type <> 'Dikelola Sendiri' AND manifest_type <> 'Manifes Elektronik (Festronik)'", [$from, $to]);
    if ($c) $add('amber', $c . ' penyerahan ke pihak ketiga tidak memakai Manifes Elektronik (Festronik). Pastikan pengecualiannya memang berlaku dan nomor dokumennya sah.', 'module.php?m=lb3_shipments');
    foreach (lb3_q('SELECT id, code FROM lb3_codes WHERE deleted_at IS NULL') as $cd) {
        $f = lb3_fifo((int)$cd['id'], $to);
        if ($f['short'] > 0.005) $add('red', 'Kode ' . $cd['code'] . ': penyerahan melebihi stok tercatat ' . lb3_qty($f['short']) . ' kg. Lengkapi entri Masuk TPS yang belum dicatat.', 'limbah_logbook.php?from=' . $from . '&to=' . $to . '&c=' . (int)$cd['id']);
    }
    $nr = lb3_neraca($from, $to);
    if ($nr['tot']['unmanaged'] > 0.005) $add('amber', 'Ada ' . lb3_qty($nr['tot']['unmanaged']) . ' kg limbah yang disimpan melebihi batas waktu pada akhir periode (kolom "belum terkelola" neraca). Siapkan penjelasan dan segera serahkan ke pihak berizin.', 'limbah.php#batas');
    $c = $n("SELECT COUNT(*) FROM lb3_entries e JOIN lb3_codes c ON c.id = e.lb3_code_id WHERE e.deleted_at IS NULL AND e.waste_date BETWEEN ? AND ? AND e.daily_rate_kg IS NULL AND c.est_daily_kg IS NULL", [$from, $to]);
    if ($c) $add('amber', $c . ' entri memakai batas simpan 90 hari karena estimasi timbulan per hari belum diisi pada kode limbah maupun entri. Isi estimasi dari rincian teknis agar batas simpan akurat.', 'module.php?m=lb3_codes');
    $own = $n("SELECT COUNT(*) FROM lb3_permits p JOIN lb3_partners t ON t.id = p.partner_id WHERE p.deleted_at IS NULL AND t.name = ? AND p.doc_type IN ('" . implode("','", array_map(fn($x) => str_replace("'", "''", $x), LB3_DOC_OWN)) . "') AND (p.expiry_date IS NULL OR p.expiry_date >= ?)", [LB3_SELF, $to]);
    if (!$own) $add('amber', 'Belum ada dokumen TPS milik sendiri (rincian / persetujuan teknis penyimpanan atau SLO) yang berlaku pada akhir periode. Catat di menu Izin Pengangkut / Pengolah / Pemanfaat pada pihak "' . LB3_SELF . '".', 'module.php?m=lb3_permits');
    if (!$n('SELECT COUNT(*) FROM lb3_entries WHERE deleted_at IS NULL AND waste_date BETWEEN ? AND ?', [$from, $to]) && !$n('SELECT COUNT(*) FROM lb3_shipments WHERE deleted_at IS NULL AND ship_date BETWEEN ? AND ?', [$from, $to]))
        $add('amber', 'Tidak ada catatan masuk maupun penyerahan limbah B3 pada periode ini. Bila memang nihil, laporkan sebagai nihil di SIMPEL.', 'module.php?m=lb3_entries');
    return $o;
}

// ---------------------------------------------------------------- ekspor CSV

function lb3_csv_cell($v): string
{
    $s = (string)$v;
    return ($s !== '' && preg_match('/^[=+\-@\t\r]/', $s) && !preg_match('/^-?[\d.,]+$/', $s)) ? "'" . $s : $s;   // cegah injeksi rumus Excel
}
/** Kirim CSV (titik koma, UTF-8 ber-BOM agar terbaca benar di Excel Indonesia) lalu berhenti */
function lb3_csv(string $filename, array $header, array $rows): void
{
    while (ob_get_level()) ob_end_clean();
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9._-]+/', '_', $filename) . '"');
    header('X-Content-Type-Options: nosniff'); header('Cache-Control: private, no-store');
    $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF");
    fputcsv($o, array_map('lb3_csv_cell', $header), ';');
    foreach ($rows as $r) fputcsv($o, array_map('lb3_csv_cell', $r), ';');
    fclose($o); exit;
}
/** Angka untuk CSV: koma desimal, tanpa pemisah ribuan */
function lb3_csv_n($v, int $dec = 2): string { return number_format((float)$v, $dec, ',', ''); }

// ---------------------------------------------------------------- dashboard & pengingat

/** Ada data limbah tetapi laporan periode terakhir yang sudah berakhir belum berstatus Terkirim? */
function lb3_report_missing(): bool
{
    if (!(int)lb3_v('SELECT COUNT(*) FROM lb3_entries WHERE deleted_at IS NULL')) return false;
    [$pt, $py] = lb3_last_period();
    return !(int)lb3_v("SELECT COUNT(*) FROM lb3_reports WHERE deleted_at IS NULL AND period_type = ? AND rpt_year = ? AND status = 'Terkirim'", [$pt, $py]);
}

function lb3_stats(): array
{
    if (!lb3_ensure_schema()) return [];
    $one = fn(string $sql, array $p = []): float => (float)lb3_v($sql, $p);
    $ym = date('Y-m');
    [$pt, $py] = lb3_last_period();
    return [
        'stock_kg'  => $one('SELECT COALESCE(SUM(remain_kg), 0) FROM lb3_entries WHERE deleted_at IS NULL'),
        'in_month'  => $one('SELECT COALESCE(SUM(weight_kg), 0) FROM lb3_entries WHERE deleted_at IS NULL AND DATE_FORMAT(waste_date, \'%Y-%m\') = ?', [$ym]),
        'out_month' => $one('SELECT COALESCE(SUM(weight_kg), 0) FROM lb3_shipments WHERE deleted_at IS NULL AND DATE_FORMAT(ship_date, \'%Y-%m\') = ?', [$ym]),
        'over'      => (int)$one("SELECT COUNT(*) FROM lb3_entries WHERE deleted_at IS NULL AND status = 'Melebihi Batas'"),
        'over_kg'   => $one("SELECT COALESCE(SUM(remain_kg), 0) FROM lb3_entries WHERE deleted_at IS NULL AND status = 'Melebihi Batas'"),
        'near'      => (int)$one("SELECT COUNT(*) FROM lb3_entries WHERE deleted_at IS NULL AND status = 'Mendekati Batas'"),
        'permit_bad'  => (int)$one("SELECT COUNT(*) FROM lb3_partners WHERE deleted_at IS NULL AND status = 'Aktif' AND permit_status = 'Kedaluwarsa'"),
        'permit_soon' => (int)$one("SELECT COUNT(*) FROM lb3_partners WHERE deleted_at IS NULL AND status = 'Aktif' AND permit_status = 'Segera Kedaluwarsa'"),
        'permit_none' => (int)$one("SELECT COUNT(*) FROM lb3_partners WHERE deleted_at IS NULL AND status = 'Aktif' AND permit_status = 'Belum Ada Izin' AND name <> ?", [LB3_SELF]),
        'rpt_late'  => (int)$one("SELECT COUNT(*) FROM lb3_reports WHERE deleted_at IS NULL AND status <> 'Terkirim' AND due_date IS NOT NULL AND due_date < ?", [date('Y-m-d')]),
        'rpt_missing' => lb3_report_missing() ? 1 : 0, 'rpt_period' => $pt . ' ' . $py,
        'integrity' => (int)$one('SELECT COUNT(*) FROM lb3_codes WHERE deleted_at IS NULL AND short_kg > 0.005'),
        'codes'     => (int)$one("SELECT COUNT(*) FROM lb3_codes WHERE deleted_at IS NULL AND status = 'Aktif'"),
        'warn_days' => lb3_warn_days(),
    ];
}

/** Data Papan Limbah B3 */
function lb3_overview(): array
{
    return [
        'limit' => lb3_q("SELECT e.id, e.code, e.waste_name, e.waste_date, e.max_store_date, e.remain_kg, e.status, e.max_days, c.code AS lb3_code
            FROM lb3_entries e LEFT JOIN lb3_codes c ON c.id = e.lb3_code_id
            WHERE e.deleted_at IS NULL AND e.status IN ('Melebihi Batas', 'Mendekati Batas')
            ORDER BY FIELD(e.status, 'Melebihi Batas', 'Mendekati Batas'), e.max_store_date, e.id"),
        'stock' => lb3_q("SELECT c.id, c.code, c.name, c.hazard_cat, SUM(e.remain_kg) AS remain, MIN(CASE WHEN e.remain_kg > 0 THEN e.max_store_date END) AS earliest
            FROM lb3_codes c JOIN lb3_entries e ON e.lb3_code_id = c.id AND e.deleted_at IS NULL
            WHERE c.deleted_at IS NULL GROUP BY c.id, c.code, c.name, c.hazard_cat HAVING SUM(e.remain_kg) > 0 ORDER BY c.code"),
        'permits' => lb3_q("SELECT id, code, name, permit_status, permit_expiry FROM lb3_partners
            WHERE deleted_at IS NULL AND status = 'Aktif' AND permit_status IN ('Kedaluwarsa', 'Segera Kedaluwarsa', 'Belum Ada Izin') AND (name <> ? OR permit_status <> 'Belum Ada Izin')
            ORDER BY FIELD(permit_status, 'Kedaluwarsa', 'Belum Ada Izin', 'Segera Kedaluwarsa'), permit_expiry", [LB3_SELF]),
        'reports' => lb3_q("SELECT id, code, period_type, rpt_year, period_start, period_end, due_date, status, receipt_no FROM lb3_reports WHERE deleted_at IS NULL ORDER BY period_end DESC, id DESC LIMIT 6"),
        'short' => array_map(fn($r) => ['id' => (int)$r['id'], 'code' => $r['code'], 'short' => (float)$r['short_kg']],
            lb3_q('SELECT id, code, short_kg FROM lb3_codes WHERE deleted_at IS NULL AND short_kg > 0.005 ORDER BY code')),
    ];
}

/** Pengingat untuk dashboard (format sama dengan reminders() di bootstrap.php) */
function lb3_reminders(): array
{
    if (!can_write() || !lb3_ensure_schema()) return [];
    $out = [];
    try {
        foreach (lb3_q("SELECT e.code, e.waste_name, e.max_store_date, e.remain_kg, e.status FROM lb3_entries e WHERE e.deleted_at IS NULL AND e.status IN ('Melebihi Batas', 'Mendekati Batas')") as $r) {
            $nm = $r['waste_name'] . ' · sisa ' . lb3_qty($r['remain_kg']) . ' kg';
            if ($r['status'] === 'Melebihi Batas') $out[] = ['lvl' => 'red', 'title' => 'Limbah B3 melebihi batas simpan · ' . $r['code'], 'sub' => $nm . ': serahkan ke pihak berizin sekarang', 'date' => $r['max_store_date'], 'href' => 'limbah.php#batas'];
            else $out[] = ['lvl' => 'amber', 'title' => 'Limbah B3 mendekati batas simpan · ' . $r['code'], 'sub' => $nm . ': jadwalkan pengangkutan', 'date' => $r['max_store_date'], 'href' => 'limbah.php#batas'];
        }
        foreach (lb3_q("SELECT id, name, permit_status, permit_expiry FROM lb3_partners WHERE deleted_at IS NULL AND status = 'Aktif' AND permit_status IN ('Kedaluwarsa', 'Segera Kedaluwarsa')") as $r)
            $out[] = $r['permit_status'] === 'Kedaluwarsa'
                ? ['lvl' => 'red', 'title' => 'Izin pengelola limbah B3 kedaluwarsa · ' . $r['name'], 'sub' => 'Jangan serahkan limbah sebelum izin diperbarui', 'date' => $r['permit_expiry'], 'href' => 'limbah.php#izin']
                : ['lvl' => 'amber', 'title' => 'Izin pengelola limbah B3 segera berakhir · ' . $r['name'], 'sub' => 'Minta salinan izin perpanjangan', 'date' => $r['permit_expiry'], 'href' => 'limbah.php#izin'];
        foreach (lb3_q("SELECT code, period_type, rpt_year, due_date FROM lb3_reports WHERE deleted_at IS NULL AND status <> 'Terkirim' AND due_date IS NOT NULL AND due_date < ?", [date('Y-m-d')]) as $r)
            $out[] = ['lvl' => 'red', 'title' => 'Laporan SIMPEL terlambat · ' . $r['period_type'] . ' ' . $r['rpt_year'], 'sub' => 'Batas kirim internal ' . fdate($r['due_date']) . ': kirim lalu catat nomor tanda terima', 'date' => $r['due_date'], 'href' => 'module.php?m=lb3_reports'];
        if (lb3_report_missing()) {
            [$pt, $py] = lb3_last_period(); [, $pe] = lb3_period_range($pt, $py);
            $due = $pe ? lb3_add_days($pe, lb3_report_due_days()) : null;
            $out[] = ['lvl' => ($due && date('Y-m-d') > $due) ? 'red' : 'amber', 'title' => 'Laporan SIMPEL belum dikirim · ' . $pt . ' ' . $py, 'sub' => 'Susun logbook & neraca lewat Paket Pelaporan SIMPEL, kirim, lalu catat bukti kirimnya', 'date' => $due, 'href' => 'limbah_simpel.php'];
        }
        foreach (lb3_q('SELECT id, code, short_kg FROM lb3_codes WHERE deleted_at IS NULL AND short_kg > 0.005') as $s)
            $out[] = ['lvl' => 'red', 'title' => 'Penyerahan melebihi stok tercatat · ' . $s['code'], 'sub' => lb3_qty($s['short_kg']) . ' kg tanpa entri Masuk TPS: lengkapi logbook', 'date' => null, 'href' => 'limbah_logbook.php?c=' . (int)$s['id']];
    } catch (Throwable $e) { error_log('QHSES lb3_reminders: ' . $e->getMessage()); }
    return $out;
}

// ---------------------------------------------------------------- bantuan halaman

/** Rentang tanggal dari ?from=&to= (divalidasi); bawaan: 1 Januari tahun ini s.d. hari ini */
function lb3_get_range(): array
{
    $ok = fn($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v) !== false;
    $from = $ok($_GET['from'] ?? null) ? $_GET['from'] : date('Y-01-01');
    $to   = $ok($_GET['to'] ?? null) ? $_GET['to'] : date('Y-m-d');
    if ($to < $from) [$from, $to] = [$to, $from];
    return [$from, $to];
}
/** Kop cetak: logo + perusahaan + judul dokumen + rentang */
function lb3_print_head(string $title, string $from, string $to): void
{ ?>
<div class="print-only print-head">
  <div class="ph-brand"><?= brand_logo_html('ph') ?><div><b><?= e(mb_strtoupper(brand_company())) ?></b><span><?= e(brand()['system']) ?></span></div></div>
  <div class="ph-title"><span><?= e($title) ?></span><b><?= e(fdate($from)) ?> – <?= e(fdate($to)) ?></b></div>
</div>
<?php }
function lb3_range_form(string $from, string $to, array $extra = []): void
{ ?>
<form method="get" class="no-print card pad" style="margin-bottom:16px;display:flex;gap:14px;flex-wrap:wrap;align-items:end">
  <label>Dari<input type="date" name="from" value="<?= e($from) ?>"></label>
  <label>Sampai<input type="date" name="to" value="<?= e($to) ?>"></label>
  <?php foreach ($extra as $html) echo $html; ?>
  <button class="btn sm">Terapkan</button>
</form>
<?php }
