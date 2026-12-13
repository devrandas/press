<?php
// Formulir HSE Daily Report per site per tanggal. Lihat includes/hse_daily.php untuk alur & aturan pengesahan.
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/hooks.php';
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/hse_report.php';
require_once __DIR__ . '/includes/hse_mandat.php';
require_once __DIR__ . '/includes/hse_daily.php';
require_login();
if (!menu_can('hse_daily') && !hse_is_mandatee()) menu_require('hse_daily');   // Officer bermandat tetap boleh membuka walau menu belum diberikan
$ready = hse_mandat_ensure_schema();

$date = (string)($_REQUEST['d'] ?? date('Y-m-d'));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !strtotime($date)) $date = date('Y-m-d');
$siteId = (int)($_REQUEST['s'] ?? 0);
$site = $ready && $siteId ? hse_site($siteId) : null;
$back = 'hse_daily.php?' . http_build_query(['s' => $siteId, 'd' => $date]);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $a = (string)($_POST['a'] ?? '');
    try {
        if (!$site || $site['status'] !== 'Aktif') [$r, $m] = [false, 'Pilih site yang aktif.'];
        elseif ($a === 'save') [$r, $m] = hse_daily_save($site, $date, $_POST);
        elseif ($a === 'pullmp') [$r, $m] = hse_daily_pull_contractors($site, $date, $_POST);
        elseif ($a === 'sign') [$r, $m] = hse_daily_sign($site, $date, $_POST);
        elseif ($a === 'check') [$r, $m] = hse_daily_check($site, $date, $_POST);
        elseif ($a === 'reopen') [$r, $m] = hse_daily_reopen($site, $date, $_POST);
        else [$r, $m] = [false, 'Aksi tidak dikenal.'];
    } catch (Throwable $e) { error_log('QHSES hse_daily: ' . $e->getMessage()); [$r, $m] = [false, 'Gagal memproses. Coba lagi.']; }
    flash($m, $r ? 'ok' : 'red'); header('Location: ' . $back); exit;
}

$fl = flash();
$sites = $ready ? hse_sites(true) : [];

// ======================================================= pilih site (ringkasan per tanggal)
if (!$site) {
    $stat = []; if ($ready) foreach (hse_all('SELECT site_id, status FROM hse_daily_reports WHERE report_date = ?', [$date]) as $r) $stat[(int)$r['site_id']] = $r['status'];
    layout_top('Formulir HSE Harian', 'hse_daily');
    ?>
<div class="page-head"><div><p class="mono eyebrow">LAPORAN HSE</p><h1>Formulir HSE Harian</h1>
  <p class="muted">Pilih site dan tanggal. Formulir diisi oleh HSE Officer yang bertugas di site itu dan hanya dapat disahkan oleh HSE Officer Utama yang bermandat pada tanggal tersebut.</p></div></div>
<?php if ($fl): ?><div class="alert <?= $fl[1] === 'ok' ? 'green' : 'red' ?>"><?= e($fl[0]) ?></div><?php endif ?>
<?php if (!$ready): ?><div class="alert red">Tabel site / mandat belum tersedia. Jalankan <code>migrate_hse_mandat.sql</code>.</div><?php endif ?>
<form method="get" class="card pad no-print upl-form" style="margin-bottom:14px"><label><span>Tanggal</span><input type="date" name="d" value="<?= e($date) ?>" max="<?= e(date('Y-m-d')) ?>"></label><button class="btn primary">Tampilkan</button></form>
<div class="card"><div class="tbl-wrap"><table class="tbl"><thead><tr><th>Site</th><th>HSE Officer Utama bertugas</th><th>Status laporan <?= e(hse_date_id($date)) ?></th><th></th></tr></thead><tbody>
<?php foreach ($sites as $s): $u = array_values(array_filter(hse_on_duty((int)$s['id'], $date, $date), fn($m) => $m['duty'] === 'Utama')); $st = $stat[(int)$s['id']] ?? null; ?>
  <tr><td><b><?= e($s['name']) ?></b></td><td><?= $u ? e($u[0]['name']) : '<span class="badge b-red">Belum ada mandat</span>' ?></td><td><?= $st ? badge($st) : '<span class="badge b-gray">Belum dibuat</span>' ?></td>
    <td><a class="btn sm" href="hse_daily.php?s=<?= (int)$s['id'] ?>&amp;d=<?= e($date) ?>">Buka formulir</a>
      <?php if ($st): ?><a class="btn sm" href="hse_daily_pdf.php?s=<?= (int)$s['id'] ?>&amp;d=<?= e($date) ?>" title="Unduh PDF"><?= icon('download', 14) ?> PDF</a><?php endif ?></td></tr>
<?php endforeach ?>
<?php if (!$sites): ?><tr><td class="empty" colspan="4">Belum ada site aktif.<?= hse_mandat_can_manage() ? ' <a href="hse_mandat.php">Tambah site</a>.' : ' Hubungi HSE Manager.' ?></td></tr><?php endif ?>
</tbody></table></div></div>
<?php layout_bottom(); exit; }

// ======================================================= formulir satu site / tanggal
$row = hse_daily_get((int)$site['id'], $date);
$perm = hse_daily_perm($site, $date, $row);
$status = $row['status'] ?? 'Draft';
$final = in_array($status, ['Disahkan', 'Diperiksa'], true);
$edit = $perm['edit'];
$D = [
    'area' => $row['area'] ?? '', 'weather' => hse_j($row['weather'] ?? ''), 'activities' => hse_j($row['activities'] ?? ''), 'manpower' => hse_j($row['manpower'] ?? ''),
    'housekeeping' => hse_j($row['housekeeping'] ?? ''), 'findings' => hse_j($row['findings'] ?? ''), 'incident_status' => hse_j($row['incident_status'] ?? ''),
];
$D['manpower'] += ['rows' => [], 'overtime' => ['hse' => 0, 'office' => 0, 'site' => 0, 'hours' => 0], 'night' => ['hse' => 0, 'office' => 0, 'site' => 0, 'hours' => 0]];
$auto = $final && !empty($row['snapshot']) ? hse_j($row['snapshot']) : hse_daily_auto($site, $date);   // laporan yang sudah disahkan memakai snapshot beku
[$persons, $manhours, $avgH] = hse_mp_totals($D['manpower']);
$intact = $row ? hse_daily_intact($row) : null;
$meta = hse_form_meta();
$signer = $row && $row['signed_employee_id'] ? access_employee((int)$row['signed_employee_id']) : null;
$checker = $row && $row['checked_by'] ? (hse_one('SELECT name FROM users WHERE id = ?', [(int)$row['checked_by']]) ?: '') : '';
$hasTotp = (int)hse_one('SELECT totp_enabled FROM users WHERE id = ?', [(int)user()['id']]) === 1;
$nf = fn($n) => number_format((int)$n, 0, ',', '.');
$kmpSubs = kmp_for_site_date((int)$site['id'], $date);
$utama = array_values(array_filter($perm['duty'], fn($m) => $m['duty'] === 'Utama'));
$inp = fn(string $name, $val, string $extra = '') => '<input type="text" name="' . e($name) . '" value="' . e((string)$val) . '" ' . $extra . '>';
$num = fn(string $name, $val, string $cls = '') => '<input type="text" inputmode="numeric" name="' . e($name) . '" value="' . ((int)$val ?: '') . '" class="n ' . $cls . '">';

layout_top('Formulir HSE Harian', 'hse_daily');
?>
<style>
.hf{background:#fff;color:#000;font-family:"Times New Roman",serif;font-size:13px;max-width:980px;margin:0 auto}
.hf table{width:100%;border-collapse:collapse;margin:0}
.hf td,.hf th{border:1.5px solid #000;padding:3px 6px;vertical-align:middle}
.hf th{font-weight:600}
.hf h4{margin:14px 0 4px;font-size:13px;font-weight:700}
.hf .c{text-align:center}.hf .t{font-size:17px;font-weight:700;text-align:center}
.hf .noborder td{border:0}
.hf input[type=text],.hf textarea{width:100%;border:1px solid #bbb;border-radius:3px;padding:2px 4px;font:inherit;background:#fffef6;box-sizing:border-box}
.hf input.n{text-align:center;max-width:64px}
.hf textarea{min-height:150px}
.hf .auto{background:#f3f6f5;font-style:italic}
.hf .sig td{height:84px;vertical-align:bottom;text-align:center;border:0}
.hf .sigbox{border-top:1px solid #000;margin:0 14px;padding-top:3px;font-size:12px}
.hf .seal{font-size:11px;color:#333}
@media print{.hf input[type=text],.hf textarea{border:0!important;background:none!important;padding:0}.hf{font-size:12px;max-width:none}}
</style>

<div class="page-head no-print"><div><p class="mono eyebrow">LAPORAN HSE</p><h1>Formulir HSE Harian · <?= e($site['name']) ?></h1>
  <p class="muted"><?= e(hse_date_id($date, true)) ?> · status <?= badge($status) ?>
    <?php if ($utama): ?> · HSE Officer Utama bertugas: <b><?= e($utama[0]['name']) ?></b><?php endif ?></p></div>
  <div class="head-acts"><a class="btn" href="hse_daily.php?d=<?= e($date) ?>"><?= icon('back', 15) ?> Semua site</a>
    <a class="btn primary" href="hse_daily_pdf.php?s=<?= (int)$site['id'] ?>&amp;d=<?= e($date) ?>" title="PDF dibuat dari data yang tersimpan. Klik Simpan Draft dulu bila ada isian yang baru diubah."><?= icon('download', 15) ?> Unduh PDF</a>
    <button type="button" class="btn" onclick="window.print()"><?= icon('printer', 15) ?> Cetak</button></div></div>
<?php if ($fl): ?><div class="alert no-print <?= $fl[1] === 'ok' ? 'green' : 'red' ?>"><?= e($fl[0]) ?></div><?php endif ?>
<?php if (!$utama): ?><div class="alert red no-print">Belum ada HSE Officer <b>Utama</b> yang dimandatkan untuk <?= e($site['name']) ?> pada tanggal ini, sehingga laporan tidak dapat disahkan.<?= hse_mandat_can_manage() ? ' <a href="hse_mandat.php">Beri mandat</a>.' : ' Hubungi HSE Manager.' ?></div><?php endif ?>
<?php if ($intact === false): ?><div class="alert red no-print"><b>Peringatan integritas:</b> isi laporan ini tidak lagi cocok dengan segel saat disahkan. Isi diubah di luar aplikasi atau APP_KEY berganti.</div><?php endif ?>
<?php if ($final): ?><div class="alert green no-print">Laporan sudah <b><?= e(mb_strtolower($status)) ?></b> dan terkunci. Hanya HSE Manager / admin yang dapat menarik pengesahan.</div><?php endif ?>

<form method="post" id="hfform">
<input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="s" value="<?= (int)$site['id'] ?>"><input type="hidden" name="d" value="<?= e($date) ?>"><input type="hidden" name="_form" value="1">
<div class="hf">
<table><tr>
  <td rowspan="2" style="width:26%;text-align:center"><?= brand_logo_html('ph') ?><div style="font-size:11px"><?= e(brand_company()) ?></div></td>
  <td class="t" style="height:44px">FORMULIR HSE</td><td rowspan="2" style="width:26%;text-align:center;font-size:11px"><?= e(brand()['system']) ?></td></tr>
  <tr><td class="t" style="height:44px">DAILY REPORT</td></tr></table>
<table style="margin-top:3px"><tr><td style="width:15%">Project Name</td><td style="width:45%">: <?= e($site['project_name'] ?: brand_company()) ?></td><td colspan="2" class="c"><?= e($meta['no']) ?></td></tr>
  <tr><td>Location</td><td>: <?= e($site['name']) ?></td><td style="width:14%">Revision</td><td><?= e($meta['rev']) ?></td></tr>
  <tr><td>Date</td><td>: <?= e(hse_date_id($date)) ?></td><td>Effective</td><td><?= e($meta['eff'] ?: '—') ?></td></tr>
  <tr><td colspan="2" style="border-top:0"></td><td>Page</td><td>1 dari 1</td></tr></table>

<h4>1. Kondisi Cuaca Dalam Waktu Tertentu</h4>
<table><tr><th style="text-align:left;width:20%">Cuaca / Jam</th><?php foreach (hse_daily_slots() as $sl): ?><th class="c"><?= e($sl) ?></th><?php endforeach ?></tr>
<?php foreach (hse_weather_opts() as $k => $lab): ?><tr><td><?= e($lab) ?></td>
  <?php foreach (hse_daily_slots() as $sl): $on = ($D['weather'][$sl] ?? '') === $k; ?><td class="c"><?php if ($edit): ?><input type="radio" name="w[<?= e($sl) ?>]" value="<?= e($k) ?>"<?= $on ? ' checked' : '' ?> aria-label="<?= e($lab . ' ' . $sl) ?>"><?php else: ?><?= $on ? '√' : '' ?><?php endif ?></td><?php endforeach ?></tr>
<?php endforeach ?></table>

<h4>2. Aktifitas Kerja di Area</h4>
<table><tr><th style="width:20%">Lokasi/Area</th><th colspan="2">Aktifitas Kerja</th></tr>
<tr><td class="c" style="height:140px"><?= $edit ? $inp('area', $D['area'] ?: $site['name']) : e($D['area'] ?: $site['name']) ?></td><td class="c" style="width:20%">Sekarang / Hari Ini</td>
<td><?php if ($edit): ?><textarea name="activities" placeholder="Satu aktivitas per baris"><?= e(implode("\n", $D['activities'])) ?></textarea>
  <?php else: ?><?php foreach ($D['activities'] as $i => $l): ?><div><?= $i + 1 ?>. <?= e($l) ?></div><?php endforeach ?><?php endif ?></td></tr></table>

<h4>3. Manpower &amp; Safe Man-Hours</h4>
<table id="mp"><tr><th style="text-align:left">Company / Sub Contractor</th><th>HSE</th><th>Office</th><th>Site</th><th>Total</th><th>Jam Kerja</th><th>Man-Hours</th></tr>
<?php
$mpRows = $D['manpower']['rows']; $mpWant = min(15, max(3, count($mpRows) + 1)); if ($edit) while (count($mpRows) < $mpWant) $mpRows[] = ['company' => '', 'hse' => 0, 'office' => 0, 'site' => 0, 'hours' => 0];
foreach ($mpRows as $r): $t = (int)$r['hse'] + (int)$r['office'] + (int)$r['site']; ?>
<tr class="mprow"><td><?= $edit ? $inp('mp[company][]', $r['company'], 'maxlength="120"') : e($r['company']) ?></td>
  <?php foreach (['hse', 'office', 'site'] as $f): ?><td class="c"><?= $edit ? $num('mp[' . $f . '][]', $r[$f], 'q') : (int)$r[$f] ?></td><?php endforeach ?>
  <td class="c tot"><?= $t ?></td><td class="c"><?= $edit ? $num('mp[hours][]', $r['hours'], 'h') : (int)$r['hours'] ?></td><td class="c mh"><?= $nf($t * (int)$r['hours']) ?></td></tr>
<?php endforeach ?>
<?php foreach (['overtime' => 'OVERTIME', 'night' => 'NIGHT SHIFT'] as $k => $lab): $r = $D['manpower'][$k]; $t = (int)$r['hse'] + (int)$r['office'] + (int)$r['site']; ?>
<tr class="mprow x"><td class="c"><?= $lab ?></td>
  <?php foreach (['hse', 'office', 'site'] as $f): ?><td class="c"><?= $edit ? $num('mp[' . $k . '][' . $f . ']', $r[$f], 'q') : (int)$r[$f] ?></td><?php endforeach ?>
  <td class="c tot"><?= $t ?></td><td class="c"><?= $edit ? $num('mp[' . $k . '][hours]', $r['hours'], 'h') : (int)$r['hours'] ?></td><td class="c mh"><?= $nf($t * (int)$r['hours']) ?></td></tr>
<?php endforeach ?>
<tr><td colspan="4" class="c">TOTAL</td><td class="c" id="gP"><?= $persons ?></td><td class="c" id="gH"><?= $avgH ?: 0 ?></td><td class="c" id="gM"><?= $nf($manhours) ?></td></tr>
<tr><td colspan="6">Akumulasi Safe Man-Hours<?= !empty($auto['last_lti']) ? ' sejak LTI terakhir (' . e(hse_date_id($auto['last_lti'])) . ')' : ' (belum ada LTI tercatat)' ?>, dari laporan harian yang tersimpan</td><td class="c"><?= $auto['safe_mh'] === null ? '–' : $nf($auto['safe_mh']) ?></td></tr></table>
<?php if ($kmpSubs): ?>
<div class="no-print" style="margin:6px 0;padding:8px 10px;border:1px dashed #888;border-radius:6px;font-family:system-ui,sans-serif;font-size:12px">
  <b>Manpower dari Safety kontraktor</b> (<?= count($kmpSubs) ?> kiriman untuk <?= e($site['name']) ?>, <?= e(hse_date_id($date)) ?>)
  <table style="margin-top:4px;font-size:12px"><tr><th>Kontraktor</th><th>HSE</th><th>Office</th><th>Site</th><th>Jam</th><th>Dikirim oleh</th><th>Di formulir</th></tr>
  <?php foreach ($kmpSubs as $ks):
      $inForm = null; foreach ($D['manpower']['rows'] as $mr) if (mb_strtolower(trim((string)$mr['company'])) === mb_strtolower($ks['contractor_name'])) { $inForm = $mr; break; }
      $same = $inForm && (int)$inForm['hse'] === (int)$ks['hse'] && (int)$inForm['office'] === (int)$ks['office'] && (int)$inForm['site'] === (int)$ks['site_cnt'] && (int)$inForm['hours'] === (int)$ks['hours']; ?>
    <tr><td><?= e($ks['contractor_name']) ?></td><td class="c"><?= (int)$ks['hse'] ?></td><td class="c"><?= (int)$ks['office'] ?></td><td class="c"><?= (int)$ks['site_cnt'] ?></td><td class="c"><?= (int)$ks['hours'] ?></td>
      <td><?= e((string)$ks['worker_name']) ?> · <?= e(substr((string)$ks['updated_at'], 0, 16)) ?></td><td class="c"><?= $same ? 'Sudah sesuai' : ($inForm ? 'Berbeda' : 'Belum masuk') ?></td></tr>
  <?php endforeach ?></table>
  <?php if ($edit): ?><button class="btn sm" name="a" value="pullmp" type="submit" style="margin-top:6px">Tarik manpower kontraktor ke formulir</button>
    <small class="muted">Baris perusahaan yang sama diganti sesuai kiriman; isian lain di layar ikut disimpan sebagai Draft.</small><?php endif ?>
</div>
<?php endif ?>
<?php if ($edit): ?><p class="no-print" style="margin:4px 0"><button type="button" class="btn sm" id="addrow">+ Tambah perusahaan</button> <small class="muted">Man-hours = (HSE + Office + Site) × jam kerja.</small></p><?php endif ?>

<h4>4. Information of Accident/Incident</h4>
<table style="width:60%"><tr><th>Jenis Kejadian</th><th style="width:16%">Jumlah</th><th>Status</th></tr>
<?php foreach (hse_inc_types() as $k => [$lab]): $n = (int)($auto['inc'][$k] ?? 0); $dflt = implode('; ', $auto['inc_codes'][$k] ?? []); $sv = $D['incident_status'][$k] ?? ''; ?>
<tr><td><?= e($lab) ?></td><td class="c auto"><?= $n ?></td><td><?= $edit ? $inp('is[' . $k . ']', $sv, 'maxlength="120" placeholder="' . e($dflt) . '"') : e($sv !== '' ? $sv : $dflt) ?></td></tr>
<?php endforeach ?></table>
<p class="no-print muted" style="font-size:11px;margin:2px 0 0">Jumlah diambil otomatis dari modul Insiden (kategori, tanggal kejadian, dan site). Kolom status terisi otomatis dari status laporan insiden bila dibiarkan kosong.</p>

<h4>5. Finding Unsafe Action and Unsafe Condition</h4>
<table><tr><th style="width:36%">Bahaya</th><th style="width:30%">Tindakan Perbaikan</th><th style="width:16%">PIC</th><th>Status</th></tr>
<?php foreach ($auto['finds'] ?? [] as $f): ?><tr class="auto"><td><?= e($f['hazard']) ?></td><td><?= e($f['action']) ?></td><td><?= e($f['pic']) ?></td><td><?= e($f['status']) ?></td></tr><?php endforeach ?>
<?php $fr = $D['findings']; if ($edit) while (count($fr) < 4) $fr[] = ['hazard' => '', 'action' => '', 'pic' => '', 'status' => ''];
if (!$fr && empty($auto['finds'])) $fr = [['hazard' => '', 'action' => '', 'pic' => '', 'status' => ''], ['hazard' => '', 'action' => '', 'pic' => '', 'status' => '']];
foreach ($fr as $f): ?><tr style="height:26px"><?php foreach (['hazard', 'action', 'pic', 'status'] as $c): ?><td><?= $edit ? $inp('f[' . $c . '][]', $f[$c], 'maxlength="250"') : e($f[$c]) ?></td><?php endforeach ?></tr><?php endforeach ?></table>
<p class="no-print muted" style="font-size:11px;margin:2px 0 0">Baris abu-abu miring otomatis dari near miss dan temuan audit pada tanggal ini. Tambahkan temuan lapangan lain pada baris kosong.</p>

<h4>6. Housekeeping Area Kerja</h4>
<table style="width:82%"><tr><th rowspan="2" style="width:46%">Kondisi area kerja</th><th colspan="2">Status</th><th rowspan="2">Remarks</th></tr><tr><th style="width:9%">Baik</th><th style="width:11%">Kurang baik</th></tr>
<?php foreach (hse_hk_items() as $i => $lab): $s = $D['housekeeping'][$i]['s'] ?? ''; $r = $D['housekeeping'][$i]['r'] ?? ''; ?>
<tr><td><?= e($lab) ?></td>
  <?php foreach (['baik', 'kurang'] as $v): ?><td class="c"><?php if ($edit): ?><input type="radio" name="hk[<?= $i ?>]" value="<?= $v ?>"<?= $s === $v ? ' checked' : '' ?> aria-label="<?= e($lab . ' ' . $v) ?>"><?php else: ?><?= $s === $v ? '√' : '' ?><?php endif ?></td><?php endforeach ?>
  <td><?= $edit ? $inp('hkr[' . $i . ']', $r, 'maxlength="200"') : e($r) ?></td></tr>
<?php endforeach ?></table>

<table class="sig" style="margin-top:14px"><tr>
  <td>Dibuat<br><?php if ($final && $signer): ?><div class="seal"><?= e(fdate((string)$row['signed_at'])) ?> <?= e(substr((string)$row['signed_at'], 11, 5)) ?> WIB<br>Segel <?= e((string)$row['sign_code']) ?></div><?php endif ?>
    <div class="sigbox"><?= $final && $signer ? '<b>' . e($signer['name']) . '</b><br>HSE Officer' : '&nbsp;' ?></div></td>
  <td>Diperiksa<br><?php if ($status === 'Diperiksa'): ?><div class="seal"><?= e(fdate((string)$row['checked_at'])) ?></div><?php endif ?><div class="sigbox"><?= $status === 'Diperiksa' ? '<b>' . e((string)$checker) . '</b><br>HSE Manager' : '&nbsp;' ?></div></td>
  <td>Diketahui<div class="sigbox">&nbsp;</div></td><td>Disetujui<div class="sigbox">&nbsp;</div></td></tr></table>
</div>

<?php if ($edit): ?>
<div class="card pad no-print" style="max-width:980px;margin:14px auto 0">
  <button class="btn primary" name="a" value="save" type="submit">Simpan Draft</button>
  <?php if ($perm['sign']): ?>
  <hr style="margin:14px 0">
  <h3 style="margin:0 0 6px">Sahkan sebagai HSE Officer <?= e($perm['mine']['duty']) ?></h3>
  <p class="muted" style="margin:0 0 8px">Anda terdaftar bertugas di <?= e($site['name']) ?> pada tanggal ini. Setelah disahkan, isi laporan terkunci dan angka otomatis (insiden, temuan, safe man-hours) dibekukan. Isian di atas ikut disimpan.</p>
  <div class="upl-form"><label><span>Password Anda</span><input type="password" name="password" autocomplete="current-password"></label>
    <?php if ($hasTotp): ?><label><span>Kode 2FA</span><input type="text" name="totp" inputmode="numeric" autocomplete="one-time-code" maxlength="8"></label><?php endif ?>
    <button class="btn primary" name="a" value="sign" type="submit" onclick="return confirm('Sahkan laporan ini? Isi akan terkunci.')">Sahkan laporan</button></div>
  <?php elseif ($perm['why']): ?><p class="muted" style="margin:10px 0 0"><?= e($perm['why']) ?></p><?php endif ?>
</div>
<?php elseif (!$final && $perm['why']): ?><div class="alert no-print" style="max-width:980px;margin:14px auto 0"><?= e($perm['why']) ?></div><?php endif ?>
</form>

<?php if ($perm['check']): ?>
<form method="post" class="card pad no-print upl-form" style="max-width:980px;margin:14px auto 0"><input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="s" value="<?= (int)$site['id'] ?>"><input type="hidden" name="d" value="<?= e($date) ?>"><input type="hidden" name="a" value="check">
  <b style="align-self:center">Periksa laporan (HSE Manager)</b>
  <label><span>Password</span><input type="password" name="password" autocomplete="current-password"></label>
  <?php if ($hasTotp): ?><label><span>Kode 2FA</span><input type="text" name="totp" inputmode="numeric" maxlength="8"></label><?php endif ?>
  <button class="btn primary">Tandai Diperiksa</button></form>
<?php endif ?>
<?php if ($perm['reopen']): ?>
<form method="post" class="card pad no-print upl-form" style="max-width:980px;margin:14px auto 0" onsubmit="return confirm('Tarik pengesahan? Laporan kembali ke Draft.')"><input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="s" value="<?= (int)$site['id'] ?>"><input type="hidden" name="d" value="<?= e($date) ?>"><input type="hidden" name="a" value="reopen">
  <label style="flex:1"><span>Alasan menarik pengesahan *</span><input type="text" name="reason" maxlength="250" required></label><button class="btn">Tarik pengesahan</button></form>
<?php endif ?>

<?php if ($edit): ?>
<script>
(function () {
  var t = document.getElementById('mp'); if (!t) return;
  function v(el) { return parseInt((el && el.value || '').replace(/\D/g, ''), 10) || 0; }
  function calc() {
    var P = 0, M = 0;
    t.querySelectorAll('tr.mprow').forEach(function (tr) {
      var q = tr.querySelectorAll('input.q'), n = v(q[0]) + v(q[1]) + v(q[2]), h = v(tr.querySelector('input.h'));
      tr.querySelector('.tot').textContent = n; tr.querySelector('.mh').textContent = (n * h).toLocaleString('id-ID');
      if (!tr.classList.contains('x')) P += n; M += n * h;
    });
    document.getElementById('gP').textContent = P; document.getElementById('gM').textContent = M.toLocaleString('id-ID');
    document.getElementById('gH').textContent = P ? (Math.round(M / P * 10) / 10) : 0;
  }
  t.addEventListener('input', calc);
  var add = document.getElementById('addrow');
  if (add) add.addEventListener('click', function () {
    var rows = t.querySelectorAll('tr.mprow:not(.x)'); if (rows.length >= 15) return;
    var c = rows[rows.length - 1].cloneNode(true);
    c.querySelectorAll('input').forEach(function (i) { i.value = ''; });
    rows[rows.length - 1].parentNode.insertBefore(c, t.querySelector('tr.mprow.x')); calc();
  });
})();
</script>
<?php endif ?>
<?php layout_bottom();
