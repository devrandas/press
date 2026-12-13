<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';
require_login();
menu_require('limbah');   // Akses Menu User
if (!lb3_ready()) { http_response_code(500); exit('Tabel modul Limbah B3 belum ada. Jalankan migrate_limbah.sql.'); }

$canW = can_write();
$st = lb3_stats(); $ov = lb3_overview();

layout_top('Papan Limbah B3', 'limbah');
$fl = flash();
if ($fl): ?><div class="alert <?= $fl[1] === 'ok' ? 'green' : 'red' ?>"><?= e($fl[0]) ?></div><?php endif ?>
<div class="page-head">
  <div><p class="mono eyebrow">LIMBAH B3</p><h1>Papan Limbah B3</h1>
    <p class="muted">Pengelolaan limbah B3 sebagai penghasil (PP 22/2021; Permen LHK 6/2021): stok di TPS, batas simpan, izin pihak ketiga, logbook, neraca, dan pelaporan SIMPEL. Batas simpan: 90 hari (≥ 50 kg/hari), 180 hari (kategori 1, &lt; 50 kg/hari), 365 hari (kategori 2, &lt; 50 kg/hari, atau sumber spesifik khusus). Verifikasi ketentuan terbaru dengan DLH setempat.</p></div>
  <div class="head-acts">
    <a class="btn" href="limbah_logbook.php"><?= icon('book', 15) ?> Logbook</a>
    <a class="btn" href="limbah_neraca.php"><?= icon('chart', 15) ?> Neraca</a>
    <a class="btn" href="limbah_simpel.php"><?= icon('clipboard', 15) ?> Paket SIMPEL</a>
    <?php if ($canW): ?><a class="btn" href="module.php?m=lb3_shipments&amp;a=new"><?= icon('package', 15) ?> Catat Penyerahan</a>
    <a class="btn primary" href="module.php?m=lb3_entries&amp;a=new"><?= icon('plus', 16) ?> Limbah Masuk TPS</a><?php endif ?>
  </div>
</div>

<div class="kpis">
  <a class="kpi" href="#stok"><p>Stok di TPS</p><div><b><?= e(lb3_qty($st['stock_kg'])) ?></b><small>kg · <?= e(lb3_qty($st['in_month'])) ?> kg masuk / <?= e(lb3_qty($st['out_month'])) ?> kg keluar bulan ini</small></div></a>
  <a class="kpi" href="#batas"><p>Melebihi Batas Simpan</p><div><b><?= $st['over'] ?></b><small class="<?= $st['over'] ? 'red' : '' ?>"><?= e(lb3_qty($st['over_kg'])) ?> kg belum terkelola</small></div></a>
  <a class="kpi" href="#batas"><p>Mendekati Batas Simpan</p><div><b><?= $st['near'] ?></b><small>≤ <?= (int)$st['warn_days'] ?> hari lagi</small></div></a>
  <a class="kpi" href="#izin"><p>Izin Pihak Bermasalah</p><div><b><?= $st['permit_bad'] + $st['permit_none'] ?></b><small class="<?= ($st['permit_bad'] + $st['permit_none']) ? 'red' : '' ?>"><?= $st['permit_bad'] ?> kedaluwarsa · <?= $st['permit_none'] ?> tanpa izin · <?= $st['permit_soon'] ?> segera berakhir</small></div></a>
</div>
<?php if ($st['integrity']): ?><div class="alert red">Ada <?= $st['integrity'] ?> kode limbah dengan penyerahan melebihi stok tercatat. Lengkapi entri Masuk TPS yang belum dicatat (lihat Logbook).</div><?php endif ?>
<?php if ($st['rpt_missing']): ?><div class="alert amber-note">Laporan SIMPEL <?= e($st['rpt_period']) ?> belum berstatus Terkirim. <a class="lnk" href="limbah_simpel.php">Buka Paket Pelaporan SIMPEL</a>.</div><?php endif ?>

<section class="card pad" id="batas" style="margin-top:16px">
  <p class="mono eyebrow">BATAS SIMPAN</p><h3>Limbah yang melebihi atau mendekati batas simpan <span class="badge b-gray"><?= count($ov['limit']) ?></span></h3>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Entri</th><th>Limbah</th><th>Dihasilkan</th><th>Batas simpan</th><th>Sisa</th><th>Status</th></tr></thead><tbody>
  <?php if (!$ov['limit']): ?><tr><td colspan="6" class="empty">Tidak ada limbah yang mendekati atau melebihi batas simpan.</td></tr><?php endif ?>
  <?php foreach ($ov['limit'] as $r): ?>
    <tr><td class="mono"><a class="lnk" href="module.php?m=lb3_entries&amp;a=edit&amp;id=<?= (int)$r['id'] ?>"><?= e($r['code']) ?></a></td>
      <td><b><?= e($r['waste_name']) ?></b><small class="muted"><?= e($r['lb3_code']) ?> · batas <?= (int)$r['max_days'] ?> hari</small></td>
      <td><?= e(fdate($r['waste_date'])) ?></td><td><?= e(fdate($r['max_store_date'])) ?></td>
      <td><?= e(lb3_qty($r['remain_kg'])) ?> kg</td><td><?= badge($r['status']) ?></td></tr>
  <?php endforeach ?></tbody></table></div>
  <p class="muted" style="margin:10px 0 0">Serahkan ke pengumpul / pemanfaat / pengolah berizin lewat menu Penyerahan &amp; Manifes. Limbah yang tersimpan melebihi batas waktu dihitung sebagai "belum terkelola" pada neraca.</p>
</section>

<section class="card pad" id="stok" style="margin-top:16px">
  <p class="mono eyebrow">STOK TPS</p><h3>Sisa limbah per kode <span class="badge b-gray"><?= count($ov['stock']) ?></span></h3>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Kode</th><th>Jenis limbah</th><th>Kategori</th><th>Sisa (kg)</th><th>Batas simpan terdekat</th></tr></thead><tbody>
  <?php if (!$ov['stock']): ?><tr><td colspan="5" class="empty">TPS tidak menyimpan limbah B3 yang tercatat.</td></tr><?php endif ?>
  <?php foreach ($ov['stock'] as $r): ?>
    <tr><td class="mono"><?= e($r['code']) ?></td><td><?= e($r['name']) ?></td><td><?= e($r['hazard_cat']) ?></td><td><?= e(lb3_qty($r['remain'])) ?></td><td><?= $r['earliest'] ? e(fdate($r['earliest'])) : '—' ?></td></tr>
  <?php endforeach ?></tbody></table></div>
</section>

<section class="card pad" id="izin" style="margin-top:16px">
  <p class="mono eyebrow">IZIN PIHAK KETIGA</p><h3>Izin kedaluwarsa, segera berakhir, atau belum ada <span class="badge b-gray"><?= count($ov['permits']) ?></span></h3>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Pihak</th><th>Status izin</th><th>Berakhir terdekat</th><th class="r">Izin</th></tr></thead><tbody>
  <?php if (!$ov['permits']): ?><tr><td colspan="4" class="empty">Semua izin pihak aktif masih berlaku.</td></tr><?php endif ?>
  <?php foreach ($ov['permits'] as $r): ?>
    <tr><td><b><?= e($r['name']) ?></b><small class="muted"><?= e($r['code']) ?></small></td><td><?= badge($r['permit_status']) ?></td><td><?= $r['permit_expiry'] ? e(fdate($r['permit_expiry'])) : '—' ?></td>
      <td class="r acts"><a href="module.php?m=lb3_permits&amp;q=<?= urlencode($r['name']) ?>" title="Lihat izin"><?= icon('file', 16) ?></a></td></tr>
  <?php endforeach ?></tbody></table></div>
</section>

<section class="card pad" style="margin-top:16px">
  <p class="mono eyebrow">LAPORAN SIMPEL</p><h3>Pelaporan terakhir</h3>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Periode</th><th>Rentang</th><th>Batas kirim internal</th><th>Status</th><th>Tanda terima</th><th class="r">Buka</th></tr></thead><tbody>
  <?php if (!$ov['reports']): ?><tr><td colspan="6" class="empty">Belum ada catatan pelaporan. Buat dari menu Laporan SIMPEL.</td></tr><?php endif ?>
  <?php foreach ($ov['reports'] as $r): ?>
    <tr><td><b><?= e($r['period_type']) ?> <?= (int)$r['rpt_year'] ?></b><small class="muted"><?= e($r['code']) ?></small></td><td><?= e(fdate($r['period_start'])) ?> – <?= e(fdate($r['period_end'])) ?></td>
      <td><?= e(fdate($r['due_date'])) ?></td><td><?= badge($r['status']) ?></td><td><?= e($r['receipt_no'] ?: '—') ?></td>
      <td class="r acts"><a href="limbah_simpel.php?r=<?= (int)$r['id'] ?>" title="Kesiapan data &amp; neraca"><?= icon('clipboard', 16) ?></a></td></tr>
  <?php endforeach ?></tbody></table></div>
</section>
<?php layout_bottom();
