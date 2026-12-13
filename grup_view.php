<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/hooks.php';
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/grup.php';
require_login();

$e = (string)($_GET['e'] ?? '');
$def = grp_def($e);
if (!$def) { http_response_code(404); exit('Jenis dokumen tidak dikenal.'); }
menu_require($def['module']);   // Akses Menu User
$id = (int)($_GET['id'] ?? 0);
$r = grp_fetch($e, $id);
if (!$r) { http_response_code(404); exit('Data tidak ditemukan.'); }
$listUrl = 'module.php?m=' . $def['module'];
$st = grp_state($e, $r);
$groups = grp_rows($e, $r);
$canEdit = module_can_write($e) && row_can_edit($e, $r);
$q = 'e=' . urlencode($e) . '&id=' . $id;

layout_top($def['label'], $def['module']);
?>
<div class="print-only print-head">
  <div class="ph-brand"><?= brand_logo_html('ph') ?><div><b><?= e(mb_strtoupper(brand_company())) ?></b><span><?= e(brand()['system']) ?></span></div></div>
  <div class="ph-title"><span><?= e($def['print']) ?></span><b><?= e($r['code']) ?></b></div>
</div>

<div class="page-head">
  <div><p class="mono eyebrow"><?= e($def['eyebrow']) ?></p>
    <h1><?= e($r['code']) ?></h1>
    <p class="muted"><?= e(mb_strimwidth(grp_title($e, $r), 0, 110, '…')) ?></p></div>
  <div class="head-acts">
    <a class="btn" href="<?= e($listUrl) ?>"><?= icon('back', 15) ?> Kembali</a>
    <?php if ($canEdit): ?><a class="btn" href="module.php?m=<?= e($e) ?>&a=edit&id=<?= $id ?>"><?= icon('edit', 15) ?> Ubah</a><?php endif ?>
    <button type="button" class="btn" onclick="window.print()"><?= icon('printer', 15) ?> Cetak</button>
    <a class="btn" href="grup_export.php?<?= $q ?>&f=doc"><?= icon('download', 15) ?> Word</a>
    <a class="btn" href="grup_export.php?<?= $q ?>&f=xls"><?= icon('download', 15) ?> Excel</a>
    <a class="btn primary" href="grup_pdf.php?<?= $q ?>"><?= icon('download', 15) ?> Unduh PDF</a>
  </div>
</div>

<div class="ptw-state <?= e($st[2]) ?>"><span class="dot-s"></span><b><?= e($st[0]) ?></b><span><?= e(grp_title($e, $r)) ?></span></div>

<?php if ($e === 'hira' && ($adv = hira_advice($r, $groups))): ?>
<div class="alert amber-note"><b>Catatan hierarki &amp; residual (ISO 45001 8.1.2)</b><ul style="margin:6px 0 0;padding-left:18px"><?php foreach ($adv as $a): ?><li><?= e($a) ?></li><?php endforeach ?></ul></div>
<?php endif ?>
<section class="card pad">
  <h3>Informasi</h3>
  <dl class="dl">
    <?php foreach (grp_info($e, $r) as $row): ?>
      <div><dt><?= e($row[0]) ?></dt><dd><?= $row[0] === 'Status' ? badge($row[1]) : e($row[1]) ?></dd></div>
    <?php endforeach ?>
  </dl>
</section>

<section class="card pad">
  <h3><?= e($def['section']) ?> <span class="muted pcount-h"><?= count($groups) ?> kelompok</span></h3>
  <?php grp_html_table($e, $groups); ?>
</section>

<div class="print-only print-sign">
  <?php foreach (grp_signers($e, $r) as $b): ?>
    <div><b><?= e(mb_strtoupper($b[0])) ?></b><span>Tanggal : ...... / ...... / ..........</span><i></i><em><?= e($b[1] !== '' ? $b[1] : '(................................)') ?></em></div>
  <?php endforeach ?>
</div>
<p class="print-only print-foot">Dicetak oleh <?= e(user()['name']) ?> · <?= e(fdate(date('Y-m-d')) . ' ' . date('H.i')) ?> · <?= e(brand_company()) ?> · QHSES ERP</p>
<?php layout_bottom();
