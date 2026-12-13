<?php
/**
 * Formulir HSE Daily Report per site per tanggal (mengikuti format formulir HSE: cuaca, aktivitas, manpower & safe man-hours,
 * informasi kecelakaan / insiden, temuan unsafe action & condition, housekeeping, tanda tangan).
 *
 * Tabel `hse_daily_reports` (dibuat otomatis, atau migrate_hse_mandat.sql), satu baris per (site, tanggal).
 * Alur status: Draft -> Disahkan (oleh HSE Officer Utama yang SEDANG BERTUGAS di site itu pada tanggal tersebut) -> Diperiksa (HSE Manager / admin).
 *
 * Aturan pengesahan (dicek di server, bukan hanya disembunyikan di layar):
 *  - Hanya karyawan yang punya mandat Officer *Utama* aktif untuk site dan tanggal itu (dan masih HSE Officer aktif) yang dapat mengesahkan.
 *    Admin dan HSE Manager TIDAK dapat mengesahkan atas nama Officer; mereka memeriksa dan dapat menarik pengesahan.
 *  - Konfirmasi ulang password (+ kode 2FA bila aktif), sama seperti tanda tangan digital dokumen lain.
 *  - Syarat isi: cuaca, aktivitas, manpower, dan semua butir housekeeping terisi; tanggal tidak boleh di masa depan.
 *  - Saat disahkan, angka otomatis (insiden, temuan, safe man-hours) dibekukan ke snapshot dan isi laporan terkunci
 *    beserta segel HMAC (APP_KEY). Hanya HSE Manager / admin yang dapat menarik pengesahan (tercatat di Jejak Audit).
 */

require_once __DIR__ . '/pdf.php';

function hse_daily_slots(): array { return ['06-08', '08-10', '10-12', '12-14', '14-16', '16-18', '20-22', '22-24']; }
function hse_weather_opts(): array { return ['cerah' => 'Cerah', 'berawan' => 'Berawan/mendung', 'ringan' => 'Hujan Ringan', 'sedang' => 'Hujan Sedang', 'lebat' => 'Hujan Lebat']; }
function hse_hk_items(): array
{
    return ['Area kerja sudah dibersihkan', 'Semua peralatan kerja sudah dirapihkan', 'Material sisa proyek sudah dirapihkan',
        'Sampah domestik sudah ditempatkan pada tempatnya', 'Tidak ada sampah yang menumpuk', 'Sumber energi telah terputus'];
}
/** Jenis kejadian pada formulir => kategori insiden di modul Insiden */
function hse_inc_types(): array
{
    return ['fatality' => ['Fatality', ['Fatality']], 'lti' => ['LTI (Lost Time Incident)', ['Lost Time Injury']], 'rwc' => ['RWC', ['Restricted Work']],
        'mti' => ['MTI / Medical Treatment', ['Medical Treatment']], 'firstaid' => ['First aid', ['First Aid']], 'nearmiss' => ['Nearmis', ['Near Miss']]];
}
function hse_form_meta(): array
{
    return ['no' => (string)env('HSE_FORM_NO', 'F/HSE-DR-001'), 'rev' => (string)env('HSE_FORM_REV', '00'), 'eff' => (string)env('HSE_FORM_EFFECTIVE', '')];
}

function hse_daily_ensure_schema(): bool
{
    db()->exec("CREATE TABLE IF NOT EXISTS `hse_daily_reports` (
        id INT AUTO_INCREMENT PRIMARY KEY,
        `site_id` INT NOT NULL,
        `report_date` DATE NOT NULL,
        `area` VARCHAR(190) NULL,
        `weather` TEXT NULL,
        `activities` TEXT NULL,
        `manpower` MEDIUMTEXT NULL,
        `housekeeping` TEXT NULL,
        `findings` MEDIUMTEXT NULL,
        `incident_status` TEXT NULL,
        `persons` INT NOT NULL DEFAULT 0,
        `man_hours` INT NOT NULL DEFAULT 0,
        `status` VARCHAR(20) NOT NULL DEFAULT 'Draft',
        `snapshot` MEDIUMTEXT NULL,
        `signed_by` INT NULL, `signed_employee_id` INT NULL, `signed_at` DATETIME NULL, `sign_code` VARCHAR(20) NULL, `content_hash` CHAR(64) NULL,
        `checked_by` INT NULL, `checked_at` DATETIME NULL,
        `created_by` INT NULL, `updated_by` INT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_hse_daily (`site_id`, `report_date`),
        KEY `k_hse_daily_date` (`report_date`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    return true;
}

function hse_daily_get(int $siteId, string $date): ?array
{
    $s = db()->prepare('SELECT * FROM hse_daily_reports WHERE site_id = ? AND report_date = ?');
    $s->execute([$siteId, $date]);
    return $s->fetch() ?: null;
}
function hse_j($v): array { $a = json_decode((string)$v, true); return is_array($a) ? $a : []; }

// ---------------------------------------------------------------- normalisasi input

function hse_int($v, int $max = 99999): int { return max(0, min($max, (int)preg_replace('/\D/', '', (string)$v))); }
function hse_txt($v, int $max): string { return mb_substr(trim(preg_replace('/\s+/u', ' ', (string)$v)), 0, $max); }

/** Rapikan seluruh isian formulir dari $_POST. */
function hse_daily_clean(array $in): array
{
    $w = []; foreach (hse_daily_slots() as $sl) { $v = (string)($in['w'][$sl] ?? ''); if (isset(hse_weather_opts()[$v])) $w[$sl] = $v; }
    $lines = []; foreach (preg_split('/\R/u', (string)($in['activities'] ?? '')) as $l) { $l = hse_txt(preg_replace('/^\s*\d+[\.\)]\s*/u', '', $l), 220); if ($l !== '') $lines[] = $l; if (count($lines) >= 25) break; }
    $mp = ['rows' => [], 'overtime' => ['hse' => 0, 'office' => 0, 'site' => 0, 'hours' => 0], 'night' => ['hse' => 0, 'office' => 0, 'site' => 0, 'hours' => 0]];
    foreach ((array)($in['mp']['company'] ?? []) as $i => $c) {
        $c = hse_txt($c, 120); if ($c === '' || count($mp['rows']) >= 15) continue;
        $mp['rows'][] = ['company' => $c, 'hse' => hse_int($in['mp']['hse'][$i] ?? 0), 'office' => hse_int($in['mp']['office'][$i] ?? 0), 'site' => hse_int($in['mp']['site'][$i] ?? 0), 'hours' => hse_int($in['mp']['hours'][$i] ?? 0, 24)];
    }
    foreach (['overtime', 'night'] as $k) foreach (['hse', 'office', 'site'] as $f) $mp[$k][$f] = hse_int($in['mp'][$k][$f] ?? 0);
    foreach (['overtime', 'night'] as $k) $mp[$k]['hours'] = hse_int($in['mp'][$k]['hours'] ?? 0, 24);
    $hk = []; foreach (hse_hk_items() as $i => $_) { $st = (string)($in['hk'][$i] ?? ''); $hk[$i] = ['s' => in_array($st, ['baik', 'kurang'], true) ? $st : '', 'r' => hse_txt($in['hkr'][$i] ?? '', 200)]; }
    $fi = []; foreach ((array)($in['f']['hazard'] ?? []) as $i => $h) {
        $row = ['hazard' => hse_txt($h, 250), 'action' => hse_txt($in['f']['action'][$i] ?? '', 250), 'pic' => hse_txt($in['f']['pic'][$i] ?? '', 100), 'status' => hse_txt($in['f']['status'][$i] ?? '', 60)];
        if ($row['hazard'] !== '' && count($fi) < 10) $fi[] = $row;
    }
    $is = []; foreach (array_keys(hse_inc_types()) as $k) $is[$k] = hse_txt($in['is'][$k] ?? '', 120);
    return ['area' => hse_txt($in['area'] ?? '', 190), 'weather' => $w, 'activities' => $lines, 'manpower' => $mp, 'housekeeping' => $hk, 'findings' => $fi, 'incident_status' => $is];
}

/** Total manpower: [orang, man-hours, jam kerja rata-rata] */
function hse_mp_totals(array $mp): array
{
    $p = 0; $mh = 0;
    foreach ($mp['rows'] ?? [] as $r) { $n = (int)$r['hse'] + (int)$r['office'] + (int)$r['site']; $p += $n; $mh += $n * (int)$r['hours']; }
    foreach (['overtime', 'night'] as $k) { $r = $mp[$k] ?? null; if ($r) $mh += ((int)$r['hse'] + (int)$r['office'] + (int)$r['site']) * (int)$r['hours']; }
    return [$p, $mh, $p > 0 ? round($mh / $p, 1) : 0];
}

// ---------------------------------------------------------------- data otomatis dari modul lain

/** Angka & daftar otomatis untuk satu site pada satu tanggal: jumlah kejadian, temuan, safe man-hours. */
function hse_daily_auto(array $site, string $date): array
{
    $out = ['inc' => array_fill_keys(array_keys(hse_inc_types()), 0), 'inc_codes' => array_fill_keys(array_keys(hse_inc_types()), []), 'finds' => [], 'safe_mh' => null, 'last_lti' => null];
    try {
        [$w, $wp] = hse_scope($site, 'i', 'location');
        $rows = hse_all("SELECT i.code, i.category, i.status, i.description, i.immediate_action, e.name AS reporter FROM incidents i
            LEFT JOIN employees e ON e.id = i.reporter_id WHERE i.deleted_at IS NULL AND i.incident_date = ?" . $w . " ORDER BY i.id", array_merge([$date], $wp));
        foreach ($rows as $r) foreach (hse_inc_types() as $k => [$lab, $cats]) if (in_array($r['category'], $cats, true)) {
            $out['inc'][$k]++; $out['inc_codes'][$k][] = $r['code'] . ': ' . $r['status'];
            if ($k === 'nearmiss') $out['finds'][] = ['hazard' => 'Near miss ' . $r['code'] . ': ' . mb_strimwidth((string)$r['description'], 0, 200, '…'), 'action' => mb_strimwidth((string)$r['immediate_action'], 0, 200, '…'), 'pic' => (string)$r['reporter'], 'status' => (string)$r['status']];
        }
    } catch (Throwable $e) { error_log('QHSES hse_daily_auto incidents: ' . $e->getMessage()); }
    try {
        [$fw, $fwp] = hse_scope($site, 'f');
        foreach (hse_all("SELECT f.code, f.id, f.description, f.status, e.name AS pic FROM findings f LEFT JOIN employees e ON e.id = f.pic_id
            WHERE f.deleted_at IS NULL AND DATE(f.created_at) = ?" . $fw . " ORDER BY f.id", array_merge([$date], $fwp)) as $r)
            $out['finds'][] = ['hazard' => 'Temuan audit ' . ($r['code'] ?: 'NC-' . $r['id']) . ': ' . mb_strimwidth((string)$r['description'], 0, 200, '…'), 'action' => '', 'pic' => (string)$r['pic'], 'status' => (string)$r['status']];
    } catch (Throwable $e) { }
    try {   // safe man-hours: akumulasi man-hours laporan harian sejak LTI terakhir (sampai tanggal ini, termasuk)
        [$iw, $iwp] = hse_scope($site, '', 'location');
        $last = hse_one("SELECT MAX(incident_date) FROM incidents WHERE deleted_at IS NULL AND lost_days > 0 AND incident_date <= ?" . $iw, array_merge([$date], $iwp));
        $out['last_lti'] = $last ?: null;
        $out['safe_mh'] = (int)hse_one("SELECT COALESCE(SUM(man_hours),0) FROM hse_daily_reports WHERE site_id = ? AND report_date <= ?" . ($last ? ' AND report_date > ?' : ''), $last ? [(int)$site['id'], $date, $last] : [(int)$site['id'], $date]);
    } catch (Throwable $e) { }
    return $out;
}

// ---------------------------------------------------------------- hak akses

function hse_daily_perm(array $site, string $date, ?array $row): array
{
    $u = user(); $emp = user_employee($u); $manager = ptw_hse_can_manage($u);
    $duty = hse_on_duty((int)$site['id'], $date, $date);
    $mine = null;
    if ($emp && ptw_hse_eligible($emp)) foreach ($duty as $m) if ((int)$m['employee_id'] === (int)$emp['id'] && ($mine === null || $m['duty'] === 'Utama')) $mine = $m;
    $status = $row['status'] ?? 'Draft';
    $p = ['duty' => $duty, 'mine' => $mine, 'manager' => $manager, 'edit' => false, 'sign' => false, 'check' => false, 'reopen' => false, 'why' => ''];
    $p['edit'] = $status === 'Draft' && ($mine !== null || $manager);
    if ($status === 'Draft') {
        if ($date > date('Y-m-d')) $p['why'] = 'Laporan tanggal mendatang belum dapat disahkan.';
        elseif (!$mine) $p['why'] = 'Hanya HSE Officer yang bertugas di site ini pada tanggal tersebut yang dapat mengesahkan' . ($manager ? '. HSE Manager dan admin memeriksa setelah Officer mengesahkan.' : '.');
        elseif ($mine['duty'] !== 'Utama') $p['why'] = 'Anda berperan Pendamping. Pengesahan dilakukan oleh HSE Officer Utama site ini.';
        else $p['sign'] = true;
    }
    $p['check'] = $status === 'Disahkan' && $manager;
    $p['reopen'] = in_array($status, ['Disahkan', 'Diperiksa'], true) && $manager;
    return $p;
}

// ---------------------------------------------------------------- simpan & alur

function hse_daily_upsert(array $site, string $date, array $clean, ?array $row): void
{
    [$persons, $mh] = hse_mp_totals($clean['manpower']); $uid = (int)user()['id'];
    $vals = [$clean['area'] ?: null, json_encode($clean['weather']), json_encode($clean['activities'], JSON_UNESCAPED_UNICODE), json_encode($clean['manpower']),
        json_encode($clean['housekeeping'], JSON_UNESCAPED_UNICODE), json_encode($clean['findings'], JSON_UNESCAPED_UNICODE), json_encode($clean['incident_status'], JSON_UNESCAPED_UNICODE), $persons, $mh];
    if ($row) {
        db()->prepare('UPDATE hse_daily_reports SET area=?, weather=?, activities=?, manpower=?, housekeeping=?, findings=?, incident_status=?, persons=?, man_hours=?, updated_by=? WHERE id=?')
            ->execute(array_merge($vals, [$uid, (int)$row['id']]));
    } else {
        db()->prepare('INSERT INTO hse_daily_reports (area, weather, activities, manpower, housekeeping, findings, incident_status, persons, man_hours, site_id, report_date, created_by, updated_by) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)')
            ->execute(array_merge($vals, [(int)$site['id'], $date, $uid, $uid]));
    }
}

/** Simpan sebagai Draft. [ok, pesan] */
function hse_daily_save(array $site, string $date, array $post): array
{
    $row = hse_daily_get((int)$site['id'], $date); $p = hse_daily_perm($site, $date, $row);
    if (!$p['edit']) return [false, 'Anda tidak berhak mengubah laporan ini (atau laporan sudah disahkan).'];
    hse_daily_upsert($site, $date, hse_daily_clean($post), $row);
    $row = hse_daily_get((int)$site['id'], $date);
    audit_log('update', 'hse_daily_reports', (int)$row['id'], $site['name'] . ' · ' . $date, 'Formulir HSE harian disimpan (Draft): ' . $site['name'] . ', ' . $date);
    return [true, 'Laporan disimpan sebagai Draft.'];
}

/**
 * Tarik manpower kiriman Safety kontraktor (per site + tanggal) ke baris Manpower formulir. Baris dengan nama perusahaan yang sama
 * diganti; yang belum ada ditambahkan. Isian lain di layar ikut disimpan lebih dulu. [ok, pesan]
 */
function hse_daily_pull_contractors(array $site, string $date, array $post): array
{
    $row = hse_daily_get((int)$site['id'], $date); $p = hse_daily_perm($site, $date, $row);
    if (!$p['edit']) return [false, 'Anda tidak berhak mengubah laporan ini (atau laporan sudah disahkan).'];
    $subs = kmp_for_site_date((int)$site['id'], $date);
    if (!$subs) return [false, 'Belum ada kiriman manpower dari Safety kontraktor untuk site dan tanggal ini.'];
    $clean = hse_daily_clean($post); $rows = $clean['manpower']['rows']; $n = 0; $skip = 0;
    foreach ($subs as $s) {
        $new = ['company' => hse_txt($s['contractor_name'], 120), 'hse' => (int)$s['hse'], 'office' => (int)$s['office'], 'site' => (int)$s['site_cnt'], 'hours' => (int)$s['hours']];
        $idx = null; foreach ($rows as $i => $r) if (mb_strtolower($r['company']) === mb_strtolower($new['company'])) { $idx = $i; break; }
        if ($idx !== null) { $rows[$idx] = $new; $n++; } elseif (count($rows) < 15) { $rows[] = $new; $n++; } else $skip++;
    }
    $clean['manpower']['rows'] = array_values($rows);
    hse_daily_upsert($site, $date, $clean, $row);
    $row = hse_daily_get((int)$site['id'], $date);
    audit_log('update', 'hse_daily_reports', (int)$row['id'], $site['name'] . ' · ' . $date, 'Manpower kontraktor ditarik ke formulir HSE harian: ' . $n . ' perusahaan' . ($skip ? ', ' . $skip . ' tidak muat (maks. 15 baris)' : ''));
    return [true, 'Manpower ' . $n . ' kontraktor ditarik ke formulir (Draft).' . ($skip ? ' ' . $skip . ' kontraktor tidak muat; maksimal 15 baris.' : '')];
}

/** Syarat isi sebelum disahkan: daftar kekurangan */
function hse_daily_missing(array $c): array
{
    $m = [];
    if (!$c['weather']) $m[] = 'kondisi cuaca (minimal satu jam)';
    if (!$c['activities']) $m[] = 'aktivitas kerja';
    [$p] = hse_mp_totals($c['manpower']); if (!$c['manpower']['rows'] || $p <= 0) $m[] = 'manpower (minimal satu perusahaan dengan jumlah orang)';
    foreach (hse_hk_items() as $i => $_) if (($c['housekeeping'][$i]['s'] ?? '') === '') { $m[] = 'semua butir housekeeping'; break; }
    return $m;
}

/** Sahkan oleh HSE Officer Utama yang bertugas. [ok, pesan] */
function hse_daily_sign(array $site, string $date, array $post): array
{
    $row = hse_daily_get((int)$site['id'], $date);
    if (!$row) return [false, 'Simpan laporan sebagai Draft lebih dulu.'];
    $p = hse_daily_perm($site, $date, $row);
    if (!$p['sign']) return [false, $p['why'] ?: 'Anda tidak berhak mengesahkan laporan ini.'];
    $clean = hse_daily_clean($post);
    if (!empty($post['_form'])) hse_daily_upsert($site, $date, $clean, $row);   // simpan isian terakhir lebih dulu
    $row = hse_daily_get((int)$site['id'], $date);
    $c = ['weather' => hse_j($row['weather']), 'activities' => hse_j($row['activities']), 'manpower' => hse_j($row['manpower']), 'housekeeping' => hse_j($row['housekeeping'])];
    $c['manpower'] += ['rows' => []];
    $miss = hse_daily_missing($c);
    if ($miss) return [false, 'Belum dapat disahkan. Lengkapi: ' . implode('; ', $miss) . '.'];
    $uid = (int)user()['id'];
    [$ok, $msg] = approval_reauth($uid, (string)($post['password'] ?? ''), (string)($post['totp'] ?? ''));
    if (!$ok) return [false, $msg];
    $auto = hse_daily_auto($site, $date); $now = date('Y-m-d H:i:s');
    $snap = json_encode($auto, JSON_UNESCAPED_UNICODE);
    $body = json_encode([$row['area'], $row['weather'], $row['activities'], $row['manpower'], $row['housekeeping'], $row['findings'], $row['incident_status'], $snap, (int)$p['mine']['employee_id'], $now, $site['id'], $date], JSON_UNESCAPED_UNICODE);
    $hash = hash_hmac('sha256', $body, sec_key());
    $code = strtoupper(implode('-', str_split(substr($hash, 0, 12), 4)));
    $up = db()->prepare("UPDATE hse_daily_reports SET status='Disahkan', snapshot=?, signed_by=?, signed_employee_id=?, signed_at=?, sign_code=?, content_hash=? WHERE id=? AND status='Draft'");
    $up->execute([$snap, $uid, (int)$p['mine']['employee_id'], $now, $code, $hash, (int)$row['id']]);
    if (!$up->rowCount()) return [false, 'Status laporan sudah berubah. Muat ulang halaman.'];
    audit_log('status', 'hse_daily_reports', (int)$row['id'], $site['name'] . ' · ' . $date, 'Formulir HSE harian DISAHKAN oleh HSE Officer ' . $p['mine']['duty'] . ' ' . $p['mine']['name'] . ' (kode ' . $code . ')');
    return [true, 'Laporan disahkan. Kode segel ' . $code . '.'];
}

function hse_daily_check(array $site, string $date, array $post): array
{
    $row = hse_daily_get((int)$site['id'], $date);
    if (!$row || !hse_daily_perm($site, $date, $row)['check']) return [false, 'Hanya HSE Manager / admin yang dapat memeriksa laporan yang sudah disahkan.'];
    $uid = (int)user()['id'];
    [$ok, $msg] = approval_reauth($uid, (string)($post['password'] ?? ''), (string)($post['totp'] ?? ''));
    if (!$ok) return [false, $msg];
    db()->prepare("UPDATE hse_daily_reports SET status='Diperiksa', checked_by=?, checked_at=NOW() WHERE id=? AND status='Disahkan'")->execute([$uid, (int)$row['id']]);
    audit_log('status', 'hse_daily_reports', (int)$row['id'], $site['name'] . ' · ' . $date, 'Formulir HSE harian DIPERIKSA oleh ' . user()['name']);
    return [true, 'Laporan ditandai Diperiksa.'];
}

function hse_daily_reopen(array $site, string $date, array $post): array
{
    $row = hse_daily_get((int)$site['id'], $date);
    if (!$row || !hse_daily_perm($site, $date, $row)['reopen']) return [false, 'Hanya HSE Manager / admin yang dapat menarik pengesahan.'];
    $why = hse_txt($post['reason'] ?? '', 250);
    if ($why === '') return [false, 'Alasan penarikan pengesahan wajib diisi.'];
    db()->prepare("UPDATE hse_daily_reports SET status='Draft', snapshot=NULL, signed_by=NULL, signed_employee_id=NULL, signed_at=NULL, sign_code=NULL, content_hash=NULL, checked_by=NULL, checked_at=NULL WHERE id=?")->execute([(int)$row['id']]);
    audit_log('status', 'hse_daily_reports', (int)$row['id'], $site['name'] . ' · ' . $date, 'Pengesahan formulir HSE harian DITARIK oleh ' . user()['name'] . '. Alasan: ' . $why);
    return [true, 'Pengesahan ditarik; laporan kembali ke Draft.'];
}

/** Keutuhan laporan yang sudah disahkan: isi sekarang masih cocok dengan segel? */
function hse_daily_intact(array $row): ?bool
{
    if (empty($row['content_hash'])) return null;
    $body = json_encode([$row['area'], $row['weather'], $row['activities'], $row['manpower'], $row['housekeeping'], $row['findings'], $row['incident_status'], $row['snapshot'], (int)$row['signed_employee_id'], $row['signed_at'], (int)$row['site_id'], $row['report_date']], JSON_UNESCAPED_UNICODE);
    return hash_equals((string)$row['content_hash'], hash_hmac('sha256', $body, sec_key()));
}

/** Rekap laporan harian untuk Laporan Mingguan / Bulanan. $site null = semua site. */
function hse_daily_rollup(string $from, string $to, ?array $site): array
{
    $w = $site ? ' AND d.site_id = ?' : ''; $p = $site ? [$from, $to, (int)$site['id']] : [$from, $to];
    $rows = hse_all("SELECT d.report_date, d.status, d.persons, d.man_hours, s.name AS site FROM hse_daily_reports d JOIN hse_sites s ON s.id = d.site_id
        WHERE d.report_date BETWEEN ? AND ?" . $w . " ORDER BY d.report_date, s.name", $p);
    $days = (int)floor((min(strtotime($to), strtotime(date('Y-m-d'))) - strtotime($from)) / 86400) + 1; if ($days < 0) $days = 0;
    $nSites = $site ? 1 : count(hse_sites(true));
    $signed = 0; $mh = 0; $pd = 0; $draft = 0;
    foreach ($rows as $r) { if (in_array($r['status'], ['Disahkan', 'Diperiksa'], true)) $signed++; else $draft++; $mh += (int)$r['man_hours']; $pd += (int)$r['persons']; }
    return ['reports' => count($rows), 'signed' => $signed, 'draft' => $draft, 'expected' => $days * $nSites, 'man_hours' => $mh, 'person_days' => $pd, 'rows' => $rows];
}

// ---------------------------------------------------------------- PDF (unduh)

/**
 * Susun Formulir HSE Harian sebagai PDF A4 (portrait), mengikuti tata letak formulir di layar.
 * $D = isian (area, weather, activities, manpower, housekeeping, findings, incident_status) yang sudah di-decode,
 * $auto = angka otomatis (snapshot beku bila laporan sudah disahkan). Mengembalikan isi file PDF.
 */
function hse_daily_build_pdf(array $site, string $date, ?array $row, array $D, array $auto, ?array $signer, string $checker, ?bool $intact, string $printedBy): string
{
    $p = new SimplePdf();
    $X = 30.0; $W = 535.0; $LIMIT = 796.0; $BLK = '#000000'; $GRY = '#eeeeee'; $AUTO = '#f1f4f3';
    $status = (string)($row['status'] ?? 'Draft'); $meta = hse_form_meta();
    $nf = fn($n) => number_format((int)$n, 0, ',', '.');
    $title = 'Formulir HSE Harian - ' . $site['name'] . ' - ' . $date;

    $newPage = function () use ($p, $X, $W, $site, $date, $BLK): float {
        $p->addPage();
        $p->text($X, 36, 'FORMULIR HSE · DAILY REPORT (LANJUTAN)', 8, true, $BLK, .6);
        $p->text($X + $W, 36, $site['name'] . ' · ' . hse_date_id($date), 8, false, $BLK, 0, 'r');
        $p->line($X, 42, $X + $W, 42, $BLK, .8);
        return 56.0;
    };
    $need = function (float $y, float $h) use ($newPage, $LIMIT): float { return ($y + $h <= $LIMIT) ? $y : $newPage(); };

    /** Satu baris tabel. $cells: [teks | ['t'=>, 'b'=>bold, 'a'=>l|c|r, 'f'=>fill, 'tick'=>bool, 's'=>size]]. Tinggi mengikuti teks terpanjang. Mengembalikan y berikutnya. */
    $tr = function (float $y, array $w, array $cells, float $minH = 17, float $size = 8.5) use ($p, $X, $BLK, $need): float {
        $lines = []; $h = $minH;
        foreach ($cells as $i => $c) {
            $c = is_array($c) ? $c : ['t' => (string)$c];
            $cells[$i] = $c; $fs = $c['s'] ?? $size;
            $ls = !empty($c['tick']) || ($c['t'] ?? '') === '' ? [] : $p->wrap((string)$c['t'], $w[$i] - 8, $fs, !empty($c['b']));
            $lines[$i] = $ls; $h = max($h, count($ls) * ($fs + 3) + 8);
        }
        $y = $need($y, $h); $x = $X;
        foreach ($cells as $i => $c) {
            $fs = $c['s'] ?? $size; $b = !empty($c['b']); $al = $c['a'] ?? 'l';
            $p->rect($x, $y, $w[$i], $h, $c['f'] ?? null, $BLK, .8);
            if (!empty($c['tick'])) {
                if ($c['tick'] === true) { $cx = $x + $w[$i] / 2; $cy = $y + $h / 2; $p->line($cx - 3.5, $cy + .2, $cx - 1, $cy + 3.2, $BLK, 1.3); $p->line($cx - 1, $cy + 3.2, $cx + 4, $cy - 3.6, $BLK, 1.3); }
            } else {
                $n = count($lines[$i]); $ty = $y + ($h - $n * ($fs + 3)) / 2 + $fs;
                foreach ($lines[$i] as $k => $l) {
                    $tx = $al === 'c' ? $x + $w[$i] / 2 : ($al === 'r' ? $x + $w[$i] - 4 : $x + 4);
                    $p->text($tx, $ty + $k * ($fs + 3) - 1, $l, $fs, $b, $BLK, 0, $al);
                }
            }
            $x += $w[$i];
        }
        return $y + $h;
    };
    $h4 = function (float $y, string $t) use ($p, $X, $BLK, $need): float { $y = $need($y, 50); $p->text($X, $y + 9, $t, 10, true, $BLK); return $y + 14; };

    // ---- kop
    $y = 30.0; $hh = 42.0;
    $p->rect($X, $y, $W * .26, $hh * 2, null, $BLK, .8); $p->rect($X + $W * .26, $y, $W * .48, $hh, null, $BLK, .8);
    $p->rect($X + $W * .26, $y + $hh, $W * .48, $hh, null, $BLK, .8); $p->rect($X + $W * .74, $y, $W * .26, $hh * 2, null, $BLK, .8);
    brand_pdf_mark($p, $X + $W * .13 - 17, $y + 12, 34, '#0f766e');
    $cl = $p->wrap(brand_company(), $W * .26 - 10, 7); foreach (array_slice($cl, 0, 2) as $i => $l) $p->text($X + $W * .13, $y + 59 + $i * 9, $l, 7, false, $BLK, 0, 'c');
    $p->text($X + $W * .5, $y + 27, 'FORMULIR HSE', 16, true, $BLK, 0, 'c'); $p->text($X + $W * .5, $y + $hh + 27, 'DAILY REPORT', 16, true, $BLK, 0, 'c');
    foreach (array_slice($p->wrap(brand()['system'], $W * .26 - 10, 7.5), 0, 3) as $i => $l) $p->text($X + $W * .87, $y + 40 + $i * 10, $l, 7.5, false, $BLK, 0, 'c');
    $y += $hh * 2 + 3;
    $iw = [$W * .15, $W * .45, $W * .14, $W * .26];
    $y = $tr($y, [$iw[0], $iw[1], $iw[2] + $iw[3]], ['Project Name', ': ' . ($site['project_name'] ?: brand_company()), ['t' => $meta['no'], 'a' => 'c']], 16);
    $y = $tr($y, $iw, ['Location', ': ' . $site['name'], 'Revision', $meta['rev']], 16);
    $y = $tr($y, $iw, ['Date', ': ' . hse_date_id($date, true), 'Effective', $meta['eff'] !== '' ? $meta['eff'] : '—'], 16);
    $y += 8;

    // ---- 1. cuaca
    $y = $h4($y, '1. Kondisi Cuaca Dalam Waktu Tertentu');
    $slots = hse_daily_slots(); $ww = [$W * .2]; foreach ($slots as $_) $ww[] = $W * .8 / count($slots);
    $y = $tr($y, $ww, array_merge([['t' => 'Cuaca / Jam', 'b' => true, 'f' => $GRY]], array_map(fn($s) => ['t' => $s, 'b' => true, 'a' => 'c', 'f' => $GRY, 's' => 7.5], $slots)), 16);
    foreach (hse_weather_opts() as $k => $lab) {
        $c = [$lab]; foreach ($slots as $sl) $c[] = ['tick' => ($D['weather'][$sl] ?? '') === $k ?: 'no', 'a' => 'c'];
        $y = $tr($y, $ww, $c, 16);
    }
    $y += 8;

    // ---- 2. aktivitas
    $y = $h4($y, '2. Aktifitas Kerja di Area');
    $y = $tr($y, [$W * .2, $W * .8], [['t' => 'Lokasi/Area', 'b' => true, 'a' => 'c', 'f' => $GRY], ['t' => 'Aktifitas Kerja', 'b' => true, 'a' => 'c', 'f' => $GRY]], 16);
    $acts = []; foreach ($D['activities'] as $i => $l) $acts[] = ($i + 1) . '. ' . $l;
    $y = $tr($y, [$W * .2, $W * .8], [['t' => $D['area'] ?: $site['name'], 'a' => 'c'], implode("\n", $acts) ?: ' '], 70);
    $y += 8;

    // ---- 3. manpower
    $y = $h4($y, '3. Manpower & Safe Man-Hours');
    $mw = [$W * .31, $W * .09, $W * .1, $W * .09, $W * .1, $W * .15, $W * .16];
    $y = $tr($y, $mw, array_merge([['t' => 'Company / Sub Contractor', 'b' => true, 'f' => $GRY]], array_map(fn($t) => ['t' => $t, 'b' => true, 'a' => 'c', 'f' => $GRY], ['HSE', 'Office', 'Site', 'Total', 'Jam Kerja', 'Man-Hours'])), 16);
    $mrow = function (string $lab, array $r, bool $center = false) use (&$y, $tr, $mw, $nf): void {
        $t = (int)$r['hse'] + (int)$r['office'] + (int)$r['site'];
        $y = $tr($y, $mw, [['t' => $lab, 'a' => $center ? 'c' : 'l'], ['t' => (string)(int)$r['hse'], 'a' => 'c'], ['t' => (string)(int)$r['office'], 'a' => 'c'], ['t' => (string)(int)$r['site'], 'a' => 'c'],
            ['t' => (string)$t, 'a' => 'c'], ['t' => (string)(int)$r['hours'], 'a' => 'c'], ['t' => $nf($t * (int)$r['hours']), 'a' => 'c']], 16);
    };
    $shown = 0; foreach ($D['manpower']['rows'] as $r) { if (trim((string)$r['company']) === '' && (int)$r['hse'] + (int)$r['office'] + (int)$r['site'] === 0) continue; $mrow((string)$r['company'], $r); $shown++; }
    if (!$shown) $mrow('', ['hse' => 0, 'office' => 0, 'site' => 0, 'hours' => 0]);
    $mrow('OVERTIME', $D['manpower']['overtime'], true); $mrow('NIGHT SHIFT', $D['manpower']['night'], true);
    [$persons, $manhours, $avgH] = hse_mp_totals($D['manpower']);
    $y = $tr($y, [$W * .59, $W * .1, $W * .15, $W * .16], [['t' => 'TOTAL', 'a' => 'c', 'b' => true], ['t' => (string)$persons, 'a' => 'c', 'b' => true], ['t' => (string)($avgH ?: 0), 'a' => 'c', 'b' => true], ['t' => $nf($manhours), 'a' => 'c', 'b' => true]], 16);
    $y = $tr($y, [$W * .84, $W * .16], ['Akumulasi Safe Man-Hours' . (!empty($auto['last_lti']) ? ' sejak LTI terakhir (' . hse_date_id($auto['last_lti']) . ')' : ' (belum ada LTI tercatat)') . ', dari laporan harian yang tersimpan',
        ['t' => ($auto['safe_mh'] ?? null) === null ? '–' : $nf($auto['safe_mh']), 'a' => 'c', 'b' => true]], 16);
    $y += 8;

    // ---- 4. insiden
    $y = $h4($y, '4. Information of Accident/Incident');
    $iw2 = [$W * .3, $W * .1, $W * .35];
    $y = $tr($y, $iw2, [['t' => 'Jenis Kejadian', 'b' => true, 'f' => $GRY], ['t' => 'Jumlah', 'b' => true, 'a' => 'c', 'f' => $GRY], ['t' => 'Status', 'b' => true, 'f' => $GRY]], 16);
    foreach (hse_inc_types() as $k => [$lab]) {
        $sv = (string)($D['incident_status'][$k] ?? ''); $dflt = implode('; ', $auto['inc_codes'][$k] ?? []);
        $y = $tr($y, $iw2, [$lab, ['t' => (string)(int)($auto['inc'][$k] ?? 0), 'a' => 'c', 'f' => $AUTO], $sv !== '' ? $sv : $dflt], 16);
    }
    $y += 8;

    // ---- 5. temuan
    $y = $h4($y, '5. Finding Unsafe Action and Unsafe Condition');
    $fw = [$W * .36, $W * .3, $W * .16, $W * .18];
    $y = $tr($y, $fw, array_map(fn($t) => ['t' => $t, 'b' => true, 'a' => 'c', 'f' => $GRY], ['Bahaya', 'Tindakan Perbaikan', 'PIC', 'Status']), 16);
    $fn = 0;
    foreach ($auto['finds'] ?? [] as $f) { $y = $tr($y, $fw, [['t' => $f['hazard'], 'f' => $AUTO], ['t' => $f['action'], 'f' => $AUTO], ['t' => $f['pic'], 'f' => $AUTO], ['t' => $f['status'], 'f' => $AUTO]], 18); $fn++; }
    foreach ($D['findings'] as $f) {
        if (trim(($f['hazard'] ?? '') . ($f['action'] ?? '') . ($f['pic'] ?? '') . ($f['status'] ?? '')) === '') continue;
        $y = $tr($y, $fw, [(string)$f['hazard'], (string)$f['action'], (string)$f['pic'], (string)$f['status']], 18); $fn++;
    }
    for (; $fn < 2; $fn++) $y = $tr($y, $fw, [' ', ' ', ' ', ' '], 18);
    $y += 8;

    // ---- 6. housekeeping
    $y = $h4($y, '6. Housekeeping Area Kerja');
    $hw = [$W * .44, $W * .1, $W * .14, $W * .32];
    $y = $tr($y, $hw, array_map(fn($t) => ['t' => $t, 'b' => true, 'a' => 'c', 'f' => $GRY], ['Kondisi area kerja', 'Baik', 'Kurang baik', 'Remarks']), 16);
    foreach (hse_hk_items() as $i => $lab) {
        $s = $D['housekeeping'][$i]['s'] ?? '';
        $y = $tr($y, $hw, [$lab, ['tick' => $s === 'baik' ?: 'no', 'a' => 'c'], ['tick' => $s === 'kurang' ?: 'no', 'a' => 'c'], (string)($D['housekeeping'][$i]['r'] ?? '')], 17);
    }

    // ---- tanda tangan
    $y = $need($y + 14, 120); $final = in_array($status, ['Disahkan', 'Diperiksa'], true); $cw = $W / 4;
    $labels = ['Dibuat', 'Diperiksa', 'Diketahui', 'Disetujui'];
    foreach ($labels as $i => $lab) {
        $cx = $X + $cw * $i + $cw / 2; $p->text($cx, $y, $lab, 9, true, $BLK, 0, 'c'); $p->line($cx - 52, $y + 84, $cx + 52, $y + 84, $BLK, .8);
    }
    if ($final && $signer && $row) {
        $cx = $X + $cw / 2; $p->text($cx, $y + 30, substr((string)$row['signed_at'], 0, 10) . ' ' . substr((string)$row['signed_at'], 11, 5) . ' WIB', 7, false, $BLK, 0, 'c');
        $p->text($cx, $y + 40, 'Segel ' . (string)$row['sign_code'], 7, false, $BLK, 0, 'c');
        $p->text($cx, $y + 94, (string)$signer['name'], 8.5, true, $BLK, 0, 'c'); $p->text($cx, $y + 104, 'HSE Officer', 8, false, $BLK, 0, 'c');
    }
    if ($status === 'Diperiksa' && $row) {
        $cx = $X + $cw * 1.5; $p->text($cx, $y + 30, substr((string)$row['checked_at'], 0, 10), 7, false, $BLK, 0, 'c');
        $p->text($cx, $y + 94, $checker, 8.5, true, $BLK, 0, 'c'); $p->text($cx, $y + 104, 'HSE Manager', 8, false, $BLK, 0, 'c');
    }

    // ---- footer semua halaman
    $n = $p->pageCount();
    for ($i = 0; $i < $n; $i++) {
        $p->setPage($i);
        $p->line($X, 812, $X + $W, 812, '#999999', .5);
        $left = 'Status: ' . $status . ($final ? '' : ' (belum disahkan)') . ' · Dicetak ' . date('d/m/Y H:i') . ' oleh ' . $printedBy;
        $p->text($X, 824, $left, 7, false, '#555555');
        $p->text($X + $W, 824, 'Halaman ' . ($i + 1) . ' dari ' . $n, 7, false, '#555555', 0, 'r');
        if ($intact === false) $p->text($X + $W / 2, 834, 'PERINGATAN: isi laporan tidak cocok dengan segel pengesahan.', 7, true, '#dc2626', 0, 'c');
    }
    return $p->output($title);
}
