<?php
/**
 * Perlindungan Data Pribadi (UU No. 27 Tahun 2022 tentang PDP).
 *
 * Tiga modul CRUD (didefinisikan di modules.json) + pemindai retensi + pembatasan akses data medis:
 *  - pdp_ropa       Catatan Pemrosesan Data (Pasal 31): tujuan, dasar pemrosesan, kategori data, penerima, lokasi simpan, retensi, pengamanan, DPIA (Pasal 34)
 *  - pdp_retention  Jadwal Retensi: lama simpan per jenis data + tindakan setelahnya (Pasal 43: hapus / anonimkan saat tujuan tercapai atau masa retensi habis)
 *  - pdp_breaches   Insiden Kegagalan Pelindungan Data (Pasal 46): batas pemberitahuan tertulis 3 x 24 jam ke subjek data dan Lembaga PDP
 *  - pdp_retensi.php  laporan data yang sudah melewati masa retensi (hanya menampilkan; penghapusan tetap lewat modul asalnya)
 *  - Akses data medis (hasil MCU, penyakit akibat kerja): menu terpisah, bawaan hanya Admin & HSE Manager, setiap pembukaan dicatat di Jejak Audit (aksi "Akses data")
 *
 * Skema dibuat otomatis saat login pertama setelah pembaruan, atau jalankan migrate_pdp.sql.
 * Catatan: aplikasi ini membantu mendokumentasikan dan mengendalikan; penetapan dasar hukum, lama retensi, dan kewajiban lapor
 * adalah keputusan perusahaan (konsultasikan dengan penasihat hukum / pejabat PDP).
 */
const PDP_NOTIFY_HOURS = 72;   // 3 x 24 jam sejak insiden diketahui

function pdp_tables(): array { return ['pdp_ropa', 'pdp_retention', 'pdp_breaches']; }

/** Modul berisi data kesehatan (data pribadi yang bersifat spesifik, Pasal 4): akses dicatat */
function pdp_medical_modules(): array { return ['mcu', 'occ_illness']; }

function pdp_ddl(): array
{
    $s = [];
    $s[] = <<<'SQL'
CREATE TABLE IF NOT EXISTS `pdp_retention` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(190) NULL,
  `scope` VARCHAR(80) NULL,
  `description` TEXT NULL,
  `retention_years` INT NULL,
  `basis` TEXT NULL,
  `action_after` VARCHAR(40) NULL,
  `owner_id` INT NULL,
  `review_date` DATE NULL,
  `status` VARCHAR(20) NULL DEFAULT 'Aktif',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT NULL,
  KEY `k_deleted_at` (`deleted_at`),
  CONSTRAINT fk_pdpret_owner FOREIGN KEY (`owner_id`) REFERENCES `employees`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SQL;
    $s[] = <<<'SQL'
CREATE TABLE IF NOT EXISTS `pdp_ropa` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(190) NULL,
  `activity` VARCHAR(255) NULL,
  `purpose` TEXT NULL,
  `system_name` VARCHAR(190) NULL,
  `data_subjects` VARCHAR(60) NULL,
  `data_categories` TEXT NULL,
  `has_sensitive` VARCHAR(10) NULL DEFAULT 'Tidak',
  `sensitive_types` VARCHAR(80) NULL,
  `legal_basis` VARCHAR(80) NULL,
  `recipients` TEXT NULL,
  `cross_border` VARCHAR(10) NULL DEFAULT 'Tidak',
  `storage_location` VARCHAR(190) NULL,
  `retention_id` INT NULL,
  `access_roles` VARCHAR(255) NULL,
  `security_measures` TEXT NULL,
  `dpia_required` VARCHAR(10) NULL,
  `dpia_done_date` DATE NULL,
  `owner_id` INT NULL,
  `last_review` DATE NULL,
  `next_review` DATE NULL,
  `status` VARCHAR(20) NULL DEFAULT 'Aktif',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT NULL,
  KEY `k_deleted_at` (`deleted_at`),
  CONSTRAINT fk_pdpropa_retention FOREIGN KEY (`retention_id`) REFERENCES `pdp_retention`(id) ON DELETE SET NULL,
  CONSTRAINT fk_pdpropa_owner FOREIGN KEY (`owner_id`) REFERENCES `employees`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SQL;
    $s[] = <<<'SQL'
CREATE TABLE IF NOT EXISTS `pdp_breaches` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(190) NULL,
  `title` VARCHAR(255) NULL,
  `discovered_date` DATE NULL,
  `discovered_time` VARCHAR(5) NULL,
  `occurred_date` DATE NULL,
  `data_type` VARCHAR(60) NULL,
  `data_categories` TEXT NULL,
  `subjects_count` INT NULL,
  `cause_category` VARCHAR(60) NULL,
  `description` TEXT NULL,
  `containment` TEXT NULL,
  `risk_to_subjects` VARCHAR(20) NULL,
  `notify_deadline` DATETIME NULL,
  `subjects_notified_date` DATE NULL,
  `agency_notified_date` DATE NULL,
  `notification_content` TEXT NULL,
  `delay_reason` TEXT NULL,
  `notify_status` VARCHAR(30) NULL,
  `pic_id` INT NULL,
  `lessons` TEXT NULL,
  `status` VARCHAR(30) NULL DEFAULT 'Dilaporkan',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT NULL,
  KEY `k_deleted_at` (`deleted_at`),
  KEY `k_pdpb_status` (`status`),
  CONSTRAINT fk_pdpb_pic FOREIGN KEY (`pic_id`) REFERENCES `employees`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SQL;
    return $s;
}

function pdp_ensure_schema(): bool
{
    static $ok = null;
    if ($ok !== null) return $ok;
    try {
        if (empty($_SESSION['_pdp_schema'])) {
            foreach (pdp_ddl() as $sql) db()->exec($sql);
            $_SESSION['_pdp_schema'] = 1;
        }
        return $ok = true;
    } catch (Throwable $e) {
        error_log('QHSES pdp schema: ' . $e->getMessage());
        return $ok = false;
    }
}

function pdp_require_ready(): void
{
    if (pdp_ensure_schema()) return;
    http_response_code(500);
    exit('<h3>Pembaruan database diperlukan</h3><p>Modul Perlindungan Data Pribadi membutuhkan tabel <code>pdp_retention</code>, <code>pdp_ropa</code>, dan <code>pdp_breaches</code>. '
        . 'Aplikasi tidak dapat membuatnya otomatis (user MySQL tanpa hak CREATE). Jalankan <code>migrate_pdp.sql</code> di phpMyAdmin, lalu muat ulang halaman ini.</p>');
}

// ---------------------------------------------------------------- akses data medis

/** Catat pembukaan modul data medis (daftar / form). Satu catatan per modul per 10 menit per sesi agar log tidak membanjir. */
function pdp_log_access(string $table, string $act, int $id = 0, ?string $label = null): void
{
    if (!in_array($table, pdp_medical_modules(), true)) return;
    $k = $table . '|' . $act . '|' . $id; $now = time();
    if (isset($_SESSION['_pdp_seen'][$k]) && $now - $_SESSION['_pdp_seen'][$k] < 600) return;
    $_SESSION['_pdp_seen'][$k] = $now;
    $what = $act === 'list' ? 'Membuka daftar data medis' : 'Membuka data medis' . ($label ? ': ' . $label : '');
    audit_log('view', $table, $id ?: null, $label, $what);
}

// ---------------------------------------------------------------- hook sebelum simpan

function pdp_deadline(?string $date, ?string $time): ?string
{
    if (!$date) return null;
    $t = preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string)$time) ? $time : '00:00';
    try { $d = new DateTime($date . ' ' . $t . ':00'); $d->modify('+' . PDP_NOTIFY_HOURS . ' hours'); return $d->format('Y-m-d H:i:s'); }
    catch (Throwable $e) { return null; }
}

function pdp_before_save(string $table, array &$d, ?int $id): void
{
    if ($table !== 'pdp_breaches') return;
    $dl = pdp_deadline($d['discovered_date'] ?? null, $d['discovered_time'] ?? null);
    $d['notify_deadline'] = $dl;
    $dlDate = $dl ? substr($dl, 0, 10) : null;
    $s = !empty($d['subjects_notified_date']); $a = !empty($d['agency_notified_date']);
    if ($s && $a && $dlDate) $d['notify_status'] = ($d['subjects_notified_date'] <= $dlDate && $d['agency_notified_date'] <= $dlDate) ? 'Tepat Waktu' : 'Terlambat';
    elseif ($s || $a) $d['notify_status'] = 'Sebagian';
    else $d['notify_status'] = 'Belum Diberitahukan';
}

// ---------------------------------------------------------------- validasi & hapus

function pdp_validate(string $t, array $d, ?array $before): array
{
    $e = [];
    $blank = fn(string $k): bool => trim((string)($d[$k] ?? '')) === '';
    $today = date('Y-m-d');
    if ($t === 'pdp_retention') {
        if (!$blank('retention_years') && (int)$d['retention_years'] < 0) $e['retention_years'] = 'Lama retensi tidak boleh negatif.';
        if (($d['status'] ?? '') === 'Aktif' && $blank('basis')) $e['basis'] = 'Dasar penetapan masa retensi wajib diisi (peraturan atau pertimbangan perusahaan).';
        if (($d['status'] ?? '') === 'Aktif' && $blank('action_after')) $e['action_after'] = 'Tindakan setelah masa retensi habis wajib dipilih.';
    }
    if ($t === 'pdp_ropa') {
        if (($d['has_sensitive'] ?? '') === 'Ya') {
            if ($blank('sensitive_types')) $e['sensitive_types'] = 'Sebutkan jenis data pribadi yang bersifat spesifik.';
            if (($d['dpia_required'] ?? '') !== 'Ya') $e['dpia_required'] = 'Pemrosesan data spesifik berisiko tinggi: Penilaian Dampak (DPIA) wajib (UU PDP Pasal 34).';
        }
        if (($d['status'] ?? '') === 'Aktif') {
            if ($blank('legal_basis')) $e['legal_basis'] = 'Dasar pemrosesan wajib dipilih sebelum catatan berstatus Aktif.';
            if ($blank('retention_id')) $e['retention_id'] = 'Tautkan jadwal retensi sebelum catatan berstatus Aktif.';
            if (($d['has_sensitive'] ?? '') === 'Ya') {
                if ($blank('security_measures')) $e['security_measures'] = 'Langkah pengamanan wajib diisi untuk data spesifik.';
                if (($d['dpia_required'] ?? '') === 'Ya' && $blank('dpia_done_date')) $e['dpia_done_date'] = 'Tanggal DPIA selesai wajib diisi sebelum pemrosesan data spesifik berstatus Aktif.';
            }
        }
        if (!empty($d['last_review']) && !empty($d['next_review']) && $d['next_review'] < $d['last_review']) $e['next_review'] = 'Jadwal tinjau ulang tidak boleh sebelum tinjauan terakhir.';
    }
    if ($t === 'pdp_breaches') {
        if (!$blank('discovered_time') && !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string)$d['discovered_time'])) $e['discovered_time'] = 'Format jam HH:MM (24 jam), mis. 14:30.';
        if (!empty($d['occurred_date']) && !empty($d['discovered_date']) && $d['occurred_date'] > $d['discovered_date']) $e['occurred_date'] = 'Tanggal kejadian tidak boleh setelah tanggal diketahui.';
        if (!empty($d['discovered_date']) && $d['discovered_date'] > $today) $e['discovered_date'] = 'Tanggal diketahui tidak boleh di masa depan.';
        foreach (['subjects_notified_date' => 'Pemberitahuan ke subjek data', 'agency_notified_date' => 'Pemberitahuan ke Lembaga PDP'] as $k => $l) {
            if (empty($d[$k])) continue;
            if (!empty($d['discovered_date']) && $d[$k] < $d['discovered_date']) $e[$k] = $l . ' tidak boleh sebelum insiden diketahui.';
            elseif ($d[$k] > $today) $e[$k] = $l . ' tidak boleh di masa depan.';
        }
        $dl = pdp_deadline($d['discovered_date'] ?? null, $d['discovered_time'] ?? null); $dlDate = $dl ? substr($dl, 0, 10) : null;
        $late = $dlDate && ((!empty($d['subjects_notified_date']) && $d['subjects_notified_date'] > $dlDate) || (!empty($d['agency_notified_date']) && $d['agency_notified_date'] > $dlDate));
        if ($late && $blank('delay_reason')) $e['delay_reason'] = 'Pemberitahuan melewati batas 3 x 24 jam: alasan keterlambatan wajib dicatat.';
        if ((!empty($d['subjects_notified_date']) || !empty($d['agency_notified_date'])) && $blank('notification_content'))
            $e['notification_content'] = 'Isi pemberitahuan tertulis wajib dicatat (data yang bocor, kapan dan bagaimana, upaya penanganan, kontak).';
        $st = (string)($d['status'] ?? '');
        if ($st === 'Notifikasi' && $blank('containment')) $e['containment'] = 'Catat tindakan penahanan / pemulihan sebelum masuk tahap Notifikasi.';
        if ($st === 'Ditutup') {
            if (empty($d['subjects_notified_date'])) $e['subjects_notified_date'] = 'Subjek data terdampak wajib sudah diberitahu sebelum ditutup.';
            if (empty($d['agency_notified_date'])) $e['agency_notified_date'] = 'Lembaga PDP wajib sudah diberitahu sebelum ditutup.';
            foreach (['containment' => 'Penanganan', 'cause_category' => 'Kategori penyebab', 'lessons' => 'Pelajaran & tindakan pencegahan'] as $k => $l)
                if ($blank($k)) $e[$k] = $l . ' wajib diisi sebelum insiden ditutup.';
        }
    }
    return $e;
}

function pdp_delete_block(string $t, int $id): ?string
{
    if (!in_array($t, pdp_tables(), true)) return null;
    $n = function (string $sql) use ($id): int { $s = db()->prepare($sql); $s->execute([$id]); return (int)$s->fetchColumn(); };
    if ($t === 'pdp_retention' && $n('SELECT COUNT(*) FROM pdp_ropa WHERE retention_id = ? AND deleted_at IS NULL'))
        return 'Jadwal retensi ini dipakai oleh catatan pemrosesan data sehingga tidak dapat dihapus. Ubah statusnya menjadi Nonaktif atau lepas tautannya.';
    if ($t === 'pdp_breaches') {
        $s = db()->prepare('SELECT status, subjects_notified_date, agency_notified_date FROM pdp_breaches WHERE id = ?'); $s->execute([$id]); $r = $s->fetch();
        if ($r && ($r['status'] !== 'Dilaporkan' || $r['subjects_notified_date'] || $r['agency_notified_date']))
            return 'Insiden kebocoran yang sudah ditangani atau diberitahukan tidak boleh dihapus (bukti akuntabilitas UU PDP).';
    }
    return null;
}

// ---------------------------------------------------------------- pemindai retensi

/** Jenis data yang dapat dipindai otomatis: scope => [tabel, kolom tanggal, kondisi tambahan, label, modul untuk tindak lanjut] */
function pdp_scan_map(): array
{
    return [
        'Hasil MCU'                        => ['mcu', 'exam_date', '', 'mcu'],
        'Penyakit Akibat Kerja'            => ['occ_illness', 'onset_date', '', 'occ_illness'],
        'Laporan Insiden'                  => ['incidents', 'incident_date', '', 'incidents'],
        'Catatan Pelatihan'                => ['training_records', 'training_date', '', 'training_records'],
        'Data Tamu & Kunjungan'            => ['visits', 'DATE(created_at)', '', 'visits'],
        'Data Karyawan Nonaktif'           => ['employees', 'DATE(updated_at)', "AND status = 'Nonaktif'", 'employees'],
        'Foto Karyawan Nonaktif'           => ['employees', 'DATE(updated_at)', "AND status = 'Nonaktif' AND photo_file IS NOT NULL", 'employees'],
    ];
}
function pdp_scope_options(): array { return array_merge(array_keys(pdp_scan_map()), ['Lainnya (tanpa pemindaian otomatis)']); }

/** Hasil pemindaian per jadwal retensi aktif: [['ret' => baris, 'cutoff' => Y-m-d, 'n' => int, 'oldest' => tgl|null, 'module' => kunci, 'auto' => bool], ...] */
function pdp_retention_scan(): array
{
    if (!pdp_ensure_schema()) return [];
    $out = []; $map = pdp_scan_map();
    $rows = db()->query("SELECT r.*, e.name AS owner_name FROM pdp_retention r LEFT JOIN employees e ON e.id = r.owner_id WHERE r.deleted_at IS NULL AND r.status = 'Aktif' ORDER BY r.scope, r.id")->fetchAll();
    foreach ($rows as $r) {
        $item = ['ret' => $r, 'cutoff' => null, 'n' => null, 'oldest' => null, 'module' => null, 'auto' => false];
        if (isset($map[$r['scope']]) && $r['retention_years'] !== null && (int)$r['retention_years'] > 0) {
            [$tbl, $col, $extra, $mod] = $map[$r['scope']];
            $cutoff = date('Y-m-d', strtotime('-' . (int)$r['retention_years'] . ' years'));
            try {
                $s = db()->prepare("SELECT COUNT(*), MIN($col) FROM `$tbl` WHERE deleted_at IS NULL AND $col IS NOT NULL AND $col < ? $extra");
                $s->execute([$cutoff]); [$n, $oldest] = $s->fetch(PDO::FETCH_NUM);
                $item = ['ret' => $r, 'cutoff' => $cutoff, 'n' => (int)$n, 'oldest' => $oldest, 'module' => $mod, 'auto' => true];
            } catch (Throwable $e) { error_log('QHSES pdp scan ' . $tbl . ': ' . $e->getMessage()); }
        } elseif (isset($map[$r['scope']])) { $item['module'] = $map[$r['scope']][3]; }
        $out[] = $item;
    }
    return $out;
}

/** Jenis data yang dapat dipindai tetapi belum punya jadwal retensi aktif */
function pdp_unscheduled_scopes(): array
{
    if (!pdp_ensure_schema()) return [];
    $have = db()->query("SELECT DISTINCT scope FROM pdp_retention WHERE deleted_at IS NULL AND status = 'Aktif' AND retention_years > 0")->fetchAll(PDO::FETCH_COLUMN);
    return array_values(array_diff(array_keys(pdp_scan_map()), $have));
}

// ---------------------------------------------------------------- dashboard & pengingat

function pdp_breach_open_sql(): string { return "deleted_at IS NULL AND status <> 'Ditutup' AND (subjects_notified_date IS NULL OR agency_notified_date IS NULL)"; }

function pdp_stats(): array
{
    $pdo = db();
    $one = function (string $sql) use ($pdo) { return (int)$pdo->query($sql)->fetchColumn(); };
    $scan = pdp_retention_scan();
    return [
        'breach_open'    => $one("SELECT COUNT(*) FROM pdp_breaches WHERE deleted_at IS NULL AND status <> 'Ditutup'"),
        'breach_overdue' => $one("SELECT COUNT(*) FROM pdp_breaches WHERE " . pdp_breach_open_sql() . " AND notify_deadline < NOW()"),
        'ropa_no_dpia'   => $one("SELECT COUNT(*) FROM pdp_ropa WHERE deleted_at IS NULL AND status <> 'Nonaktif' AND has_sensitive = 'Ya' AND dpia_done_date IS NULL"),
        'retention_over' => array_sum(array_map(fn($x) => (int)($x['n'] ?? 0), $scan)),
        'unscheduled'    => count(pdp_unscheduled_scopes()),
    ];
}

function pdp_reminders(): array
{
    if (!pdp_ensure_schema()) return [];
    $out = [];
    try {
        $pdo = db(); $today = date('Y-m-d'); $now = date('Y-m-d H:i:s'); $soon = date('Y-m-d H:i:s', strtotime('+24 hours'));
        $q = function (string $sql, array $p = []) use ($pdo): array { $s = $pdo->prepare($sql); $s->execute($p); return $s->fetchAll(); };
        foreach ($q('SELECT id, code, title, notify_deadline FROM pdp_breaches WHERE ' . pdp_breach_open_sql() . ' AND notify_deadline <= ?', [$soon]) as $r)
            $out[] = ['lvl' => $r['notify_deadline'] < $now ? 'red' : 'amber', 'title' => ($r['notify_deadline'] < $now ? 'Batas pemberitahuan kebocoran data TERLEWAT · ' : 'Batas pemberitahuan kebocoran data < 24 jam · ') . $r['code'],
                      'sub' => mb_strimwidth((string)$r['title'], 0, 55, '…') . ' · batas ' . date('d/m H:i', strtotime($r['notify_deadline'])), 'date' => substr((string)$r['notify_deadline'], 0, 10), 'href' => 'module.php?m=pdp_breaches&a=edit&id=' . (int)$r['id']];
        foreach ($q("SELECT code, activity FROM pdp_ropa WHERE deleted_at IS NULL AND status <> 'Nonaktif' AND has_sensitive = 'Ya' AND dpia_done_date IS NULL") as $r)
            $out[] = ['lvl' => 'amber', 'title' => 'Data spesifik tanpa DPIA · ' . $r['code'], 'sub' => mb_strimwidth((string)$r['activity'], 0, 60, '…'), 'date' => null, 'href' => 'module.php?m=pdp_ropa'];
        foreach ($q("SELECT code, activity, next_review FROM pdp_ropa WHERE deleted_at IS NULL AND status = 'Aktif' AND next_review IS NOT NULL AND next_review < ?", [$today]) as $r)
            $out[] = ['lvl' => 'amber', 'title' => 'Tinjau ulang catatan pemrosesan data · ' . $r['code'], 'sub' => mb_strimwidth((string)$r['activity'], 0, 60, '…'), 'date' => $r['next_review'], 'href' => 'module.php?m=pdp_ropa'];
        foreach (pdp_retention_scan() as $x) if (!empty($x['n']))
            $out[] = ['lvl' => 'amber', 'title' => 'Data melewati masa retensi · ' . $x['ret']['scope'], 'sub' => $x['n'] . ' catatan lebih lama dari ' . (int)$x['ret']['retention_years'] . ' tahun (tindakan: ' . ($x['ret']['action_after'] ?: 'belum ditetapkan') . ')', 'date' => $x['oldest'], 'href' => 'pdp_retensi.php'];
    } catch (Throwable $e) { error_log('QHSES pdp_reminders: ' . $e->getMessage()); }
    return $out;
}
