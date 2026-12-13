<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';
require_login();
menu_require('kimia');   // Akses Menu User
if (!kim_ready()) { http_response_code(500); exit('Tabel modul Bahan Kimia belum ada. Jalankan migrate_mutu.sql (bila belum) lalu migrate_kimia.sql.'); }

$canW = can_write();
$st = kim_stats(); $ov = kim_overview();
$sdsBad = $st['no_sds'] + $st['sds_exp'];

layout_top('Papan Bahan Kimia & SDS', 'kimia');
$fl = flash();
if ($fl): ?><div class="alert <?= $fl[1] === 'ok' ? 'green' : 'red' ?>"><?= e($fl[0]) ?></div><?php endif ?>
<div class="page-head">
  <div><p class="mono eyebrow">BAHAN KIMIA &amp; SDS</p><h1>Papan Bahan Kimia &amp; SDS</h1>
    <p class="muted">Inventaris bahan kimia, SDS beserta masa berlakunya, lokasi simpan, dan kompatibilitas penyimpanan (Kepmenaker 187/1999; Permenaker 5/2018 untuk NAB faktor kimia). Pekerja dapat membuka register dan SDS dari menu ini.</p></div>
  <div class="head-acts">
    <a class="btn" href="module.php?m=chemicals"><?= icon('droplet', 15) ?> Register Bahan Kimia</a>
    <a class="btn" href="module.php?m=chemical_stock"><?= icon('package', 15) ?> Stok</a>
    <a class="btn" href="module.php?m=chem_locations"><?= icon('building', 15) ?> Lokasi Simpan</a>
    <a class="btn" href="kimia_register.php" target="_blank" rel="noopener"><?= icon('printer', 15) ?> Cetak Register</a>
    <?php if ($canW): ?><a class="btn primary" href="module.php?m=chemicals&amp;a=new"><?= icon('plus', 16) ?> Bahan Kimia Baru</a><?php endif ?>
  </div>
</div>

<div class="kpis">
  <a class="kpi" href="module.php?m=chemicals"><p>Bahan Kimia Aktif</p><div><b><?= $st['active'] ?></b><small><?= $st['b3'] ?> termasuk B3</small></div></a>
  <a class="kpi" href="#sds"><p>Tanpa SDS / SDS Kedaluwarsa</p><div><b><?= $sdsBad ?></b><small class="<?= $sdsBad ? 'red' : '' ?>"><?= $st['no_sds'] ?> tanpa SDS · <?= $st['sds_exp'] ?> kedaluwarsa</small></div></a>
  <a class="kpi" href="#sds"><p>SDS Segera Kedaluwarsa</p><div><b><?= $st['sds_soon'] ?></b><small>≤ <?= (int)$st['warn_days'] ?> hari</small></div></a>
  <a class="kpi" href="#konflik"><p>Lokasi dengan Penyimpanan Tidak Sesuai</p><div><b><?= $st['conf_loc'] ?></b><small class="<?= $st['conf_loc'] ? 'red' : '' ?>"><?= $st['conf_loc'] ? 'bahan bertentangan satu lokasi' : 'tidak ada konflik' ?></small></div></a>
</div>
<div class="kpis mini">
  <a class="kpi" href="#fasilitas"><p>Lokasi dengan Fasilitas Kurang</p><div><b><?= $st['fac_bad'] ?></b><small class="<?= $st['fac_bad'] ? 'red' : '' ?>">sesuai bahan yang disimpan</small></div></a>
  <a class="kpi" href="#kedaluwarsa"><p>Stok Bahan Kedaluwarsa</p><div><b><?= $st['stock_exp'] ?></b><small class="<?= $st['stock_exp'] ? 'red' : '' ?>">masih tercatat di lokasi</small></div></a>
</div>

<section class="card pad" id="sds" style="margin-top:16px">
  <p class="mono eyebrow">SDS PERLU TINDAKAN</p><h3>Tanpa SDS, kedaluwarsa, atau segera kedaluwarsa <span class="badge b-gray"><?= count($ov['sds']) ?></span></h3>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Bahan</th><th>Stok</th><th>SDS aktif</th><th>Berlaku sampai</th><th>Status</th><th class="r">Detail</th></tr></thead><tbody>
  <?php if (!$ov['sds']): ?><tr><td colspan="6" class="empty">Semua bahan yang beredar punya SDS yang masih berlaku.</td></tr><?php endif ?>
  <?php foreach ($ov['sds'] as $r): ?>
    <tr><td><b><?= e($r['name']) ?></b><small class="muted"><?= e($r['code']) ?></small></td>
      <td><?= e(kim_qty($r['total_qty'])) ?> <?= e($r['unit']) ?></td><td><?= e($r['sds_version'] ?: '—') ?></td>
      <td><?= $r['sds_expiry'] ? e(fdate($r['sds_expiry'])) : '—' ?></td><td><?= badge($r['sds_status']) ?></td>
      <td class="r acts"><a href="kimia_view.php?id=<?= (int)$r['id'] ?>#sds" title="Detail &amp; unggah SDS"><?= icon('file', 16) ?></a></td></tr>
  <?php endforeach ?></tbody></table></div>
</section>

<section class="card pad" id="konflik" style="margin-top:16px">
  <p class="mono eyebrow">KOMPATIBILITAS PENYIMPANAN</p><h3>Bahan yang tidak boleh disimpan bersama <span class="badge b-gray"><?= count($ov['conflicts']) ?> lokasi</span></h3>
  <?php if (!$ov['conflicts']): ?><p class="muted">Tidak ada pasangan bahan bertentangan di lokasi yang sama.</p><?php endif ?>
  <?php foreach ($ov['conflicts'] as $c): ?>
    <div style="border:1px solid var(--line);border-radius:10px;padding:14px;margin-top:12px">
      <b><?= e($c['loc']['name']) ?></b> <span class="muted mono"><?= e($c['loc']['code']) ?></span>
      <ul class="rp-att" style="margin-top:8px"><?php foreach ($c['pairs'] as $p): ?>
        <li class="red"><b><a class="lnk" href="kimia_view.php?id=<?= (int)$p['a']['id'] ?>"><?= e($p['a']['name']) ?></a> (<?= e($p['ca']) ?>) × <a class="lnk" href="kimia_view.php?id=<?= (int)$p['b']['id'] ?>"><?= e($p['b']['name']) ?></a> (<?= e($p['cb']) ?>)</b><br><?= e($p['why']) ?></li>
      <?php endforeach ?></ul>
      <p class="muted" style="margin:6px 0 0">Pisahkan ke lokasi yang berbeda secara fisik, lalu perbarui stok di menu Stok Bahan Kimia.</p>
    </div>
  <?php endforeach ?>
</section>

<section class="card pad" id="fasilitas" style="margin-top:16px">
  <p class="mono eyebrow">FASILITAS LOKASI SIMPAN</p><h3>Fasilitas pengaman belum lengkap <span class="badge b-gray"><?= count($ov['facility']) ?></span></h3>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Lokasi</th><th>Kekurangan</th><th class="r">Ubah</th></tr></thead><tbody>
  <?php if (!$ov['facility']): ?><tr><td colspan="3" class="empty">Semua lokasi aktif memenuhi fasilitas yang dibutuhkan bahan yang disimpan.</td></tr><?php endif ?>
  <?php foreach ($ov['facility'] as $r): ?>
    <tr><td><b><?= e($r['name']) ?></b><small class="muted"><?= e($r['code']) ?></small></td><td><?= e($r['facility_note']) ?></td>
      <td class="r acts"><?php if ($canW): ?><a href="module.php?m=chem_locations&amp;a=edit&amp;id=<?= (int)$r['id'] ?>" title="Ubah lokasi"><?= icon('edit', 16) ?></a><?php endif ?></td></tr>
  <?php endforeach ?></tbody></table></div>
</section>

<section class="card pad" id="kedaluwarsa" style="margin-top:16px">
  <p class="mono eyebrow">STOK KEDALUWARSA</p><h3>Bahan melewati tanggal kedaluwarsa tetapi masih tercatat <span class="badge b-gray"><?= count($ov['expired']) ?></span></h3>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Bahan</th><th>Lokasi</th><th>Jumlah</th><th>Kedaluwarsa</th><th class="r">Detail</th></tr></thead><tbody>
  <?php if (!$ov['expired']): ?><tr><td colspan="5" class="empty">Tidak ada stok yang melewati tanggal kedaluwarsa.</td></tr><?php endif ?>
  <?php foreach ($ov['expired'] as $r): ?>
    <tr><td><b><?= e($r['name']) ?></b><small class="muted"><?= e($r['code']) ?></small></td><td><?= e($r['loc_name'] ?: '—') ?></td>
      <td><?= e(kim_qty($r['quantity'])) ?> <?= e($r['unit']) ?></td><td><?= e(fdate($r['expiry_date'])) ?></td>
      <td class="r acts"><a href="kimia_view.php?id=<?= (int)$r['chem_id'] ?>#stok" title="Detail bahan"><?= icon('file', 16) ?></a></td></tr>
  <?php endforeach ?></tbody></table></div>
  <p class="muted" style="margin:10px 0 0">Bahan yang tidak layak pakai ditangani sebagai limbah B3 (catat di menu Pengelolaan Limbah) lalu nolkan stoknya.</p>
</section>

<section class="card pad" style="margin-top:16px">
  <details><summary style="cursor:pointer;font-weight:600">Matriks kompatibilitas yang dipakai sistem</summary>
    <p class="muted">Pedoman umum tingkat kelas bahaya, <b>bukan pengganti SDS bagian 7 (penanganan &amp; penyimpanan) dan bagian 10 (stabilitas &amp; reaktivitas)</b>. Tanda ✕ berarti tidak boleh satu lokasi. Bahan dengan dua sifat diberi kelas kedua. Ubah aturan di <code>KIM_RULES</code> pada <code>includes/kimia.php</code> bila kebijakan perusahaan lebih ketat.</p>
    <?php $mc = array_values(array_filter(KIM_CLASSES, fn($c) => $c !== KIM_CLASS_NONE)); ?>
    <div class="tbl-wrap"><table class="tbl"><thead><tr><th></th><?php foreach ($mc as $c): ?><th><?= e($c) ?></th><?php endforeach ?></tr></thead><tbody>
    <?php foreach ($mc as $a): ?><tr><th style="text-align:left"><?= e($a) ?></th>
      <?php foreach ($mc as $b): $why = kim_pair_reason($a, $b); ?><td<?= $why ? ' title="' . e($why) . '" style="color:var(--red);font-weight:700;text-align:center"' : ' style="text-align:center"' ?>><?= $why ? '✕' : ($a === $b ? '·' : '') ?></td><?php endforeach ?></tr>
    <?php endforeach ?></tbody></table></div>
  </details>
</section>
<?php layout_bottom();
