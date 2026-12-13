<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/hooks.php';
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/hse_report.php';
require_once __DIR__ . '/includes/hse_mandat.php';
require_once __DIR__ . '/includes/hse_daily.php';
require_login();
if (!menu_can('hse_report') && !hse_is_mandatee()) menu_require('hse_report');   // Officer bermandat tetap boleh membuka

@ini_set('memory_limit', '256M');
$type = (string)($_GET['t'] ?? 'daily');
$val = (string)($_GET['d'] ?? ($type === 'monthly' ? date('Y-m') : date('Y-m-d')));
[$from, $to, $label, $type, $val] = hse_period($type, $val);
$mOk = hse_mandat_ensure_schema();
$sites = $mOk ? hse_sites(true) : [];
$siteId = (int)($_GET['s'] ?? 0); $site = $siteId ? hse_site($siteId) : null;
if ($site && $site['status'] !== 'Aktif') $site = null;
$siteId = $site ? (int)$site['id'] : 0;
$duty = $site ? hse_on_duty($siteId, $from, $to) : [];
$utama = array_values(array_filter($duty, fn($m) => $m['duty'] === 'Utama'));
$D = hse_report_data($from, $to, $type, $site);
$roll = $mOk && $type !== 'daily' ? hse_daily_rollup($from, $to, $site) : null;
$K = hse_kpis($D);
$titles = ['daily' => 'Laporan HSE Harian', 'weekly' => 'Laporan HSE Mingguan', 'monthly' => 'Laporan HSE Bulanan'];
$title = $titles[$type];

// ---- ekspor CSV ringkasan
if (isset($_GET['csv'])) {
    audit_log('export', 'hse_report', null, null, 'Unduh CSV ' . $title . ' ' . $label . ($site ? ' · ' . $site['name'] : ''));
    while (ob_get_level()) ob_end_clean();
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="HSE_' . $type . '_' . $from . ($from !== $to ? '_' . $to : '') . '.csv"');
    $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF");
    $safe = fn($v) => is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v;   // cegah formula injection di Excel
    fputcsv($o, [$title, $label]); fputcsv($o, ['Site', $site ? $site['name'] : 'Semua site']); fputcsv($o, ['HSE Officer bertugas', $duty ? implode('; ', array_map(fn($m) => $m['name'] . ' (' . $m['duty'] . ')', $duty)) : '-']); fputcsv($o, []);
    fputcsv($o, ['Indikator', 'Nilai', 'Keterangan']);
    foreach ($K as $k) fputcsv($o, [$k[0], $k[1] ?? 'n/a', $k[2]]);
    if (empty($D['incident']['err'])) { fputcsv($o, []); fputcsv($o, ['Insiden']); fputcsv($o, ['Nomor', 'Tanggal', 'Lokasi', 'Kategori', 'Keparahan', 'Hari Hilang', 'Status']);
        foreach ($D['incident']['rows'] as $r) fputcsv($o, array_map($safe, [$r['code'], $r['incident_date'], $r['location'], $r['category'], $r['severity'], $r['lost_days'], $r['status']])); }
    if (empty($D['ptw']['err'])) { fputcsv($o, []); fputcsv($o, ['PTW']); fputcsv($o, ['Nomor', 'Jenis', 'Lokasi', 'Mulai', 'Selesai', 'Status']);
        foreach ($D['ptw']['rows'] as $r) fputcsv($o, array_map($safe, [$r['code'], $r['work_type'], $r['location'], $r['start_date'], $r['end_date'], $r['status']])); }
    fclose($o); exit;
}

function hse_tbl(array $head, array $rows, string $empty = 'Tidak ada data pada periode ini.'): void
{
    if (!$rows) { echo '<p class="muted" style="padding:10px 0">' . e($empty) . '</p>'; return; }
    echo '<div class="tbl-wrap"><table class="tbl"><thead><tr>';
    foreach ($head as $h) echo '<th>' . e($h) . '</th>';
    echo '</tr></thead><tbody>';
    foreach ($rows as $r) { echo '<tr>'; foreach ($r as $c) echo '<td>' . e((string)$c) . '</td>'; echo '</tr>'; }
    echo '</tbody></table></div>';
}
function hse_dist(array $a): string
{
    if (!$a) return '<span class="muted">-</span>';
    $o = []; arsort($a); foreach ($a as $k => $v) $o[] = e($k) . ' <b>' . (int)$v . '</b>';
    return implode(' · ', $o);
}
function hse_err(array $s): bool { if (isset($s['err'])) { echo '<p class="muted">' . e($s['err']) . '</p>'; return true; } return false; }

layout_top($title, 'hse_report');
?>
<div class="print-only print-head">
  <div class="ph-brand"><?= brand_logo_html('ph') ?><div><b><?= e(mb_strtoupper(brand_company())) ?></b><span><?= e(brand()['system']) ?></span></div></div>
  <div class="ph-title"><span><?= e(mb_strtoupper($title)) ?></span><b><?= e($label) ?></b><?php if ($site): ?><span>SITE: <?= e(mb_strtoupper($site['name'])) ?></span><?php endif ?></div>
</div>

<div class="page-head no-print">
  <div><p class="mono eyebrow">LAPORAN HSE</p><h1><?= e($title) ?></h1>
    <p class="muted">Periode <?= e($label) ?>. Seluruh angka diambil otomatis dari modul yang sudah ada; tidak perlu input ulang.</p></div>
  <div class="head-acts">
    <button type="button" class="btn" onclick="window.print()"><?= icon('printer', 15) ?> Cetak / PDF</button>
    <a class="btn primary" href="?t=<?= e($type) ?>&amp;d=<?= e($val) ?>&amp;s=<?= $siteId ?>&amp;csv=1"><?= icon('download', 15) ?> CSV</a>
  </div>
</div>

<form method="get" class="card pad no-print upl-form" style="margin-bottom:14px">
  <label><span>Jenis laporan</span>
    <select name="t" onchange="var f=this.form,i=f.d;i.type=this.value==='monthly'?'month':'date';i.value=this.value==='monthly'?'<?= e(date('Y-m')) ?>':'<?= e(date('Y-m-d')) ?>'">
      <?php foreach (['daily' => 'Harian', 'weekly' => 'Mingguan', 'monthly' => 'Bulanan'] as $k => $v): ?><option value="<?= $k ?>"<?= $type === $k ? ' selected' : '' ?>><?= $v ?></option><?php endforeach ?></select></label>
  <label><span><?= $type === 'monthly' ? 'Bulan' : ($type === 'weekly' ? 'Tanggal dalam minggu' : 'Tanggal') ?></span><input type="<?= $type === 'monthly' ? 'month' : 'date' ?>" name="d" value="<?= e($val) ?>" required></label>
  <label><span>Site / lokasi</span><select name="s"><option value="0">Semua site</option><?php foreach ($sites as $st): ?><option value="<?= (int)$st['id'] ?>"<?= $siteId === (int)$st['id'] ? ' selected' : '' ?>><?= e($st['name']) ?></option><?php endforeach ?></select></label>
  <button class="btn primary">Tampilkan</button>
</form>

<?php if ($site): ?>
<section class="card pad" style="margin-bottom:14px">
  <h3>Site <?= e($site['name']) ?> · HSE Officer bertugas</h3>
  <?php if ($duty): ?>
  <dl class="dl"><?php foreach ($duty as $m): ?><div><dt><?= e($m['duty']) ?></dt><dd><?= e($m['name']) ?> <span class="muted">· <?= e((string)$m['position']) ?> · mandat <?= e(fdate($m['start_date'])) ?><?= $m['end_date'] ? ' s.d. ' . e(fdate($m['end_date'])) : '' ?></span></dd></div><?php endforeach ?></dl>
  <?php endif ?>
  <?php if ($type === 'daily'): ?><p style="margin:8px 0 0"><a class="btn sm" href="hse_daily.php?s=<?= $siteId ?>&amp;d=<?= e($val) ?>">Buka Formulir HSE Harian site ini</a></p><?php endif ?>
  <?php if (!$utama): ?><div class="alert red" style="margin:8px 0 0">Belum ada HSE Officer <b>Utama</b> yang dimandatkan untuk site ini pada periode ini. Laporan belum punya penanggung jawab.<?php if (hse_mandat_can_manage()): ?> <a href="hse_mandat.php">Beri mandat</a>.<?php else: ?> Hubungi HSE Manager.<?php endif ?></div><?php endif ?>
  <p class="muted" style="font-size:12px;margin:8px 0 0">Insiden, PTW, dan inspeksi disaring dari kolom lokasi yang memuat kata kunci site (<?= e(implode(', ', hse_site_keywords($site))) ?>). CAPA, temuan, tamu, pelatihan, simulasi, limbah, dan jam kerja disaring berdasarkan kolom <b>Site</b> pada datanya; data yang belum diberi Site tidak ikut dihitung.</p>
</section>
<?php elseif ($sites): ?>
<p class="muted no-print" style="margin:-6px 0 14px">Menampilkan semua site. Pilih site untuk menyaring data dan melihat HSE Officer yang bertugas.</p>
<?php endif ?>

<div class="kpis">
  <?php foreach ($K as $k): ?>
  <div class="kpi"><p><?= e($k[0]) ?></p><div><b><?= $k[1] === null ? '–' : e((string)$k[1]) ?></b><small<?= $k[3] ? ' class="red"' : '' ?>><?= e($k[2]) ?></small></div></div>
  <?php endforeach ?>
</div>

<?php if ($roll): ?>
<section class="card pad" style="margin-bottom:14px"><h3>Rekap Formulir HSE Harian<?= $site ? ' · ' . e($site['name']) : '' ?></h3>
  <dl class="dl">
    <div><dt>Laporan harian disahkan</dt><dd><?= (int)$roll['signed'] ?> dari <?= (int)$roll['expected'] ?> yang seharusnya<?= $roll['draft'] ? ' (' . (int)$roll['draft'] . ' masih Draft)' : '' ?></dd></div>
    <div><dt>Total man-hours (laporan harian)</dt><dd><?= number_format($roll['man_hours'], 0, ',', '.') ?> jam</dd></div>
    <div><dt>Total hari-orang</dt><dd><?= number_format($roll['person_days'], 0, ',', '.') ?></dd></div>
  </dl>
  <?php if ($roll['expected'] > $roll['signed']): ?><p class="muted" style="margin:6px 0 0">Laporan harian yang belum dibuat atau belum disahkan membuat angka man-hours di atas lebih kecil dari kenyataan.</p><?php endif ?>
</section>
<?php endif ?>

<?php $S = $D['stats']; if (empty($S['err'])): ?>
<section class="card pad" style="margin-bottom:14px">
  <h3>Indikator Kinerja K3 (<?= e(hse_month_label($S['period'])) ?>)</h3>
  <?php if ($S['man_hours']): ?>
  <dl class="dl">
    <div><dt>Jam kerja</dt><dd><?= number_format($S['man_hours'], 0, ',', '.') ?> jam<?= $S['workers'] ? ' · ' . (int)$S['workers'] . ' pekerja' : '' ?></dd></div>
    <div><dt>LTI bulan ini</dt><dd><?= (int)$S['lti'] ?></dd></div>
    <div><dt>LTIFR (per 1 juta jam)</dt><dd><?= e((string)$S['ltifr']) ?></dd></div>
    <div><dt>Severity rate (per 1 juta jam)</dt><dd><?= e((string)$S['sr']) ?></dd></div>
  </dl>
  <?php else: ?><p class="muted">Jam kerja bulan ini belum diisi di <a href="module.php?m=manhours">Jam Kerja</a>, sehingga LTIFR belum bisa dihitung.</p><?php endif ?>
</section>
<?php endif ?>

<section class="card pad" style="margin-bottom:14px"><h3>1. Insiden &amp; Near Miss</h3>
<?php $s = $D['incident']; if (!hse_err($s)): ?>
  <dl class="dl">
    <div><dt>Jumlah laporan</dt><dd><?= (int)$s['total'] ?> <span class="muted">(periode sebelumnya <?= (int)$s['prev'] ?>)</span></dd></div>
    <div><dt>Per kategori</dt><dd><?= hse_dist($s['cat']) ?></dd></div>
    <div><dt>Per keparahan</dt><dd><?= hse_dist($s['sev']) ?></dd></div>
    <div><dt>Hari kerja hilang</dt><dd><?= (int)$s['lost_days'] ?> (<?= (int)$s['lti'] ?> kasus LTI)</dd></div>
    <div><dt>Insiden masih terbuka (semua periode)</dt><dd><?= (int)$s['open_all'] ?></dd></div>
  </dl>
  <?php hse_tbl(['Nomor', 'Tanggal', 'Lokasi', 'Kategori', 'Keparahan', 'Status', 'Uraian'], array_map(fn($r) => [$r['code'], $r['incident_date'], $r['location'], $r['category'], $r['severity'], $r['status'], mb_strimwidth((string)$r['description'], 0, 90, '…')], $s['rows'])) ?>
<?php endif ?></section>

<section class="card pad" style="margin-bottom:14px"><h3>2. Izin Kerja (PTW)</h3>
<?php $s = $D['ptw']; if (!hse_err($s)): ?>
  <dl class="dl">
    <div><dt>PTW berlaku pada periode</dt><dd><?= (int)$s['total'] ?> (<?= (int)$s['started'] ?> mulai di periode ini)</dd></div>
    <div><dt>Per jenis pekerjaan</dt><dd><?= hse_dist($s['type']) ?></dd></div>
    <div><dt>Per status</dt><dd><?= hse_dist($s['status']) ?></dd></div>
    <div><dt>Uji gas tercatat</dt><dd><?= (int)$s['gas_tests'] ?></dd></div>
  </dl>
  <?php hse_tbl(['Nomor', 'Jenis', 'Lokasi', 'Pemohon', 'Mulai', 'Selesai', 'Status'], array_map(fn($r) => [$r['code'], $r['work_type'], $r['location'], $r['requester'], $r['start_date'], $r['end_date'], $r['status']], $s['rows'])) ?>
<?php endif ?></section>

<section class="card pad" style="margin-bottom:14px"><h3>3. Inspeksi</h3>
<?php $s = $D['inspection']; if (!hse_err($s)): ?>
  <dl class="dl">
    <div><dt>Inspeksi area</dt><dd><?= (int)$s['total'] ?> · skor rata-rata <?= $s['avg'] === null ? '-' : e((string)$s['avg']) ?></dd></div>
    <div><dt>Inspeksi aset</dt><dd><?= (int)$s['asset']['total'] ?> (<?= (int)$s['asset']['fail'] ?> tidak lolos)</dd></div>
  </dl>
  <?php hse_tbl(['Nomor', 'Tanggal', 'Jenis', 'Lokasi', 'Skor', 'Status'], array_map(fn($r) => [$r['code'], $r['inspect_date'], $r['type'], $r['location'], $r['score'], $r['status']], $s['rows'])) ?>
  <?php if ($s['asset_rows']) hse_tbl(['Inspeksi Aset', 'Tanggal', 'Aset', 'Checklist', 'Hasil'], array_map(fn($r) => [$r['code'], $r['inspect_date'], $r['asset'], $r['template_name'], $r['result']], $s['asset_rows'])) ?>
<?php endif ?></section>

<section class="card pad" style="margin-bottom:14px"><h3>4. Temuan &amp; CAPA</h3>
<?php $s = $D['capa']; if (!hse_err($s)): ?>
  <dl class="dl">
    <div><dt>CAPA baru / diselesaikan</dt><dd><?= (int)$s['opened'] ?> / <?= (int)$s['done'] ?></dd></div>
    <div><dt>CAPA masih terbuka</dt><dd><?= (int)$s['open_all'] ?></dd></div>
    <div><dt>Temuan audit baru / masih terbuka / terlambat</dt><dd><?= (int)$s['finding']['opened'] ?> / <?= (int)$s['finding']['open_all'] ?> / <?= (int)$s['finding']['overdue'] ?></dd></div>
  </dl>
  <h4 style="margin:12px 0 4px">CAPA lewat tenggat</h4>
  <?php hse_tbl(['Nomor', 'Tindakan', 'PIC', 'Tenggat', 'Status'], array_map(fn($r) => [$r['code'], mb_strimwidth((string)$r['action'], 0, 90, '…'), $r['pic'], $r['due_date'], $r['status']], $s['overdue_rows']), 'Tidak ada CAPA yang lewat tenggat.') ?>
<?php endif ?></section>

<section class="card pad" style="margin-bottom:14px"><h3>5. Tamu, Kontraktor &amp; Induksi</h3>
<?php $s = $D['visit']; if (!hse_err($s)): ?>
  <dl class="dl">
    <div><dt>Kunjungan</dt><dd><?= (int)$s['total'] ?> (<?= (int)$s['inducted'] ?> sudah induksi, <?= (int)$s['no_induction'] ?> belum)</dd></div>
    <div><dt>Sedang di lokasi sekarang</dt><dd><?= (int)$s['on_site'] ?></dd></div>
  </dl>
  <?php hse_tbl(['Nama', 'Perusahaan', 'Keperluan', 'Area', 'Tanggal', 'Induksi'], array_map(fn($r) => [$r['visitor_name'], $r['company'], $r['purpose'], $r['area_risk'], $r['visit_date'], $r['induction_status']], $s['rows'])) ?>
<?php endif ?></section>

<section class="card pad" style="margin-bottom:14px"><h3>6. Pelatihan, Simulasi Darurat &amp; Limbah</h3>
<?php $t = $D['training']; $dr = $D['drill']; $w = $D['waste']; ?>
  <h4 style="margin:0 0 4px">Pelatihan</h4>
  <?php if (!hse_err($t)): ?><p><?= (int)$t['total'] ?> catatan peserta. <?= $t['by'] ? hse_dist(array_slice($t['by'], 0, 6, true)) : '' ?></p><?php endif ?>
  <h4 style="margin:12px 0 4px">Simulasi darurat</h4>
  <?php if (!hse_err($dr)) hse_tbl(['Tanggal', 'Jenis', 'Peserta', 'Waktu respons (mnt)', 'Hasil'], array_map(fn($r) => [$r['drill_date'], $r['drill_type'], $r['participants'], $r['response_time'], $r['result']], $dr['rows'])) ?>
  <h4 style="margin:12px 0 4px">Limbah dihasilkan</h4>
  <?php if (!hse_err($w)) hse_tbl(['Kategori', 'Satuan', 'Jumlah', 'Entri'], array_map(fn($r) => [$r['category'], $r['unit'], rtrim(rtrim(number_format((float)$r['q'], 2, ',', '.'), '0'), ','), $r['n']], $w['rows'])) ?>
</section>

<section class="card pad print-only" style="margin-top:24px">
  <table class="tbl"><tr><th>Disusun oleh</th><th>Diperiksa</th><th>Disetujui</th></tr><tr><td style="height:70px"><?= e($utama ? $utama[0]['name'] . ' (HSE Officer)' : user()['name']) ?></td><td></td><td></td></tr></table>
  <p class="muted" style="margin-top:8px;font-size:11px">Dicetak <?= e(date('d-m-Y H:i')) ?> WIB dari <?= e(brand()['system']) ?>.</p>
</section>
<?php layout_bottom();
