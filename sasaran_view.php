<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/hooks.php';
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/laporan.php';
require_login();
menu_require('objectives');   // Akses Menu User
if (!sasaran_ready()) { http_response_code(500); exit('Tabel modul Sasaran belum ada. Jalankan migrate_sasaran.sql.'); }

$id = (int)($_GET['id'] ?? 0);
$s = db()->prepare('SELECT o.*, e.name AS owner_name, d.name AS dept_name FROM objectives o
    LEFT JOIN employees e ON e.id = o.owner_id AND e.deleted_at IS NULL LEFT JOIN departments d ON d.id = o.department_id AND d.deleted_at IS NULL
    WHERE o.id = ? AND o.deleted_at IS NULL');
$s->execute([$id]);
$o = $s->fetch();
if (!$o) { http_response_code(404); exit('Sasaran tidak ditemukan.'); }

$yr = (int)$o['obj_year'];
$sc = sasaran_scorecard($yr);
$row = null; foreach ($sc['rows'] as $r) if ((int)$r['id'] === $id) $row = $r;
$metric = sasaran_metric_by_label($o['metric']);

$pr = db()->prepare('SELECT id, period, actual, notes FROM objective_progress WHERE deleted_at IS NULL AND objective_id = ? ORDER BY period DESC, id DESC');
$pr->execute([$id]);
$progress = $pr->fetchAll();

// tren: otomatis = kumulatif s.d. akhir tiap bulan; manual = nilai yang diinput
$labels = []; $vals = [];
if ($metric && $metric['kind'] !== 'snap') {
    foreach (sasaran_trend($metric, $yr) as $m => $v) if ($v !== null) { $labels[] = BULAN[$m]; $vals[] = $v; }
} else {
    foreach (array_reverse($progress) as $p) { $labels[] = BULAN[(int)substr($p['period'], 5, 2)]; $vals[] = (float)$p['actual']; }
}
$series = [];
if ($vals) { $series['Capaian'] = $vals; if ($o['target'] !== null) $series['Target'] = array_fill(0, count($vals), (float)$o['target']); }

layout_top('Sasaran ' . $o['code'], 'objectives');
?>
<div class="page-head">
  <div><p class="mono eyebrow"><?= e($o['code']) ?> · SASARAN <?= $yr ?></p><h1><?= e($o['title']) ?></h1>
    <p class="muted"><?= e($o['category']) ?><?= $o['standard'] ? ' · ' . e($o['standard']) : '' ?></p></div>
  <div class="head-acts">
    <a class="btn" href="sasaran_capaian.php?y=<?= $yr ?>"><?= icon('back', 15) ?> Papan Capaian</a>
    <?php if (can_write()): ?><a class="btn" href="module.php?m=objectives&a=edit&id=<?= $id ?>"><?= icon('edit', 15) ?> Ubah</a><a class="btn primary" href="module.php?m=objective_progress&a=new"><?= icon('plus', 15) ?> Tambah Capaian</a><?php endif ?>
  </div>
</div>
<?php if ($row): $tone = LAP_TONE_CLASS[$row['status']] ?? 'gray'; ?>
<div class="kpis">
  <div class="kpi"><span class="ki teal"><?= icon('target', 20) ?></span><p>Target</p><div><b><?= e(lap_target($row)) ?></b><small><?= $row['dir'] === 'low' ? 'lebih rendah lebih baik' : 'lebih tinggi lebih baik' ?></small></div></div>
  <div class="kpi"><span class="ki blue"><?= icon('activity', 20) ?></span><p>Capaian</p><div><b><?= e(lap_value($row['actual'], $row)) ?></b><small><?= e($row['source']) ?> · s.d. <?= e(fdate($sc['asOf'])) ?></small></div></div>
  <div class="kpi"><span class="ki amber"><?= icon('history', 20) ?></span><p>Tahun Lalu</p><div><b><?= e(lap_value($row['prior'], $row)) ?></b><small><?= $yr - 1 ?></small></div></div>
  <div class="kpi"><span class="ki red"><?= icon('check', 20) ?></span><p>Status</p><div><b style="font-size:20px"><?= badge($row['status']) ?></b><small><?= (int)($row['pct'] ?? 0) ?>% dari target</small></div></div>
</div>
<?php else: ?><div class="alert amber-note">Sasaran ini berstatus <?= e($o['status']) ?> sehingga tidak dihitung pada papan capaian.</div><?php endif ?>
<div class="g2 wide-left">
  <section class="card pad"><p class="mono eyebrow">TREN</p><h3><?= $metric && $metric['kind'] !== 'snap' ? 'Capaian kumulatif per bulan' : 'Capaian per periode' ?></h3>
    <?php if ($series): ?><div class="legend inline"><span><i style="background:#0f766e"></i>Capaian</span><span><i style="background:#c98324"></i>Target</span></div><?= chart_area($labels, $series, ['#0f766e', '#c98324']) ?>
    <?php else: ?><p class="muted">Belum ada data untuk digambar. <?= $metric && $metric['kind'] === 'snap' ? 'Indikator ini adalah kondisi saat ini; isi capaian manual per bulan untuk melihat tren.' : '' ?></p><?php endif ?></section>
  <section class="card pad"><p class="mono eyebrow">RINCIAN</p><h3>Informasi sasaran</h3><dl class="dl">
    <div><dt>Indikator</dt><dd><?= e($o['metric'] ?: '—') ?><?php if ($metric): ?><small><?= e($metric['desc']) ?></small><?php endif ?></dd></div>
    <div><dt>Penanggung jawab</dt><dd><?= e($o['owner_name'] ?: '—') ?><small><?= e($o['dept_name'] ?: '') ?></small></dd></div>
    <div><dt>Status sasaran</dt><dd><?= badge($o['status']) ?></dd></div>
    <?php if ($o['notes']): ?><div><dt>Catatan</dt><dd style="white-space:pre-wrap"><?= e($o['notes']) ?></dd></div><?php endif ?></dl></section>
</div>
<section class="card pad"><p class="mono eyebrow">PROGRAM</p><h3>Rencana aksi untuk mencapai sasaran</h3>
  <?php if (trim((string)$o['program']) !== ''): ?><p style="white-space:pre-wrap;margin:0"><?= e($o['program']) ?></p>
  <?php else: ?><p class="muted">Belum diisi. Isi apa yang akan dilakukan, sumber daya, penanggung jawab, jadwal, dan cara evaluasi (klausul 6.2.2).</p><?php endif ?></section>
<section class="card"><div class="pad" style="padding-bottom:0"><p class="mono eyebrow">CAPAIAN MANUAL</p><h3>Riwayat input capaian</h3>
  <?php if ($metric && $metric['kind'] !== 'snap'): ?><p class="muted">Indikator ini dihitung otomatis. Capaian manual hanya dipakai bila data otomatis tidak tersedia.</p><?php endif ?></div>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Periode</th><th class="r">Capaian</th><th>Catatan</th></tr></thead><tbody>
  <?php if (!$progress): ?><tr><td colspan="3" class="empty">Belum ada capaian manual.</td></tr><?php endif ?>
  <?php foreach ($progress as $p): ?><tr><td><?= e(BULAN_PANJANG[(int)substr($p['period'], 5, 2)] . ' ' . substr($p['period'], 0, 4)) ?></td><td class="r"><b><?= e(sasaran_fmt((float)$p['actual'], (string)$o['unit'])) ?></b></td><td><?= e($p['notes'] ?: '—') ?></td></tr><?php endforeach ?></tbody></table></div></section>
<?php layout_bottom();
