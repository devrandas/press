<?php
// Lembar cetak / simpan PDF PTW Kontraktor (lewat cetak peramban).
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';
require_login();
menu_require('ptw2');
if (!ptw2_ready()) { http_response_code(500); exit('Tabel PTW Kontraktor belum ada.'); }
$p = ptw2_permit((int)($_GET['id'] ?? 0));
if (!$p) { http_response_code(404); exit('Izin tidak ditemukan.'); }
layout_top('Cetak PTW Kontraktor ' . $p['code'], 'ptw2');
?>
<div class="print-only print-head">
  <div class="ph-brand"><?= brand_logo_html('ph') ?><div><b><?= e(mb_strtoupper(brand_company())) ?></b><span><?= e(brand()['system']) ?></span></div></div>
  <div class="ph-title"><span>IZIN KERJA (PTW) TIPE 2 · KONTRAKTOR</span><b><?= e($p['code']) ?></b></div>
</div>
<div class="page-head"><div><p class="mono eyebrow">IZIN KERJA TIPE 2</p><h1><?= e($p['code']) ?></h1></div>
  <div class="head-acts"><a class="btn" href="ptw2_view.php?id=<?= (int)$p['id'] ?>"><?= icon('back', 15) ?> Kembali</a><button class="btn primary" type="button" onclick="window.print()"><?= icon('printer', 15) ?> Cetak / Simpan PDF</button></div></div>
<section class="card pad"><?php ptw2_detail_html($p, fn(int $pid): string => 'ptw2_foto.php?id=' . $pid); ?></section>
<p class="muted" style="font-size:12px">Dicetak <?= e(ptw2_dt(date('Y-m-d H:i:s'))) ?> oleh <?= e((string)(user()['name'] ?? '')) ?>. Keabsahan izin diperiksa lewat tautan verifikasi di atas, bukan dari lembar cetak ini.</p>
<?php layout_bottom();
