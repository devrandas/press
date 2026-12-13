<?php
/**
 * Contractor Safety Management System (CSMS): siklus pengelolaan keselamatan kontraktor.
 *
 *   1 Penilaian risiko pekerjaan   contractors.risk_level (menentukan dokumen wajib & masa berlaku prakualifikasi)
 *   2 Prakualifikasi & seleksi     contractor_evaluations (kontraktor.php)
 *   3 Persiapan sebelum kerja      dokumen wajib, induksi, sertifikat, kartu QR, gerbang (kontraktor.php)
 *   4 Pelaksanaan & pengawasan     PTW / JSA / Insiden / Jam Kerja tertaut ke kontraktor + contractor_violations (pelanggaran & sanksi)
 *   5 Evaluasi kinerja             contractor_perf (skor otomatis dari insiden, pelanggaran, jam kerja; LTIFR / TRIR per kontraktor)
 *   6 Penutupan kontrak            contractor_closeouts (syarat penutupan, pelajaran, rekomendasi)
 *
 * Aturan inti:
 *   - Skorsing Kontraktor aktif -> akses kontraktor Ditangguhkan (semua pekerjanya Tidak Boleh Masuk); Skorsing Pekerja -> pekerja itu saja;
 *     Stop Work aktif -> PTW baru kontraktor ditolak; Blacklist -> Status Kerja Sama kontraktor menjadi Blacklist.
 *     "Aktif" = status pelanggaran belum Ditutup dan (tanggal berakhir kosong atau belum lewat). Status turunan dihitung ulang tiap hari.
 *   - Evaluasi kinerja Final bergrade D (<= 12 bulan) menurunkan hasil prakualifikasi berikutnya dari Lulus menjadi Bersyarat.
 *   - Tinjauan penutupan hanya dapat Ditutup bila ada evaluasi Akhir Kontrak Final, pelajaran terisi, semua daftar periksa terpenuhi,
 *     tak ada pelanggaran / PTW terbuka; saat Ditutup kerja sama kontraktor menjadi Nonaktif (pekerja otomatis Tidak Boleh Masuk).
 *   - Jam kerja kontraktor dicatat sebagai baris terpisah di Jam Kerja (pilih Kontraktor); total situs = baris tanpa + dengan kontraktor.
 *
 * Skema dibuat otomatis (csms_ensure_schema) atau jalankan migrate_csms.sql bila user MySQL tak punya hak CREATE / ALTER.
 * Kolom contractor_id pada PTW / JSA / Insiden / Jam Kerja disembunyikan sampai kolomnya ada.
 */

const CSMS_SEVERITY_POINTS = ['Ringan' => 1, 'Sedang' => 3, 'Berat' => 6];
const CSMS_PERF_W = ['score_incident' => 30, 'score_discipline' => 25, 'score_ptw' => 20, 'score_comp' => 15, 'score_followup' => 10];
const CSMS_BLOCK_SANCTIONS = ['Skorsing Kontraktor'];
const CSMS_PERF_DUE_DAYS = 180;      // evaluasi berkala paling lambat tiap 6 bulan
const CSMS_PERF_GRACE_DAYS = 90;     // kontrak baru berjalan < 3 bulan belum wajib dievaluasi

function csms_tables(): array { return ['contractor_violations', 'contractor_perf', 'contractor_closeouts']; }
function csms_link_tables(): array { return ['permits', 'jsa', 'incidents', 'manhours']; }

// ---------------------------------------------------------------- skema

function csms_ddl(): array
{
    $s = [];
    $s[] = <<<'SQL'
CREATE TABLE IF NOT EXISTS `contractor_violations` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(190) NULL,
  `contractor_id` INT NULL,
  `worker_id` INT NULL,
  `violation_date` DATE NULL,
  `location` VARCHAR(190) NULL,
  `category` VARCHAR(80) NULL,
  `severity` VARCHAR(30) NULL,
  `points` INT NULL,
  `description` TEXT NULL,
  `sanction` VARCHAR(80) NULL,
  `sanction_until` DATE NULL,
  `reported_by` INT NULL,
  `status` VARCHAR(60) NULL DEFAULT 'Dilaporkan',
  `closing_note` TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT NULL,
  KEY `k_deleted_at` (`deleted_at`),
  KEY `k_cv_contractor` (`contractor_id`, `violation_date`),
  KEY `k_cv_worker` (`worker_id`),
  CONSTRAINT fk_cv_contractor FOREIGN KEY (`contractor_id`) REFERENCES `contractors`(id) ON DELETE SET NULL,
  CONSTRAINT fk_cv_worker FOREIGN KEY (`worker_id`) REFERENCES `contractor_workers`(id) ON DELETE SET NULL,
  CONSTRAINT fk_cv_reporter FOREIGN KEY (`reported_by`) REFERENCES `employees`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SQL;
    $s[] = <<<'SQL'
CREATE TABLE IF NOT EXISTS `contractor_perf` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(190) NULL,
  `contractor_id` INT NULL,
  `eval_type` VARCHAR(30) NULL DEFAULT 'Berkala',
  `period_start` DATE NULL,
  `period_end` DATE NULL,
  `evaluator_id` INT NULL,
  `man_hours` INT NULL,
  `incidents_n` INT NULL,
  `lti_n` INT NULL,
  `recordable_n` INT NULL,
  `fatal_n` INT NULL,
  `ltifr` DECIMAL(8,2) NULL,
  `trir` DECIMAL(8,2) NULL,
  `violation_n` INT NULL,
  `violation_pts` INT NULL,
  `score_incident` DECIMAL(5,1) NULL,
  `score_discipline` DECIMAL(5,1) NULL,
  `score_ptw` DECIMAL(5,1) NULL,
  `score_comp` DECIMAL(5,1) NULL,
  `score_followup` DECIMAL(5,1) NULL,
  `total_score` DECIMAL(5,1) NULL,
  `grade` VARCHAR(5) NULL,
  `result` VARCHAR(60) NULL,
  `recommendation` TEXT NULL,
  `notes` TEXT NULL,
  `status` VARCHAR(30) NULL DEFAULT 'Draft',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT NULL,
  KEY `k_deleted_at` (`deleted_at`),
  KEY `k_cp_contractor` (`contractor_id`, `period_end`),
  CONSTRAINT fk_cp_contractor FOREIGN KEY (`contractor_id`) REFERENCES `contractors`(id) ON DELETE SET NULL,
  CONSTRAINT fk_cp_evaluator FOREIGN KEY (`evaluator_id`) REFERENCES `employees`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SQL;
    $s[] = <<<'SQL'
CREATE TABLE IF NOT EXISTS `contractor_closeouts` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(190) NULL,
  `contractor_id` INT NULL,
  `closeout_date` DATE NULL,
  `completion` VARCHAR(60) NULL,
  `perf_id` INT NULL,
  `man_hours` INT NULL,
  `incidents_n` INT NULL,
  `violations_n` INT NULL,
  `hse_summary` TEXT NULL,
  `lessons_learned` TEXT NULL,
  `chk_site` VARCHAR(30) NULL DEFAULT 'Belum',
  `chk_equipment` VARCHAR(30) NULL DEFAULT 'Belum',
  `chk_passes` VARCHAR(30) NULL DEFAULT 'Belum',
  `chk_waste` VARCHAR(30) NULL DEFAULT 'Belum',
  `chk_docs` VARCHAR(30) NULL DEFAULT 'Belum',
  `recommendation` VARCHAR(60) NULL,
  `status` VARCHAR(30) NULL DEFAULT 'Draft',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT NULL,
  KEY `k_deleted_at` (`deleted_at`),
  KEY `k_cc_contractor` (`contractor_id`),
  CONSTRAINT fk_cc_contractor FOREIGN KEY (`contractor_id`) REFERENCES `contractors`(id) ON DELETE SET NULL,
  CONSTRAINT fk_cc_perf FOREIGN KEY (`perf_id`) REFERENCES `contractor_perf`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SQL;
    return $s;
}

/** Tabel CSMS (butuh hak CREATE) + kolom contractor_id pada tabel lain (butuh hak ALTER). false bila tabel gagal dibuat. */
function csms_ensure_schema(): bool
{
    static $ok = null;
    if ($ok !== null) return $ok;
    try {
        if (!kont_ready()) return $ok = false;   // butuh tabel contractors, contractor_workers, employees
        if (empty($_SESSION['_csms_schema'])) {
            foreach (csms_ddl() as $sql) db()->exec($sql);
            $_SESSION['_csms_schema'] = 1;
        }
        csms_links_ensure();
        return $ok = true;
    } catch (Throwable $e) {
        error_log('QHSES csms schema: ' . $e->getMessage());
        return $ok = false;
    }
}

/** Kolom contractor_id pada PTW / JSA / Insiden / Jam Kerja. Gagal ALTER tidak menghentikan aplikasi (kolom disembunyikan). */
function csms_links_ensure(): bool
{
    static $ok = null;
    if ($ok !== null) return $ok;
    if (!empty($_SESSION['_csms_links'])) return $ok = true;
    try {
        $pdo = db();
        $have = $pdo->query("SELECT TABLE_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND COLUMN_NAME = 'contractor_id' AND TABLE_NAME IN ('" . implode("','", csms_link_tables()) . "')")->fetchAll(PDO::FETCH_COLUMN);
        foreach (csms_link_tables() as $t) {
            if (in_array($t, $have, true)) continue;
            try { $pdo->exec("ALTER TABLE `$t` ADD COLUMN `contractor_id` INT NULL, ADD KEY `idx_{$t}_ctr` (`contractor_id`)"); }
            catch (PDOException $e) { if (stripos($e->getMessage(), 'Duplicate') === false) throw $e; }
            try { $pdo->exec("ALTER TABLE `$t` ADD CONSTRAINT `fk_{$t}_ctr` FOREIGN KEY (`contractor_id`) REFERENCES `contractors`(id) ON DELETE SET NULL"); }
            catch (PDOException $e) { error_log('QHSES csms ' . $t . '.contractor_id tanpa FK: ' . $e->getMessage()); }
        }
        $_SESSION['_csms_links'] = 1;
        return $ok = true;
    } catch (Throwable $e) {
        error_log('QHSES csms links: ' . $e->getMessage());
        return $ok = false;
    }
}
function csms_links_ready(): bool { return csms_links_ensure(); }

/** Pemeriksaan ringan (tanpa DDL) agar aman dipanggil dari kont_contractor_state / kont_worker_decision */
function csms_ready(): bool
{
    static $r = null;
    if ($r !== null) return $r;
    try {
        db()->query('SELECT 1 FROM contractor_violations LIMIT 1');
        db()->query('SELECT 1 FROM contractor_perf LIMIT 1');
        db()->query('SELECT 1 FROM contractor_closeouts LIMIT 1');
        return $r = true;
    } catch (Throwable $e) { return $r = false; }
}

// ---------------------------------------------------------------- data kinerja (insiden, pelanggaran, jam kerja)

function csms_q(string $sql, array $p = []): array { $s = db()->prepare($sql); $s->execute($p); return $s->fetchAll(); }

/** Angka kinerja satu kontraktor pada rentang tanggal. Insiden / jam kerja butuh kolom contractor_id (csms_links_ready). */
function csms_metrics(int $cid, ?string $from, ?string $to): array
{
    $m = ['man_hours' => 0, 'incidents_n' => 0, 'lti_n' => 0, 'recordable_n' => 0, 'fatal_n' => 0, 'other_n' => 0, 'ltifr' => null, 'trir' => null, 'violation_n' => 0, 'violation_pts' => 0];
    if ($cid < 1 || !$from || !$to) return $m;
    if (csms_links_ready()) {
        $m['man_hours'] = (int)(csms_q("SELECT COALESCE(SUM(man_hours),0) n FROM manhours WHERE contractor_id = ? AND period BETWEEN ? AND ?" . (csms_has_soft('manhours') ? ' AND deleted_at IS NULL' : ''), [$cid, substr($from, 0, 7), substr($to, 0, 7)])[0]['n'] ?? 0);
        foreach (csms_q('SELECT category, outcome, lost_days FROM incidents WHERE deleted_at IS NULL AND contractor_id = ? AND incident_date BETWEEN ? AND ?', [$cid, $from, $to]) as $i) {
            $cat = (string)$i['category'];
            $fatal = $cat === 'Fatality' || ($i['outcome'] ?? '') === 'Meninggal';
            $lti = $fatal || $cat === 'Lost Time Injury' || (int)($i['lost_days'] ?? 0) > 0;
            $m['incidents_n']++;
            if ($fatal) $m['fatal_n']++;
            if ($lti) $m['lti_n']++;
            if ($lti || in_array($cat, ['Medical Treatment', 'Restricted Work'], true)) $m['recordable_n']++;
            elseif (in_array($cat, ['Dangerous Occurrence', 'Kebakaran', 'Dampak Lingkungan', 'Kerusakan Properti'], true)) $m['other_n']++;
        }
        if ($m['man_hours'] > 0) { $m['ltifr'] = round($m['lti_n'] * 1000000 / $m['man_hours'], 2); $m['trir'] = round($m['recordable_n'] * 1000000 / $m['man_hours'], 2); }
    }
    $v = csms_q('SELECT COUNT(*) n, COALESCE(SUM(points),0) p FROM contractor_violations WHERE deleted_at IS NULL AND contractor_id = ? AND violation_date BETWEEN ? AND ?', [$cid, $from, $to])[0] ?? [];
    $m['violation_n'] = (int)($v['n'] ?? 0); $m['violation_pts'] = (int)($v['p'] ?? 0);
    return $m;
}
/** manhours memakai soft delete bila kolomnya ada (audit_ensure_schema) */
function csms_has_soft(string $t): bool
{
    static $c = [];
    if (isset($c[$t])) return $c[$t];
    try { db()->query("SELECT deleted_at FROM `$t` LIMIT 1"); return $c[$t] = true; } catch (Throwable $e) { return $c[$t] = false; }
}

// ---------------------------------------------------------------- skor evaluasi kinerja

/**
 * Skor otomatis: Insiden (bobot 30%) = 100 - 40 x LTI - 15 x cedera tercatat non-LTI - 10 x kejadian signifikan (nyaris celaka & P3K tidak mengurangi,
 * agar pelaporan tidak dihukum); korban jiwa = 0. Disiplin (25%) = 100 - 5 x poin pelanggaran (Ringan 1, Sedang 3, Berat 6).
 * Skor manual: Kepatuhan PTW / JSA & prosedur (20%), Kompetensi & kelengkapan dokumen (15%), Tindak lanjut & CAPA (10%).
 * Grade A >= 85, B 75-84, C 60-74, D < 60; korban jiwa pada periode = D.
 */
function csms_perf_compute(array &$d): void
{
    $m = csms_metrics((int)($d['contractor_id'] ?? 0), $d['period_start'] ?? null, $d['period_end'] ?? null);
    foreach (['man_hours', 'incidents_n', 'lti_n', 'recordable_n', 'fatal_n', 'ltifr', 'trir', 'violation_n', 'violation_pts'] as $k) $d[$k] = $m[$k];
    $nonLtiRec = max(0, $m['recordable_n'] - $m['lti_n']);
    $d['score_incident'] = $m['fatal_n'] > 0 ? 0.0 : (float)max(0, 100 - 40 * $m['lti_n'] - 15 * $nonLtiRec - 10 * $m['other_n']);
    $d['score_discipline'] = (float)max(0, 100 - 5 * $m['violation_pts']);
    $t = 0.0;
    foreach (CSMS_PERF_W as $k => $w) $t += (float)($d[$k] ?? 0) * $w / 100;
    $t = round($t, 1);
    $g = $t >= 85 ? 'A' : ($t >= 75 ? 'B' : ($t >= 60 ? 'C' : 'D'));
    if ($m['fatal_n'] > 0) $g = 'D';
    $d['total_score'] = $t; $d['grade'] = $g;
    $d['result'] = $g === 'D' ? 'Kurang' : ($g === 'C' ? 'Cukup' : 'Baik');
}

/** true bila evaluasi kinerja Final terakhir (<= 12 bulan) kontraktor ini bergrade D: prakualifikasi berikutnya maksimal Bersyarat */
function csms_perf_gate($contractorId): bool
{
    if (!$contractorId || !csms_ready()) return false;
    try {
        $r = csms_q("SELECT grade FROM contractor_perf WHERE deleted_at IS NULL AND status = 'Final' AND contractor_id = ? AND period_end >= ? ORDER BY period_end DESC, id DESC LIMIT 1",
            [(int)$contractorId, date('Y-m-d', strtotime('-12 months'))]);
        return ($r[0]['grade'] ?? '') === 'D';
    } catch (Throwable $e) { return false; }
}

// ---------------------------------------------------------------- sanksi aktif -> akses

const CSMS_ACTIVE_SQL = "status <> 'Ditutup' AND (sanction_until IS NULL OR sanction_until >= CURDATE())";

/** Pelanggaran bersanksi yang masih aktif untuk kontraktor: [sanction => [rows...]] */
function csms_active_sanctions(int $cid): array
{
    if ($cid < 1 || !csms_ready()) return [];
    $o = [];
    try {
        foreach (csms_q('SELECT id, code, sanction, sanction_until, worker_id FROM contractor_violations WHERE deleted_at IS NULL AND contractor_id = ? AND sanction IS NOT NULL AND ' . CSMS_ACTIVE_SQL . ' ORDER BY id', [$cid]) as $r) $o[(string)$r['sanction']][] = $r;
    } catch (Throwable $e) { error_log('QHSES csms_active_sanctions: ' . $e->getMessage()); }
    return $o;
}

/** Alasan & peringatan tambahan untuk kont_contractor_state: [reasons[], warnings[]] */
function csms_state_extra(array $c): array
{
    $reasons = []; $warn = [];
    $cid = (int)($c['id'] ?? 0);
    if ($cid < 1 || !csms_ready()) return [$reasons, $warn];
    try {
        $act = csms_active_sanctions($cid);
        foreach (CSMS_BLOCK_SANCTIONS as $sn) foreach ($act[$sn] ?? [] as $r)
            $reasons[] = 'Skorsing kontraktor (' . $r['code'] . ')' . ($r['sanction_until'] ? ' sampai ' . fdate($r['sanction_until']) : ' sampai dicabut') . '.';
        foreach ($act['Stop Work (Penghentian Pekerjaan)'] ?? [] as $r) $warn[] = 'Stop Work aktif (' . $r['code'] . '): PTW baru ditolak sampai dicabut.';
        $sp = 0; foreach (['Surat Peringatan 1', 'Surat Peringatan 2', 'Surat Peringatan 3'] as $sn) $sp += count($act[$sn] ?? []);
        if ($sp > 0) $warn[] = $sp . ' surat peringatan aktif.';
        $p = csms_q("SELECT grade, period_end FROM contractor_perf WHERE deleted_at IS NULL AND status = 'Final' AND contractor_id = ? ORDER BY period_end DESC, id DESC LIMIT 1", [$cid])[0] ?? null;
        if ($p && in_array($p['grade'], ['C', 'D'], true) && $p['period_end'] >= date('Y-m-d', strtotime('-12 months')))
            $warn[] = 'Evaluasi kinerja terakhir grade ' . $p['grade'] . ' (' . fdate($p['period_end']) . ')' . ($p['grade'] === 'D' ? ': prakualifikasi ulang maksimal Bersyarat.' : '.');
        $cl = csms_q("SELECT code FROM contractor_closeouts WHERE deleted_at IS NULL AND status = 'Ditutup' AND contractor_id = ? ORDER BY id DESC LIMIT 1", [$cid])[0] ?? null;
        if ($cl && ($c['status'] ?? '') === 'Aktif') $warn[] = 'Tinjauan penutupan kontrak ' . $cl['code'] . ' sudah Ditutup.';
    } catch (Throwable $e) { error_log('QHSES csms_state_extra: ' . $e->getMessage()); }
    return [$reasons, $warn];
}

/** Alasan seorang pekerja diskors (Skorsing Pekerja aktif), atau null */
function csms_worker_block(int $wid): ?string
{
    if ($wid < 1 || !csms_ready()) return null;
    try {
        $r = csms_q("SELECT code, sanction_until FROM contractor_violations WHERE deleted_at IS NULL AND worker_id = ? AND sanction = 'Skorsing Pekerja' AND " . CSMS_ACTIVE_SQL . ' ORDER BY id DESC LIMIT 1', [$wid])[0] ?? null;
        return $r ? 'Pekerja diskors (' . $r['code'] . ')' . ($r['sanction_until'] ? ' sampai ' . fdate($r['sanction_until']) : ' sampai dicabut') . '.' : null;
    } catch (Throwable $e) { return null; }
}

/** Alasan kontraktor tidak boleh membuat PTW baru (akses ditangguhkan / Nonaktif / Blacklist / Stop Work), atau null */
function csms_contractor_block($cid): ?string
{
    $cid = (int)$cid;
    if ($cid < 1) return null;
    $c = kont_contractor_fetch($cid);
    if (!$c) return 'Kontraktor tidak ditemukan.';
    $st = kont_contractor_state($c);
    if (in_array($st['access'], ['Blacklist', 'Ditangguhkan', 'Belum Prakualifikasi'], true))
        return 'Kontraktor ' . $c['name'] . ' berstatus ' . $st['access'] . '.' . ($st['reasons'] ? ' ' . $st['reasons'][0] : '');
    foreach (csms_active_sanctions($cid)['Stop Work (Penghentian Pekerjaan)'] ?? [] as $r)
        return 'Kontraktor ' . $c['name'] . ' dalam Stop Work (' . $r['code'] . '): PTW baru tidak dapat dibuat sampai dicabut.';
    return null;
}

// ---------------------------------------------------------------- hook simpan

function csms_before_save(string $t, array &$d, ?int $id): void
{
    switch ($t) {
        case 'contractor_violations':
            $d['points'] = CSMS_SEVERITY_POINTS[(string)($d['severity'] ?? '')] ?? 0;
            if (!empty($d['sanction']) && ($d['status'] ?? '') === 'Dilaporkan') $d['status'] = 'Sanksi Dijatuhkan';
            if (($d['sanction'] ?? '') !== 'Skorsing Pekerja' && empty($d['worker_id'])) $d['worker_id'] = null;
            if (($d['sanction'] ?? '') === 'Tanpa Sanksi (Pembinaan)') $d['sanction_until'] = null;
            break;
        case 'contractor_perf':
            csms_perf_compute($d);
            break;
        case 'contractor_closeouts':
            $c = !empty($d['contractor_id']) ? kont_contractor_fetch((int)$d['contractor_id']) : null;
            $from = $c['contract_start'] ?? null; $to = $d['closeout_date'] ?? null;
            if (!$from && $to) $from = date('Y-m-d', strtotime($to . ' -5 years'));
            $m = csms_metrics((int)($d['contractor_id'] ?? 0), $from, $to);
            $d['man_hours'] = $m['man_hours']; $d['incidents_n'] = $m['incidents_n']; $d['violations_n'] = $m['violation_n'];
            break;
    }
}

function csms_validate(string $t, array $d, ?array $before): array
{
    $e = []; $today = date('Y-m-d');
    $blank = fn(string $k): bool => trim((string)($d[$k] ?? '')) === '';
    switch ($t) {
        case 'contractor_violations':
            if (!empty($d['violation_date']) && (string)$d['violation_date'] > $today) $e['violation_date'] = 'Tanggal pelanggaran tidak boleh di masa depan.';
            if (!empty($d['sanction_until']) && !empty($d['violation_date']) && (string)$d['sanction_until'] < (string)$d['violation_date']) $e['sanction_until'] = 'Sanksi berlaku sampai tidak boleh sebelum tanggal pelanggaran.';
            if (!empty($d['worker_id'])) {
                $w = csms_q('SELECT contractor_id FROM contractor_workers WHERE id = ? AND deleted_at IS NULL', [(int)$d['worker_id']])[0] ?? null;
                if (!$w) $e['worker_id'] = 'Pekerja tidak ditemukan.';
                elseif ((int)$w['contractor_id'] !== (int)($d['contractor_id'] ?? 0)) $e['worker_id'] = 'Pekerja ini bukan dari kontraktor yang dipilih.';
            }
            if (($d['sanction'] ?? '') === 'Skorsing Pekerja' && empty($d['worker_id'])) $e['worker_id'] = 'Pilih pekerja yang diskors.';
            if (($d['severity'] ?? '') === 'Berat' && in_array($d['sanction'] ?? '', ['Teguran Lisan', 'Tanpa Sanksi (Pembinaan)'], true))
                $e['sanction'] = 'Pelanggaran Berat minimal Surat Peringatan; teguran lisan / pembinaan saja tidak memadai.';
            if (($d['status'] ?? '') === 'Ditutup' && $blank('sanction')) $e['sanction'] = 'Tentukan sanksi (atau Tanpa Sanksi / Pembinaan) sebelum pelanggaran ditutup.';
            if (($d['status'] ?? '') === 'Ditutup' && $blank('closing_note')) $e['closing_note'] = 'Catatan penutupan wajib diisi (tindakan perbaikan / bukti sanksi dijalankan).';
            break;
        case 'contractor_perf':
            if (!empty($d['period_start']) && !empty($d['period_end']) && (string)$d['period_end'] < (string)$d['period_start']) $e['period_end'] = 'Akhir periode tidak boleh sebelum awal periode.';
            if (!empty($d['period_end']) && (string)$d['period_end'] > date('Y-m-d', strtotime('+7 days'))) $e['period_end'] = 'Periode evaluasi tidak boleh di masa depan.';
            if (empty($e)) {
                $tmp = $d; csms_perf_compute($tmp);
                if (in_array($tmp['grade'], ['C', 'D'], true) && $blank('recommendation'))
                    $e['recommendation'] = 'Grade ' . $tmp['grade'] . ' (skor ' . $tmp['total_score'] . '): tuliskan rekomendasi (pembinaan, syarat perbaikan, atau keputusan kerja sama).';
                if (($d['status'] ?? '') === 'Final' && empty($d['evaluator_id'])) $e['evaluator_id'] = 'Evaluator wajib diisi sebelum evaluasi difinalkan.';
            }
            break;
        case 'contractor_closeouts':
            if (($before['status'] ?? '') === 'Ditutup' && (user()['role'] ?? '') !== 'admin') { $e['_'] = 'Tinjauan penutupan yang sudah Ditutup terkunci. Hanya Admin yang dapat mengubahnya.'; break; }
            if (($d['status'] ?? '') === 'Ditutup' && ($before['status'] ?? '') !== 'Ditutup') $e += csms_closeout_problems($d);
            break;
    }
    return $e;
}

/** Syarat penutupan kontrak (hanya saat status BERUBAH ke Ditutup) */
function csms_closeout_problems(array $d): array
{
    $e = []; $cid = (int)($d['contractor_id'] ?? 0);
    $blank = fn(string $k): bool => trim((string)($d[$k] ?? '')) === '';
    $p = !empty($d['perf_id']) ? (csms_q('SELECT contractor_id, eval_type, status FROM contractor_perf WHERE id = ? AND deleted_at IS NULL', [(int)$d['perf_id']])[0] ?? null) : null;
    if (!$p) $e['perf_id'] = 'Penutupan wajib merujuk evaluasi kinerja Akhir Kontrak yang sudah Final. Buat di menu Evaluasi Kinerja Kontraktor lebih dulu.';
    elseif ((int)$p['contractor_id'] !== $cid) $e['perf_id'] = 'Evaluasi kinerja ini milik kontraktor lain.';
    elseif ($p['eval_type'] !== 'Akhir Kontrak' || $p['status'] !== 'Final') $e['perf_id'] = 'Evaluasi kinerja harus berjenis Akhir Kontrak dan berstatus Final.';
    if ($blank('lessons_learned')) $e['lessons_learned'] = 'Pelajaran yang didapat (lessons learned) wajib diisi sebelum penutupan.';
    if ($blank('hse_summary')) $e['hse_summary'] = 'Ringkasan kinerja HSE selama kontrak wajib diisi.';
    if ($blank('recommendation')) $e['recommendation'] = 'Pilih rekomendasi untuk kerja sama berikutnya.';
    foreach (['chk_site' => 'Lokasi dibersihkan & dikembalikan', 'chk_equipment' => 'Peralatan kontraktor dikeluarkan', 'chk_passes' => 'Kartu pekerja ditarik / akses dicabut', 'chk_waste' => 'Limbah & material sisa ditangani', 'chk_docs' => 'Laporan akhir & dokumen HSE diserahkan'] as $k => $lbl)
        if (($d[$k] ?? 'Belum') === 'Belum') { $e[$k] = $lbl . ': pilih Ya atau Tidak Berlaku sebelum menutup.'; }
    if ($cid > 0) {
        $n = csms_q("SELECT COUNT(*) n FROM contractor_violations WHERE deleted_at IS NULL AND contractor_id = ? AND status <> 'Ditutup'", [$cid])[0]['n'] ?? 0;
        if ((int)$n > 0) $e['_'] = 'Masih ada ' . (int)$n . ' pelanggaran kontraktor yang belum Ditutup. Selesaikan di menu Pelanggaran & Sanksi Kontraktor.';
        if (csms_links_ready()) {
            $o = csms_q("SELECT COUNT(*) n FROM permits WHERE deleted_at IS NULL AND contractor_id = ? AND status NOT IN ('Selesai','Ditolak')", [$cid])[0]['n'] ?? 0;
            if ((int)$o > 0) $e['_'] = trim(($e['_'] ?? '') . ' Masih ada ' . (int)$o . ' PTW kontraktor yang belum Selesai / Ditolak.');
        }
    }
    return $e;
}

/** Validasi PTW: kontraktor yang ditangguhkan / Stop Work tidak boleh dipakai pada PTW baru atau saat kontraktor diganti */
function csms_validate_permit(array $d, ?array $before): array
{
    if (!csms_ready() || !csms_links_ready() || empty($d['contractor_id'])) return [];
    if ($before && (int)($before['contractor_id'] ?? 0) === (int)$d['contractor_id']) return [];
    $why = csms_contractor_block($d['contractor_id']);
    return $why ? ['contractor_id' => $why] : [];
}

function csms_delete_block(string $t, int $id): ?string
{
    if (!csms_ready()) return null;
    try {
        if ($t === 'contractor_perf' && ((int)(csms_q('SELECT COUNT(*) n FROM contractor_closeouts WHERE deleted_at IS NULL AND perf_id = ?', [$id])[0]['n'] ?? 0)) > 0)
            return 'Evaluasi ini dirujuk oleh tinjauan penutupan kontrak sehingga tidak dapat dihapus.';
        if ($t === 'contractor_closeouts' && (csms_q('SELECT status FROM contractor_closeouts WHERE id = ?', [$id])[0]['status'] ?? '') === 'Ditutup')
            return 'Tinjauan penutupan yang sudah Ditutup tidak dapat dihapus (jejak audit).';
        if ($t === 'contractor_violations' && (csms_q('SELECT status FROM contractor_violations WHERE id = ?', [$id])[0]['status'] ?? '') === 'Ditutup')
            return 'Pelanggaran yang sudah Ditutup tidak dapat dihapus (jejak audit).';
        if ($t === 'contractors' && csms_ready()) {
            $n = (int)(csms_q('SELECT (SELECT COUNT(*) FROM contractor_violations WHERE deleted_at IS NULL AND contractor_id = ?) + (SELECT COUNT(*) FROM contractor_perf WHERE deleted_at IS NULL AND contractor_id = ?) + (SELECT COUNT(*) FROM contractor_closeouts WHERE deleted_at IS NULL AND contractor_id = ?) n', [$id, $id, $id])[0]['n'] ?? 0);
            if ($n > 0) return 'Kontraktor ini sudah punya catatan pelanggaran, evaluasi kinerja, atau penutupan kontrak sehingga tidak dapat dihapus (jejak audit). Ubah Status Kerja Sama menjadi Nonaktif.';
        }
    } catch (Throwable $e) { error_log('QHSES csms_delete_block: ' . $e->getMessage()); }
    return null;
}

/** Setelah simpan / hapus: samakan status akses kontraktor, Blacklist, dan penutupan kerja sama */
function csms_after_change(string $table, int $id, ?array $before = null): void
{
    if (!in_array($table, csms_tables(), true) || !csms_ready()) return;
    try {
        $r = csms_q("SELECT * FROM `$table` WHERE id = ?", [$id])[0] ?? null;
        $cids = array_unique(array_filter([(int)($r['contractor_id'] ?? 0), (int)($before['contractor_id'] ?? 0)]));
        if ($r && $table === 'contractor_violations' && ($r['sanction'] ?? '') === 'Blacklist Kontraktor' && !$r['deleted_at'] && (int)$r['contractor_id'] > 0) {
            $c = kont_contractor_fetch((int)$r['contractor_id']);
            if ($c && $c['status'] !== 'Blacklist') {
                $note = 'Sanksi ' . $r['code'] . ': ' . mb_substr((string)$r['description'], 0, 200);
                db()->prepare("UPDATE contractors SET status = 'Blacklist', status_note = ? WHERE id = ?")->execute([$note, (int)$c['id']]);
                audit_log('status', 'contractors', (int)$c['id'], $c['code'], 'Kontraktor di-blacklist oleh sanksi ' . $r['code'], ['status' => ['label' => 'Status Kerja Sama', 'old' => $c['status'], 'new' => 'Blacklist']]);
            }
        }
        if ($r && $table === 'contractor_closeouts' && $r['status'] === 'Ditutup' && !$r['deleted_at'] && ($before['status'] ?? '') !== 'Ditutup' && (int)$r['contractor_id'] > 0) {
            $c = kont_contractor_fetch((int)$r['contractor_id']);
            if ($c && $c['status'] === 'Aktif') {
                db()->prepare("UPDATE contractors SET status = 'Nonaktif', status_note = ? WHERE id = ?")->execute(['Kontrak ditutup (' . $r['code'] . ')', (int)$c['id']]);
                audit_log('status', 'contractors', (int)$c['id'], $c['code'], 'Kerja sama dinonaktifkan oleh penutupan kontrak ' . $r['code'], ['status' => ['label' => 'Status Kerja Sama', 'old' => 'Aktif', 'new' => 'Nonaktif']]);
            }
        }
        foreach ($cids as $cid) kont_sync_contractor((int)$cid);   // akses kontraktor & pekerja dihitung ulang
    } catch (Throwable $e) { error_log('QHSES csms_after_change: ' . $e->getMessage()); }
}

/** Catatan setelah simpan (ditambahkan ke pesan sukses) */
function csms_after_note(string $table, int $id): ?string
{
    if (!csms_ready()) return null;
    try {
        $r = csms_q("SELECT * FROM `$table` WHERE id = ?", [$id])[0] ?? null;
        if (!$r) return null;
        if ($table === 'contractor_violations' && !empty($r['sanction']) && $r['status'] !== 'Ditutup') {
            if ($r['sanction'] === 'Skorsing Kontraktor') return 'Kontraktor ditangguhkan: semua pekerjanya Tidak Boleh Masuk' . ($r['sanction_until'] ? ' sampai ' . fdate($r['sanction_until']) : ' sampai pelanggaran ditutup') . '.';
            if ($r['sanction'] === 'Skorsing Pekerja') return 'Pekerja tersebut Tidak Boleh Masuk selama skorsing.';
            if ($r['sanction'] === 'Blacklist Kontraktor') return 'Kontraktor masuk daftar hitam (Blacklist).';
            if ($r['sanction'] === 'Stop Work (Penghentian Pekerjaan)') return 'Stop Work aktif: PTW baru kontraktor ditolak sampai pelanggaran ditutup.';
        }
        if ($table === 'contractor_perf' && $r['status'] === 'Final' && $r['grade'] === 'D') return 'Grade D: prakualifikasi ulang kontraktor ini maksimal Bersyarat selama 12 bulan.';
        if ($table === 'contractor_closeouts' && $r['status'] === 'Ditutup') return 'Kontrak ditutup: kerja sama kontraktor menjadi Nonaktif dan pekerjanya Tidak Boleh Masuk.';
    } catch (Throwable $e) {}
    return null;
}

// ---------------------------------------------------------------- jatuh tempo evaluasi & pengingat

/** Kontraktor aktif yang evaluasi kinerjanya terlambat: [['c' => baris kontraktor, 'kind' => 'berkala'|'akhir', 'last' => tanggal|null, 'late_days' => int]] */
function csms_perf_due(): array
{
    if (!csms_ready()) return [];
    $out = []; $today = date('Y-m-d');
    try {
        $rows = csms_q("SELECT c.*, (SELECT MAX(p.period_end) FROM contractor_perf p WHERE p.contractor_id = c.id AND p.deleted_at IS NULL AND p.status = 'Final') AS last_perf,
                (SELECT COUNT(*) FROM contractor_perf p WHERE p.contractor_id = c.id AND p.deleted_at IS NULL AND p.status = 'Final' AND p.eval_type = 'Akhir Kontrak') AS has_final,
                (SELECT COUNT(*) FROM contractor_closeouts k WHERE k.contractor_id = c.id AND k.deleted_at IS NULL AND k.status = 'Ditutup') AS closed
            FROM contractors c WHERE c.deleted_at IS NULL AND c.status = 'Aktif'");
        foreach ($rows as $c) {
            if ((int)$c['closed'] > 0) continue;
            $start = $c['contract_start'] ?: substr((string)$c['created_at'], 0, 10);
            if (!empty($c['contract_end']) && $c['contract_end'] < $today && !(int)$c['has_final']) {
                $out[] = ['c' => $c, 'kind' => 'akhir', 'last' => $c['last_perf'], 'late_days' => (int)floor((strtotime($today) - strtotime($c['contract_end'])) / 86400)];
                continue;
            }
            if ($start > date('Y-m-d', strtotime('-' . CSMS_PERF_GRACE_DAYS . ' days'))) continue;
            $ref = $c['last_perf'] ?: $start;
            $due = date('Y-m-d', strtotime($ref . ' +' . CSMS_PERF_DUE_DAYS . ' days'));
            if ($due < $today) $out[] = ['c' => $c, 'kind' => 'berkala', 'last' => $c['last_perf'], 'late_days' => (int)floor((strtotime($today) - strtotime($due)) / 86400)];
        }
    } catch (Throwable $e) { error_log('QHSES csms_perf_due: ' . $e->getMessage()); }
    return $out;
}

function csms_reminders(): array
{
    if (!csms_ready()) return [];
    $out = [];
    foreach (csms_perf_due() as $r)
        $out[] = ['lvl' => $r['late_days'] > 60 ? 'red' : 'amber', 'title' => ($r['kind'] === 'akhir' ? 'Evaluasi akhir kontrak · ' : 'Evaluasi kinerja berkala · ') . $r['c']['name'],
            'sub' => $r['kind'] === 'akhir' ? 'Kontrak berakhir ' . fdate($r['c']['contract_end']) . ', evaluasi Akhir Kontrak belum Final' : ($r['last'] ? 'Evaluasi terakhir ' . fdate($r['last']) : 'Belum pernah dievaluasi') . ' · terlambat ' . $r['late_days'] . ' hari',
            'date' => null, 'href' => 'module.php?m=contractor_perf&a=new&contractor_id=' . (int)$r['c']['id']];
    try {
        foreach (csms_q("SELECT v.id, v.code, v.sanction, c.name FROM contractor_violations v JOIN contractors c ON c.id = v.contractor_id WHERE v.deleted_at IS NULL AND c.deleted_at IS NULL AND v.status <> 'Ditutup' AND v.sanction IN ('Skorsing Kontraktor','Stop Work (Penghentian Pekerjaan)','Blacklist Kontraktor') AND (v.sanction_until IS NULL OR v.sanction_until >= CURDATE())") as $v)
            $out[] = ['lvl' => 'red', 'title' => $v['sanction'] . ' · ' . $v['name'], 'sub' => 'Pelanggaran ' . $v['code'] . ' belum ditutup', 'date' => null, 'href' => 'module.php?m=contractor_violations&q=' . urlencode($v['code'])];
    } catch (Throwable $e) { error_log('QHSES csms_reminders: ' . $e->getMessage()); }
    return $out;
}

// ---------------------------------------------------------------- papan CSMS

/** Data papan: satu baris per kontraktor beserta status 6 tahap */
function csms_board(bool $withInactive = false): array
{
    $pdo = db(); $today = date('Y-m-d'); $rows = [];
    $cs = csms_q('SELECT * FROM contractors WHERE deleted_at IS NULL' . ($withInactive ? '' : " AND status = 'Aktif'") . ' ORDER BY name');
    $ready = csms_ready();
    $due = []; foreach (csms_perf_due() as $r) $due[(int)$r['c']['id']] = $r;
    $wk = []; foreach (csms_q("SELECT contractor_id, COUNT(*) n, COALESCE(SUM(pass_status IN ('Boleh Masuk','Bersyarat')),0) ok FROM contractor_workers WHERE deleted_at IS NULL AND status = 'Aktif' GROUP BY contractor_id") as $r) $wk[(int)$r['contractor_id']] = $r;
    $perf = []; $vio = []; $clo = []; $ptw = [];
    if ($ready) {
        foreach (csms_q("SELECT p.contractor_id, p.grade, p.total_score, p.period_end, p.eval_type FROM contractor_perf p JOIN (SELECT contractor_id, MAX(id) mid FROM contractor_perf WHERE deleted_at IS NULL AND status = 'Final' GROUP BY contractor_id) x ON x.mid = p.id") as $r) $perf[(int)$r['contractor_id']] = $r;
        foreach (csms_q('SELECT contractor_id, COUNT(*) n, COALESCE(SUM(sanction IS NOT NULL),0) s FROM contractor_violations WHERE deleted_at IS NULL AND ' . CSMS_ACTIVE_SQL . ' GROUP BY contractor_id') as $r) $vio[(int)$r['contractor_id']] = $r;
        foreach (csms_q("SELECT contractor_id, status, code FROM contractor_closeouts WHERE deleted_at IS NULL ORDER BY id") as $r) $clo[(int)$r['contractor_id']] = $r;
    }
    if (csms_links_ready()) foreach (csms_q("SELECT contractor_id, COUNT(*) n FROM permits WHERE deleted_at IS NULL AND contractor_id IS NOT NULL AND status NOT IN ('Selesai','Ditolak') GROUP BY contractor_id") as $r) $ptw[(int)$r['contractor_id']] = (int)$r['n'];
    foreach ($cs as $c) {
        $id = (int)$c['id']; $st = kont_contractor_state($c);
        $res = (string)($c['last_result'] ?? '');
        $s2 = !$res ? ['red', 'Belum'] : (in_array($st['access'], ['Belum Prakualifikasi'], true) ? ['red', 'Belum'] : ($res === 'Tidak Lulus' || (!empty($c['prequal_expiry']) && $c['prequal_expiry'] < $today) ? ['red', $res === 'Tidak Lulus' ? 'Tidak Lulus' : 'Kedaluwarsa'] : [$res === 'Bersyarat' ? 'amber' : 'green', $res . ($c['last_grade'] ? ' · ' . $c['last_grade'] : '')]));
        $w = $wk[$id] ?? ['n' => 0, 'ok' => 0];
        $docs = (string)($c['docs_status'] ?? '');
        $s3 = in_array($docs, ['Ada yang Kedaluwarsa', 'Tidak Lengkap'], true) || ((int)$w['n'] > 0 && (int)$w['ok'] === 0) ? 'red' : ($docs === 'Segera Berakhir' || ((int)$w['n'] > (int)$w['ok']) || (int)$w['n'] === 0 ? 'amber' : 'green');
        $v = $vio[$id] ?? ['n' => 0, 's' => 0];
        $acc = $st['access'];
        $s4 = in_array($acc, ['Ditangguhkan', 'Blacklist', 'Belum Prakualifikasi'], true) ? 'red' : (((int)$v['n'] > 0 || $acc === 'Bersyarat') ? 'amber' : 'green');
        $p = $perf[$id] ?? null; $d = $due[$id] ?? null;
        $s5 = $d ? ['red', 'Terlambat ' . $d['late_days'] . ' hr'] : ($p ? [in_array($p['grade'], ['A', 'B'], true) ? 'green' : ($p['grade'] === 'C' ? 'amber' : 'red'), 'Grade ' . $p['grade'] . ' · ' . fdate($p['period_end'])] : ['gray', 'Belum dinilai']);
        $k = $clo[$id] ?? null;
        $s6 = $k ? [$k['status'] === 'Ditutup' ? 'green' : 'amber', $k['status']] : ['gray', '—'];
        $rows[] = ['c' => $c, 'access' => $acc, 'reasons' => $st['reasons'], 'warnings' => $st['warnings'],
            's1' => [($c['risk_level'] === 'Tinggi') ? 'amber' : 'green', (string)$c['risk_level']],
            's2' => $s2, 's3' => [$s3, $docs . ' · ' . (int)$w['ok'] . '/' . (int)$w['n'] . ' pekerja'],
            's4' => [$s4, $acc . ((int)$v['n'] ? ' · ' . (int)$v['n'] . ' pelanggaran aktif' : '') . (($ptw[$id] ?? 0) ? ' · ' . $ptw[$id] . ' PTW' : '')],
            's5' => $s5, 's6' => $s6];
    }
    return $rows;
}

/** Ringkasan 12 bulan terakhir per kontraktor (jam kerja, LTI, LTIFR, TRIR) */
function csms_rates(): array
{
    if (!csms_links_ready()) return [];
    $from = date('Y-m-d', strtotime('-12 months')); $to = date('Y-m-d'); $out = [];
    foreach (csms_q("SELECT id, code, name FROM contractors WHERE deleted_at IS NULL AND status = 'Aktif' ORDER BY name") as $c) {
        $m = csms_metrics((int)$c['id'], $from, $to);
        if ($m['man_hours'] > 0 || $m['incidents_n'] > 0) $out[] = ['c' => $c] + $m;
    }
    return $out;
}

function csms_stats(): array
{
    $z = ['active' => 0, 'blocked' => 0, 'viol_open' => 0, 'perf_late' => 0, 'ltifr' => null, 'closed_pending' => 0];
    if (!csms_ready()) return $z;
    try {
        $z['active'] = (int)csms_q("SELECT COUNT(*) n FROM contractors WHERE deleted_at IS NULL AND status = 'Aktif'")[0]['n'];
        $z['blocked'] = (int)csms_q("SELECT COUNT(*) n FROM contractors WHERE deleted_at IS NULL AND status = 'Aktif' AND access_status IN ('Ditangguhkan','Belum Prakualifikasi')")[0]['n'];
        $z['viol_open'] = (int)csms_q('SELECT COUNT(*) n FROM contractor_violations WHERE deleted_at IS NULL AND ' . CSMS_ACTIVE_SQL)[0]['n'];
        $z['perf_late'] = count(csms_perf_due());
        $z['closed_pending'] = (int)csms_q("SELECT COUNT(*) n FROM contractor_closeouts WHERE deleted_at IS NULL AND status <> 'Ditutup'")[0]['n'];
        if (csms_links_ready()) {
            $m = ['mh' => 0, 'lti' => 0];
            foreach (csms_rates() as $r) { $m['mh'] += $r['man_hours']; $m['lti'] += $r['lti_n']; }
            if ($m['mh'] > 0) $z['ltifr'] = round($m['lti'] * 1000000 / $m['mh'], 2);
        }
    } catch (Throwable $e) { error_log('QHSES csms_stats: ' . $e->getMessage()); }
    return $z;
}
