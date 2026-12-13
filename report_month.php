<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/hooks.php';
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/records.php';
require_login();
rec_require_ready();

$e = (string)($_GET['e'] ?? 'incident');
$def = rec_def($e);
if (!$def) { $e = 'incident'; $def = rec_def($e); }
$ym = (string)($_GET['month'] ?? date('Y-m'));
if (!rec_valid_month($ym)) $ym = date('Y-m');
$label = rec_month_label($ym);

@ini_set('memory_limit', '512M');
$recs = [];
foreach (rec_month_ids($e, $ym) as $rid) { $r = rec_fetch($e, $rid); if ($r) $recs[] = $r; }
$stats = rec_month_stats($e, $recs);
$cnt = rec_counts($e);
$pdfUrl = 'report_month_pdf.php?e=' . $e . '&month=' . $ym;

layout_top('Rekap Bulanan · ' . $def['label'], $def['module']);
?>
<div class="print-only print-head">
  <div class="ph-brand"><?= brand_logo_html('ph') ?><div><b><?= e(mb_strtoupper(brand_company())) ?></b><span><?= e(brand()['system']) ?></span></div></div>
  <div class="ph-title"><span>REKAP BULANAN · <?= e(mb_strtoupper($def['label'])) ?></span><b><?= e($label) ?></b></div>
</div>

<div class="page-head">
  <div><p class="mono eyebrow"><?= e($def['eyebrow']) ?></p>
    <h1>Rekap Bulanan <?= e($label) ?></h1>
    <p class="muted"><?= count($recs) ?> <?= e(mb_strtolower($def['label'])) ?> pada periode ini, lengkap dengan foto.</p></div>
  <div class="head-acts">
    <a class="btn" href="module.php?m=<?= e($def['module']) ?>"><?= icon('back', 15) ?> Kembali</a>
    <button type="button" class="btn" onclick="window.print()"><?= icon('printer', 15) ?> Cetak</button>
    <a class="btn primary" href="<?= e($pdfUrl) ?>"><?= icon('download', 15) ?> Unduh PDF</a>
  </div>
</div>

<form method="get" class="card pad no-print upl-form" style="margin-bottom:14px">
  <label><span>Jenis laporan</span>
    <select name="e"><option value="incident"<?= $e === 'incident' ? ' selected' : '' ?>>Laporan Insiden</option><option value="investigation"<?= $e === 'investigation' ? ' selected' : '' ?>>Investigasi / RCA</option></select></label>
  <label><span>Bulan</span><input type="month" name="month" value="<?= e($ym) ?>" required></label>
  <button class="btn primary">Tampilkan</button>
</form>

<section class="card pad">
  <h3>Ringkasan</h3>
  <dl class="dl">
    <?php foreach ($stats['rows'] as $row): ?><div><dt><?= e($row[0]) ?></dt><dd><?= e($row[1]) ?></dd></div><?php endforeach ?>
    <?php foreach ($stats['lines'] as $row): ?><div><dt><?= e($row[0]) ?></dt><dd><?= e($row[1]) ?></dd></div><?php endforeach ?>
  </dl>
</section>

<section class="card">
  <div class="tbl-wrap"><table class="tbl">
    <thead><tr><th>#</th>
    <?php if ($e === 'incident'): ?><th>Nomor</th><th>Tanggal</th><th>Lokasi</th><th>Kategori</th><th>Keparahan</th><th>Status</th><th class="r">Foto</th>
    <?php else: ?><th>Kode</th><th>Insiden</th><th>Tanggal</th><th>Metode</th><th>Ketua Tim</th><th>Status</th><th class="r">Foto</th><?php endif ?>
    </tr></thead>
    <tbody>
    <?php if (!$recs): ?><tr><td colspan="8" class="empty">Tidak ada data pada <?= e($label) ?>.</td></tr><?php endif ?>
    <?php $no = 0; foreach ($recs as $r): $no++; $n = $cnt[(int)$r['id']] ?? 0; ?>
      <tr><td class="muted"><?= $no ?></td>
      <?php if ($e === 'incident'): ?>
        <td><a class="mono code" href="record_view.php?e=incident&id=<?= (int)$r['id'] ?>"><?= e($r['code']) ?></a></td><td><?= e(fdate($r['incident_date'])) ?></td><td><?= e($r['location']) ?></td><td><?= badge($r['category']) ?></td><td><?= badge($r['severity']) ?></td><td><?= badge($r['status']) ?></td>
      <?php else: ?>
        <td><a class="mono code" href="record_view.php?e=investigation&id=<?= (int)$r['id'] ?>"><?= e($r['code']) ?></a></td><td><?= e($r['inc_code'] ?: '—') ?></td><td><?= e(fdate($r['inv_date'])) ?></td><td><?= e($r['method'] ?: '—') ?></td><td><?= e($r['lead_name'] ?: '—') ?></td><td><?= badge($r['status']) ?></td>
      <?php endif ?>
      <td class="r"><?= $n ? $n : '<span class="muted">0</span>' ?></td></tr>
    <?php endforeach ?>
    </tbody></table></div>
</section>

<?php foreach ($recs as $r): ?>
<section class="card pad rec-block">
  <h3><span class="mono code"><?= e($r['code']) ?></span> <span class="muted" style="font-weight:500;font-size:13px"><?= e(rec_title($e, $r)) ?></span>
    <a class="no-print" style="font-size:12px;font-weight:500;margin-left:10px" href="record_view.php?e=<?= e($e) ?>&id=<?= (int)$r['id'] ?>">Buka →</a></h3>
  <?php rec_html_record($e, $r); ?>
</section>
<?php endforeach ?>

<div class="print-only print-sign">
  <?php foreach ([['Disusun oleh', 'Petugas HSE'], ['Diperiksa', 'Supervisor / HSE'], ['Disetujui', 'HSE Manager']] as $b): ?>
    <div><b><?= e(mb_strtoupper($b[0])) ?></b><span>Tanggal : ...... / ...... / ..........</span><i></i><em>(................................)</em></div>
  <?php endforeach ?>
</div>
<p class="print-only print-foot">Dicetak oleh <?= e(user()['name']) ?> · <?= e(fdate(date('Y-m-d')) . ' ' . date('H.i')) ?> · <?= e(brand_company()) ?> · QHSES ERP</p>
<?php layout_bottom();
