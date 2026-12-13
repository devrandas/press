<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';
require_login();
menu_require('pjk3');   // Akses Menu User
if (!pjk_ready()) { http_response_code(500); exit('Tabel modul Pesawat & Instalasi belum ada. Jalankan migrate_pjk3.sql.'); }

$canW = can_write();
$st = pjk_stats(); $ov = pjk_overview();
$bad = $st['overdue'] + $st['never'];

layout_top('Papan Pesawat & Instalasi (PJK3)', 'pjk3');
$fl = flash();
if ($fl): ?><div class="alert <?= $fl[1] === 'ok' ? 'green' : 'red' ?>"><?= e($fl[0]) ?></div><?php endif ?>
<div class="page-head">
  <div><p class="mono eyebrow">PESAWAT &amp; INSTALASI (PJK3)</p><h1>Papan Pesawat &amp; Instalasi Wajib Periksa</h1>
    <p class="muted">Register pesawat angkat &amp; angkut, bejana tekan, boiler, genset, lift, instalasi listrik, dan penyalur petir: hasil pemeriksaan &amp; pengujian PJK3, nomor SKP, jadwal uji berkala, dan operator ber-SIO (mis. Permenaker 8/2020, 37/2016, 38/2016, 6/2017, 12/2015; verifikasi ketentuan terbaru). Pekerja dapat membuka register dan laporan dari menu ini.</p></div>
  <div class="head-acts">
    <a class="btn" href="module.php?m=reg_equipment"><?= icon('tool', 15) ?> Register Alat</a>
    <a class="btn" href="module.php?m=equipment_operators"><?= icon('award', 15) ?> Operator &amp; SIO</a>
    <a class="btn" href="pjk3_register.php" target="_blank" rel="noopener"><?= icon('printer', 15) ?> Cetak Register</a>
    <?php if ($canW): ?><a class="btn primary" href="module.php?m=reg_equipment&amp;a=new"><?= icon('plus', 16) ?> Alat Baru</a><?php endif ?>
  </div>
</div>

<div class="kpis">
  <a class="kpi" href="module.php?m=reg_equipment"><p>Alat Beroperasi</p><div><b><?= $st['active'] ?></b><small>pesawat &amp; instalasi wajib periksa</small></div></a>
  <a class="kpi" href="#jadwal"><p>Jatuh Tempo / Belum Pernah Diuji</p><div><b><?= $bad ?></b><small class="<?= $bad ? 'red' : '' ?>"><?= $st['overdue'] ?> jatuh tempo · <?= $st['never'] ?> belum diuji</small></div></a>
  <a class="kpi" href="#jadwal"><p>Segera Jatuh Tempo</p><div><b><?= $st['soon'] ?></b><small>≤ <?= (int)$st['warn_days'] ?> hari</small></div></a>
  <a class="kpi" href="#jadwal"><p>Hasil Uji Tidak Layak</p><div><b><?= $st['unfit'] ?></b><small class="<?= $st['unfit'] ? 'red' : '' ?>">hentikan pemakaian</small></div></a>
</div>
<div class="kpis mini">
  <a class="kpi" href="#operator"><p>Alat Tanpa Operator SIO Valid</p><div><b><?= $st['no_op'] ?></b><small class="<?= $st['no_op'] ? 'red' : '' ?>">yang mewajibkan operator</small></div></a>
  <a class="kpi" href="#sio"><p>SIO Kedaluwarsa / Segera</p><div><b><?= $st['sio_exp'] + $st['sio_soon'] ?></b><small class="<?= $st['sio_exp'] ? 'red' : '' ?>"><?= $st['sio_exp'] ?> kedaluwarsa · <?= $st['sio_soon'] ?> segera</small></div></a>
</div>

<section class="card pad" id="jadwal" style="margin-top:16px">
  <p class="mono eyebrow">JADWAL UJI BERKALA</p><h3>Perlu tindakan <span class="badge b-gray"><?= count($ov['schedule']) ?></span></h3>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Alat</th><th>Kategori</th><th>Lokasi</th><th>Uji terakhir</th><th>SKP</th><th>Jatuh tempo</th><th>Status</th><th class="r">Detail</th></tr></thead><tbody>
  <?php if (!$ov['schedule']): ?><tr><td colspan="8" class="empty">Semua alat yang beroperasi punya pemeriksaan berlaku.</td></tr><?php endif ?>
  <?php foreach ($ov['schedule'] as $r): ?>
    <tr><td><b><?= e($r['name']) ?></b><small class="muted"><?= e($r['code']) ?></small></td><td><?= e($r['category']) ?></td><td><?= e($r['location'] ?: '—') ?></td>
      <td><?= $r['last_test_date'] ? e(fdate($r['last_test_date'])) : '—' ?></td><td><?= e($r['skp_no'] ?: '—') ?></td>
      <td><?= $r['next_due'] ? e(fdate($r['next_due'])) : '—' ?></td><td><?= badge($r['test_status']) ?></td>
      <td class="r acts"><a href="pjk3_view.php?id=<?= (int)$r['id'] ?>#uji" title="Detail &amp; catat pemeriksaan"><?= icon('file', 16) ?></a></td></tr>
  <?php endforeach ?></tbody></table></div>
</section>

<section class="card pad" id="operator" style="margin-top:16px">
  <p class="mono eyebrow">OPERATOR BER-SIO</p><h3>Alat yang mewajibkan operator tetapi belum punya SIO berlaku <span class="badge b-gray"><?= count($ov['no_operator']) ?></span></h3>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Alat</th><th>Kategori</th><th>Lokasi</th><th class="r">Detail</th></tr></thead><tbody>
  <?php if (!$ov['no_operator']): ?><tr><td colspan="4" class="empty">Setiap alat yang mewajibkan operator punya operator dengan SIO berlaku.</td></tr><?php endif ?>
  <?php foreach ($ov['no_operator'] as $r): ?>
    <tr><td><b><?= e($r['name']) ?></b><small class="muted"><?= e($r['code']) ?></small></td><td><?= e($r['category']) ?></td><td><?= e($r['location'] ?: '—') ?></td>
      <td class="r acts"><a href="pjk3_view.php?id=<?= (int)$r['id'] ?>#operator" title="Detail"><?= icon('file', 16) ?></a></td></tr>
  <?php endforeach ?></tbody></table></div>
</section>

<section class="card pad" id="sio" style="margin-top:16px">
  <p class="mono eyebrow">MASA BERLAKU SIO</p><h3>SIO kedaluwarsa atau segera kedaluwarsa <span class="badge b-gray"><?= count($ov['sio']) ?></span></h3>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Operator</th><th>Kategori</th><th>Jenis / kelas</th><th>No. SIO</th><th>Berlaku sampai</th><th>Status</th></tr></thead><tbody>
  <?php if (!$ov['sio']): ?><tr><td colspan="6" class="empty">Semua SIO aktif masih berlaku.</td></tr><?php endif ?>
  <?php foreach ($ov['sio'] as $r): ?>
    <tr><td><b><?= $canW ? '<a class="lnk" href="module.php?m=equipment_operators&amp;a=edit&amp;id=' . (int)$r['id'] . '">' . e($r['name']) . '</a>' : e($r['name']) ?></b></td><td><?= e($r['category']) ?></td><td><?= e($r['sio_class'] ?: '—') ?></td>
      <td class="mono"><?= e($r['sio_no']) ?></td><td><?= e(fdate($r['expiry_date'])) ?></td><td><?= badge($r['sio_status']) ?></td></tr>
  <?php endforeach ?></tbody></table></div>
</section>

<section class="card pad" style="margin-top:16px">
  <p class="mono eyebrow">RINGKASAN</p><h3>Status uji per kategori (alat beroperasi)</h3>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Kategori</th><th>Total</th><th>Berlaku</th><th>Segera</th><th>Jatuh tempo</th><th>Belum diuji</th><th>Tidak layak</th></tr></thead><tbody>
  <?php if (!$ov['by_cat']): ?><tr><td colspan="7" class="empty">Belum ada alat terdaftar.</td></tr><?php endif ?>
  <?php foreach ($ov['by_cat'] as $r): ?>
    <tr><td><b><?= e($r['category']) ?></b></td><td><?= (int)$r['total'] ?></td><td><?= (int)$r['ok'] ?></td><td><?= (int)$r['soon'] ?></td>
      <td<?= $r['overdue'] ? ' class="err"' : '' ?>><?= (int)$r['overdue'] ?></td><td<?= $r['never'] ? ' class="err"' : '' ?>><?= (int)$r['never'] ?></td><td<?= $r['unfit'] ? ' class="err"' : '' ?>><?= (int)$r['unfit'] ?></td></tr>
  <?php endforeach ?></tbody></table></div>
  <p class="muted" style="margin:10px 0 0">Jatuh tempo = tanggal "SKP berlaku sampai" bila diisi; jika tidak, uji terakhir + interval alat. Periode uji sebenarnya mengikuti ketentuan jenis alat dan masa berlaku SKP yang diterbitkan: sistem tidak menanam periode sebagai angka hukum, jadi sesuaikan interval per alat.</p>
</section>
<?php layout_bottom();
