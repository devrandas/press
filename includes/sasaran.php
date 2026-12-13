<?php
/**
 * Sasaran & Target HSE (ISO 45001 / 14001 / 9001 klausul 6.2, SMK3) dan Tinjauan Manajemen (klausul 9.3).
 *
 * Modul-modul CRUD-nya didefinisikan di modules.json (mesin generik, jejak audit, hapus lunak):
 *   objectives          Sasaran & Target tahunan (indikator otomatis dari data modul lain, atau manual)
 *   objective_progress  Capaian manual per periode (untuk sasaran manual, atau pengganti bila data otomatis tidak ada)
 *   management_reviews  Tinjauan Manajemen (header + masukan naratif; alur status dan pengesahan di tinjauan_view.php)
 *   review_actions      Keputusan & tindak lanjut hasil tinjauan
 *
 * File ini berisi hal-hal di luar CRUD:
 *  - skema (dibuat otomatis saat login pertama setelah pembaruan, atau jalankan migrate_sasaran.sql)
 *  - registri indikator otomatis: capaian dihitung langsung dari data insiden, CAPA, audit, mutu, kontraktor, dsb.
 *  - penilaian capaian vs target (Tercapai / Dalam Jalur / Perlu Perhatian / Tidak Tercapai)
 *  - validasi, pencegahan hapus, pengingat dan ringkasan dasbor
 * Bahan tinjauan manajemen, alur pengesahan, dan laporan direksi ada di tinjauan.php.
 */

const SASARAN_MANUAL = 'Manual (isi capaian sendiri)';
const SASARAN_CATEGORIES = ['K3 - Lagging', 'K3 - Leading', 'Kesehatan Kerja', 'Lingkungan', 'Mutu', 'Kontraktor & Tamu', 'Kepatuhan', 'Lainnya'];
const SASARAN_STANDARDS = ['ISO 45001', 'ISO 14001', 'ISO 9001', 'SMK3', 'Terintegrasi'];
const SASARAN_DIRS = ['Lebih rendah lebih baik', 'Lebih tinggi lebih baik'];
const SASARAN_STATUSES = ['Aktif', 'Selesai', 'Dibatalkan'];
const TM_STATUSES = ['Direncanakan', 'Dilaksanakan', 'Disahkan'];
const TM_ACTION_CATS = ['Peningkatan', 'Sumber Daya', 'Perubahan Sistem', 'Sasaran & Target', 'Kepatuhan', 'Lainnya'];
const TM_ACTION_STATUSES = ['Open', 'Progress', 'Selesai', 'Terlambat', 'Dibatalkan'];

/** Tabel modul ini */
function sasaran_tables(): array
{
    return ['objectives', 'objective_progress', 'management_reviews', 'review_actions'];
}

/** Pernyataan CREATE TABLE IF NOT EXISTS, berurutan menurut ketergantungan kunci asing */
function sasaran_ddl(): array
{
    $s = [];
    $s[] = <<<'SQL'
CREATE TABLE IF NOT EXISTS `objectives` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(190) NULL,
  `obj_year` INT NULL,
  `title` VARCHAR(255) NULL,
  `category` VARCHAR(60) NULL,
  `standard` VARCHAR(60) NULL,
  `metric` VARCHAR(120) NULL,
  `unit` VARCHAR(60) NULL,
  `direction` VARCHAR(40) NULL,
  `target` DECIMAL(12,2) NULL,
  `owner_id` INT NULL,
  `department_id` INT NULL,
  `program` TEXT NULL,
  `status` VARCHAR(30) NULL DEFAULT 'Aktif',
  `notes` TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT NULL,
  KEY `k_deleted_at` (`deleted_at`),
  KEY `k_obj_year` (`obj_year`),
  CONSTRAINT fk_obj_owner FOREIGN KEY (`owner_id`) REFERENCES `employees`(id) ON DELETE SET NULL,
  CONSTRAINT fk_obj_department FOREIGN KEY (`department_id`) REFERENCES `departments`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SQL;
    $s[] = <<<'SQL'
CREATE TABLE IF NOT EXISTS `objective_progress` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `objective_id` INT NULL,
  `period` CHAR(7) NULL,
  `actual` DECIMAL(12,2) NULL,
  `notes` TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT NULL,
  KEY `k_deleted_at` (`deleted_at`),
  KEY `k_op_objective` (`objective_id`, `period`),
  CONSTRAINT fk_op_objective FOREIGN KEY (`objective_id`) REFERENCES `objectives`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SQL;
    $s[] = <<<'SQL'
CREATE TABLE IF NOT EXISTS `management_reviews` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(190) NULL,
  `title` VARCHAR(255) NULL,
  `review_year` INT NULL,
  `period_start` DATE NULL,
  `period_end` DATE NULL,
  `review_date` DATE NULL,
  `location` VARCHAR(190) NULL,
  `chair_id` INT NULL,
  `standards` VARCHAR(190) NULL,
  `attendees` TEXT NULL,
  `in_context` TEXT NULL,
  `in_consultation` TEXT NULL,
  `in_resources` TEXT NULL,
  `in_customer` TEXT NULL,
  `in_opportunities` TEXT NULL,
  `out_conclusion` TEXT NULL,
  `out_improvement` TEXT NULL,
  `out_changes` TEXT NULL,
  `out_resources` TEXT NULL,
  `status` VARCHAR(30) NULL DEFAULT 'Direncanakan',
  `snapshot` MEDIUMTEXT NULL,
  `snapshot_at` DATETIME NULL,
  `finished_at` DATETIME NULL,
  `finished_by_id` INT NULL,
  `finished_by` VARCHAR(150) NULL,
  `approved_at` DATETIME NULL,
  `approved_by_id` INT NULL,
  `approved_by` VARCHAR(150) NULL,
  `approval_note` VARCHAR(500) NULL,
  `content_hash` CHAR(64) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT NULL,
  KEY `k_deleted_at` (`deleted_at`),
  KEY `k_mr_year` (`review_year`),
  CONSTRAINT fk_mr_chair FOREIGN KEY (`chair_id`) REFERENCES `employees`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SQL;
    $s[] = <<<'SQL'
CREATE TABLE IF NOT EXISTS `review_actions` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(190) NULL,
  `review_id` INT NULL,
  `decision` TEXT NULL,
  `category` VARCHAR(60) NULL,
  `pic_id` INT NULL,
  `due_date` DATE NULL,
  `capa_id` INT NULL,
  `completed_date` DATE NULL,
  `status` VARCHAR(30) NULL DEFAULT 'Open',
  `notes` TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT NULL,
  KEY `k_deleted_at` (`deleted_at`),
  KEY `k_ra_review` (`review_id`),
  CONSTRAINT fk_ra_review FOREIGN KEY (`review_id`) REFERENCES `management_reviews`(id) ON DELETE SET NULL,
  CONSTRAINT fk_ra_pic FOREIGN KEY (`pic_id`) REFERENCES `employees`(id) ON DELETE SET NULL,
  CONSTRAINT fk_ra_capa FOREIGN KEY (`capa_id`) REFERENCES `capa`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SQL;
    return $s;
}

/** Tabel siap? Membuat tabel bila belum ada (butuh hak CREATE). Kegagalan tidak memblokir aplikasi. */
function sasaran_ensure_schema(): bool
{
    static $ok = null;
    if ($ok !== null) return $ok;
    try {
        if (empty($_SESSION['_sasaran_schema'])) {
            foreach (sasaran_ddl() as $sql) db()->exec($sql);
            $_SESSION['_sasaran_schema'] = 1;
        }
        return $ok = true;
    } catch (Throwable $e) {
        error_log('QHSES sasaran schema: ' . $e->getMessage());
        return $ok = false;
    }
}
function sasaran_ready(): bool { return sasaran_ensure_schema(); }

// ---------------------------------------------------------------- registri indikator otomatis

/** Pembantu hitung: jumlah baris + jumlah yang memenuhi syarat -> persen (null bila tidak ada data) */
function sasaran_q(string $sql, array $p = []): array
{
    $s = db()->prepare($sql); $s->execute($p);
    return $s->fetch(PDO::FETCH_NUM) ?: [0, 0];
}
function sasaran_pct($n, $ok): ?float { return (int)$n > 0 ? round(100 * (float)$ok / (int)$n, 1) : null; }

/** Jam kerja tercatat pada rentang bulan (period 'YYYY-MM') */
function sasaran_manhours(string $from, string $to): float
{
    $s = db()->prepare("SELECT COALESCE(SUM(man_hours),0) FROM manhours WHERE deleted_at IS NULL AND period >= ? AND period <= ?");
    $s->execute([substr($from, 0, 7), substr($to, 0, 7)]);
    return (float)$s->fetchColumn();
}
/** Jumlah insiden pada rentang tanggal, dengan syarat tambahan opsional */
function sasaran_inc_count(string $from, string $to, string $extra = '', array $p = []): int
{
    $s = db()->prepare("SELECT COUNT(*) FROM incidents WHERE deleted_at IS NULL AND incident_date BETWEEN ? AND ?" . ($extra !== '' ? " AND $extra" : ''));
    $s->execute(array_merge([$from, $to], $p));
    return (int)$s->fetchColumn();
}
function sasaran_count(string $table, string $dateCol, string $from, string $to, string $extra = ''): int
{
    $s = db()->prepare("SELECT COUNT(*) FROM `$table` WHERE deleted_at IS NULL AND `$dateCol` BETWEEN ? AND ?" . ($extra !== '' ? " AND $extra" : ''));
    $s->execute([$from, $to]);
    return (int)$s->fetchColumn();
}

/**
 * Registri indikator. Kunci = label yang tampil di form (disimpan di objectives.metric).
 * kind: rate = nilai rasio / persen (tidak diprorata), cum = jumlah kumulatif (target tahunan diprorata selama tahun berjalan),
 *       snap = kondisi saat ini (hanya valid untuk tahun berjalan).
 * Fungsi hitung menerima ($from, $to) = awal tahun s.d. tanggal penilaian dan mengembalikan float|null (null = belum ada data).
 */
function sasaran_metrics(): array
{
    static $m = null;
    if ($m !== null) return $m;
    $rate = function (string $col, string $extra, int $factor): callable {
        return function (string $f, string $t) use ($col, $extra, $factor): ?float {
            $mh = sasaran_manhours($f, $t);
            if ($mh <= 0) return null;
            if ($col === 'lost_days') {
                $s = db()->prepare("SELECT COALESCE(SUM(lost_days),0) FROM incidents WHERE deleted_at IS NULL AND incident_date BETWEEN ? AND ?");
                $s->execute([$f, $t]); $n = (float)$s->fetchColumn();
            } else $n = (float)sasaran_inc_count($f, $t, $extra);
            return round($n * $factor / $mh, 2);
        };
    };
    $m = [
        'ltifr' => ['label' => 'LTIFR (per 1 juta jam kerja)', 'unit' => 'per 1 jt jam', 'dir' => 'low', 'kind' => 'rate', 'cat' => 'K3 - Lagging', 'std' => 'ISO 45001',
            'desc' => 'Jumlah LTI (Fatality + Lost Time Injury) x 1.000.000 / jam kerja (butuh data Jam Kerja).', 'fn' => $rate('lti', k3_lti_sql(), K3_RATE_BASE)],
        'trir' => ['label' => 'TRIR (per 1 juta jam kerja)', 'unit' => 'per 1 jt jam', 'dir' => 'low', 'kind' => 'rate', 'cat' => 'K3 - Lagging', 'std' => 'ISO 45001',
            'desc' => 'Recordable (Fatality + LTI + Restricted Work + Medical Treatment) x 1.000.000 / jam kerja.', 'fn' => $rate('rec', k3_recordable_sql(), K3_RATE_BASE)],
        'severity' => ['label' => 'Severity Rate (hari hilang per 1 juta jam)', 'unit' => 'per 1 jt jam', 'dir' => 'low', 'kind' => 'rate', 'cat' => 'K3 - Lagging', 'std' => 'ISO 45001',
            'desc' => 'Total hari hilang x 1.000.000 / jam kerja.', 'fn' => $rate('lost_days', '', 1000000)],
        'lti_count' => ['label' => 'Jumlah Lost Time Injury (LTI)', 'unit' => 'kasus', 'dir' => 'low', 'kind' => 'cum', 'cat' => 'K3 - Lagging', 'std' => 'ISO 45001',
            'desc' => 'Jumlah LTI (kategori Fatality + Lost Time Injury).', 'fn' => fn($f, $t) => (float)sasaran_inc_count($f, $t, k3_lti_sql())],
        'prop_damage' => ['label' => 'Jumlah Kerusakan Properti', 'unit' => 'kasus', 'dir' => 'low', 'kind' => 'cum', 'cat' => 'K3 - Lagging', 'std' => 'ISO 45001',
            'desc' => 'Jumlah insiden kategori Kerusakan Properti.', 'fn' => fn($f, $t) => (float)sasaran_inc_count($f, $t, "category='Kerusakan Properti'")],
        'env_incident' => ['label' => 'Jumlah Insiden Dampak Lingkungan', 'unit' => 'kasus', 'dir' => 'low', 'kind' => 'cum', 'cat' => 'Lingkungan', 'std' => 'ISO 14001',
            'desc' => 'Jumlah insiden kategori Dampak Lingkungan.', 'fn' => fn($f, $t) => (float)sasaran_inc_count($f, $t, "category='Dampak Lingkungan'")],
        'near_miss' => ['label' => 'Laporan Near Miss', 'unit' => 'laporan', 'dir' => 'high', 'kind' => 'cum', 'cat' => 'K3 - Leading', 'std' => 'ISO 45001',
            'desc' => 'Jumlah laporan near miss (budaya pelaporan).', 'fn' => fn($f, $t) => (float)sasaran_inc_count($f, $t, "category='Near Miss'")],
        'inspections' => ['label' => 'Inspeksi K3 terlaksana', 'unit' => 'inspeksi', 'dir' => 'high', 'kind' => 'cum', 'cat' => 'K3 - Leading', 'std' => 'ISO 45001',
            'desc' => 'Jumlah inspeksi K3 pada modul Inspeksi.', 'fn' => fn($f, $t) => (float)sasaran_count('inspections', 'inspect_date', $f, $t)],
        'drills' => ['label' => 'Simulasi tanggap darurat terlaksana', 'unit' => 'simulasi', 'dir' => 'high', 'kind' => 'cum', 'cat' => 'K3 - Leading', 'std' => 'ISO 45001',
            'desc' => 'Jumlah simulasi / drill pada modul Tanggap Darurat.', 'fn' => fn($f, $t) => (float)sasaran_count('drills', 'drill_date', $f, $t)],
        'trainings' => ['label' => 'Catatan pelatihan terlaksana (peserta)', 'unit' => 'peserta', 'dir' => 'high', 'kind' => 'cum', 'cat' => 'K3 - Leading', 'std' => 'ISO 45001',
            'desc' => 'Jumlah catatan pelatihan (satu baris per peserta).', 'fn' => fn($f, $t) => (float)sasaran_count('training_records', 'training_date', $f, $t)],
        'audits' => ['label' => 'Audit terlaksana (status Selesai)', 'unit' => 'audit', 'dir' => 'high', 'kind' => 'cum', 'cat' => 'Kepatuhan', 'std' => 'Terintegrasi',
            'desc' => 'Jumlah audit berstatus Selesai.', 'fn' => fn($f, $t) => (float)sasaran_count('audits', 'audit_date', $f, $t, "status='Selesai'")],
        'inspection_score' => ['label' => 'Rata-rata skor inspeksi', 'unit' => 'skor', 'dir' => 'high', 'kind' => 'rate', 'cat' => 'K3 - Leading', 'std' => 'ISO 45001',
            'desc' => 'Rata-rata skor pada modul Inspeksi K3.', 'fn' => function ($f, $t) { $s = db()->prepare("SELECT AVG(score), COUNT(score) FROM inspections WHERE deleted_at IS NULL AND inspect_date BETWEEN ? AND ?"); $s->execute([$f, $t]); [$a, $n] = $s->fetch(PDO::FETCH_NUM); return (int)$n > 0 ? round((float)$a, 1) : null; }],
        'capa_closure' => ['label' => 'Penutupan CAPA (% selesai dari yang jatuh tempo)', 'unit' => '%', 'dir' => 'high', 'kind' => 'rate', 'cat' => 'Kepatuhan', 'std' => 'Terintegrasi',
            'desc' => 'Dari CAPA yang jatuh tempo pada periode, berapa persen berstatus Selesai.', 'fn' => function ($f, $t) { [$n, $ok] = sasaran_q("SELECT COUNT(*), COALESCE(SUM(status='Selesai'),0) FROM capa WHERE deleted_at IS NULL AND due_date BETWEEN ? AND ?", [$f, $t]); return sasaran_pct($n, $ok); }],
        'capa_ontime' => ['label' => 'CAPA selesai tepat waktu (%)', 'unit' => '%', 'dir' => 'high', 'kind' => 'rate', 'cat' => 'Kepatuhan', 'std' => 'Terintegrasi',
            'desc' => 'Dari CAPA yang selesai pada periode, berapa persen selesai sebelum / pada target.', 'fn' => function ($f, $t) { [$n, $ok] = sasaran_q("SELECT COUNT(*), COALESCE(SUM(completed_date <= due_date),0) FROM capa WHERE deleted_at IS NULL AND completed_date IS NOT NULL AND completed_date BETWEEN ? AND ?", [$f, $t]); return sasaran_pct($n, $ok); }],
        'findings_closure' => ['label' => 'Penutupan temuan audit (%)', 'unit' => '%', 'dir' => 'high', 'kind' => 'rate', 'cat' => 'Kepatuhan', 'std' => 'Terintegrasi',
            'desc' => 'Temuan audit yang jatuh tempo (atau diaudit) pada periode dan berstatus Selesai.', 'fn' => function ($f, $t) { [$n, $ok] = sasaran_q("SELECT COUNT(*), COALESCE(SUM(f.status='Selesai'),0) FROM findings f LEFT JOIN audits a ON a.id=f.audit_id AND a.deleted_at IS NULL WHERE f.deleted_at IS NULL AND COALESCE(f.due_date, a.audit_date) BETWEEN ? AND ?", [$f, $t]); return sasaran_pct($n, $ok); }],
        'mcu_fit' => ['label' => 'Hasil MCU Fit (%)', 'unit' => '%', 'dir' => 'high', 'kind' => 'rate', 'cat' => 'Kesehatan Kerja', 'std' => 'ISO 45001',
            'desc' => 'Persentase hasil MCU berkategori Fit (termasuk Fit dengan Catatan).', 'fn' => function ($f, $t) { [$n, $ok] = sasaran_q("SELECT COUNT(*), COALESCE(SUM(result LIKE 'Fit%'),0) FROM mcu WHERE deleted_at IS NULL AND exam_date BETWEEN ? AND ?", [$f, $t]); return sasaran_pct($n, $ok); }],
        'exposure_ok' => ['label' => 'Paparan kerja memenuhi NAB (%)', 'unit' => '%', 'dir' => 'high', 'kind' => 'rate', 'cat' => 'Kesehatan Kerja', 'std' => 'ISO 45001',
            'desc' => 'Pengukuran paparan kerja yang berhasil Memenuhi NAB.', 'fn' => function ($f, $t) { [$n, $ok] = sasaran_q("SELECT COUNT(*), COALESCE(SUM(result='Memenuhi'),0) FROM exposure WHERE deleted_at IS NULL AND measure_date BETWEEN ? AND ?", [$f, $t]); return sasaran_pct($n, $ok); }],
        'env_ok' => ['label' => 'Monitoring lingkungan memenuhi baku mutu (%)', 'unit' => '%', 'dir' => 'high', 'kind' => 'rate', 'cat' => 'Lingkungan', 'std' => 'ISO 14001',
            'desc' => 'Hasil monitoring lingkungan yang Memenuhi baku mutu.', 'fn' => function ($f, $t) { [$n, $ok] = sasaran_q("SELECT COUNT(*), COALESCE(SUM(result='Memenuhi'),0) FROM env_monitoring WHERE deleted_at IS NULL AND sample_date BETWEEN ? AND ?", [$f, $t]); return sasaran_pct($n, $ok); }],
        'training_valid' => ['label' => 'Sertifikasi pelatihan masih berlaku (%)', 'unit' => '%', 'dir' => 'high', 'kind' => 'snap', 'cat' => 'Kepatuhan', 'std' => 'ISO 45001',
            'desc' => 'Kondisi saat ini: catatan pelatihan Lulus yang belum kedaluwarsa.', 'fn' => function ($f, $t) { [$n, $ok] = sasaran_q("SELECT COUNT(*), COALESCE(SUM(result='Lulus' AND (expiry_date IS NULL OR expiry_date >= CURDATE())),0) FROM training_records WHERE deleted_at IS NULL"); return sasaran_pct($n, $ok); }],
        'regulation_ok' => ['label' => 'Kepatuhan regulasi berstatus Patuh (%)', 'unit' => '%', 'dir' => 'high', 'kind' => 'snap', 'cat' => 'Kepatuhan', 'std' => 'Terintegrasi',
            'desc' => 'Kondisi saat ini: regulasi pada Register Regulasi yang berstatus Patuh.', 'fn' => function ($f, $t) { [$n, $ok] = sasaran_q("SELECT COUNT(*), COALESCE(SUM(compliance='Patuh'),0) FROM regulations WHERE deleted_at IS NULL" . rg_live_where()); return sasaran_pct($n, $ok); }],
        'risk_high' => ['label' => 'Risiko Tinggi / Ekstrem yang masih aktif', 'unit' => 'risiko', 'dir' => 'low', 'kind' => 'snap', 'cat' => 'Kepatuhan', 'std' => 'ISO 45001',
            'desc' => 'Kondisi saat ini: HIRA berisiko Tinggi / Ekstrem dengan status belum Ditutup (memakai risiko residual bila sudah dinilai, selain itu risiko awal).', 'fn' => function ($f, $t) { [$n] = sasaran_q("SELECT COUNT(*) FROM hira WHERE deleted_at IS NULL AND " . hira_cur_level_sql() . " IN ('Tinggi','Ekstrem') AND status <> 'Ditutup'"); return (float)$n; }],
        'ncr_closure' => ['label' => 'Penutupan NCR (%)', 'unit' => '%', 'dir' => 'high', 'kind' => 'rate', 'cat' => 'Mutu', 'std' => 'ISO 9001',
            'desc' => 'NCR yang dibuat pada periode dan berstatus Ditutup.', 'fn' => function ($f, $t) { [$n, $ok] = sasaran_q("SELECT COUNT(*), COALESCE(SUM(status='Ditutup'),0) FROM ncr WHERE deleted_at IS NULL AND ncr_date BETWEEN ? AND ?", [$f, $t]); return sasaran_pct($n, $ok); }],
        'complaint_ontime' => ['label' => 'Keluhan pelanggan ditanggapi tepat waktu (%)', 'unit' => '%', 'dir' => 'high', 'kind' => 'rate', 'cat' => 'Mutu', 'std' => 'ISO 9001',
            'desc' => 'Keluhan yang tanggapan pertamanya tidak melewati target tanggapan.', 'fn' => function ($f, $t) { [$n, $ok] = sasaran_q("SELECT COUNT(*), COALESCE(SUM(first_response_date IS NOT NULL AND first_response_date <= response_due),0) FROM complaints WHERE deleted_at IS NULL AND response_due IS NOT NULL AND received_date BETWEEN ? AND ? AND (first_response_date IS NOT NULL OR response_due < CURDATE())", [$f, $t]); return sasaran_pct($n, $ok); }],
        'cal_valid' => ['label' => 'Alat ukur terkalibrasi (%)', 'unit' => '%', 'dir' => 'high', 'kind' => 'snap', 'cat' => 'Mutu', 'std' => 'ISO 9001',
            'desc' => 'Kondisi saat ini: alat ukur aktif berstatus Terkalibrasi / Segera Jatuh Tempo.', 'fn' => function ($f, $t) { [$n, $ok] = sasaran_q("SELECT COUNT(*), COALESCE(SUM(cal_status IN ('Terkalibrasi','Segera Jatuh Tempo')),0) FROM measuring_instruments WHERE deleted_at IS NULL AND COALESCE(cal_status,'') <> 'Dipensiunkan'"); return sasaran_pct($n, $ok); }],
        'supplier_avg' => ['label' => 'Skor rata-rata evaluasi pemasok', 'unit' => 'skor', 'dir' => 'high', 'kind' => 'snap', 'cat' => 'Mutu', 'std' => 'ISO 9001',
            'desc' => 'Kondisi saat ini: rata-rata skor evaluasi terakhir pemasok yang tidak dicoret.', 'fn' => function ($f, $t) { $s = db()->query("SELECT AVG(last_score), COUNT(last_score) FROM suppliers WHERE deleted_at IS NULL AND last_score IS NOT NULL AND status <> 'Dicoret'"); [$a, $n] = $s->fetch(PDO::FETCH_NUM); return (int)$n > 0 ? round((float)$a, 1) : null; }],
        'ctr_access_ok' => ['label' => 'Kontraktor aktif yang boleh bekerja (%)', 'unit' => '%', 'dir' => 'high', 'kind' => 'snap', 'cat' => 'Kontraktor & Tamu', 'std' => 'ISO 45001',
            'desc' => 'Kondisi saat ini: kontraktor aktif berstatus akses Diizinkan / Bersyarat.', 'fn' => function ($f, $t) { [$n, $ok] = sasaran_q("SELECT COUNT(*), COALESCE(SUM(access_status IN ('Diizinkan','Bersyarat')),0) FROM contractors WHERE deleted_at IS NULL AND status='Aktif'"); return sasaran_pct($n, $ok); }],
        'doc_review_ok' => ['label' => 'Dokumen terkendali tidak lewat jadwal tinjau (%)', 'unit' => '%', 'dir' => 'high', 'kind' => 'snap', 'cat' => 'Kepatuhan', 'std' => 'Terintegrasi',
            'desc' => 'Kondisi saat ini: dokumen Berlaku yang tanggal tinjau ulangnya belum lewat.', 'fn' => function ($f, $t) { [$n, $ok] = sasaran_q("SELECT COUNT(*), COALESCE(SUM(review_date IS NULL OR review_date >= CURDATE()),0) FROM documents WHERE deleted_at IS NULL AND status='Berlaku'"); return sasaran_pct($n, $ok); }],
    ];
    return $m;
}
/** Daftar label indikator (untuk opsi form di modules.json) */
function sasaran_metric_labels(): array { return array_values(array_map(fn($x) => $x['label'], sasaran_metrics())); }
/** Label -> definisi indikator (null bila manual / tidak dikenal) */
function sasaran_metric_by_label(?string $label): ?array
{
    foreach (sasaran_metrics() as $k => $m) if ($m['label'] === $label) return $m + ['key' => $k];
    return null;
}

// ---------------------------------------------------------------- periode & penilaian

/** Awal tahun, tanggal penilaian (dibatasi akhir tahun), dan apakah tahun masih berjalan pada tanggal itu */
function sasaran_window(int $year, ?string $asOf = null): array
{
    $asOf = $asOf ?: date('Y-m-d');
    $from = sprintf('%04d-01-01', $year); $end = sprintf('%04d-12-31', $year);
    $to = $asOf < $end ? $asOf : $end;
    $open = $asOf < $end;
    $days = (int)date('z', strtotime($end)) + 1;
    $frac = $to < $from ? 0.0 : min(1.0, max(1 / 365, ((int)date('z', strtotime($to)) + 1) / $days));
    return ['from' => $from, 'to' => $to, 'open' => $open, 'frac' => $frac, 'valid' => $to >= $from, 'current' => (int)substr($asOf, 0, 4) === $year];
}

/** Hitung capaian otomatis satu indikator. null = belum ada data / tidak berlaku untuk periode ini. */
function sasaran_auto_value(array $metric, int $year, ?string $asOf = null): ?float
{
    $w = sasaran_window($year, $asOf);
    if (!$w['valid']) return null;
    if ($metric['kind'] === 'snap' && !$w['current']) return null;   // kondisi saat ini tidak bermakna untuk tahun lain
    try { $v = ($metric['fn'])($w['from'], $w['to']); }
    catch (Throwable $e) { error_log('QHSES sasaran metric ' . $metric['label'] . ': ' . $e->getMessage()); return null; }
    return $v === null ? null : (float)$v;
}

/**
 * Nilai capaian terhadap target.
 * Status: Tercapai | Dalam Jalur | Perlu Perhatian | Tidak Tercapai | Belum Ada Data
 * 'Dalam Jalur' = memenuhi target tetapi tahun belum berakhir (belum final), atau jumlah kumulatif sesuai prorata.
 */
function sasaran_evaluate(?float $actual, ?float $target, string $dir, string $kind, array $win): array
{
    $none = ['status' => 'Belum Ada Data', 'pct' => null];
    if ($actual === null || $target === null) return $none;
    $high = $dir !== 'low';
    $met = $high ? $actual >= $target : $actual <= $target;
    // persen untuk bilah kemajuan
    if ($high) $pct = $target > 0 ? min(100.0, 100 * $actual / $target) : 100.0;
    else $pct = $actual <= $target ? 100.0 : ($target > 0 ? max(0.0, 100 - 100 * ($actual - $target) / $target) : 0.0);
    $pct = (int)round($pct);

    if ($met) return ['status' => ($win['open'] && !($high && $kind === 'cum')) ? 'Dalam Jalur' : 'Tercapai', 'pct' => $pct];
    if ($high) {
        if ($win['open'] && $kind === 'cum') {          // jumlah kumulatif: bandingkan dengan prorata waktu berjalan
            $exp = $target * $win['frac'];
            if ($actual >= $exp) return ['status' => 'Dalam Jalur', 'pct' => $pct];
            return ['status' => $actual >= 0.8 * $exp ? 'Perlu Perhatian' : 'Tidak Tercapai', 'pct' => $pct];
        }
        return ['status' => $actual >= 0.9 * $target ? 'Perlu Perhatian' : 'Tidak Tercapai', 'pct' => $pct];
    }
    return ['status' => ($target > 0 && $actual <= $target * 1.1) ? 'Perlu Perhatian' : 'Tidak Tercapai', 'pct' => $pct];
}

/** Format angka sesuai satuan (persen / rasio / jumlah) dalam format Indonesia */
function sasaran_fmt(?float $v, string $unit = ''): string
{
    if ($v === null) return '—';
    $s = abs($v - round($v)) < 0.005 ? number_format($v, 0, ',', '.') : rtrim(rtrim(number_format($v, 2, ',', '.'), '0'), ',');
    return $s . ($unit === '%' ? '%' : '');
}

/**
 * Papan capaian satu tahun. Mengembalikan ['year','asOf','win','rows','summary'].
 * Tiap baris: data sasaran + actual (angka), prior (tahun lalu, indikator otomatis non-snapshot), status, pct, source.
 */
function sasaran_scorecard(int $year, ?string $asOf = null): array
{
    $asOf = $asOf ?: date('Y-m-d');
    $win = sasaran_window($year, $asOf);
    $out = ['year' => $year, 'asOf' => $asOf, 'win' => $win, 'rows' => [], 'summary' => ['total' => 0, 'tercapai' => 0, 'jalur' => 0, 'perhatian' => 0, 'gagal' => 0, 'nodata' => 0, 'score' => null]];
    if (!sasaran_ready()) return $out;

    $order = "FIELD(o.category,'" . implode("','", SASARAN_CATEGORIES) . "')";
    $s = db()->prepare("SELECT o.*, e.name AS owner_name, d.name AS dept_name FROM objectives o
        LEFT JOIN employees e ON e.id = o.owner_id AND e.deleted_at IS NULL
        LEFT JOIN departments d ON d.id = o.department_id AND d.deleted_at IS NULL
        WHERE o.deleted_at IS NULL AND o.obj_year = ? AND o.status <> 'Dibatalkan' ORDER BY $order, o.id");
    $s->execute([$year]);
    $objs = $s->fetchAll();

    // capaian manual terbaru per sasaran (abaikan periode setelah tanggal penilaian)
    $manual = [];
    if ($objs) {
        $ids = array_map('intval', array_column($objs, 'id'));
        $q = db()->prepare('SELECT objective_id, period, actual, notes FROM objective_progress WHERE deleted_at IS NULL AND period <= ? AND objective_id IN (' . implode(',', $ids) . ') ORDER BY period DESC, id DESC');
        $q->execute([substr($asOf, 0, 7)]);
        foreach ($q->fetchAll() as $r) if (!isset($manual[(int)$r['objective_id']])) $manual[(int)$r['objective_id']] = $r;
    }

    $sum = &$out['summary'];
    foreach ($objs as $o) {
        $metric = sasaran_metric_by_label($o['metric']);
        $dir = $metric ? $metric['dir'] : ($o['direction'] === SASARAN_DIRS[0] ? 'low' : 'high');
        $kind = $metric ? $metric['kind'] : 'rate';
        $unit = $metric ? $metric['unit'] : (string)$o['unit'];
        $actual = null; $source = 'Manual'; $prior = null; $period = null;
        if ($metric) {
            $actual = sasaran_auto_value($metric, $year, $asOf);
            $source = 'Otomatis';
            if ($metric['kind'] !== 'snap') $prior = sasaran_auto_value($metric, $year - 1, sprintf('%04d-12-31', $year - 1));
        }
        if ($actual === null && isset($manual[(int)$o['id']])) {
            $m = $manual[(int)$o['id']]; $actual = (float)$m['actual']; $period = $m['period'];
            $source = $metric ? 'Manual (pengganti)' : 'Manual';
        }
        $target = $o['target'] === null ? null : (float)$o['target'];
        $ev = sasaran_evaluate($actual, $target, $dir, $kind, $win);
        $out['rows'][] = [
            'id' => (int)$o['id'], 'code' => $o['code'], 'title' => $o['title'], 'category' => $o['category'], 'standard' => $o['standard'],
            'metric' => $o['metric'], 'unit' => $unit, 'dir' => $dir, 'kind' => $kind, 'target' => $target, 'actual' => $actual, 'prior' => $prior,
            'status' => $ev['status'], 'pct' => $ev['pct'], 'source' => $source, 'period' => $period, 'owner' => $o['owner_name'], 'dept' => $o['dept_name'],
            'program' => $o['program'], 'lifecycle' => $o['status'],
        ];
        $sum['total']++;
        switch ($ev['status']) {
            case 'Tercapai': $sum['tercapai']++; break;
            case 'Dalam Jalur': $sum['jalur']++; break;
            case 'Perlu Perhatian': $sum['perhatian']++; break;
            case 'Tidak Tercapai': $sum['gagal']++; break;
            default: $sum['nodata']++;
        }
    }
    $eval = $sum['total'] - $sum['nodata'];
    $sum['score'] = $eval > 0 ? (int)round(100 * ($sum['tercapai'] + $sum['jalur']) / $eval) : null;   // % sasaran yang tercapai / dalam jalur
    unset($sum);
    return $out;
}

/** Deret nilai kumulatif s.d. akhir tiap bulan (tren). null = bulan belum berlaku / tidak ada data. Hanya indikator otomatis non-snapshot. */
function sasaran_trend(array $metric, int $year, ?string $asOf = null): array
{
    $asOf = $asOf ?: date('Y-m-d'); $out = [];
    if ($metric['kind'] === 'snap') return array_fill(1, 12, null);
    for ($m = 1; $m <= 12; $m++) {
        $end = date('Y-m-t', strtotime(sprintf('%04d-%02d-01', $year, $m)));
        if ($end > $asOf) { $end = $asOf; }
        $monthStart = sprintf('%04d-%02d-01', $year, $m);
        if ($monthStart > $asOf) { $out[$m] = null; continue; }
        try { $v = ($metric['fn'])(sprintf('%04d-01-01', $year), $end); $out[$m] = $v === null ? null : (float)$v; }
        catch (Throwable $e) { $out[$m] = null; }
    }
    return $out;
}

// ---------------------------------------------------------------- paket sasaran awal & salin tahun

/** Sasaran yang lazim dipakai (kunci indikator => target contoh). Target HARUS disesuaikan dengan kebijakan perusahaan. */
function sasaran_default_set(): array
{
    return [
        'lti_count' => 0, 'ltifr' => 1.0, 'trir' => 10.0, 'near_miss' => 60, 'inspections' => 24, 'drills' => 2, 'audits' => 2,
        'capa_closure' => 90, 'capa_ontime' => 80, 'findings_closure' => 90, 'exposure_ok' => 100, 'env_ok' => 100,
        'training_valid' => 95, 'regulation_ok' => 100, 'ncr_closure' => 90, 'complaint_ontime' => 95, 'cal_valid' => 100,
    ];
}

/** Buat satu sasaran (tanpa melalui form) lengkap dengan kode dan jejak audit. Mengembalikan id. */
function sasaran_insert_objective(array $d): int
{
    $pdo = db();
    $cols = array_keys($d);
    $pdo->prepare('INSERT INTO `objectives` (' . implode(',', array_map(fn($c) => "`$c`", $cols)) . ') VALUES (' . implode(',', array_map(fn($c) => ":$c", $cols)) . ')')->execute($d);
    $id = (int)$pdo->lastInsertId();
    $pdo->prepare('UPDATE `objectives` SET `code`=? WHERE id=?')->execute([sprintf('SA-%s-%04d', date('Y'), $id), $id]);
    $M = cfg()['modules']['objectives'];
    audit_after_save($M, 'objectives', $id, null, audit_fetch('objectives', $id));
    return $id;
}

/** Isi paket sasaran awal untuk satu tahun (melewati indikator yang sudah ada). Mengembalikan jumlah baru. */
function sasaran_seed(int $year): int
{
    $n = 0; $metrics = sasaran_metrics();
    $s = db()->prepare('SELECT metric FROM objectives WHERE deleted_at IS NULL AND obj_year = ?'); $s->execute([$year]);
    $have = array_flip($s->fetchAll(PDO::FETCH_COLUMN));
    foreach (sasaran_default_set() as $key => $target) {
        if (!isset($metrics[$key]) || isset($have[$metrics[$key]['label']])) continue;
        $m = $metrics[$key];
        sasaran_insert_objective([
            'obj_year' => $year, 'title' => $m['label'], 'category' => $m['cat'], 'standard' => $m['std'], 'metric' => $m['label'], 'unit' => $m['unit'],
            'direction' => $m['dir'] === 'low' ? SASARAN_DIRS[0] : SASARAN_DIRS[1], 'target' => $target, 'status' => 'Aktif',
            'notes' => 'Target contoh dari paket sasaran awal. Sesuaikan dengan kebijakan dan sasaran perusahaan, lalu isi penanggung jawab dan program.',
        ]);
        $n++;
    }
    return $n;
}

/** Salin sasaran satu tahun ke tahun berikut (target sama; lewati yang sudah ada). Mengembalikan jumlah baru. */
function sasaran_copy_year(int $from, int $to): int
{
    $n = 0;
    $s = db()->prepare("SELECT * FROM objectives WHERE deleted_at IS NULL AND obj_year = ? AND status <> 'Dibatalkan' ORDER BY id"); $s->execute([$from]);
    $src = $s->fetchAll();
    $t = db()->prepare('SELECT metric, title FROM objectives WHERE deleted_at IS NULL AND obj_year = ?'); $t->execute([$to]);
    $have = []; foreach ($t->fetchAll() as $r) $have[$r['metric'] . '|' . $r['title']] = true;
    foreach ($src as $o) {
        if (isset($have[$o['metric'] . '|' . $o['title']])) continue;
        $d = [];
        foreach (['title', 'category', 'standard', 'metric', 'unit', 'direction', 'target', 'owner_id', 'department_id', 'program'] as $c) $d[$c] = $o[$c];
        $d['obj_year'] = $to; $d['status'] = 'Aktif'; $d['notes'] = 'Disalin dari sasaran tahun ' . $from . ' (' . $o['code'] . '). Tinjau ulang targetnya.';
        sasaran_insert_objective($d); $n++;
    }
    return $n;
}

// ---------------------------------------------------------------- hook sebelum simpan, validasi, hapus

/** Sasaran: indikator otomatis menetapkan satuan dan arah target dari registri (tidak bisa dibelokkan lewat form) */
function sasaran_before_save(array &$d, ?int $id): void
{
    $m = sasaran_metric_by_label($d['metric'] ?? null);
    if ($m) { $d['unit'] = $m['unit']; $d['direction'] = $m['dir'] === 'low' ? SASARAN_DIRS[0] : SASARAN_DIRS[1]; }
    if (empty($d['status'])) $d['status'] = 'Aktif';
}

/** Tindak lanjut tinjauan: status mengikuti tanggal selesai dan jatuh tempo (sama seperti CAPA) */
function sasaran_action_before_save(array &$d, ?int $id): void
{
    if (!empty($d['completed_date'])) $d['status'] = 'Selesai';
    elseif (($d['status'] ?? '') === 'Selesai') $d['completed_date'] = date('Y-m-d');
    elseif (!in_array($d['status'] ?? '', ['Dibatalkan'], true) && !empty($d['due_date']) && $d['due_date'] < date('Y-m-d')) $d['status'] = 'Terlambat';
    elseif (($d['status'] ?? '') === 'Terlambat') $d['status'] = 'Open';   // jatuh tempo digeser ke depan
}

/** Tinjauan: status dan data alur tidak boleh ditimpa dari form generik (diatur halaman detail) */
function tm_before_save(array &$d, ?int $id): void
{
    $keep = ['status', 'snapshot', 'snapshot_at', 'finished_at', 'finished_by_id', 'finished_by', 'approved_at', 'approved_by_id', 'approved_by', 'approval_note', 'content_hash'];
    foreach ($keep as $k) unset($d[$k]);   // tidak ikut INSERT / UPDATE; kolom mengambil nilai bawaan atau nilai lama
}

function tm_fetch(int $id): ?array
{
    $s = db()->prepare('SELECT * FROM management_reviews WHERE id = ? AND deleted_at IS NULL'); $s->execute([$id]);
    return $s->fetch() ?: null;
}

/** Galat validasi sebelum simpan: [field => pesan] */
function sasaran_validate(string $t, array $d, ?array $before): array
{
    $e = []; $blank = fn(string $k): bool => trim((string)($d[$k] ?? '')) === '';
    switch ($t) {
        case 'objectives':
            if (!$blank('metric') && $d['metric'] !== SASARAN_MANUAL && !sasaran_metric_by_label($d['metric']))
                $e['metric'] = 'Indikator tidak dikenal. Pilih dari daftar atau "' . SASARAN_MANUAL . '".';
            $m = sasaran_metric_by_label($d['metric'] ?? null);
            if (!$m && ($d['metric'] ?? '') === SASARAN_MANUAL && $blank('unit')) $e['unit'] = 'Satuan wajib diisi untuk sasaran manual (mis. %, kasus, jam).';
            if (!$m && ($d['metric'] ?? '') === SASARAN_MANUAL && $blank('direction')) $e['direction'] = 'Pilih arah target untuk sasaran manual.';
            if ($m && !empty($d['obj_year'])) {   // satu indikator otomatis hanya satu sasaran per tahun (capaian perusahaan, bukan per orang)
                $s = db()->prepare('SELECT code FROM objectives WHERE deleted_at IS NULL AND obj_year = ? AND metric = ? AND id <> ? LIMIT 1');
                $s->execute([(int)$d['obj_year'], $d['metric'], (int)($before['id'] ?? 0)]);
                if ($c = $s->fetchColumn()) $e['metric'] = 'Indikator ini sudah menjadi sasaran tahun ' . (int)$d['obj_year'] . ' (' . $c . '). Ubah sasaran itu, atau pilih indikator lain.';
            }
            if (!$blank('target') && (float)$d['target'] < 0) $e['target'] = 'Target tidak boleh negatif.';
            break;
        case 'objective_progress':
            if (!empty($d['objective_id'])) {
                $s = db()->prepare('SELECT obj_year FROM objectives WHERE id = ? AND deleted_at IS NULL'); $s->execute([(int)$d['objective_id']]);
                $y = $s->fetchColumn();
                if ($y === false) $e['objective_id'] = 'Sasaran tidak ditemukan.';
                elseif (!$blank('period') && (int)substr((string)$d['period'], 0, 4) !== (int)$y) $e['period'] = 'Periode harus berada pada tahun sasaran (' . (int)$y . ').';
            }
            break;
        case 'management_reviews':
            if ($before && ($before['status'] ?? '') === 'Disahkan')
                $e['_'] = 'Tinjauan ini sudah disahkan dan terkunci. Admin dapat membuka kembali pengesahan di halaman detail tinjauan (alasan wajib), lalu mengubahnya.';
            if (!empty($d['period_start']) && !empty($d['period_end']) && (string)$d['period_end'] < (string)$d['period_start']) $e['period_end'] = 'Akhir periode tidak boleh sebelum awal periode.';
            if (!empty($d['review_year']) && ((int)$d['review_year'] < 2000 || (int)$d['review_year'] > 2100)) $e['review_year'] = 'Tahun tidak valid.';
            break;
        case 'review_actions':
            $rid = (int)($d['review_id'] ?? 0);
            $rv = $rid ? tm_fetch($rid) : null;
            if ($rid && !$rv) $e['review_id'] = 'Tinjauan tidak ditemukan.';
            // setelah disahkan, keputusan tidak boleh ditambah / diubah isinya; hanya status, tanggal selesai, CAPA, dan catatan
            $lockedParents = [];
            if ($rv && $rv['status'] === 'Disahkan') $lockedParents[] = $rv['code'];
            if ($before && (int)$before['review_id'] !== $rid && ($old = tm_fetch((int)$before['review_id'])) && $old['status'] === 'Disahkan') $lockedParents[] = $old['code'];
            if ($lockedParents) {
                $changed = !$before;
                if ($before) foreach (['review_id', 'decision', 'category', 'pic_id', 'due_date'] as $k)
                    if ((string)($before[$k] ?? '') !== (string)($d[$k] ?? '')) $changed = true;
                if ($changed) $e['_'] = 'Tinjauan ' . implode(' / ', $lockedParents) . ' sudah disahkan: keputusan tidak dapat ditambah atau diubah isinya (status, tanggal selesai, CAPA, dan catatan tetap boleh diperbarui).';
            }
            if (!empty($d['status']) && $d['status'] === 'Selesai' && !empty($d['completed_date']) && !empty($rv['review_date']) && (string)$d['completed_date'] < (string)$rv['review_date'])
                $e['completed_date'] = 'Tanggal selesai tidak boleh sebelum tanggal tinjauan (' . $rv['review_date'] . ').';
            break;
    }
    return $e;
}

/** Alasan data tidak boleh dihapus, atau null */
function sasaran_delete_block(string $t, int $id): ?string
{
    if (!in_array($t, sasaran_tables(), true)) return null;
    $q = function (string $sql) use ($id) { $s = db()->prepare($sql); $s->execute([$id]); return $s->fetchColumn(); };
    if ($t === 'management_reviews') {
        if ($q('SELECT status FROM management_reviews WHERE id = ?') === 'Disahkan')
            return 'Tinjauan ini sudah disahkan sehingga tidak dapat dihapus. Admin dapat membuka kembali pengesahan lebih dulu.';
        if ((int)$q('SELECT COUNT(*) FROM review_actions WHERE review_id = ? AND deleted_at IS NULL'))
            return 'Tinjauan ini punya keputusan / tindak lanjut sehingga tidak dapat dihapus. Hapus atau pindahkan tindak lanjutnya lebih dulu.';
    }
    if ($t === 'review_actions') {
        $s = db()->prepare('SELECT m.status FROM review_actions a JOIN management_reviews m ON m.id = a.review_id WHERE a.id = ?'); $s->execute([$id]);
        if ($s->fetchColumn() === 'Disahkan') return 'Keputusan ini bagian dari tinjauan yang sudah disahkan sehingga tidak dapat dihapus. Ubah statusnya menjadi Dibatalkan bila tidak jadi dilaksanakan.';
    }
    return null;
}

// ---------------------------------------------------------------- pengingat & dasbor

/** Pengingat untuk lonceng dasbor (format sama dengan reminders() di bootstrap.php). Hanya kueri ringan. */
function sasaran_reminders(): array
{
    if (!sasaran_ready()) return [];
    $out = []; $today = date('Y-m-d');
    try {
        $pdo = db();
        $q = function (string $sql, array $p = []) use ($pdo): array { $s = $pdo->prepare($sql); $s->execute($p); return $s->fetchAll(); };
        foreach ($q("SELECT a.code, a.decision, a.due_date, a.review_id FROM review_actions a WHERE a.deleted_at IS NULL AND a.status NOT IN ('Selesai','Dibatalkan') AND a.due_date < ?", [$today]) as $r)
            $out[] = ['lvl' => 'red', 'title' => 'Tindak lanjut tinjauan terlambat · ' . $r['code'], 'sub' => mb_strimwidth((string)$r['decision'], 0, 60, '…'), 'date' => $r['due_date'], 'href' => 'tinjauan_view.php?id=' . (int)$r['review_id']];
        foreach ($q("SELECT id, code, title, review_date FROM management_reviews WHERE deleted_at IS NULL AND status = 'Direncanakan' AND review_date BETWEEN ? AND ?", [$today, date('Y-m-d', strtotime('+14 days'))]) as $r)
            $out[] = ['lvl' => 'amber', 'title' => 'Tinjauan manajemen segera · ' . $r['code'], 'sub' => mb_strimwidth((string)$r['title'], 0, 60, '…') . ': lengkapi bahan dan notulen', 'date' => $r['review_date'], 'href' => 'tinjauan_view.php?id=' . (int)$r['id']];
        if (in_array(user()['role'] ?? '', ['admin', 'hse_manager'], true))
            foreach ($q("SELECT id, code, title, finished_at FROM management_reviews WHERE deleted_at IS NULL AND status = 'Dilaksanakan' AND finished_at < ?", [date('Y-m-d H:i:s', strtotime('-7 days'))]) as $r)
                $out[] = ['lvl' => 'amber', 'title' => 'Tinjauan menunggu pengesahan · ' . $r['code'], 'sub' => mb_strimwidth((string)$r['title'], 0, 60, '…'), 'date' => substr((string)$r['finished_at'], 0, 10), 'href' => 'tinjauan_view.php?id=' . (int)$r['id']];
        if ((int)date('n') >= 10) {   // tinjauan manajemen wajib dilakukan pada interval terencana: ingatkan bila tahun ini belum ada sama sekali
            $n = $pdo->prepare('SELECT COUNT(*) FROM management_reviews WHERE deleted_at IS NULL AND review_year = ?'); $n->execute([(int)date('Y')]);
            if ((int)$n->fetchColumn() === 0)
                $out[] = ['lvl' => 'amber', 'title' => 'Tinjauan manajemen ' . date('Y') . ' belum dijadwalkan', 'sub' => 'Jadwalkan dan siapkan bahan tinjauan (ISO klausul 9.3)', 'date' => null, 'href' => 'module.php?m=management_reviews'];
        }
    } catch (Throwable $e) { error_log('QHSES sasaran_reminders: ' . $e->getMessage()); }
    return $out;
}

/** Ringkasan untuk dasbor (di-cache 10 menit per sesi karena penilaian sasaran memakai banyak kueri) */
function sasaran_dash(): array
{
    $c = $_SESSION['_sasaran_dash'] ?? null;
    if (is_array($c) && ($c['t'] ?? 0) > time() - 600 && ($c['y'] ?? 0) === (int)date('Y')) return $c['d'];
    $d = ['year' => (int)date('Y'), 'total' => 0, 'ok' => 0, 'gagal' => 0, 'score' => null, 'rev_status' => null, 'rev_date' => null, 'rev_title' => null, 'act_open' => 0, 'act_late' => 0, 'rev_id' => null];
    try {
        $sc = sasaran_scorecard($d['year']);
        $d['total'] = $sc['summary']['total']; $d['ok'] = $sc['summary']['tercapai'] + $sc['summary']['jalur']; $d['gagal'] = $sc['summary']['gagal']; $d['score'] = $sc['summary']['score'];
        $r = db()->query("SELECT id, title, status, review_date FROM management_reviews WHERE deleted_at IS NULL ORDER BY COALESCE(review_date, period_end) DESC, id DESC LIMIT 1")->fetch();
        if ($r) { $d['rev_id'] = (int)$r['id']; $d['rev_status'] = $r['status']; $d['rev_date'] = $r['review_date']; $d['rev_title'] = $r['title']; }
        $a = db()->query("SELECT COUNT(*) n, COALESCE(SUM(due_date < CURDATE()),0) l FROM review_actions WHERE deleted_at IS NULL AND status NOT IN ('Selesai','Dibatalkan')")->fetch(PDO::FETCH_NUM);
        $d['act_open'] = (int)$a[0]; $d['act_late'] = (int)$a[1];
    } catch (Throwable $e) { error_log('QHSES sasaran_dash: ' . $e->getMessage()); }
    $_SESSION['_sasaran_dash'] = ['t' => time(), 'y' => (int)date('Y'), 'd' => $d];
    return $d;
}
