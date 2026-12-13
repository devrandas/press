<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';
require_login();
menu_require('chemicals');   // Akses Menu User
if (!kim_ready()) { http_response_code(500); exit('Tabel modul Bahan Kimia belum ada. Jalankan migrate_kimia.sql.'); }

$all = ($_GET['semua'] ?? '') === '1';     // bawaan: hanya bahan aktif / masih ada stok
$b3  = ($_GET['b3'] ?? '') === '1';        // hanya yang ditandai B3
$rows = kim_register_rows(!$all, $b3);
$self = 'kimia_register.php';

layout_top('Register Bahan Kimia', 'chemicals');
?>
<style>@media print{@page{size:A4 landscape;margin:10mm}.reg td,.reg th{font-size:8.5pt}}</style>
<div class="print-only print-head">
  <div class="ph-brand"><?= brand_logo_html('ph') ?><div><b><?= e(mb_strtoupper(brand_company())) ?></b><span><?= e(brand()['system']) ?></span></div></div>
  <div class="ph-title"><span>DAFTAR BAHAN KIMIA BERBAHAYA</span><b><?= e(fdate(date('Y-m-d'))) ?></b></div>
</div>

<div class="page-head no-print">
  <div><p class="mono eyebrow">BAHAN KIMIA &amp; SDS</p><h1>Register Bahan Kimia</h1>
    <p class="muted">Daftar bahan beserta kelas bahaya, lokasi simpan, total stok, dan status SDS. Cetak atau simpan sebagai PDF dari dialog cetak browser (orientasi lanskap).</p></div>
  <div class="head-acts">
    <a class="btn" href="kimia.php"><?= icon('back', 15) ?> Papan Bahan Kimia</a>
    <button type="button" class="btn primary" onclick="window.print()"><?= icon('printer', 15) ?> Cetak / PDF</button>
  </div>
</div>

<form method="get" class="no-print card pad" style="margin-bottom:16px;display:flex;gap:18px;flex-wrap:wrap;align-items:center">
  <label style="display:flex;gap:6px;align-items:center"><input type="checkbox" name="semua" value="1"<?= $all ? ' checked' : '' ?>> Termasuk bahan Tidak Digunakan</label>
  <label style="display:flex;gap:6px;align-items:center"><input type="checkbox" name="b3" value="1"<?= $b3 ? ' checked' : '' ?>> Hanya yang termasuk B3</label>
  <button class="btn sm">Terapkan</button>
</form>

<section class="card">
  <div class="tbl-wrap"><table class="tbl reg"><thead><tr>
    <th>No</th><th>Kode</th><th>Nama bahan</th><th>CAS / UN</th><th>Wujud</th><th>Kelas bahaya</th><th>Sinyal / GHS</th><th>B3</th><th>Lokasi simpan (jumlah)</th><th>Total stok</th><th>SDS aktif</th><th>Berlaku s.d.</th><th>Status SDS</th>
  </tr></thead><tbody>
  <?php if (!$rows): ?><tr><td colspan="13" class="empty">Belum ada bahan kimia pada filter ini.</td></tr><?php endif ?>
  <?php foreach ($rows as $i => $r): ?>
    <tr><td><?= $i + 1 ?></td><td class="mono"><?= e($r['code']) ?></td><td><b><?= e($r['name']) ?></b><?= $r['supplier_name'] ? '<small class="muted">' . e($r['supplier_name']) . '</small>' : '' ?></td>
      <td><?= e($r['cas_no'] ?: '—') ?><?= $r['un_no'] ? '<small class="muted">' . e($r['un_no']) . '</small>' : '' ?></td>
      <td><?= e($r['physical_state']) ?></td>
      <td><?= e($r['compat_class']) ?><?= $r['compat_class2'] ? '<small class="muted">+ ' . e($r['compat_class2']) . '</small>' : '' ?></td>
      <td><?= e($r['signal_word'] ?: '—') ?><?= $r['ghs_codes'] ? '<small class="muted">' . e($r['ghs_codes']) . '</small>' : '' ?></td>
      <td><?= e($r['is_b3']) ?></td>
      <td><?= $r['locs'] !== '' ? e($r['locs']) : '<span class="muted">—</span>' ?></td>
      <td><?= e(kim_qty($r['total_qty'])) ?> <?= e($r['unit']) ?></td>
      <td><?= e($r['sds_version'] ?: '—') ?></td><td><?= $r['sds_expiry'] ? e(fdate($r['sds_expiry'])) : '—' ?></td><td><?= badge($r['sds_status']) ?></td></tr>
  <?php endforeach ?></tbody></table></div>
</section>
<p class="muted" style="margin-top:10px"><?= count($rows) ?> bahan · dicetak <?= e(fdate(date('Y-m-d'))) ?> <?= e(date('H:i')) ?> WIB oleh <?= e(user()['name']) ?>. Lokasi dan jumlah berasal dari menu Stok Bahan Kimia; status SDS dihitung otomatis dari SDS aktif.</p>
<?php layout_bottom();
