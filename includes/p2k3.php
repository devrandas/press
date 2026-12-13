<?php
/**
 * P2K3 / Komite K3 (dirancang di atas PER.04/MEN/1987; kini Permenaker 13/2025 dan UU 27/2026 Pasal 131, 307: aturan pengesahan dan rapat bulanan di bawah belum diselaraskan) dan bukti konsultasi & partisipasi pekerja (ISO 45001 klausul 5.4).
 *
 * Modul CRUD-nya didefinisikan di modules.json (mesin generik, jejak audit, hapus lunak):
 *   p2k3_committees  Susunan P2K3 per masa bakti (SK pengangkatan, pengesahan Disnaker, status)
 *   p2k3_members     Anggota: Ketua, Sekretaris (ahli K3), Anggota; unsur Pengusaha / Pekerja
 *   p2k3_meetings    Jadwal rapat + agenda + masukan pekerja + notulen; alur Dijadwalkan -> Dilaksanakan -> Disahkan
 *   p2k3_actions     Tindak lanjut hasil rapat (termasuk usulan pekerja beserta tanggapan / umpan balik)
 * Tabel p2k3_attendance (daftar hadir) hanya diisi lewat p2k3_rapat.php.
 *
 * File ini berisi hal-hal di luar CRUD: skema (dibuat otomatis, atau migrate_p2k3.sql), validasi, pencegahan hapus,
 * alur status rapat dan pengesahan notulen, penilaian kepatuhan (susunan, pengesahan, rapat bulanan), pengingat, dan dasbor.
 *
 * Aturan yang dinilai otomatis (lihat README): satu Ketua, satu Sekretaris berkeahlian K3, wakil unsur pengusaha dan pekerja,
 * SK pengangkatan, nomor pengesahan Disnaker, masa bakti, dan rapat minimal sekali sebulan (P2K3_MIN_MEETINGS_PER_MONTH).
 */

const P2K3_STATUSES = ['Draft', 'Aktif', 'Berakhir'];
const P2K3_ROLES = ['Ketua', 'Sekretaris', 'Anggota'];
const P2K3_ELEMENTS = ['Pengusaha', 'Pekerja'];
const P2K3_MEETING_TYPES = ['Rutin Bulanan', 'Khusus / Insidentil'];
const P2K3_MEETING_STATUSES = ['Dijadwalkan', 'Dilaksanakan', 'Disahkan', 'Dibatalkan'];
const P2K3_ATT = ['Hadir', 'Izin', 'Tidak Hadir'];
const P2K3_SOURCES = ['Usulan Pekerja', 'Temuan Inspeksi / Audit', 'Insiden / Near Miss', 'Kepatuhan Regulasi', 'Arahan Manajemen', 'Lainnya'];
const P2K3_ACTION_STATUSES = ['Open', 'Progress', 'Selesai', 'Terlambat', 'Dibatalkan'];
const P2K3_WORKER_SOURCE = 'Usulan Pekerja';

/** Tabel modul (CRUD generik) */
function p2k3_tables(): array
{
    return ['p2k3_committees', 'p2k3_members', 'p2k3_meetings', 'p2k3_actions'];
}

function p2k3_required(): bool { return (string)env('P2K3_REQUIRED', '1') !== '0'; }
function p2k3_min_meetings(): int { return max(1, (int)env('P2K3_MIN_MEETINGS_PER_MONTH', 1)); }
function p2k3_allow_self_approve(): bool { return (string)env('P2K3_ALLOW_SELF_APPROVE', '0') === '1'; }

// ---------------------------------------------------------------- skema

/** Pernyataan CREATE TABLE IF NOT EXISTS, berurutan menurut ketergantungan kunci asing */
function p2k3_ddl(): array
{
    $s = [];
    $s[] = <<<'SQL'
CREATE TABLE IF NOT EXISTS `p2k3_committees` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(190) NULL,
  `title` VARCHAR(255) NULL,
  `location` VARCHAR(190) NULL,
  `period_start` DATE NULL,
  `period_end` DATE NULL,
  `worker_count` INT NULL,
  `decree_no` VARCHAR(120) NULL,
  `decree_date` DATE NULL,
  `auth_agency` VARCHAR(190) NULL,
  `auth_no` VARCHAR(120) NULL,
  `auth_date` DATE NULL,
  `status` VARCHAR(30) NULL DEFAULT 'Draft',
  `notes` TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT NULL,
  KEY `k_deleted_at` (`deleted_at`),
  KEY `k_p2k3c_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SQL;
    $s[] = <<<'SQL'
CREATE TABLE IF NOT EXISTS `p2k3_members` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `committee_id` INT NULL,
  `employee_id` INT NULL,
  `role_in` VARCHAR(20) NULL DEFAULT 'Anggota',
  `element` VARCHAR(20) NULL,
  `expertise` VARCHAR(255) NULL,
  `start_date` DATE NULL,
  `end_date` DATE NULL,
  `status` VARCHAR(20) NULL DEFAULT 'Aktif',
  `notes` TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT NULL,
  KEY `k_deleted_at` (`deleted_at`),
  KEY `k_p2k3m_committee` (`committee_id`, `status`),
  CONSTRAINT fk_p2k3m_committee FOREIGN KEY (`committee_id`) REFERENCES `p2k3_committees`(id) ON DELETE SET NULL,
  CONSTRAINT fk_p2k3m_employee FOREIGN KEY (`employee_id`) REFERENCES `employees`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SQL;
    $s[] = <<<'SQL'
CREATE TABLE IF NOT EXISTS `p2k3_meetings` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(190) NULL,
  `committee_id` INT NULL,
  `meeting_type` VARCHAR(40) NULL DEFAULT 'Rutin Bulanan',
  `title` VARCHAR(255) NULL,
  `meeting_date` DATE NULL,
  `start_time` TIME NULL,
  `end_time` TIME NULL,
  `location` VARCHAR(190) NULL,
  `agenda` TEXT NULL,
  `worker_input` TEXT NULL,
  `minutes` MEDIUMTEXT NULL,
  `next_meeting_date` DATE NULL,
  `status` VARCHAR(30) NULL DEFAULT 'Dijadwalkan',
  `cancel_reason` VARCHAR(300) NULL,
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
  KEY `k_p2k3t_committee` (`committee_id`, `meeting_date`),
  CONSTRAINT fk_p2k3t_committee FOREIGN KEY (`committee_id`) REFERENCES `p2k3_committees`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SQL;
    $s[] = <<<'SQL'
CREATE TABLE IF NOT EXISTS `p2k3_attendance` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `meeting_id` INT NOT NULL,
  `employee_id` INT NOT NULL,
  `status` VARCHAR(20) NOT NULL DEFAULT 'Hadir',
  `is_member` TINYINT(1) NOT NULL DEFAULT 1,
  `note` VARCHAR(190) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_p2k3_att` (`meeting_id`, `employee_id`),
  CONSTRAINT fk_p2k3a_meeting FOREIGN KEY (`meeting_id`) REFERENCES `p2k3_meetings`(id) ON DELETE CASCADE,
  CONSTRAINT fk_p2k3a_employee FOREIGN KEY (`employee_id`) REFERENCES `employees`(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SQL;
    $s[] = <<<'SQL'
CREATE TABLE IF NOT EXISTS `p2k3_actions` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(190) NULL,
  `meeting_id` INT NULL,
  `item` TEXT NULL,
  `source` VARCHAR(40) NULL,
  `raised_by_id` INT NULL,
  `pic_id` INT NULL,
  `due_date` DATE NULL,
  `capa_id` INT NULL,
  `completed_date` DATE NULL,
  `status` VARCHAR(30) NULL DEFAULT 'Open',
  `response` TEXT NULL,
  `notes` TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT NULL,
  KEY `k_deleted_at` (`deleted_at`),
  KEY `k_p2k3x_meeting` (`meeting_id`),
  CONSTRAINT fk_p2k3x_meeting FOREIGN KEY (`meeting_id`) REFERENCES `p2k3_meetings`(id) ON DELETE SET NULL,
  CONSTRAINT fk_p2k3x_raised FOREIGN KEY (`raised_by_id`) REFERENCES `employees`(id) ON DELETE SET NULL,
  CONSTRAINT fk_p2k3x_pic FOREIGN KEY (`pic_id`) REFERENCES `employees`(id) ON DELETE SET NULL,
  CONSTRAINT fk_p2k3x_capa FOREIGN KEY (`capa_id`) REFERENCES `capa`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SQL;
    return $s;
}

/** Tabel siap? Membuat tabel bila belum ada (butuh hak CREATE). Kegagalan tidak memblokir aplikasi. */
function p2k3_ensure_schema(): bool
{
    static $ok = null;
    if ($ok !== null) return $ok;
    try {
        if (empty($_SESSION['_p2k3_schema'])) {
            foreach (p2k3_ddl() as $sql) db()->exec($sql);
            $_SESSION['_p2k3_schema'] = 1;
        }
        return $ok = true;
    } catch (Throwable $e) {
        error_log('QHSES p2k3 schema: ' . $e->getMessage());
        return $ok = false;
    }
}
function p2k3_ready(): bool { return p2k3_ensure_schema(); }

// ---------------------------------------------------------------- pembaca data

function p2k3_q(string $sql, array $p = []): array { $s = db()->prepare($sql); $s->execute($p); return $s->fetchAll(); }
function p2k3_v(string $sql, array $p = []) { $s = db()->prepare($sql); $s->execute($p); return $s->fetchColumn(); }

function p2k3_committee(int $id): ?array
{
    $r = p2k3_q('SELECT * FROM p2k3_committees WHERE id = ? AND deleted_at IS NULL', [$id]);
    return $r[0] ?? null;
}
function p2k3_meeting(int $id): ?array
{
    $r = p2k3_q('SELECT * FROM p2k3_meetings WHERE id = ? AND deleted_at IS NULL', [$id]);
    return $r[0] ?? null;
}

/** Anggota sebuah P2K3. $activeOnly: hanya yang berstatus Aktif dan karyawannya belum Nonaktif. */
function p2k3_members(int $cid, bool $activeOnly = false): array
{
    return p2k3_q("SELECT m.*, e.nik, e.name, e.position, e.status AS emp_status FROM p2k3_members m
        JOIN employees e ON e.id = m.employee_id AND e.deleted_at IS NULL
        WHERE m.committee_id = ? AND m.deleted_at IS NULL" . ($activeOnly ? " AND m.status = 'Aktif' AND e.status <> 'Nonaktif'" : '') . "
        ORDER BY (m.status = 'Aktif') DESC, FIELD(m.role_in, 'Ketua', 'Sekretaris', 'Anggota'), m.element, e.name", [$cid]);
}

/** Ringkasan susunan aktif */
function p2k3_counts(int $cid): array
{
    $c = ['total' => 0, 'ketua' => 0, 'sekretaris' => 0, 'pengusaha' => 0, 'pekerja' => 0, 'sek_ok' => false,
        'ketua_name' => null, 'ketua_emp' => 0, 'sek_name' => null, 'sek_expertise' => ''];
    foreach (p2k3_members($cid, true) as $m) {
        $c['total']++;
        if ($m['element'] === 'Pengusaha') $c['pengusaha']++;
        elseif ($m['element'] === 'Pekerja') $c['pekerja']++;
        if ($m['role_in'] === 'Ketua') { $c['ketua']++; $c['ketua_name'] = $m['name']; $c['ketua_emp'] = (int)$m['employee_id']; }
        if ($m['role_in'] === 'Sekretaris') {
            $c['sekretaris']++; $c['sek_name'] = $m['name']; $c['sek_expertise'] = (string)$m['expertise'];
            if (trim((string)$m['expertise']) !== '') $c['sek_ok'] = true;
        }
    }
    return $c;
}

function p2k3_attendance(int $mid): array
{
    return p2k3_q('SELECT a.*, e.nik, e.name, e.position FROM p2k3_attendance a JOIN employees e ON e.id = a.employee_id WHERE a.meeting_id = ? ORDER BY a.is_member DESC, a.employee_id', [$mid]);
}

/** Ringkasan kehadiran beberapa rapat: [meeting_id => ['hadir' => n, 'dicatat' => n]] */
function p2k3_att_summary(array $meetingIds): array
{
    $ids = array_values(array_filter(array_map('intval', $meetingIds)));
    if (!$ids) return [];
    $out = [];
    foreach (p2k3_q("SELECT meeting_id, SUM(status = 'Hadir') AS h, COUNT(*) AS n FROM p2k3_attendance WHERE meeting_id IN (" . implode(',', $ids) . ') GROUP BY meeting_id') as $r)
        $out[(int)$r['meeting_id']] = ['hadir' => (int)$r['h'], 'dicatat' => (int)$r['n']];
    return $out;
}

function p2k3_actions_of(int $mid): array
{
    return p2k3_q('SELECT a.*, e.name AS pic_name, r.name AS raised_name, c.code AS capa_code FROM p2k3_actions a
        LEFT JOIN employees e ON e.id = a.pic_id
        LEFT JOIN employees r ON r.id = a.raised_by_id
        LEFT JOIN capa c ON c.id = a.capa_id AND c.deleted_at IS NULL
        WHERE a.meeting_id = ? AND a.deleted_at IS NULL ORDER BY a.id', [$mid]);
}

/** Pilihan karyawan aktif: [['id' =>, 'l' =>]] */
function p2k3_employee_options(): array
{
    return p2k3_q("SELECT id, CONCAT(nik, ' - ', name) AS l FROM employees WHERE deleted_at IS NULL AND status <> 'Nonaktif' ORDER BY name");
}

/** Tindak lanjut sebuah P2K3: ['total','open','late','done','worker','worker_answered'] (opsional dibatasi tanggal rapat) */
function p2k3_action_stats(int $cid, ?string $from = null, ?string $to = null): array
{
    $w = 'm.committee_id = ? AND a.deleted_at IS NULL'; $p = [$cid];
    if ($from !== null && $to !== null) { $w .= ' AND m.meeting_date BETWEEN ? AND ?'; $p[] = $from; $p[] = $to; }
    $r = p2k3_q("SELECT COUNT(*) AS total,
            COALESCE(SUM(a.status NOT IN ('Selesai','Dibatalkan')), 0) AS open_n,
            COALESCE(SUM(a.status NOT IN ('Selesai','Dibatalkan') AND a.due_date < CURDATE()), 0) AS late_n,
            COALESCE(SUM(a.status = 'Selesai'), 0) AS done_n,
            COALESCE(SUM(a.source = '" . P2K3_WORKER_SOURCE . "'), 0) AS worker_n,
            COALESCE(SUM(a.source = '" . P2K3_WORKER_SOURCE . "' AND TRIM(COALESCE(a.response, '')) <> ''), 0) AS worker_ans
        FROM p2k3_actions a JOIN p2k3_meetings m ON m.id = a.meeting_id AND m.deleted_at IS NULL WHERE $w", $p);
    $x = $r[0] ?? [];
    return ['total' => (int)($x['total'] ?? 0), 'open' => (int)($x['open_n'] ?? 0), 'late' => (int)($x['late_n'] ?? 0), 'done' => (int)($x['done_n'] ?? 0),
        'worker' => (int)($x['worker_n'] ?? 0), 'worker_answered' => (int)($x['worker_ans'] ?? 0)];
}

/** Bukti konsultasi pekerja pada rentang tanggal (semua P2K3): dipakai bahan Tinjauan Manajemen */
function p2k3_evidence(string $from, string $to): array
{
    $z = ['meetings' => 0, 'proposals' => 0, 'answered' => 0, 'closed' => 0];
    if (!p2k3_ready() || $from === '' || $to === '') return $z;
    try {
        $z['meetings'] = (int)p2k3_v("SELECT COUNT(*) FROM p2k3_meetings WHERE deleted_at IS NULL AND status IN ('Dilaksanakan','Disahkan') AND meeting_date BETWEEN ? AND ?", [$from, $to]);
        $r = p2k3_q("SELECT COUNT(*) AS n, COALESCE(SUM(TRIM(COALESCE(a.response, '')) <> ''), 0) AS ans, COALESCE(SUM(a.status = 'Selesai'), 0) AS cl
            FROM p2k3_actions a JOIN p2k3_meetings m ON m.id = a.meeting_id AND m.deleted_at IS NULL
            WHERE a.deleted_at IS NULL AND a.source = '" . P2K3_WORKER_SOURCE . "' AND m.meeting_date BETWEEN ? AND ?", [$from, $to]);
        $z['proposals'] = (int)($r[0]['n'] ?? 0); $z['answered'] = (int)($r[0]['ans'] ?? 0); $z['closed'] = (int)($r[0]['cl'] ?? 0);
    } catch (Throwable $e) { error_log('QHSES p2k3_evidence: ' . $e->getMessage()); }
    return $z;
}

// ---------------------------------------------------------------- hak

/** Pengesah notulen: Admin / HSE Manager, atau Ketua P2K3 yang bersangkutan (akun tertaut ke karyawannya) */
function p2k3_can_approve(?array $committee = null): bool
{
    if (in_array(user()['role'] ?? '', ['admin', 'hse_manager'], true)) return true;
    if (!$committee) return false;
    $e = user_employee();
    if (!$e) return false;
    $n = p2k3_counts((int)$committee['id']);
    return $n['ketua_emp'] > 0 && $n['ketua_emp'] === (int)$e['id'];
}

// ---------------------------------------------------------------- kepatuhan rapat bulanan

/** Daftar bulan 'YYYY-MM' dari $fromYm sampai $toYm (maks 36) */
function p2k3_months(string $fromYm, string $toYm): array
{
    $out = [];
    if ($fromYm === '' || $toYm === '' || $fromYm > $toYm) return $out;
    $t = strtotime($fromYm . '-01');
    while (date('Y-m', $t) <= $toYm && count($out) < 36) { $out[] = date('Y-m', $t); $t = strtotime('+1 month', $t); }
    return $out;
}

/**
 * Peta kepatuhan rapat per bulan. Rapat berstatus Dilaksanakan / Disahkan dalam bulan itu dihitung "terlaksana" (jenis apa pun).
 * State: ok (terlaksana >= minimum), miss (bulan lewat tanpa rapat), planned (sudah dijadwalkan), pending (bulan berjalan, belum ada),
 *        future (belum tiba), na (di luar masa bakti).
 * Mengembalikan [['ym', 'label', 'held', 'planned', 'state'], ...]
 */
function p2k3_month_grid(array $c, string $fromYm, string $toYm): array
{
    $months = p2k3_months($fromYm, $toYm);
    if (!$months) return [];
    $first = $months[0] . '-01'; $last = date('Y-m-t', strtotime(end($months) . '-01'));
    $held = []; $plan = [];
    foreach (p2k3_q("SELECT LEFT(meeting_date, 7) AS ym, status, COUNT(*) AS n FROM p2k3_meetings
        WHERE committee_id = ? AND deleted_at IS NULL AND meeting_date BETWEEN ? AND ? AND status IN ('Dijadwalkan','Dilaksanakan','Disahkan')
        GROUP BY LEFT(meeting_date, 7), status", [(int)$c['id'], $first, $last]) as $r) {
        if ($r['status'] === 'Dijadwalkan') $plan[$r['ym']] = ($plan[$r['ym']] ?? 0) + (int)$r['n'];
        else $held[$r['ym']] = ($held[$r['ym']] ?? 0) + (int)$r['n'];
    }
    $now = date('Y-m'); $ps = substr((string)$c['period_start'], 0, 7); $pe = substr((string)$c['period_end'], 0, 7);
    $grid = [];
    foreach ($months as $ym) {
        $h = $held[$ym] ?? 0; $p = $plan[$ym] ?? 0;
        if (($ps !== '' && $ym < $ps) || ($pe !== '' && $ym > $pe)) $st = 'na';
        elseif ($h >= p2k3_min_meetings()) $st = 'ok';
        elseif ($ym < $now) $st = 'miss';
        elseif ($ym === $now) $st = $p > 0 ? 'planned' : 'pending';
        else $st = $p > 0 ? 'planned' : 'future';
        $grid[] = ['ym' => $ym, 'label' => BULAN[(int)substr($ym, 5, 2)] . ' ' . substr($ym, 2, 2), 'held' => $h, 'planned' => $p, 'state' => $st];
    }
    return $grid;
}

/** Jendela standar: 12 bulan terakhir sampai bulan ini, dibatasi masa bakti */
function p2k3_grid_for(array $c): array
{
    $now = date('Y-m');
    $pe = substr((string)$c['period_end'], 0, 7); $ps = substr((string)$c['period_start'], 0, 7);
    $to = ($pe !== '' && $pe < $now) ? $pe : $now;
    $from = date('Y-m', strtotime('first day of -11 months'));
    if ($ps !== '' && $ps > $from) $from = $ps;
    return p2k3_month_grid($c, $from, $to);
}

/** Penilaian kepatuhan sebuah P2K3: [[uraian, ok(bool), keterangan], ...] */
function p2k3_compliance(array $c): array
{
    $n = p2k3_counts((int)$c['id']); $today = date('Y-m-d'); $out = [];
    $out[] = ['Ketua P2K3 (pimpinan perusahaan atau yang ditunjuk)', $n['ketua'] === 1,
        $n['ketua'] === 1 ? $n['ketua_name'] : ($n['ketua'] > 1 ? 'Ada lebih dari satu Ketua aktif' : 'Belum ada Ketua aktif')];
    $out[] = ['Sekretaris P2K3 (ahli K3 perusahaan)', $n['sekretaris'] === 1 && $n['sek_ok'],
        $n['sekretaris'] === 1 ? $n['sek_name'] . ($n['sek_ok'] ? ' · ' . mb_strimwidth($n['sek_expertise'], 0, 60, '…') : ' · keahlian K3 belum diisi') : ($n['sekretaris'] > 1 ? 'Ada lebih dari satu Sekretaris aktif' : 'Belum ada Sekretaris aktif')];
    $both = $n['pengusaha'] > 0 && $n['pekerja'] > 0;
    $out[] = ['Susunan memuat unsur pengusaha dan unsur pekerja', $both,
        'Pengusaha ' . $n['pengusaha'] . ' · Pekerja ' . $n['pekerja'] . ($both && $n['pekerja'] < $n['pengusaha'] ? ' (wakil pekerja lebih sedikit dari pengusaha; pertimbangkan menambah wakil pekerja non-manajerial)' : '')];
    $out[] = ['SK pengangkatan pengurus', trim((string)$c['decree_no']) !== '' && !empty($c['decree_date']),
        trim((string)$c['decree_no']) !== '' ? $c['decree_no'] . ($c['decree_date'] ? ' · ' . fdate($c['decree_date']) : '') : 'Nomor dan tanggal SK belum diisi'];
    $out[] = ['Pengesahan susunan oleh Disnaker', trim((string)$c['auth_no']) !== '',
        trim((string)$c['auth_no']) !== '' ? $c['auth_no'] . ($c['auth_date'] ? ' · ' . fdate($c['auth_date']) : '') : 'Nomor pengesahan belum diisi'];
    $inPeriod = !empty($c['period_start']) && !empty($c['period_end']) && $c['period_start'] <= $today && $today <= $c['period_end'];
    $out[] = ['Masa bakti berlaku', $inPeriod, fdate($c['period_start']) . ' – ' . fdate($c['period_end'])];
    $grid = p2k3_grid_for($c); $due = 0; $okm = 0; $miss = [];
    foreach ($grid as $g) {
        if ($g['state'] === 'ok') { $due++; $okm++; }
        elseif ($g['state'] === 'miss') { $due++; $miss[] = $g['label']; }
    }
    $out[] = ['Rapat minimal ' . p2k3_min_meetings() . 'x per bulan', !$miss,
        $due === 0 ? 'Belum ada bulan yang dinilai' : $okm . ' dari ' . $due . ' bulan terlaksana' . ($miss ? ' · tidak ada rapat: ' . implode(', ', array_slice($miss, 0, 6)) : '')];
    $st = p2k3_action_stats((int)$c['id']);
    $out[] = ['Tindak lanjut tidak ada yang terlambat', $st['late'] === 0, $st['late'] === 0 ? $st['open'] . ' tindak lanjut terbuka' : $st['late'] . ' tindak lanjut melewati target'];
    return $out;
}

/** Semua P2K3 beserta ringkasan (untuk papan p2k3.php) */
function p2k3_overview(): array
{
    $out = [];
    foreach (p2k3_q("SELECT * FROM p2k3_committees WHERE deleted_at IS NULL ORDER BY FIELD(status, 'Aktif', 'Draft', 'Berakhir'), period_end DESC, id DESC") as $c) {
        $comp = p2k3_compliance($c);
        $next = p2k3_v("SELECT MIN(meeting_date) FROM p2k3_meetings WHERE committee_id = ? AND deleted_at IS NULL AND status = 'Dijadwalkan' AND meeting_date >= CURDATE()", [(int)$c['id']]);
        $out[] = ['c' => $c, 'counts' => p2k3_counts((int)$c['id']), 'comp' => $comp, 'ok' => count(array_filter($comp, fn($x) => $x[1])),
            'next' => $next ?: null, 'grid' => p2k3_grid_for($c), 'act' => p2k3_action_stats((int)$c['id'])];
    }
    return $out;
}

// ---------------------------------------------------------------- hook sebelum simpan

function p2k3_before_save(string $t, array &$d, ?int $id): void
{
    switch ($t) {
        case 'p2k3_committees':
            if (empty($d['status'])) $d['status'] = 'Draft';
            break;
        case 'p2k3_members':
            if (empty($d['status'])) $d['status'] = 'Aktif';
            if ($d['status'] === 'Nonaktif' && empty($d['end_date'])) $d['end_date'] = date('Y-m-d');
            break;
        case 'p2k3_meetings':   // status, pengesahan, dan data alur hanya diubah lewat p2k3_rapat.php
            foreach (['status', 'cancel_reason', 'finished_at', 'finished_by_id', 'finished_by', 'approved_at', 'approved_by_id', 'approved_by', 'approval_note', 'content_hash'] as $k) unset($d[$k]);
            if (empty($d['meeting_type'])) $d['meeting_type'] = 'Rutin Bulanan';
            break;
        case 'p2k3_actions':
            if (empty($d['status'])) $d['status'] = 'Open';
            sasaran_action_before_save($d, $id);   // status mengikuti tanggal selesai / jatuh tempo
            break;
    }
}

// ---------------------------------------------------------------- validasi

/** Galat validasi sebelum simpan: [field => pesan] ('_' = pesan umum) */
function p2k3_validate(string $t, array $d, ?array $before): array
{
    $e = []; $blank = fn(string $k): bool => trim((string)($d[$k] ?? '')) === '';
    $bid = (int)($before['id'] ?? 0);
    switch ($t) {
        case 'p2k3_committees':
            if (!empty($d['period_start']) && !empty($d['period_end']) && (string)$d['period_end'] < (string)$d['period_start'])
                $e['period_end'] = 'Akhir masa bakti tidak boleh sebelum awalnya.';
            if (!$blank('auth_date') && $blank('auth_no')) $e['auth_no'] = 'Isi nomor pengesahan (tanggal pengesahan sudah diisi).';
            if (!$blank('decree_date') && $blank('decree_no')) $e['decree_no'] = 'Isi nomor SK (tanggal SK sudah diisi).';
            if (!$blank('worker_count') && (int)$d['worker_count'] < 0) $e['worker_count'] = 'Jumlah pekerja tidak valid.';
            if ($bid && !empty($d['period_start']) && !empty($d['period_end'])) {
                $out = (int)p2k3_v("SELECT COUNT(*) FROM p2k3_meetings WHERE committee_id = ? AND deleted_at IS NULL AND status <> 'Dibatalkan' AND (meeting_date < ? OR meeting_date > ?)", [$bid, $d['period_start'], $d['period_end']]);
                if ($out > 0) $e['period_start'] = $out . ' rapat berada di luar masa bakti yang baru. Ubah tanggal rapat atau sesuaikan masa bakti.';
            }
            if (($d['status'] ?? '') === 'Aktif' && !$e) {
                $n = $bid ? p2k3_counts($bid) : null; $miss = [];
                if (!$n || $n['ketua'] !== 1) $miss[] = 'satu Ketua aktif';
                if (!$n || $n['sekretaris'] !== 1 || !$n['sek_ok']) $miss[] = 'satu Sekretaris aktif dengan keahlian K3 terisi';
                if (!$n || $n['pengusaha'] < 1) $miss[] = 'minimal satu wakil unsur pengusaha';
                if (!$n || $n['pekerja'] < 1) $miss[] = 'minimal satu wakil unsur pekerja';
                if ($miss) $e['status'] = 'Belum dapat diaktifkan: susunan membutuhkan ' . implode('; ', $miss) . '. Simpan sebagai Draft, lengkapi anggota di halaman detail P2K3, lalu aktifkan.';
                else {
                    $loc = mb_strtolower(trim((string)($d['location'] ?? '')));
                    foreach (p2k3_q("SELECT code, location, period_start, period_end FROM p2k3_committees WHERE deleted_at IS NULL AND status = 'Aktif' AND id <> ?", [$bid]) as $o) {
                        if (mb_strtolower(trim((string)$o['location'])) !== $loc) continue;
                        if ((string)$d['period_start'] <= (string)$o['period_end'] && (string)$d['period_end'] >= (string)$o['period_start']) {
                            $e['status'] = 'Sudah ada P2K3 Aktif untuk lokasi yang sama dengan masa bakti yang beririsan (' . $o['code'] . '). Akhiri P2K3 lama lebih dulu.'; break;
                        }
                    }
                }
            }
            break;

        case 'p2k3_members':
            $cid = (int)($d['committee_id'] ?? 0); $eid = (int)($d['employee_id'] ?? 0);
            $c = $cid ? p2k3_committee($cid) : null;
            if ($cid && !$c) { $e['committee_id'] = 'P2K3 tidak ditemukan.'; break; }
            if ($c && $c['status'] === 'Berakhir') { $e['_'] = 'P2K3 ' . $c['code'] . ' sudah Berakhir: susunannya tidak dapat diubah. Buat P2K3 untuk masa bakti baru.'; break; }
            $emp = $eid ? access_employee($eid) : null;
            if ($eid && !$emp) $e['employee_id'] = 'Karyawan tidak ditemukan.';
            elseif ($emp && ($d['status'] ?? 'Aktif') === 'Aktif' && !access_employee_active($emp)) $e['employee_id'] = 'Karyawan berstatus Nonaktif tidak dapat menjadi anggota aktif.';
            if (!empty($d['start_date']) && !empty($d['end_date']) && (string)$d['end_date'] < (string)$d['start_date']) $e['end_date'] = 'Tanggal berakhir tidak boleh sebelum tanggal mulai.';
            if (($d['status'] ?? 'Aktif') === 'Aktif' && $cid) {
                $dup = p2k3_q("SELECT m.id FROM p2k3_members m WHERE m.committee_id = ? AND m.employee_id = ? AND m.deleted_at IS NULL AND m.status = 'Aktif' AND m.id <> ? LIMIT 1", [$cid, $eid, $bid]);
                if ($dup) $e['employee_id'] = 'Karyawan ini sudah menjadi anggota aktif P2K3 yang sama.';
                foreach (['Ketua', 'Sekretaris'] as $role) {
                    if (($d['role_in'] ?? '') !== $role) continue;
                    $ex = p2k3_q("SELECT e.name FROM p2k3_members m JOIN employees e ON e.id = m.employee_id WHERE m.committee_id = ? AND m.deleted_at IS NULL AND m.status = 'Aktif' AND m.role_in = ? AND m.id <> ? LIMIT 1", [$cid, $role, $bid]);
                    if ($ex) $e['role_in'] = 'Sudah ada ' . $role . ' aktif (' . $ex[0]['name'] . '). Nonaktifkan atau ubah perannya lebih dulu.';
                }
            }
            if (($d['role_in'] ?? '') === 'Sekretaris' && $blank('expertise')) $e['expertise'] = 'Sekretaris P2K3 adalah ahli K3: isi keahlian / sertifikasi K3 (mis. Ahli K3 Umum, nomor SK Kemnaker).';
            break;

        case 'p2k3_meetings':
            $cid = (int)($d['committee_id'] ?? 0);
            $c = $cid ? p2k3_committee($cid) : null;
            if ($cid && !$c) { $e['committee_id'] = 'P2K3 tidak ditemukan.'; break; }
            if ($before && ($before['status'] ?? '') === 'Disahkan')
                $e['_'] = 'Notulen rapat ini sudah disahkan dan terkunci. Admin dapat membuka kembali pengesahan di halaman detail rapat (alasan wajib), lalu mengubahnya.';
            elseif ($before && ($before['status'] ?? '') === 'Dibatalkan')
                $e['_'] = 'Rapat ini dibatalkan. Jadwalkan ulang di halaman detail rapat bila ingin mengubahnya.';
            if ($c && !isset($e['_']) && $c['status'] === 'Berakhir' && !$before) $e['committee_id'] = 'P2K3 ' . $c['code'] . ' sudah Berakhir: tidak dapat dijadwalkan rapat baru.';
            if ($c && !empty($d['meeting_date']) && !empty($c['period_start']) && !empty($c['period_end'])
                && ((string)$d['meeting_date'] < (string)$c['period_start'] || (string)$d['meeting_date'] > (string)$c['period_end']))
                $e['meeting_date'] = 'Tanggal rapat harus berada dalam masa bakti P2K3 (' . fdate($c['period_start']) . ' – ' . fdate($c['period_end']) . ').';
            if ($before && !empty($d['committee_id']) && (int)$before['committee_id'] !== $cid && (int)p2k3_v('SELECT COUNT(*) FROM p2k3_attendance WHERE meeting_id = ?', [$bid]) > 0)
                $e['committee_id'] = 'Rapat ini sudah punya daftar hadir sehingga P2K3-nya tidak dapat diganti.';
            if (!empty($d['start_time']) && !empty($d['end_time']) && substr((string)$d['end_time'], 0, 5) <= substr((string)$d['start_time'], 0, 5)) $e['end_time'] = 'Jam selesai harus setelah jam mulai.';
            if (!empty($d['next_meeting_date']) && !empty($d['meeting_date']) && (string)$d['next_meeting_date'] < (string)$d['meeting_date']) $e['next_meeting_date'] = 'Rapat berikutnya tidak boleh sebelum rapat ini.';
            if ($before && ($before['status'] ?? '') === 'Dilaksanakan' && !empty($d['meeting_date']) && (string)$d['meeting_date'] > date('Y-m-d')) $e['meeting_date'] = 'Rapat yang sudah dilaksanakan tidak boleh bertanggal di masa depan.';
            break;

        case 'p2k3_actions':
            $mid = (int)($d['meeting_id'] ?? 0);
            $m = $mid ? p2k3_meeting($mid) : null;
            if ($mid && !$m) $e['meeting_id'] = 'Rapat tidak ditemukan.';
            if ($m && $m['status'] === 'Dibatalkan') $e['meeting_id'] = 'Rapat ' . $m['code'] . ' dibatalkan: tidak dapat memiliki tindak lanjut.';
            $locked = [];
            if ($m && $m['status'] === 'Disahkan') $locked[] = $m['code'];
            if ($before && (int)$before['meeting_id'] !== $mid && ($old = p2k3_meeting((int)$before['meeting_id'])) && $old['status'] === 'Disahkan') $locked[] = $old['code'];
            if ($locked) {
                $changed = !$before;
                if ($before) foreach (['meeting_id', 'item', 'source', 'raised_by_id', 'pic_id', 'due_date'] as $k)
                    if ((string)($before[$k] ?? '') !== (string)($d[$k] ?? '')) $changed = true;
                if ($changed) $e['_'] = 'Notulen rapat ' . implode(' / ', $locked) . ' sudah disahkan: tindak lanjut tidak dapat ditambah atau diubah isinya (status, tanggal selesai, CAPA, tanggapan, dan catatan tetap boleh diperbarui).';
            }
            if (!empty($d['source']) && !in_array($d['source'], P2K3_SOURCES, true)) $e['source'] = 'Sumber tidak dikenal.';
            if ($m && !empty($d['due_date']) && (string)$d['due_date'] < (string)$m['meeting_date']) $e['due_date'] = 'Target selesai tidak boleh sebelum tanggal rapat (' . $m['meeting_date'] . ').';
            if ($m && ($d['status'] ?? '') === 'Selesai' && !empty($d['completed_date']) && (string)$d['completed_date'] < (string)$m['meeting_date'])
                $e['completed_date'] = 'Tanggal selesai tidak boleh sebelum tanggal rapat (' . $m['meeting_date'] . ').';
            // umpan balik ke pengusul: usulan pekerja yang ditutup (Selesai / Dibatalkan) wajib punya tanggapan (ISO 45001 klausul 5.4)
            if (($d['source'] ?? '') === P2K3_WORKER_SOURCE && (in_array($d['status'] ?? '', ['Selesai', 'Dibatalkan'], true) || !empty($d['completed_date'])) && $blank('response'))
                $e['response'] = 'Isi tanggapan / hasil untuk pengusul sebelum usulan pekerja ditutup (Selesai atau Dibatalkan).';
            break;
    }
    return $e;
}

/** Alasan data tidak boleh dihapus, atau null */
function p2k3_delete_block(string $t, int $id): ?string
{
    if (!in_array($t, p2k3_tables(), true)) return null;
    $n = fn(string $sql, array $p) => (int)p2k3_v($sql, $p);
    if ($t === 'p2k3_committees') {
        if ($n('SELECT COUNT(*) FROM p2k3_meetings WHERE committee_id = ? AND deleted_at IS NULL', [$id]) || $n('SELECT COUNT(*) FROM p2k3_members WHERE committee_id = ? AND deleted_at IS NULL', [$id]))
            return 'P2K3 ini sudah punya anggota atau rapat sehingga tidak dapat dihapus (bukti pembinaan K3). Ubah statusnya menjadi Berakhir bila sudah tidak dipakai.';
    }
    if ($t === 'p2k3_members') {
        if ($n('SELECT COUNT(*) FROM p2k3_attendance a JOIN p2k3_meetings t ON t.id = a.meeting_id AND t.deleted_at IS NULL
                JOIN p2k3_members m ON m.committee_id = t.committee_id AND m.employee_id = a.employee_id WHERE m.id = ?', [$id]))
            return 'Anggota ini tercatat pada daftar hadir rapat sehingga tidak dapat dihapus. Ubah statusnya menjadi Nonaktif.';
    }
    if ($t === 'p2k3_meetings') {
        $st = p2k3_v('SELECT status FROM p2k3_meetings WHERE id = ?', [$id]);
        if (in_array($st, ['Dilaksanakan', 'Disahkan'], true)) return 'Rapat yang sudah dilaksanakan adalah bukti pembinaan K3 sehingga tidak dapat dihapus. Admin dapat membuka kembali pengesahan dan memperbaiki isinya.';
        if ($n('SELECT COUNT(*) FROM p2k3_actions WHERE meeting_id = ? AND deleted_at IS NULL', [$id])) return 'Rapat ini punya tindak lanjut sehingga tidak dapat dihapus. Hapus atau pindahkan tindak lanjutnya, atau batalkan rapatnya di halaman detail.';
    }
    if ($t === 'p2k3_actions') {
        if (p2k3_v('SELECT m.status FROM p2k3_actions a JOIN p2k3_meetings m ON m.id = a.meeting_id WHERE a.id = ?', [$id]) === 'Disahkan')
            return 'Tindak lanjut ini bagian dari notulen yang sudah disahkan sehingga tidak dapat dihapus. Ubah statusnya menjadi Dibatalkan bila tidak jadi dilaksanakan.';
    }
    return null;
}

// ---------------------------------------------------------------- penulisan sederhana (halaman detail)

/** INSERT satu baris dari array kolom => nilai, mengembalikan id baru */
function p2k3_insert(string $table, array $d): int
{
    $cols = implode(',', array_map(fn($c) => "`$c`", array_keys($d)));
    $ph = implode(',', array_map(fn($c) => ":$c", array_keys($d)));
    $pdo = db();
    $pdo->prepare("INSERT INTO `$table` ($cols) VALUES ($ph)")->execute($d);
    return (int)$pdo->lastInsertId();
}
function p2k3_set_code(string $table, int $id, string $prefix): void
{
    db()->prepare("UPDATE `$table` SET code = ? WHERE id = ?")->execute([sprintf('%s-%s-%04d', $prefix, date('Y'), $id), $id]);
}

/** Tambah anggota dari halaman detail P2K3 */
function p2k3_add_member(int $cid, array $in): array
{
    if (!can_write()) return [false, 'Anda tidak memiliki hak untuk mengubah susunan P2K3.'];
    if (!p2k3_committee($cid)) return [false, 'P2K3 tidak ditemukan.'];
    $role = (string)($in['role_in'] ?? ''); $el = (string)($in['element'] ?? '');
    if (!in_array($role, P2K3_ROLES, true)) return [false, 'Pilih peran anggota.'];
    if (!in_array($el, P2K3_ELEMENTS, true)) return [false, 'Pilih unsur (Pengusaha / Pekerja).'];
    $eid = (int)($in['employee_id'] ?? 0);
    if ($eid <= 0) return [false, 'Pilih karyawan.'];
    $start = trim((string)($in['start_date'] ?? ''));
    if ($start !== '' && !tm_valid_date($start)) return [false, 'Tanggal mulai tidak valid.'];
    $exp = trim((string)($in['expertise'] ?? ''));
    $d = ['committee_id' => $cid, 'employee_id' => $eid, 'role_in' => $role, 'element' => $el, 'expertise' => $exp !== '' ? mb_substr($exp, 0, 255) : null,
        'start_date' => $start !== '' ? $start : date('Y-m-d'), 'end_date' => null, 'status' => 'Aktif', 'notes' => null];
    if ($err = p2k3_validate('p2k3_members', $d, null)) return [false, implode(' ', $err)];
    $id = p2k3_insert('p2k3_members', $d);
    audit_after_save(cfg()['modules']['p2k3_members'], 'p2k3_members', $id, null, audit_fetch('p2k3_members', $id));
    return [true, 'Anggota ditambahkan ke susunan P2K3.'];
}

/** Nonaktifkan anggota (mis. pindah tugas / habis masa jabatan); riwayat kehadiran tetap tersimpan */
function p2k3_end_member(int $memberId, int $cid): array
{
    if (!can_write()) return [false, 'Anda tidak memiliki hak untuk mengubah susunan P2K3.'];
    $before = audit_fetch('p2k3_members', $memberId);
    if (!$before || (int)$before['committee_id'] !== $cid) return [false, 'Anggota tidak ditemukan.'];
    $c = p2k3_committee($cid);
    if (!$c || $c['status'] === 'Berakhir') return [false, 'P2K3 sudah Berakhir: susunannya tidak dapat diubah.'];
    if ($before['status'] === 'Nonaktif') return [false, 'Anggota ini sudah Nonaktif.'];
    db()->prepare("UPDATE p2k3_members SET status = 'Nonaktif', end_date = COALESCE(end_date, ?) WHERE id = ? AND deleted_at IS NULL")->execute([date('Y-m-d'), $memberId]);
    audit_after_save(cfg()['modules']['p2k3_members'], 'p2k3_members', $memberId, $before, audit_fetch('p2k3_members', $memberId));
    return [true, 'Anggota dinonaktifkan. Bila ia Ketua / Sekretaris, tunjuk penggantinya agar susunan tetap lengkap.'];
}

/** Buat jadwal rapat rutin bulanan: tanggal tetap tiap bulan sebanyak N bulan (dilewati bila bulan itu sudah punya rapat rutin atau di luar masa bakti) */
function p2k3_generate_schedule(int $cid, array $in): array
{
    if (!can_write()) return [false, 'Anda tidak memiliki hak untuk menjadwalkan rapat.'];
    $c = p2k3_committee($cid);
    if (!$c) return [false, 'P2K3 tidak ditemukan.'];
    if ($c['status'] === 'Berakhir') return [false, 'P2K3 sudah Berakhir: tidak dapat dijadwalkan rapat baru.'];
    $start = (string)($in['start_month'] ?? '');
    if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $start)) return [false, 'Pilih bulan mulai.'];
    $n = (int)($in['months'] ?? 0); $day = (int)($in['day'] ?? 0);
    if ($n < 1 || $n > 12) return [false, 'Jumlah bulan harus 1 sampai 12.'];
    if ($day < 1 || $day > 28) return [false, 'Tanggal rapat tiap bulan harus 1 sampai 28 (agar valid di semua bulan).'];
    $time = trim((string)($in['start_time'] ?? ''));
    if ($time !== '' && !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)) return [false, 'Jam mulai tidak valid.'];
    $loc = mb_substr(trim((string)($in['location'] ?? '')), 0, 190);
    $made = 0; $skip = 0; $pdo = db();
    foreach (p2k3_months($start, date('Y-m', strtotime($start . '-01 +' . ($n - 1) . ' months'))) as $ym) {
        $date = sprintf('%s-%02d', $ym, $day);
        if ((string)$date < (string)$c['period_start'] || (string)$date > (string)$c['period_end']) { $skip++; continue; }
        $has = (int)p2k3_v("SELECT COUNT(*) FROM p2k3_meetings WHERE committee_id = ? AND deleted_at IS NULL AND meeting_type = 'Rutin Bulanan' AND status <> 'Dibatalkan' AND LEFT(meeting_date, 7) = ?", [$cid, $ym]);
        if ($has) { $skip++; continue; }
        $d = ['committee_id' => $cid, 'meeting_type' => 'Rutin Bulanan', 'title' => 'Rapat Rutin P2K3 ' . BULAN_PANJANG[(int)substr($ym, 5, 2)] . ' ' . substr($ym, 0, 4),
            'meeting_date' => $date, 'start_time' => $time !== '' ? $time : null, 'location' => $loc !== '' ? $loc : ($c['location'] ?: null), 'status' => 'Dijadwalkan'];
        $id = p2k3_insert('p2k3_meetings', $d);
        p2k3_set_code('p2k3_meetings', $id, 'RP');
        audit_after_save(cfg()['modules']['p2k3_meetings'], 'p2k3_meetings', $id, null, audit_fetch('p2k3_meetings', $id));
        $made++;
    }
    if ($made === 0) return [false, 'Tidak ada rapat baru dibuat: semua bulan terpilih sudah punya rapat rutin atau berada di luar masa bakti (' . $skip . ' bulan dilewati).'];
    return [true, $made . ' rapat rutin dijadwalkan' . ($skip ? ' (' . $skip . ' bulan dilewati karena sudah ada rapat atau di luar masa bakti)' : '') . '. Isi agenda di halaman detail tiap rapat.'];
}

// ---------------------------------------------------------------- daftar hadir

function p2k3_save_attendance(int $mid, array $in): array
{
    if (!can_write()) return [false, 'Anda tidak memiliki hak untuk mengisi daftar hadir.'];
    $m = p2k3_meeting($mid);
    if (!$m) return [false, 'Rapat tidak ditemukan.'];
    if (!in_array($m['status'], ['Dijadwalkan', 'Dilaksanakan'], true)) return [false, 'Daftar hadir terkunci pada rapat berstatus ' . $m['status'] . '.'];
    $members = [];
    foreach (p2k3_members((int)$m['committee_id'], true) as $mm) $members[(int)$mm['employee_id']] = $mm;
    $rows = [];
    foreach ((array)($in['att'] ?? []) as $eid => $st) {
        $eid = (int)$eid; $st = (string)$st;
        if (!isset($members[$eid]) || $st === '') continue;
        if (!in_array($st, P2K3_ATT, true)) return [false, 'Status kehadiran tidak valid.'];
        $note = mb_substr(trim((string)($in['note'][$eid] ?? '')), 0, 190);
        $rows[$eid] = [$st, $note !== '' ? $note : null, 1];
    }
    foreach ((array)($in['guests'] ?? []) as $g) {
        $g = (int)$g;
        if ($g <= 0 || isset($rows[$g]) || isset($members[$g])) continue;
        if (!access_employee_active(access_employee($g))) continue;
        $rows[$g] = ['Hadir', null, 0];
    }
    $pdo = db();
    try {
        $pdo->beginTransaction();
        // hapus hanya baris yang dikendalikan form: anggota aktif saat ini dan peserta tambahan; riwayat mantan anggota dibiarkan
        $ids = array_keys($members);
        $pdo->prepare('DELETE FROM p2k3_attendance WHERE meeting_id = ? AND (is_member = 0' . ($ids ? ' OR employee_id IN (' . implode(',', array_map('intval', $ids)) . ')' : '') . ')')->execute([$mid]);
        $ins = $pdo->prepare('INSERT IGNORE INTO p2k3_attendance (meeting_id, employee_id, status, is_member, note) VALUES (?,?,?,?,?)');
        foreach ($rows as $eid => $r) $ins->execute([$mid, $eid, $r[0], $r[2], $r[1]]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('QHSES p2k3_save_attendance: ' . $e->getMessage());
        return [false, 'Daftar hadir gagal disimpan.' . (APP_DEBUG ? ' ' . $e->getMessage() : '')];
    }
    $cnt = ['Hadir' => 0, 'Izin' => 0, 'Tidak Hadir' => 0];
    foreach ($rows as $r) $cnt[$r[0]]++;
    audit_log('update', 'p2k3_meetings', $mid, $m['code'], 'Daftar hadir diperbarui: ' . $cnt['Hadir'] . ' hadir, ' . $cnt['Izin'] . ' izin, ' . $cnt['Tidak Hadir'] . ' tidak hadir');
    return [true, 'Daftar hadir disimpan: ' . $cnt['Hadir'] . ' hadir, ' . $cnt['Izin'] . ' izin, ' . $cnt['Tidak Hadir'] . ' tidak hadir.'];
}

// ---------------------------------------------------------------- tindak lanjut (input langsung di halaman rapat)

function p2k3_add_action(int $mid, array $in): array
{
    if (!can_write()) return [false, 'Anda tidak memiliki hak untuk menambah tindak lanjut.'];
    $m = p2k3_meeting($mid);
    if (!$m) return [false, 'Rapat tidak ditemukan.'];
    $item = trim((string)($in['item'] ?? ''));
    if (mb_strlen($item) < 5) return [false, 'Uraian tindak lanjut wajib diisi.'];
    $src = (string)($in['source'] ?? '');
    if (!in_array($src, P2K3_SOURCES, true)) return [false, 'Pilih sumber tindak lanjut.'];
    $raised = (int)($in['raised_by_id'] ?? 0); $pic = (int)($in['pic_id'] ?? 0);
    if ($raised && !access_employee($raised)) return [false, 'Pengusul tidak ditemukan.'];
    if ($pic && !access_employee($pic)) return [false, 'PIC tidak ditemukan.'];
    $due = trim((string)($in['due_date'] ?? ''));
    if ($due !== '' && !tm_valid_date($due)) return [false, 'Tanggal target tidak valid.'];
    $d = ['meeting_id' => $mid, 'item' => $item, 'source' => $src, 'raised_by_id' => $raised ?: null, 'pic_id' => $pic ?: null, 'due_date' => $due ?: null, 'status' => 'Open'];
    if ($err = p2k3_validate('p2k3_actions', $d + ['completed_date' => null, 'response' => null], null)) return [false, implode(' ', $err)];
    sasaran_action_before_save($d, null);
    $id = p2k3_insert('p2k3_actions', $d);
    p2k3_set_code('p2k3_actions', $id, 'TP');
    audit_after_save(cfg()['modules']['p2k3_actions'], 'p2k3_actions', $id, null, audit_fetch('p2k3_actions', $id));
    return [true, 'Tindak lanjut dicatat.'];
}

/** Perbarui status / tanggal selesai / tanggapan satu tindak lanjut (boleh juga setelah notulen disahkan) */
function p2k3_set_action(int $actionId, array $in): array
{
    if (!can_write()) return [false, 'Anda tidak memiliki hak untuk mengubah tindak lanjut.'];
    $before = audit_fetch('p2k3_actions', $actionId);
    if (!$before) return [false, 'Tindak lanjut tidak ditemukan.'];
    $st = (string)($in['status'] ?? '');
    if (!in_array($st, ['Open', 'Progress', 'Selesai', 'Dibatalkan'], true)) return [false, 'Status tidak valid.'];
    $cd = $st === 'Selesai' ? trim((string)($in['completed_date'] ?? '')) : '';
    if ($st === 'Selesai' && $cd === '') $cd = date('Y-m-d');
    if ($cd !== '' && !tm_valid_date($cd)) return [false, 'Tanggal selesai tidak valid.'];
    $resp = array_key_exists('response', $in) ? trim((string)$in['response']) : trim((string)$before['response']);
    $d = $before; $d['status'] = $st; $d['completed_date'] = $cd !== '' ? $cd : null; $d['response'] = $resp !== '' ? $resp : null;
    if ($err = p2k3_validate('p2k3_actions', $d, $before)) return [false, implode(' ', $err)];
    sasaran_action_before_save($d, $actionId);
    db()->prepare('UPDATE p2k3_actions SET status = ?, completed_date = ?, response = ? WHERE id = ? AND deleted_at IS NULL')->execute([$d['status'], $d['completed_date'], $d['response'], $actionId]);
    audit_after_save(cfg()['modules']['p2k3_actions'], 'p2k3_actions', $actionId, $before, audit_fetch('p2k3_actions', $actionId));
    return [true, 'Tindak lanjut diperbarui.'];
}

// ---------------------------------------------------------------- alur status rapat & pengesahan notulen

/** Sidik HMAC isi notulen + daftar hadir + tindak lanjut (kunci APP_KEY) */
function p2k3_content_hash(array $m, array $att, array $actions): string
{
    $c = [];
    foreach (['code', 'committee_id', 'meeting_type', 'title', 'meeting_date', 'start_time', 'end_time', 'location', 'agenda', 'worker_input', 'minutes', 'next_meeting_date'] as $k)
        $c[$k] = (string)($m[$k] ?? '');
    $c['att'] = array_map(fn($a) => [(int)$a['employee_id'], (string)$a['status'], (int)$a['is_member']], $att);
    $c['actions'] = array_map(fn($a) => [(int)$a['id'], (string)$a['item'], (string)$a['source'], (int)$a['raised_by_id'], (int)$a['pic_id'], (string)$a['due_date']], $actions);
    return hash_hmac('sha256', (string)json_encode($c, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), approval_key());
}

/** Peringatan bila notulen sudah disahkan tetapi isinya tidak lagi sama; null bila utuh / belum disahkan */
function p2k3_integrity(array $m): ?string
{
    if (($m['status'] ?? '') !== 'Disahkan' || empty($m['content_hash'])) return null;
    return hash_equals((string)$m['content_hash'], p2k3_content_hash($m, p2k3_attendance((int)$m['id']), p2k3_actions_of((int)$m['id'])))
        ? null : 'Isi notulen, daftar hadir, atau tindak lanjut tidak lagi sama dengan saat disahkan (kemungkinan diubah langsung di database). Jangan jadikan dokumen ini rujukan sebelum diperiksa.';
}

/** Syarat sebelum rapat dapat ditandai dilaksanakan; daftar yang belum terpenuhi */
function p2k3_finish_problems(array $m): array
{
    $p = [];
    $c = p2k3_committee((int)$m['committee_id']);
    if (!$c) $p[] = 'P2K3 tidak ditemukan';
    elseif ($c['status'] !== 'Aktif') $p[] = 'P2K3 ' . $c['code'] . ' belum berstatus Aktif';
    if (!tm_valid_date($m['meeting_date'] ?? null)) $p[] = 'isi tanggal rapat';
    elseif ($m['meeting_date'] > date('Y-m-d')) $p[] = 'tanggal rapat (' . $m['meeting_date'] . ') belum tiba';
    if (trim((string)$m['agenda']) === '') $p[] = 'isi agenda rapat';
    $hadir = (int)p2k3_v("SELECT COUNT(*) FROM p2k3_attendance WHERE meeting_id = ? AND status = 'Hadir'", [(int)$m['id']]);
    if ($hadir < 1) $p[] = 'isi daftar hadir (minimal satu peserta hadir)';
    if (mb_strlen(trim((string)$m['minutes'])) < 20) $p[] = 'isi notulen (pembahasan dan kesimpulan)';
    return $p;
}

/** Ubah status dengan penguncian baris. $apply dipanggil di dalam transaksi dengan baris terkunci; mengembalikan [ok, pesan] */
function p2k3_transition(int $id, string $expect, callable $apply): array
{
    $pdo = db();
    try {
        $pdo->beginTransaction();
        $s = $pdo->prepare('SELECT * FROM p2k3_meetings WHERE id = ? AND deleted_at IS NULL FOR UPDATE'); $s->execute([$id]);
        $r = $s->fetch();
        if (!$r) { $pdo->rollBack(); return [false, 'Rapat tidak ditemukan atau sudah dihapus.']; }
        if ($r['status'] !== $expect) { $pdo->rollBack(); return [false, 'Status rapat sudah berubah (kini ' . $r['status'] . '). Muat ulang halaman.']; }
        $res = $apply($r);
        if (!is_array($res) || empty($res[0])) { $pdo->rollBack(); return is_array($res) ? $res : [false, 'Gagal.']; }
        $pdo->commit();
        return $res;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('QHSES p2k3_transition: ' . $e->getMessage());
        return [false, 'Perubahan status gagal disimpan.' . (APP_DEBUG ? ' ' . $e->getMessage() : '')];
    }
}

function p2k3_finish(int $id): array
{
    if (!can_write()) return [false, 'Anda tidak memiliki hak untuk mengubah rapat P2K3.'];
    $m0 = p2k3_meeting($id); if (!$m0) return [false, 'Rapat tidak ditemukan.'];
    if ($m0['status'] !== 'Dijadwalkan') return [false, 'Rapat ini sudah dilaksanakan atau dibatalkan.'];
    if ($miss = p2k3_finish_problems($m0)) return [false, 'Belum dapat ditandai dilaksanakan: ' . implode('; ', $miss) . '.'];
    $u = user(); $now = date('Y-m-d H:i:s');
    $res = p2k3_transition($id, 'Dijadwalkan', function (array $r) use ($id, $u, $now) {
        db()->prepare("UPDATE p2k3_meetings SET status = 'Dilaksanakan', finished_at = ?, finished_by_id = ?, finished_by = ? WHERE id = ?")
            ->execute([$now, (int)$u['id'], mb_substr((string)$u['name'], 0, 150), $id]);
        return [true, 'Rapat ditandai Dilaksanakan. Notulen menunggu pengesahan Ketua P2K3 / Admin / HSE Manager.'];
    });
    if ($res[0]) audit_log('status', 'p2k3_meetings', $id, $m0['code'], 'Rapat P2K3 ditandai Dilaksanakan', ['status' => ['label' => 'Status', 'old' => 'Dijadwalkan', 'new' => 'Dilaksanakan']]);
    return $res;
}

function p2k3_unfinish(int $id): array
{
    if (!can_write()) return [false, 'Anda tidak memiliki hak untuk mengubah rapat P2K3.'];
    $m0 = p2k3_meeting($id); if (!$m0) return [false, 'Rapat tidak ditemukan.'];
    $res = p2k3_transition($id, 'Dilaksanakan', function (array $r) use ($id) {
        db()->prepare("UPDATE p2k3_meetings SET status = 'Dijadwalkan', finished_at = NULL, finished_by_id = NULL, finished_by = NULL WHERE id = ?")->execute([$id]);
        return [true, 'Rapat dikembalikan ke Dijadwalkan.'];
    });
    if ($res[0]) audit_log('status', 'p2k3_meetings', $id, $m0['code'], 'Rapat P2K3 dikembalikan ke Dijadwalkan', ['status' => ['label' => 'Status', 'old' => 'Dilaksanakan', 'new' => 'Dijadwalkan']]);
    return $res;
}

/** Pengesahan notulen oleh Ketua P2K3 / Admin / HSE Manager dengan konfirmasi password (+2FA) */
function p2k3_approve(int $id, array $in): array
{
    $u = user(); if (!$u) return [false, 'Sesi Anda berakhir. Masuk kembali.'];
    $m0 = p2k3_meeting($id); if (!$m0) return [false, 'Rapat tidak ditemukan.'];
    $c = p2k3_committee((int)$m0['committee_id']);
    if (!p2k3_can_approve($c)) return [false, 'Hanya Ketua P2K3 yang bersangkutan, Admin, atau HSE Manager yang dapat mengesahkan notulen.'];
    if ($m0['status'] !== 'Dilaksanakan') return [false, 'Hanya rapat berstatus Dilaksanakan yang dapat disahkan.'];
    if (!p2k3_allow_self_approve() && (int)$m0['finished_by_id'] === (int)$u['id'])
        return [false, 'Pemisahan tugas: rapat ini ditandai dilaksanakan oleh Anda, jadi notulen harus disahkan pengguna lain (Ketua P2K3 / admin / HSE manager). Longgarkan dengan P2K3_ALLOW_SELF_APPROVE=1 di .env.'];
    $ident = 'u' . (int)$u['id'];
    if (($wait = sec_lock_remaining('sign', $ident)) > 0) return [false, sec_wait_text($wait)];
    [$ok, $err] = approval_reauth((int)$u['id'], (string)($in['password'] ?? ''), (string)($in['totp'] ?? ''));
    if (!$ok) {
        sec_fail('sign', $ident);
        audit_log('security', 'p2k3_meetings', $id, $m0['code'], 'Pengesahan notulen P2K3 gagal: konfirmasi identitas ditolak');
        return [false, str_replace('Tanda tangan tidak dibuat.', 'Pengesahan tidak dibuat.', $err)];
    }
    sec_clear('sign', $ident);
    $note = mb_substr(trim((string)($in['note'] ?? '')), 0, 500) ?: null; $now = date('Y-m-d H:i:s'); $hash = '';
    $res = p2k3_transition($id, 'Dilaksanakan', function (array $r) use ($id, $u, $now, $note, &$hash) {
        $hash = p2k3_content_hash($r, p2k3_attendance($id), p2k3_actions_of($id));
        db()->prepare("UPDATE p2k3_meetings SET status = 'Disahkan', approved_at = ?, approved_by_id = ?, approved_by = ?, approval_note = ?, content_hash = ? WHERE id = ?")
            ->execute([$now, (int)$u['id'], mb_substr((string)$u['name'], 0, 150), $note, $hash, $id]);
        return [true, 'Notulen disahkan. Isi terkunci; kode verifikasi ' . tm_verify_code($hash) . '.'];
    });
    if ($res[0]) audit_log('approve', 'p2k3_meetings', $id, $m0['code'], 'Notulen rapat P2K3 disahkan, kode verifikasi ' . tm_verify_code($hash), ['status' => ['label' => 'Status', 'old' => 'Dilaksanakan', 'new' => 'Disahkan']]);
    return $res;
}

/** Buka kembali pengesahan (admin, alasan wajib) */
function p2k3_reopen(int $id, string $reason): array
{
    if (($u = user()) === null || ($u['role'] ?? '') !== 'admin') return [false, 'Hanya Admin yang dapat membuka kembali notulen yang sudah disahkan.'];
    $reason = trim($reason);
    if (mb_strlen($reason) < 5) return [false, 'Alasan membuka kembali pengesahan wajib diisi (minimal 5 karakter).'];
    $m0 = p2k3_meeting($id); if (!$m0) return [false, 'Rapat tidak ditemukan.'];
    $res = p2k3_transition($id, 'Disahkan', function (array $r) use ($id) {
        db()->prepare("UPDATE p2k3_meetings SET status = 'Dilaksanakan', approved_at = NULL, approved_by_id = NULL, approved_by = NULL, approval_note = NULL, content_hash = NULL WHERE id = ?")->execute([$id]);
        return [true, 'Pengesahan dibuka kembali. Rapat berstatus Dilaksanakan dan dapat diperbaiki; sahkan ulang setelahnya.'];
    });
    if ($res[0]) audit_log('withdraw', 'p2k3_meetings', $id, $m0['code'], 'Pengesahan notulen dibuka kembali: ' . mb_strimwidth($reason, 0, 300, '…'), ['status' => ['label' => 'Status', 'old' => 'Disahkan', 'new' => 'Dilaksanakan']]);
    return $res;
}

function p2k3_cancel(int $id, string $reason): array
{
    if (!can_write()) return [false, 'Anda tidak memiliki hak untuk membatalkan rapat.'];
    $reason = trim($reason);
    if (mb_strlen($reason) < 5) return [false, 'Alasan pembatalan wajib diisi (minimal 5 karakter).'];
    $m0 = p2k3_meeting($id); if (!$m0) return [false, 'Rapat tidak ditemukan.'];
    $res = p2k3_transition($id, 'Dijadwalkan', function (array $r) use ($id, $reason) {
        db()->prepare("UPDATE p2k3_meetings SET status = 'Dibatalkan', cancel_reason = ? WHERE id = ?")->execute([mb_substr($reason, 0, 300), $id]);
        return [true, 'Rapat dibatalkan. Jadwalkan rapat pengganti agar kewajiban rapat bulan itu tetap terpenuhi.'];
    });
    if ($res[0]) audit_log('status', 'p2k3_meetings', $id, $m0['code'], 'Rapat P2K3 dibatalkan: ' . mb_strimwidth($reason, 0, 300, '…'), ['status' => ['label' => 'Status', 'old' => 'Dijadwalkan', 'new' => 'Dibatalkan']]);
    return $res;
}

function p2k3_reschedule(int $id): array
{
    if (!can_write()) return [false, 'Anda tidak memiliki hak untuk mengubah rapat P2K3.'];
    $m0 = p2k3_meeting($id); if (!$m0) return [false, 'Rapat tidak ditemukan.'];
    $res = p2k3_transition($id, 'Dibatalkan', function (array $r) use ($id) {
        db()->prepare("UPDATE p2k3_meetings SET status = 'Dijadwalkan', cancel_reason = NULL WHERE id = ?")->execute([$id]);
        return [true, 'Rapat dijadwalkan kembali. Perbarui tanggalnya bila perlu.'];
    });
    if ($res[0]) audit_log('status', 'p2k3_meetings', $id, $m0['code'], 'Rapat P2K3 dijadwalkan kembali', ['status' => ['label' => 'Status', 'old' => 'Dibatalkan', 'new' => 'Dijadwalkan']]);
    return $res;
}

// ---------------------------------------------------------------- pengingat & dasbor

/** Pengingat untuk lonceng dasbor (format sama dengan reminders() di bootstrap.php). Hanya untuk peran yang dapat mengubah data. */
function p2k3_reminders(): array
{
    if (!can_write() || !p2k3_ready()) return [];
    $out = []; $today = date('Y-m-d');
    try {
        $committees = p2k3_q("SELECT * FROM p2k3_committees WHERE deleted_at IS NULL AND status = 'Aktif'");
        if (!$committees && p2k3_required() && (int)p2k3_v('SELECT COUNT(*) FROM p2k3_committees WHERE deleted_at IS NULL') === 0)
            $out[] = ['lvl' => 'amber', 'title' => 'P2K3 / Komite K3 belum dibentuk', 'sub' => 'Catat susunan P2K3 / Komite K3 (Permenaker 13/2025, UU 27/2026 Pasal 131) dan jadwalkan rapat berkala', 'date' => null, 'href' => 'module.php?m=p2k3_committees'];
        foreach ($committees as $c) {
            $cid = (int)$c['id']; $home = 'p2k3_view.php?id=' . $cid;
            $n = p2k3_counts($cid);
            if ($n['ketua'] !== 1 || $n['sekretaris'] !== 1)
                $out[] = ['lvl' => 'red', 'title' => 'Susunan P2K3 tidak lengkap · ' . $c['code'], 'sub' => ($n['ketua'] !== 1 ? 'Ketua' : 'Sekretaris') . ' aktif belum tepat satu orang', 'date' => null, 'href' => $home . '#susunan'];
            if (trim((string)$c['auth_no']) === '')
                $out[] = ['lvl' => 'amber', 'title' => 'P2K3 belum memiliki nomor pengesahan Disnaker · ' . $c['code'], 'sub' => 'Isi nomor dan tanggal pengesahan', 'date' => null, 'href' => 'module.php?m=p2k3_committees&a=edit&id=' . $cid];
            if (!empty($c['period_end'])) {
                if ($c['period_end'] < $today) $out[] = ['lvl' => 'red', 'title' => 'Masa bakti P2K3 berakhir · ' . $c['code'], 'sub' => 'Bentuk susunan baru dan akhiri P2K3 lama', 'date' => $c['period_end'], 'href' => $home];
                elseif ($c['period_end'] <= date('Y-m-d', strtotime('+60 days'))) $out[] = ['lvl' => 'amber', 'title' => 'Masa bakti P2K3 segera berakhir · ' . $c['code'], 'sub' => 'Siapkan SK dan pengesahan susunan baru', 'date' => $c['period_end'], 'href' => $home];
            }
            $miss = array_values(array_filter(p2k3_grid_for($c), fn($g) => $g['state'] === 'miss'));
            foreach (array_slice(array_reverse($miss), 0, 2) as $g)
                $out[] = ['lvl' => 'red', 'title' => 'Rapat P2K3 tidak tercatat · ' . $g['label'], 'sub' => $c['code'] . ': tidak ada rapat terlaksana pada bulan itu', 'date' => null, 'href' => $home . '#rapat'];
            foreach (p2k3_month_grid($c, date('Y-m'), date('Y-m')) as $g)
                if ($g['state'] === 'pending' && (int)date('j') >= 15)
                    $out[] = ['lvl' => 'amber', 'title' => 'Rapat P2K3 bulan ini belum dijadwalkan · ' . $c['code'], 'sub' => 'Jadwalkan rapat sebelum bulan berakhir', 'date' => null, 'href' => $home . '#rapat'];
            foreach (p2k3_q("SELECT id, code, title, meeting_date, status, finished_at FROM p2k3_meetings WHERE committee_id = ? AND deleted_at IS NULL AND status IN ('Dijadwalkan','Dilaksanakan')", [$cid]) as $m) {
                $href = 'p2k3_rapat.php?id=' . (int)$m['id'];
                if ($m['status'] === 'Dijadwalkan' && $m['meeting_date'] < $today)
                    $out[] = ['lvl' => 'red', 'title' => 'Rapat P2K3 lewat jadwal · ' . $m['code'], 'sub' => mb_strimwidth((string)$m['title'], 0, 50, '…') . ': isi daftar hadir & notulen, atau batalkan', 'date' => $m['meeting_date'], 'href' => $href];
                elseif ($m['status'] === 'Dijadwalkan' && $m['meeting_date'] <= date('Y-m-d', strtotime('+7 days')))
                    $out[] = ['lvl' => 'amber', 'title' => 'Rapat P2K3 segera · ' . $m['code'], 'sub' => mb_strimwidth((string)$m['title'], 0, 60, '…'), 'date' => $m['meeting_date'], 'href' => $href];
                elseif ($m['status'] === 'Dilaksanakan' && $m['finished_at'] < date('Y-m-d H:i:s', strtotime('-7 days')) && p2k3_can_approve($c))
                    $out[] = ['lvl' => 'amber', 'title' => 'Notulen P2K3 menunggu pengesahan · ' . $m['code'], 'sub' => mb_strimwidth((string)$m['title'], 0, 60, '…'), 'date' => substr((string)$m['finished_at'], 0, 10), 'href' => $href];
            }
            foreach (p2k3_q("SELECT a.code, a.item, a.due_date, a.meeting_id FROM p2k3_actions a JOIN p2k3_meetings m ON m.id = a.meeting_id AND m.deleted_at IS NULL
                WHERE m.committee_id = ? AND a.deleted_at IS NULL AND a.status NOT IN ('Selesai','Dibatalkan') AND a.due_date < ?", [$cid, $today]) as $a)
                $out[] = ['lvl' => 'red', 'title' => 'Tindak lanjut P2K3 terlambat · ' . $a['code'], 'sub' => mb_strimwidth((string)$a['item'], 0, 60, '…'), 'date' => $a['due_date'], 'href' => 'p2k3_rapat.php?id=' . (int)$a['meeting_id'] . '#tindak-lanjut'];
        }
    } catch (Throwable $e) { error_log('QHSES p2k3_reminders: ' . $e->getMessage()); }
    return $out;
}

/** Ringkasan untuk dasbor */
function p2k3_dash(): array
{
    $d = ['aktif' => 0, 'total' => 0, 'next' => null, 'next_id' => null, 'miss' => 0, 'act_open' => 0, 'act_late' => 0, 'w_total' => 0, 'w_open' => 0, 'w_answered' => 0, 'year' => (int)date('Y')];
    try {
        $d['total'] = (int)p2k3_v('SELECT COUNT(*) FROM p2k3_committees WHERE deleted_at IS NULL');
        $act = p2k3_q("SELECT * FROM p2k3_committees WHERE deleted_at IS NULL AND status = 'Aktif'");
        $d['aktif'] = count($act);
        foreach ($act as $c) {
            foreach (p2k3_grid_for($c) as $g) if ($g['state'] === 'miss') $d['miss']++;
            $s = p2k3_action_stats((int)$c['id']);
            $d['act_open'] += $s['open']; $d['act_late'] += $s['late'];
            $y = p2k3_action_stats((int)$c['id'], date('Y') . '-01-01', date('Y') . '-12-31');
            $d['w_total'] += $y['worker']; $d['w_answered'] += $y['worker_answered'];
        }
        $d['w_open'] = (int)p2k3_v("SELECT COUNT(*) FROM p2k3_actions a JOIN p2k3_meetings m ON m.id = a.meeting_id AND m.deleted_at IS NULL
            JOIN p2k3_committees c ON c.id = m.committee_id AND c.deleted_at IS NULL AND c.status = 'Aktif'
            WHERE a.deleted_at IS NULL AND a.source = '" . P2K3_WORKER_SOURCE . "' AND a.status NOT IN ('Selesai','Dibatalkan')");
        $n = p2k3_q("SELECT m.id, m.meeting_date FROM p2k3_meetings m JOIN p2k3_committees c ON c.id = m.committee_id AND c.deleted_at IS NULL AND c.status = 'Aktif'
            WHERE m.deleted_at IS NULL AND m.status = 'Dijadwalkan' AND m.meeting_date >= CURDATE() ORDER BY m.meeting_date LIMIT 1");
        if ($n) { $d['next'] = $n[0]['meeting_date']; $d['next_id'] = (int)$n[0]['id']; }
    } catch (Throwable $e) { error_log('QHSES p2k3_dash: ' . $e->getMessage()); }
    return $d;
}

// ---------------------------------------------------------------- tampilan bersama

/** Peta kepatuhan rapat per bulan (HTML) */
function p2k3_grid_html(array $grid): string
{
    if (!$grid) return '<p class="muted">Belum ada bulan yang dinilai pada masa bakti ini.</p>';
    $sym = ['ok' => '✓', 'miss' => '✗', 'planned' => '◔', 'pending' => '○', 'future' => '·', 'na' => '–'];
    $tip = ['ok' => 'Rapat terlaksana', 'miss' => 'Tidak ada rapat', 'planned' => 'Dijadwalkan', 'pending' => 'Belum ada rapat bulan ini', 'future' => 'Belum tiba', 'na' => 'Di luar masa bakti'];
    $h = '<div class="p2-grid">';
    foreach ($grid as $g)
        $h .= '<div class="p2-m ' . e($g['state']) . '" title="' . e($tip[$g['state']] . ($g['held'] ? ' · ' . $g['held'] . ' rapat terlaksana' : '')) . '">' . e($g['label']) . '<b>' . $sym[$g['state']] . '</b></div>';
    return $h . '</div><div class="p2-legend"><span><i class="ok"></i>terlaksana</span><span><i class="miss"></i>tidak ada rapat</span><span><i class="planned"></i>dijadwalkan</span><span><i class="pending"></i>belum ada (bulan ini)</span></div>';
}

/** Daftar kepatuhan (HTML) memakai gaya checklist Tinjauan Manajemen */
function p2k3_checklist_html(array $comp): string
{
    $h = '<ul class="tm-check">';
    foreach ($comp as [$label, $ok, $note])
        $h .= '<li class="' . ($ok ? 'ok' : 'no') . '"><i>' . ($ok ? '✓' : '○') . '</i><span><b>' . e($label) . '</b><small>' . e($note) . '</small></span></li>';
    return $h . '</ul>';
}
