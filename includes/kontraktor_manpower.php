<?php
/**
 * Site jaga Safety kontraktor + kiriman manpower harian per site.
 *
 * Alur:
 *   1. HSE Manager / admin memetakan Pekerja Kontraktor berjabatan Safety ke site yang dijaganya (hse_mandat.php, bagian 4).
 *      Safety yang belum dipetakan tetap bisa memilih semua site aktif (kompatibel dengan data lama).
 *   2. Hazard Observation: Safety memilih site temuan. Bila hanya menjaga satu site, site terisi otomatis; bila beberapa, wajib memilih.
 *   3. Safety mengirim jumlah manpower tiap site yang dijaganya per tanggal (manpower_kontraktor.php): HSE / Office / Site + jam kerja.
 *      Satu kiriman per (kontraktor, site, tanggal); dapat diperbarui sampai Formulir HSE Harian site itu disahkan.
 *   4. HSE Officer menarik kiriman itu ke baris Manpower di Formulir HSE Harian (tombol "Tarik manpower kontraktor").
 *
 * Tabel (dibuat otomatis, atau jalankan migrate_kontraktor_manpower.sql): contractor_worker_sites, contractor_site_manpower.
 */

function kmp_ddl(): array
{
    return [
        "CREATE TABLE IF NOT EXISTS `contractor_worker_sites` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `worker_id` INT NOT NULL,
  `site_id` INT NOT NULL,
  `assigned_by` INT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `u_cws` (`worker_id`, `site_id`),
  KEY `k_cws_site` (`site_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS `contractor_site_manpower` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `contractor_id` INT NOT NULL,
  `site_id` INT NOT NULL,
  `report_date` DATE NOT NULL,
  `hse` INT NOT NULL DEFAULT 0,
  `office` INT NOT NULL DEFAULT 0,
  `site_cnt` INT NOT NULL DEFAULT 0,
  `hours` INT NOT NULL DEFAULT 0,
  `worker_id` INT NULL,
  `worker_name` VARCHAR(190) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `u_csm` (`contractor_id`, `site_id`, `report_date`),
  KEY `k_csm_site_date` (`site_id`, `report_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    ];
}

function kmp_ready(): bool
{
    static $ok = null;
    if ($ok !== null) return $ok;
    try {
        if (!hazard_ready()) return $ok = false;
        if (empty($_SESSION['_kmp_schema1'])) {
            foreach (kmp_ddl() as $sql) db()->exec($sql);
            $_SESSION['_kmp_schema1'] = 1;
        }
        return $ok = true;
    } catch (Throwable $e) {
        error_log('QHSES kmp schema: ' . $e->getMessage());
        return $ok = false;
    }
}

function kmp_back_days(): int { return max(0, min(31, (int)env('KMP_BACKDAYS', 7))); }

// ---------------------------------------------------------------- site jaga

/** id site yang dipetakan ke pekerja (kosong = belum dipetakan) */
function kmp_mapped_ids(int $workerId): array
{
    if (!kmp_ready()) return [];
    return array_map('intval', array_column(hazard_q('SELECT site_id FROM contractor_worker_sites WHERE worker_id = ?', [$workerId]), 'site_id'));
}

/** Site aktif yang boleh dipilih pekerja: hasil pemetaan; bila belum dipetakan, semua site aktif. */
function kmp_worker_sites(array $w): array
{
    $all = hse_sites(true);
    $ids = kmp_mapped_ids((int)$w['id']);
    if (!$ids) return $all;
    return array_values(array_filter($all, fn($s) => in_array((int)$s['id'], $ids, true)));
}

/** Pekerja Safety aktif (semua kontraktor aktif) beserta site yang dipetakan: untuk halaman HSE Manager */
function kmp_safety_workers(): array
{
    if (!kmp_ready()) return [];
    $rows = hazard_q("SELECT w.id, w.name, w.position, c.name AS contractor_name FROM contractor_workers w JOIN contractors c ON c.id = w.contractor_id
        WHERE w.status = 'Aktif' AND w.deleted_at IS NULL AND c.deleted_at IS NULL AND COALESCE(c.status,'') = 'Aktif' ORDER BY c.name, w.name");
    $rows = array_values(array_filter($rows, fn($r) => ptw2_is_safety_position($r['position'] ?? '')));
    $map = [];
    foreach (hazard_q('SELECT worker_id, site_id FROM contractor_worker_sites') as $m) $map[(int)$m['worker_id']][] = (int)$m['site_id'];
    foreach ($rows as &$r) $r['site_ids'] = $map[(int)$r['id']] ?? [];
    return $rows;
}

/** Ganti pemetaan site jaga satu pekerja (HSE Manager / admin). [ok, pesan] */
function kmp_assign_sites(int $workerId, array $siteIds): array
{
    if (!kmp_ready()) return [false, 'Tabel site jaga belum ada.'];
    if (!ptw_hse_can_manage()) return [false, 'Hanya HSE Manager atau admin yang dapat mengatur site jaga.'];
    $w = ptw2_worker($workerId);
    if (!$w || !ptw2_is_safety_position($w['position'] ?? '')) return [false, 'Pilih Pekerja Kontraktor berjabatan Safety.'];
    $valid = array_map(fn($s) => (int)$s['id'], hse_sites(true));
    $ids = array_values(array_unique(array_filter(array_map('intval', $siteIds), fn($i) => in_array($i, $valid, true))));
    $old = kmp_mapped_ids($workerId);
    $pdo = db(); $pdo->beginTransaction();
    try {
        $pdo->prepare('DELETE FROM contractor_worker_sites WHERE worker_id = ?')->execute([$workerId]);
        $ins = $pdo->prepare('INSERT INTO contractor_worker_sites (worker_id, site_id, assigned_by) VALUES (?,?,?)');
        foreach ($ids as $i) $ins->execute([$workerId, $i, (int)user()['id']]);
        $pdo->commit();
    } catch (Throwable $e) { $pdo->rollBack(); error_log('QHSES kmp_assign: ' . $e->getMessage()); return [false, 'Gagal menyimpan site jaga.']; }
    sort($old); sort($ids);
    if ($old !== $ids) audit_log('update', 'contractor_worker_sites', $workerId, (string)$w['name'], 'Site jaga Safety kontraktor ' . $w['name'] . ' (' . $w['contractor_name'] . ') diubah: ' . count($ids) . ' site.');
    return [true, 'Site jaga ' . $w['name'] . ' disimpan' . ($ids ? ' (' . count($ids) . ' site).' : '. Tanpa pilihan = boleh memilih semua site aktif.')];
}

// ---------------------------------------------------------------- manpower kontraktor

function kmp_int($v, int $max): int { return max(0, min($max, (int)preg_replace('/\D/', '', (string)$v))); }

/** Formulir HSE Harian site+tanggal sudah disahkan / diperiksa (kiriman dikunci)? */
function kmp_locked(int $siteId, string $date): bool
{
    try {
        $st = hazard_q('SELECT status FROM hse_daily_reports WHERE site_id = ? AND report_date = ?', [$siteId, $date]);
        return $st && in_array($st[0]['status'], ['Disahkan', 'Diperiksa'], true);
    } catch (Throwable $e) { return false; }
}

/** Kiriman satu kontraktor pada satu tanggal, diindeks site_id */
function kmp_for_contractor_date(int $contractorId, string $date): array
{
    if (!kmp_ready()) return [];
    $out = [];
    foreach (hazard_q('SELECT * FROM contractor_site_manpower WHERE contractor_id = ? AND report_date = ?', [$contractorId, $date]) as $r) $out[(int)$r['site_id']] = $r;
    return $out;
}

/** Semua kiriman kontraktor untuk satu site pada satu tanggal (untuk Formulir HSE Harian) */
function kmp_for_site_date(int $siteId, string $date): array
{
    if (!kmp_ready()) return [];
    return hazard_q('SELECT m.*, c.name AS contractor_name FROM contractor_site_manpower m JOIN contractors c ON c.id = m.contractor_id
        WHERE m.site_id = ? AND m.report_date = ? ORDER BY c.name', [$siteId, $date]);
}

/** Alasan tanggal ditolak (null = boleh) */
function kmp_date_problem(string $date): ?string
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !strtotime($date)) return 'Tanggal tidak valid.';
    if ($date > date('Y-m-d')) return 'Manpower tanggal mendatang belum dapat dikirim.';
    if ($date < date('Y-m-d', strtotime('-' . kmp_back_days() . ' days'))) return 'Tanggal terlalu lama (maksimal ' . kmp_back_days() . ' hari ke belakang). Minta HSE Officer mengisinya langsung.';
    return null;
}

/**
 * Kirim manpower per site. $in['mp'][site_id] = ['hse','office','site','hours']; baris yang seluruhnya kosong dilewati.
 * [ok, pesan]
 */
function kmp_save(array $w, string $date, array $in): array
{
    if (!kmp_ready()) return [false, 'Tabel manpower kontraktor belum ada.'];
    if ($why = hazard_worker_problem($w)) return [false, $why];
    if ($why = kmp_date_problem($date)) return [false, $why];
    $sites = []; foreach (kmp_worker_sites($w) as $s) $sites[(int)$s['id']] = $s;
    if (!$sites) return [false, 'Belum ada site yang Anda jaga. Hubungi HSE.'];
    $rows = [];
    foreach ((array)($in['mp'] ?? []) as $sid => $f) {
        $sid = (int)$sid; if (!isset($sites[$sid]) || !is_array($f)) continue;
        $raw = [trim((string)($f['hse'] ?? '')), trim((string)($f['office'] ?? '')), trim((string)($f['site'] ?? '')), trim((string)($f['hours'] ?? ''))];
        if ($raw === ['', '', '', '']) continue;
        $r = ['hse' => kmp_int($raw[0], 9999), 'office' => kmp_int($raw[1], 9999), 'site_cnt' => kmp_int($raw[2], 9999), 'hours' => kmp_int($raw[3], 24)];
        $total = $r['hse'] + $r['office'] + $r['site_cnt'];
        if ($total > 0 && $r['hours'] < 1) return [false, $sites[$sid]['name'] . ': isi jam kerja (1–24) karena ada manpower.'];
        if ($total === 0) $r['hours'] = 0;
        $rows[$sid] = $r;
    }
    if (!$rows) return [false, 'Isi manpower minimal satu site (isi 0 bila tidak ada pekerja).'];
    foreach ($rows as $sid => $_) if (kmp_locked($sid, $date)) return [false, 'Formulir HSE Harian ' . $sites[$sid]['name'] . ' tanggal ini sudah disahkan; manpower tidak dapat diubah. Hubungi HSE Officer.'];
    $cid = (int)$w['contractor_id'];
    $sel = db()->prepare('SELECT id FROM contractor_site_manpower WHERE contractor_id = ? AND site_id = ? AND report_date = ?');
    $ins = db()->prepare('INSERT INTO contractor_site_manpower (contractor_id, site_id, report_date, hse, office, site_cnt, hours, worker_id, worker_name) VALUES (?,?,?,?,?,?,?,?,?)
        ON DUPLICATE KEY UPDATE hse = VALUES(hse), office = VALUES(office), site_cnt = VALUES(site_cnt), hours = VALUES(hours), worker_id = VALUES(worker_id), worker_name = VALUES(worker_name)');
    foreach ($rows as $sid => $r) {
        $sel->execute([$cid, $sid, $date]); $existing = (int)$sel->fetchColumn();
        $ins->execute([$cid, $sid, $date, $r['hse'], $r['office'], $r['site_cnt'], $r['hours'], (int)$w['id'], (string)$w['name']]);
        $id = $existing ?: (int)db()->lastInsertId();
        $tot = $r['hse'] + $r['office'] + $r['site_cnt'];
        audit_log($existing ? 'update' : 'create', 'contractor_site_manpower', $id, $sites[$sid]['name'] . ' · ' . $date,
            'Manpower kontraktor ' . $w['contractor_name'] . ' di ' . $sites[$sid]['name'] . ' (' . $date . '): ' . $tot . ' orang × ' . $r['hours'] . ' jam', null, ptw2_portal_actor($w));
    }
    return [true, 'Manpower ' . count($rows) . ' site untuk ' . $date . ' tersimpan. HSE Officer akan menariknya ke Formulir HSE Harian.'];
}
