<?php
/**
 * Management of Change (MOC): ISO 45001:2018 klausul 8.1.3 dan ISO 14001:2015 klausul 8.1.
 *
 * Modul `moc` (Permohonan Perubahan) dan `moc_tasks` (Tindak Lanjut MOC) didefinisikan di modules.json (CRUD generik).
 * File ini berisi hal-hal di luar CRUD:
 *  - skema (dibuat otomatis saat login pertama setelah pembaruan, atau jalankan migrate_moc.sql)
 *  - tingkat risiko otomatis dari penilaian dampak K3 / lingkungan / mutu / hukum
 *  - aturan alur (validasi): persetujuan 4 tahap (approval.php, entitas `moc`), syarat Implementasi, Verifikasi, dan Penutupan
 *  - pencegahan hapus, statistik dashboard, pengingat, dan PDF
 *
 * Alur status:
 *   Draft -> Penilaian Risiko -> Menunggu Persetujuan -> Disetujui -> Implementasi -> Verifikasi -> Ditutup
 *   (Ditolak / Dibatalkan di luar jalur utama). "Menunggu Persetujuan", "Disetujui", dan "Ditolak" ditetapkan otomatis oleh
 *   tanda tangan digital (tidak bisa dipilih manual). Perubahan jenis Darurat boleh masuk Implementasi sebelum persetujuan lengkap,
 *   tetapi persetujuan susulan wajib lengkap sebelum Ditutup.
 */

require_once __DIR__ . '/pdf.php';

/** Tabel modul MOC */
function moc_tables(): array
{
    return ['moc_requests', 'moc_tasks'];
}

/** Pernyataan CREATE TABLE IF NOT EXISTS, berurutan menurut ketergantungan kunci asing */
function moc_ddl(): array
{
    $s = [];
    $s[] = <<<'SQL'
CREATE TABLE IF NOT EXISTS `moc_requests` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(190) NULL,
  `request_date` DATE NULL,
  `title` VARCHAR(255) NULL,
  `change_type` VARCHAR(80) NULL,
  `change_nature` VARCHAR(30) NULL DEFAULT 'Permanen',
  `temp_end_date` DATE NULL,
  `department_id` INT NULL,
  `location` VARCHAR(190) NULL,
  `requester_id` INT NULL,
  `pic_id` INT NULL,
  `description` TEXT NULL,
  `reason` TEXT NULL,
  `planned_start` DATE NULL,
  `planned_end` DATE NULL,
  `impact_ohs` VARCHAR(20) NULL,
  `impact_env` VARCHAR(20) NULL,
  `impact_quality` VARCHAR(20) NULL,
  `legal_impact` VARCHAR(10) NULL,
  `risk_level` VARCHAR(20) NULL,
  `hira_id` INT NULL,
  `risk_assessment` TEXT NULL,
  `controls` TEXT NULL,
  `consultation` VARCHAR(60) NULL,
  `communication` TEXT NULL,
  `training_required` VARCHAR(10) NULL,
  `contractor_affected` VARCHAR(10) NULL,
  `docs_affected` TEXT NULL,
  `implemented_date` DATE NULL,
  `pssr_done` VARCHAR(30) NULL,
  `pssr_notes` TEXT NULL,
  `unintended` TEXT NULL,
  `effectiveness` TEXT NULL,
  `closed_date` DATE NULL,
  `status` VARCHAR(40) NULL DEFAULT 'Draft',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT NULL,
  KEY `k_deleted_at` (`deleted_at`),
  KEY `k_moc_status` (`status`),
  CONSTRAINT fk_moc_department FOREIGN KEY (`department_id`) REFERENCES `departments`(id) ON DELETE SET NULL,
  CONSTRAINT fk_moc_requester FOREIGN KEY (`requester_id`) REFERENCES `employees`(id) ON DELETE SET NULL,
  CONSTRAINT fk_moc_pic FOREIGN KEY (`pic_id`) REFERENCES `employees`(id) ON DELETE SET NULL,
  CONSTRAINT fk_moc_hira FOREIGN KEY (`hira_id`) REFERENCES `hira`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SQL;
    $s[] = <<<'SQL'
CREATE TABLE IF NOT EXISTS `moc_tasks` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(190) NULL,
  `moc_id` INT NULL,
  `phase` VARCHAR(40) NULL,
  `action` TEXT NULL,
  `pic_id` INT NULL,
  `due_date` DATE NULL,
  `completed_date` DATE NULL,
  `evidence` TEXT NULL,
  `status` VARCHAR(30) NULL DEFAULT 'Open',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT NULL,
  KEY `k_deleted_at` (`deleted_at`),
  KEY `k_mt_moc` (`moc_id`),
  CONSTRAINT fk_mt_moc FOREIGN KEY (`moc_id`) REFERENCES `moc_requests`(id) ON DELETE SET NULL,
  CONSTRAINT fk_mt_pic FOREIGN KEY (`pic_id`) REFERENCES `employees`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SQL;
    return $s;
}

/** Buat tabel bila belum ada. false bila user MySQL tak punya hak CREATE (jalankan migrate_moc.sql). */
function moc_ensure_schema(): bool
{
    static $ok = null;
    if ($ok !== null) return $ok;
    try {
        if (empty($_SESSION['_moc_schema'])) {
            foreach (moc_ddl() as $sql) db()->exec($sql);
            $_SESSION['_moc_schema'] = 1;
        }
        return $ok = true;
    } catch (Throwable $e) {
        error_log('QHSES moc schema: ' . $e->getMessage());
        return $ok = false;
    }
}

/** Halaman yang memerlukan skema: hentikan dengan petunjuk bila belum ada */
function moc_require_ready(): void
{
    if (moc_ensure_schema()) return;
    http_response_code(500);
    exit('<h3>Pembaruan database diperlukan</h3><p>Modul Management of Change (MOC) membutuhkan tabel <code>moc_requests</code> dan <code>moc_tasks</code>. '
        . 'Aplikasi tidak dapat membuatnya otomatis (user MySQL tanpa hak CREATE). Jalankan <code>migrate_moc.sql</code> di phpMyAdmin, lalu muat ulang halaman ini.</p>');
}

// ---------------------------------------------------------------- definisi alur

/** Status yang hanya boleh ditetapkan oleh alur tanda tangan digital */
function moc_workflow_statuses(): array { return ['Menunggu Persetujuan', 'Disetujui', 'Ditolak']; }

/** Status ketika perubahan sudah berjalan di lapangan (persetujuan tidak boleh ditarik lagi) */
function moc_live_statuses(): array { return ['Implementasi', 'Verifikasi', 'Ditutup']; }

function moc_level_rank(?string $v): int { return ['Tidak Ada' => 0, 'Rendah' => 1, 'Sedang' => 2, 'Tinggi' => 3][(string)$v] ?? 0; }

/** Tingkat risiko perubahan = dampak tertinggi; dampak hukum "Ya" menaikkan minimal ke Sedang. Hasil: Rendah / Sedang / Tinggi */
function moc_risk_level(array $d): string
{
    $r = max(moc_level_rank($d['impact_ohs'] ?? null), moc_level_rank($d['impact_env'] ?? null), moc_level_rank($d['impact_quality'] ?? null));
    if (($d['legal_impact'] ?? '') === 'Ya') $r = max($r, 2);
    return $r >= 3 ? 'Tinggi' : ($r === 2 ? 'Sedang' : 'Rendah');
}

function moc_fetch(int $id): ?array
{
    $s = db()->prepare('SELECT m.*, d.name AS dept_name, rq.name AS req_name, rq.nik AS req_nik, rq.position AS req_pos,
            pc.name AS pic_name, pc.nik AS pic_nik, h.code AS hira_code, h.activity AS hira_activity
        FROM moc_requests m
        LEFT JOIN departments d ON d.id = m.department_id
        LEFT JOIN employees rq ON rq.id = m.requester_id
        LEFT JOIN employees pc ON pc.id = m.pic_id
        LEFT JOIN hira h ON h.id = m.hira_id
        WHERE m.id = ? AND m.deleted_at IS NULL');
    try { $s->execute([$id]); } catch (PDOException $e) { return moc_fetch_basic($id); }
    return $s->fetch() ?: null;
}
/** Cadangan bila kolom tambahan di tabel master berbeda (mis. hira.activity): hanya data MOC */
function moc_fetch_basic(int $id): ?array
{
    $s = db()->prepare('SELECT m.*, d.name AS dept_name, rq.name AS req_name, rq.nik AS req_nik, pc.name AS pic_name, pc.nik AS pic_nik
        FROM moc_requests m LEFT JOIN departments d ON d.id = m.department_id LEFT JOIN employees rq ON rq.id = m.requester_id
        LEFT JOIN employees pc ON pc.id = m.pic_id WHERE m.id = ? AND m.deleted_at IS NULL');
    $s->execute([$id]);
    return $s->fetch() ?: null;
}

function moc_tasks_of(int $mocId): array
{
    $s = db()->prepare('SELECT t.*, e.name AS pic_name FROM moc_tasks t LEFT JOIN employees e ON e.id = t.pic_id
        WHERE t.moc_id = ? AND t.deleted_at IS NULL ORDER BY FIELD(t.phase, "Sebelum Implementasi", "Saat Implementasi", "Sesudah Implementasi"), t.due_date, t.id');
    $s->execute([$mocId]);
    return $s->fetchAll();
}

/** Jumlah tindak lanjut belum selesai per fase: ['Sebelum Implementasi' => n, ...] */
function moc_open_tasks(int $mocId): array
{
    $s = db()->prepare("SELECT phase, COUNT(*) FROM moc_tasks WHERE moc_id = ? AND deleted_at IS NULL AND status <> 'Selesai' GROUP BY phase");
    $s->execute([$mocId]);
    return $s->fetchAll(PDO::FETCH_KEY_PAIR);
}

/** Apakah MOC sudah disetujui lengkap (4/4 tanda tangan digital)? Bila alur belum aktif: dianggap tidak dapat diperiksa (null) */
function moc_is_approved(int $id, array $doc): ?bool
{
    if (!approval_enabled()) return null;
    return approval_state_for('moc', $id, $doc, false)['status'] === 'approved';
}

// ---------------------------------------------------------------- hook sebelum simpan

function moc_before_save(string $table, array &$d, ?int $id): void
{
    if ($table === 'moc_requests') {
        $d['risk_level'] = moc_risk_level($d);
        if (($d['change_nature'] ?? '') !== 'Sementara') $d['temp_end_date'] = null;
        if (($d['status'] ?? '') !== 'Ditutup') { $d['closed_date'] = null; return; }
        $prev = null;
        if ($id) { $s = db()->prepare('SELECT closed_date FROM moc_requests WHERE id = ?'); $s->execute([$id]); $prev = $s->fetchColumn() ?: null; }
        $d['closed_date'] = $prev ?: date('Y-m-d');
    } elseif ($table === 'moc_tasks') {
        if (!empty($d['completed_date'])) $d['status'] = 'Selesai';
        elseif (($d['status'] ?? '') === 'Selesai') $d['status'] = 'Progress';   // tanggal selesai dikosongkan: buka kembali
        if (empty($d['completed_date']) && !empty($d['due_date']) && $d['due_date'] < date('Y-m-d')) $d['status'] = 'Terlambat';
    }
}

// ---------------------------------------------------------------- aturan (validasi & hapus)

/** Syarat mengajukan MOC ke persetujuan (dipakai approval_can): pesan masalah atau null */
function moc_submit_problem(array $doc): ?string
{
    $need = ['description' => 'Uraian Perubahan', 'reason' => 'Alasan Perubahan', 'planned_start' => 'Rencana Mulai', 'impact_ohs' => 'Dampak K3', 'impact_env' => 'Dampak Lingkungan',
             'impact_quality' => 'Dampak Mutu', 'legal_impact' => 'Dampak Persyaratan Hukum', 'risk_assessment' => 'Penilaian Risiko', 'controls' => 'Tindakan Pengendalian',
             'consultation' => 'Konsultasi Pekerja', 'training_required' => 'Kebutuhan Pelatihan', 'contractor_affected' => 'Kontraktor Terdampak', 'pic_id' => 'PIC Pelaksana'];
    $miss = [];
    foreach ($need as $k => $l) if (trim((string)($doc[$k] ?? '')) === '') $miss[] = $l;
    if ($miss) return 'MOC belum dapat diajukan. Lengkapi dulu (menu Ubah): ' . implode(', ', $miss) . '.';
    if (($doc['change_nature'] ?? '') === 'Sementara' && empty($doc['temp_end_date'])) return 'MOC sementara wajib memiliki Tanggal Berakhir Perubahan Sementara.';
    if (($doc['consultation'] ?? '') === 'Belum' && moc_risk_level($doc) !== 'Rendah')
        return 'Perubahan berisiko Sedang / Tinggi wajib dikonsultasikan dengan pekerja / P2K3 (ISO 45001 5.4) sebelum diajukan.';
    return null;
}

/** Galat validasi sebelum simpan: [field => pesan] */
function moc_validate(string $t, array $d, ?array $before): array
{
    $e = [];
    $blank = fn(string $k): bool => trim((string)($d[$k] ?? '')) === '';
    if ($t === 'moc_requests') {
        $status = (string)($d['status'] ?? 'Draft'); $old = (string)($before['status'] ?? '');
        if (!empty($d['planned_start']) && !empty($d['planned_end']) && $d['planned_end'] < $d['planned_start']) $e['planned_end'] = 'Rencana selesai tidak boleh sebelum rencana mulai.';
        if (($d['change_nature'] ?? '') === 'Sementara') {
            if ($blank('temp_end_date')) $e['temp_end_date'] = 'Perubahan sementara wajib punya batas waktu berakhir (setelah itu kembalikan ke kondisi semula atau ajukan MOC permanen).';
            elseif (!empty($d['planned_start']) && $d['temp_end_date'] < $d['planned_start']) $e['temp_end_date'] = 'Batas berakhir tidak boleh sebelum rencana mulai.';
        }
        if (!empty($d['implemented_date']) && !empty($d['request_date']) && $d['implemented_date'] < $d['request_date']) $e['implemented_date'] = 'Tanggal implementasi tidak boleh sebelum tanggal permohonan.';
        if ($status !== $old && in_array($status, ['Implementasi', 'Verifikasi', 'Ditutup', 'Disetujui', 'Menunggu Persetujuan'], true) && !$before)
            $e['status'] = 'MOC baru harus disimpan sebagai Draft atau Penilaian Risiko lebih dulu.';
        if ($before && $status !== $old) {
            $emergency = ($d['change_nature'] ?? '') === 'Darurat';
            $approved = moc_is_approved((int)$before['id'], $before);   // null = alur persetujuan belum aktif
            $open = moc_open_tasks((int)$before['id']);
            if (in_array($status, ['Implementasi', 'Verifikasi', 'Ditutup'], true)) {
                if ($approved === false && !($emergency && $status !== 'Ditutup'))
                    $e['status'] = 'MOC belum disetujui lengkap (4 tanda tangan digital). Hanya perubahan berjenis Darurat yang boleh berjalan lebih dulu, dan persetujuan susulan wajib lengkap sebelum Ditutup.';
                elseif ($approved === false && $emergency && ($blank('risk_assessment') || $blank('description')))
                    $e['status'] = 'MOC Darurat: Uraian Perubahan dan Penilaian Risiko tetap wajib diisi sebelum implementasi.';
            }
            if (empty($e['status']) && $status === 'Implementasi' && !empty($open['Sebelum Implementasi']))
                $e['status'] = 'Masih ada ' . (int)$open['Sebelum Implementasi'] . ' tindak lanjut fase Sebelum Implementasi yang belum selesai (pelatihan, prosedur, pengendalian). Selesaikan dulu di menu Tindak Lanjut MOC.';
            if (empty($e['status']) && $status === 'Verifikasi' && $blank('implemented_date')) $e['implemented_date'] = 'Tanggal Implementasi wajib diisi sebelum masuk Verifikasi.';
            if (empty($e['status']) && $status === 'Ditutup') {
                if ($blank('implemented_date')) $e['implemented_date'] = 'Tanggal Implementasi wajib diisi sebelum MOC ditutup.';
                $pssr = (string)($d['pssr_done'] ?? '');
                if ($pssr === '' || $pssr === 'Belum') $e['pssr_done'] = 'Tinjauan Keselamatan Pra-Operasi (PSSR) wajib dinyatakan Sudah (atau Tidak Diperlukan untuk risiko Rendah) sebelum MOC ditutup.';
                elseif ($pssr === 'Tidak Diperlukan' && moc_risk_level($d) !== 'Rendah') $e['pssr_done'] = 'PSSR tidak boleh dilewati untuk perubahan berisiko Sedang / Tinggi.';
                if ($blank('effectiveness')) $e['effectiveness'] = 'Tinjauan Efektivitas wajib diisi sebelum MOC ditutup (apakah tujuan tercapai, apakah risiko terkendali).';
                if ($blank('unintended')) $e['unintended'] = 'Kaji dan catat dampak yang tidak diinginkan (isi "Tidak ada" bila memang tidak ada), sesuai ISO 45001 8.1.3.';
                if ($open) $e['status'] = 'Masih ada ' . array_sum($open) . ' tindak lanjut yang belum selesai. Selesaikan semuanya sebelum MOC ditutup.';
            }
        }
    }
    if ($t === 'moc_tasks') {
        $moc = !empty($d['moc_id']) ? moc_fetch((int)$d['moc_id']) : null;
        if (!$moc) { $e['moc_id'] = 'MOC induk wajib dipilih.'; return $e; }
        if (in_array($moc['status'], ['Ditutup', 'Ditolak', 'Dibatalkan'], true) && (!$before || (int)$before['moc_id'] !== (int)$d['moc_id']))
            $e['moc_id'] = 'MOC ' . $moc['code'] . ' berstatus ' . $moc['status'] . ' sehingga tidak dapat diberi tindak lanjut baru.';
        if (($d['phase'] ?? '') === 'Sebelum Implementasi' && !empty($moc['planned_start']) && !empty($d['due_date']) && $d['due_date'] > $moc['planned_start'])
            $e['due_date'] = 'Tindak lanjut fase Sebelum Implementasi harus selesai paling lambat pada rencana mulai MOC (' . fdate($moc['planned_start']) . ').';
        if (!empty($d['completed_date']) && $blank('evidence')) $e['evidence'] = 'Bukti penyelesaian wajib diisi (nomor dokumen, daftar hadir pelatihan, foto, dsb.).';
        if (!empty($d['completed_date']) && $d['completed_date'] > date('Y-m-d')) $e['completed_date'] = 'Tanggal selesai tidak boleh di masa depan.';
    }
    return $e;
}

/** Alasan data tidak boleh dihapus (punya riwayat), atau null */
function moc_delete_block(string $t, int $id): ?string
{
    if ($t !== 'moc_requests') return null;
    $n = function (string $sql) use ($id): int { $s = db()->prepare($sql); $s->execute([$id]); return (int)$s->fetchColumn(); };
    if ($n('SELECT COUNT(*) FROM moc_tasks WHERE moc_id = ? AND deleted_at IS NULL'))
        return 'MOC ini sudah punya tindak lanjut sehingga tidak dapat dihapus (jejak audit). Ubah statusnya menjadi Dibatalkan.';
    try { if ($n("SELECT COUNT(*) FROM approval_signatures WHERE entity = 'moc' AND record_id = ?")) return 'MOC ini sudah masuk alur tanda tangan digital sehingga tidak dapat dihapus (jejak audit). Ubah statusnya menjadi Dibatalkan.'; }
    catch (PDOException $e) { /* tabel tanda tangan belum ada: belum pernah diajukan */ }
    return null;
}

// ---------------------------------------------------------------- dashboard & pengingat

function moc_stats(): array
{
    $pdo = db();
    $one = function (string $sql) use ($pdo) { return (int)$pdo->query($sql)->fetchColumn(); };
    $base = "FROM moc_requests WHERE deleted_at IS NULL";
    return [
        'open'     => $one("SELECT COUNT(*) $base AND status NOT IN ('Ditutup','Ditolak','Dibatalkan')"),
        'pending'  => $one("SELECT COUNT(*) $base AND status = 'Menunggu Persetujuan'"),
        'high'     => $one("SELECT COUNT(*) $base AND status NOT IN ('Ditutup','Ditolak','Dibatalkan') AND risk_level = 'Tinggi'"),
        'temp_due' => $one("SELECT COUNT(*) $base AND change_nature = 'Sementara' AND status NOT IN ('Ditutup','Ditolak','Dibatalkan') AND temp_end_date < CURDATE()"),
        'tasks_late' => $one("SELECT COUNT(*) FROM moc_tasks t JOIN moc_requests m ON m.id = t.moc_id AND m.deleted_at IS NULL WHERE t.deleted_at IS NULL AND t.status <> 'Selesai' AND t.due_date < CURDATE()"),
    ];
}

function moc_reminders(): array
{
    if (!moc_ensure_schema()) return [];
    $out = []; $today = date('Y-m-d'); $soon = date('Y-m-d', strtotime('+14 days'));
    try {
        $pdo = db();
        $q = function (string $sql, array $p = []) use ($pdo): array { $s = $pdo->prepare($sql); $s->execute($p); return $s->fetchAll(); };
        foreach ($q("SELECT id, code, title, temp_end_date FROM moc_requests WHERE deleted_at IS NULL AND change_nature = 'Sementara' AND status NOT IN ('Ditutup','Ditolak','Dibatalkan') AND temp_end_date <= ?", [$soon]) as $r)
            $out[] = ['lvl' => $r['temp_end_date'] < $today ? 'red' : 'amber', 'title' => ($r['temp_end_date'] < $today ? 'Perubahan sementara melewati batas · ' : 'Perubahan sementara segera berakhir · ') . $r['code'],
                      'sub' => mb_strimwidth((string)$r['title'], 0, 60, '…') . ' · kembalikan ke kondisi semula atau ajukan MOC permanen', 'date' => $r['temp_end_date'], 'href' => 'moc_view.php?id=' . (int)$r['id']];
        foreach ($q("SELECT m.id, m.code, t.due_date FROM moc_tasks t JOIN moc_requests m ON m.id = t.moc_id AND m.deleted_at IS NULL
                     WHERE t.deleted_at IS NULL AND t.status <> 'Selesai' AND t.due_date < ? AND m.status NOT IN ('Ditutup','Ditolak','Dibatalkan')", [$today]) as $r)
            $out[] = ['lvl' => 'red', 'title' => 'Tindak lanjut MOC terlambat · ' . $r['code'], 'sub' => 'Selesaikan sebelum perubahan berjalan', 'date' => $r['due_date'], 'href' => 'moc_view.php?id=' . (int)$r['id']];
        foreach ($q("SELECT id, code, title, planned_end FROM moc_requests WHERE deleted_at IS NULL AND status IN ('Disetujui','Implementasi') AND planned_end < ?", [$today]) as $r)
            $out[] = ['lvl' => 'amber', 'title' => 'MOC melewati rencana selesai · ' . $r['code'], 'sub' => mb_strimwidth((string)$r['title'], 0, 60, '…'), 'date' => $r['planned_end'], 'href' => 'moc_view.php?id=' . (int)$r['id']];
        foreach ($q("SELECT id, code, title, request_date FROM moc_requests WHERE deleted_at IS NULL AND change_nature = 'Darurat' AND status IN ('Implementasi','Verifikasi')") as $r) {
            $doc = moc_fetch((int)$r['id']);
            if ($doc && moc_is_approved((int)$r['id'], $doc) === false)
                $out[] = ['lvl' => 'red', 'title' => 'MOC Darurat belum disetujui · ' . $r['code'], 'sub' => 'Persetujuan susulan wajib lengkap sebelum ditutup', 'date' => $r['request_date'], 'href' => 'moc_view.php?id=' . (int)$r['id']];
        }
    } catch (Throwable $e) { error_log('QHSES moc_reminders: ' . $e->getMessage()); }
    return $out;
}

/** Keadaan MOC untuk spanduk halaman detail: ['label','tone','note'] */
function moc_state(array $r): array
{
    $s = (string)$r['status'];
    $map = [
        'Draft'               => ['amber', 'Draft: lengkapi permohonan dan penilaian risiko, lalu ajukan lewat panel persetujuan.'],
        'Penilaian Risiko'    => ['amber', 'Penilaian risiko berjalan. Setelah lengkap, ajukan untuk ditandatangani 4 tahap.'],
        'Menunggu Persetujuan' => ['amber', 'Menunggu tanda tangan digital sesuai tahap berikutnya.'],
        'Disetujui'           => ['green', 'Disetujui lengkap. Selesaikan tindak lanjut fase Sebelum Implementasi, lalu mulai implementasi.'],
        'Implementasi'        => ['blue', 'Perubahan sedang dilaksanakan. Lakukan PSSR sebelum operasi normal.'],
        'Verifikasi'          => ['amber', 'Verifikasi pasca-implementasi: kaji efektivitas dan dampak tak terduga.'],
        'Ditutup'             => ['green', 'MOC ditutup' . (!empty($r['closed_date']) ? ' pada ' . fdate($r['closed_date']) : '') . '.'],
        'Ditolak'             => ['red', 'Ditolak pada alur persetujuan. Revisi lalu ajukan ulang, atau batalkan.'],
        'Dibatalkan'          => ['red', 'Perubahan dibatalkan dan tidak dilaksanakan.'],
    ];
    [$tone, $note] = $map[$s] ?? ['gray', ''];
    if (($r['change_nature'] ?? '') === 'Sementara' && !in_array($s, ['Ditutup', 'Ditolak', 'Dibatalkan'], true) && !empty($r['temp_end_date']) && $r['temp_end_date'] < date('Y-m-d')) {
        $tone = 'red'; $note = 'Batas waktu perubahan sementara (' . fdate($r['temp_end_date']) . ') SUDAH LEWAT. Kembalikan ke kondisi semula atau ajukan MOC permanen.';
    }
    return ['label' => $s ?: '—', 'tone' => $tone === 'blue' ? 'amber' : $tone, 'note' => $note];
}

// ---------------------------------------------------------------- PDF

function moc_build_pdf(array $r, array $tasks, string $printedBy): string
{
    $TEAL = '#0f766e'; $INK = '#10302c'; $MUT = '#6b7f7b'; $LINE = '#e3eae8';
    $TONE = ['green' => '#0f766e', 'amber' => '#b7791f', 'red' => '#dc2626', 'gray' => '#5b706c'];
    $st = moc_state($r); $tone = $TONE[$st['tone']] ?? $TONE['gray'];
    $code = (string)$r['code'];
    $p = new SimplePdf();
    $LIMIT = 792.0;

    $p->rect(0, 0, SimplePdf::W, 120, $TEAL);
    brand_pdf_mark($p, 40, 28, 34, $TEAL);
    $p->text(86, 42, mb_strtoupper(brand_company()), 11, true, '#ffffff', 1.6);
    $p->text(86, 55, mb_strtoupper(brand()['system']), 7, false, '#a7ddd5', 1.6);
    $p->text(555, 40, 'NOMOR MOC', 7, true, '#a7ddd5', 1.4, 'r');
    $p->text(555, 58, $code, 15, true, '#ffffff', 0, 'r');
    $p->text(40, 96, 'Management of Change', 24, true, '#ffffff');
    $p->text(40, 111, 'PERMOHONAN PERUBAHAN · ISO 45001 8.1.3 / ISO 14001 8.1', 8, true, '#a7ddd5', 1.6);
    $pw = $p->width($st['label'], 9, true) + 36;
    $p->rect(555 - $pw, 88, $pw, 24, '#ffffff'); $p->rect(555 - $pw + 11, 97.5, 6, 6, $tone);
    $p->text(555 - $pw + 23, 104, $st['label'], 9, true, $tone);

    $newPage = function () use ($p, $TEAL, $code): float {
        $p->addPage();
        $p->rect(0, 0, SimplePdf::W, 34, $TEAL);
        $p->text(40, 21, mb_strtoupper(brand_company()) . ' · MANAGEMENT OF CHANGE (LANJUTAN)', 8, true, '#ffffff', 1.2);
        $p->text(555, 21, $code, 9, true, '#ffffff', 0, 'r');
        return 62;
    };
    $need = function (float $y, float $h) use ($newPage, $LIMIT): float { return ($y + $h <= $LIMIT) ? $y : $newPage(); };
    $section = function (string $title, float $y) use ($p, $TEAL, $LINE): float {
        $p->text(40, $y, $title, 7.5, true, $TEAL, 1.4); $p->line(40, $y + 7, 555, $y + 7, $LINE); return $y + 22;
    };
    $kv = function (array $rows, float $y) use ($p, $need, $INK, $MUT): float {
        foreach ($rows as [$lbl, $val]) {
            $lines = $p->wrap((string)$val, 385, 10);
            $y = $need($y, count($lines) * 13 + 12);
            $p->text(40, $y, mb_strtoupper($lbl), 7, true, $MUT, .6);
            foreach ($lines as $i => $l) $p->text(170, $y + $i * 13, $l, 10, false, $INK);
            $y += count($lines) * 13 + 9; $p->line(40, $y - 5.5, 555, $y - 5.5, '#eef3f2');
        }
        return $y;
    };
    $para = function (string $title, ?string $text, float $y) use ($p, $need, $section, $INK): float {
        $y = $need($y, 50); $y = $section($title, $y);
        foreach ($p->wrap(trim((string)$text) !== '' ? (string)$text : '—', 515, 10) as $l) { $y = $need($y, 16); $p->text(40, $y, $l, 10, false, $INK); $y += 14; }
        return $y + 10;
    };

    $req = $r['req_name'] ? (($r['req_nik'] ? $r['req_nik'] . ' - ' : '') . $r['req_name']) : '—';
    $pic = $r['pic_name'] ? (($r['pic_nik'] ? $r['pic_nik'] . ' - ' : '') . $r['pic_name']) : '—';
    $y = 148;
    $p->text(40, $y, 'INFORMASI PERUBAHAN', 7.5, true, $TEAL, 1.4); $p->line(40, $y + 7, 555, $y + 7, $LINE);
    $y = $kv([
        ['Judul', (string)$r['title']], ['Jenis perubahan', (string)($r['change_type'] ?: '—')],
        ['Sifat', (string)($r['change_nature'] ?: '—') . (($r['change_nature'] ?? '') === 'Sementara' && $r['temp_end_date'] ? ' · berakhir ' . fdate($r['temp_end_date']) : '')],
        ['Departemen / lokasi', trim(($r['dept_name'] ?: '—') . ' · ' . ($r['location'] ?: '—'), ' ·')], ['Pemohon', $req], ['PIC pelaksana', $pic],
        ['Tanggal permohonan', fdate($r['request_date'])], ['Rencana pelaksanaan', fdate($r['planned_start']) . ' s.d. ' . fdate($r['planned_end'])],
        ['Status', $st['label']],
    ], $y + 26) + 8;

    $y = $para('URAIAN PERUBAHAN', $r['description'], $y);
    $y = $para('ALASAN / TUJUAN PERUBAHAN', $r['reason'], $y);

    $y = $need($y, 150); $y = $section('PENILAIAN DAMPAK & RISIKO', $y);
    $y = $kv([
        ['Dampak K3', (string)($r['impact_ohs'] ?: '—')], ['Dampak lingkungan', (string)($r['impact_env'] ?: '—')], ['Dampak mutu', (string)($r['impact_quality'] ?: '—')],
        ['Persyaratan hukum', (string)($r['legal_impact'] === 'Ya' ? 'Terdampak (periksa kepatuhan & izin)' : ($r['legal_impact'] ?: '—'))], ['Tingkat risiko', (string)($r['risk_level'] ?: '—')],
        ['HIRA terkait', $r['hira_code'] ? $r['hira_code'] . (!empty($r['hira_activity']) ? ' · ' . $r['hira_activity'] : '') : '—'],
    ], $y) + 8;
    $y = $para('HASIL PENILAIAN RISIKO', $r['risk_assessment'], $y);
    $y = $para('TINDAKAN PENGENDALIAN', $r['controls'], $y);

    $y = $need($y, 130); $y = $section('KONSULTASI, KOMUNIKASI & KEBUTUHAN PENDUKUNG', $y);
    $y = $kv([
        ['Konsultasi pekerja', (string)($r['consultation'] ?: '—')], ['Kebutuhan pelatihan', (string)($r['training_required'] ?: '—')],
        ['Kontraktor terdampak', (string)($r['contractor_affected'] ?: '—')], ['Dokumen terdampak', (string)(trim((string)$r['docs_affected']) !== '' ? $r['docs_affected'] : '—')],
        ['Komunikasi', (string)(trim((string)$r['communication']) !== '' ? $r['communication'] : '—')],
    ], $y) + 8;

    $y = $need($y, 60); $y = $section('TINDAK LANJUT (' . count($tasks) . ')', $y);
    if (!$tasks) { $p->text(40, $y, 'Belum ada tindak lanjut tercatat.', 9.5, false, $MUT); $y += 22; }
    foreach ($tasks as $t) {
        $lines = $p->wrap((string)$t['action'], 330, 9);
        $h = max(count($lines) * 12, 24) + 12; $y = $need($y, $h);
        $p->text(40, $y, mb_strtoupper(substr((string)$t['phase'], 0, 22)), 6.5, true, $TEAL, .6);
        foreach ($lines as $i => $l) $p->text(150, $y + $i * 12, $l, 9, false, $INK);
        $p->text(555, $y, (string)$t['status'], 8.5, true, $t['status'] === 'Selesai' ? '#0f766e' : ($t['status'] === 'Terlambat' ? '#dc2626' : '#b7791f'), 0, 'r');
        $p->text(555, $y + 12, trim(($t['pic_name'] ?: '') . ' · ' . fdate($t['due_date']), ' ·'), 7.5, false, $MUT, 0, 'r');
        $y += $h; $p->line(40, $y - 6, 555, $y - 6, '#eef3f2');
    }
    $y += 8;

    $y = $need($y, 160); $y = $section('IMPLEMENTASI, PSSR & TINJAUAN EFEKTIVITAS', $y);
    $y = $kv([
        ['Tanggal implementasi', fdate($r['implemented_date'])], ['PSSR', (string)($r['pssr_done'] ?: '—')], ['Catatan PSSR', (string)(trim((string)$r['pssr_notes']) !== '' ? $r['pssr_notes'] : '—')],
        ['Dampak tak terduga', (string)(trim((string)$r['unintended']) !== '' ? $r['unintended'] : '—')], ['Tinjauan efektivitas', (string)(trim((string)$r['effectiveness']) !== '' ? $r['effectiveness'] : '—')],
        ['Tanggal ditutup', fdate($r['closed_date'])],
    ], $y) + 8;

    $ap = approval_state_for('moc', (int)$r['id'], $r);
    $y += 4; $y = $need($y, 22 + APPROVAL_PDF_H); $y = $section('PERSETUJUAN', $y);
    approval_pdf_boxes($p, $y - 4, $ap, [1 => (string)$r['req_name']]);

    $n = $p->pageCount();
    for ($i = 0; $i < $n; $i++) {
        $p->setPage($i);
        $p->line(40, 805, 555, 805, $LINE);
        $p->text(40, 820, 'Dicetak oleh ' . $printedBy . ' · ' . fdate(date('Y-m-d')) . ' ' . date('H.i'), 7, false, $MUT);
        $p->text(555, 820, $code . ' · Halaman ' . ($i + 1) . ' dari ' . $n, 7, false, $MUT, 0, 'r');
    }
    return $p->output($code);
}
