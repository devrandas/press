<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';
require_login();
menu_require('reg_equipment');   // Akses Menu User
if (!pjk_ready()) { http_response_code(500); exit('Tabel modul Pesawat & Instalasi belum ada. Jalankan migrate_pjk3.sql.'); }

$all = ($_GET['semua'] ?? '') === '1';   // bawaan: hanya alat yang beroperasi
$rows = pjk_register_rows(!$all);

layout_top('Register Pesawat & Instalasi', 'reg_equipment');
?>
<style>@media print{@page{size:A4 landscape;margin:10mm}.reg td,.reg th{font-size:8.5pt}}</style>
<div class="print-only print-head">
  <div class="ph-brand"><?= brand_logo_html('ph') ?><div><b><?= e(mb_strtoupper(brand_company())) ?></b><span><?= e(brand()['system']) ?></span></div></div>
  <div class="ph-title"><span>REGISTER PESAWAT &amp; INSTALASI WAJIB PERIKSA (PJK3)</span><b><?= e(fdate(date('Y-m-d'))) ?></b></div>
</div>

<div class="page-head no-print">
  <div><p class="mono eyebrow">PESAWAT &amp; INSTALASI (PJK3)</p><h1>Register Pesawat &amp; Instalasi</h1>
    <p class="muted">Daftar alat beserta SKP aktif, uji terakhir, dan jatuh tempo. Cetak atau simpan sebagai PDF dari dialog cetak browser (lanskap).</p></div>
  <div class="head-acts">
    <a class="btn" href="pjk3.php"><?= icon('back', 15) ?> Papan</a>
    <button type="button" class="btn primary" onclick="window.print()"><?= icon('printer', 15) ?> Cetak / PDF</button>
  </div>
</div>
<form method="get" class="no-print card pad" style="margin-bottom:16px;display:flex;gap:18px;flex-wrap:wrap;align-items:center">
  <label style="display:flex;gap:6px;align-items:center"><input type="checkbox" name="semua" value="1"<?= $all ? ' checked' : '' ?>> Termasuk alat Tidak Beroperasi / Dihentikan</label>
  <button class="btn sm">Terapkan</button>
</form>

<section class="card">
  <div class="tbl-wrap"><table class="tbl reg"><thead><tr>
    <th>No</th><th>Kode</th><th>Nama alat</th><th>Kategori</th><th>No. seri / kapasitas</th><th>Lokasi</th><th>Acuan</th><th>Uji terakhir</th><th>SKP</th><th>Jatuh tempo</th><th>Status uji</th><th>Operator SIO</th>
  </tr></thead><tbody>
  <?php if (!$rows): ?><tr><td colspan="12" class="empty">Belum ada alat terdaftar.</td></tr><?php endif ?>
  <?php foreach ($rows as $i => $r): ?>
    <tr><td><?= $i + 1 ?></td><td class="mono"><?= e($r['code']) ?></td><td><b><?= e($r['name']) ?></b><?= $r['sub_type'] ? '<small class="muted">' . e($r['sub_type']) . '</small>' : '' ?></td>
      <td><?= e($r['category']) ?></td><td><?= e($r['serial_no'] ?: '—') ?><?= $r['capacity'] ? '<small class="muted">' . e($r['capacity']) . '</small>' : '' ?></td>
      <td><?= e($r['location'] ?: '—') ?></td><td><?= e($r['regulation'] ?: '—') ?></td>
      <td><?= $r['last_test_date'] ? e(fdate($r['last_test_date'])) . '<small class="muted">' . e($r['test_result']) . '</small>' : '—' ?></td>
      <td><?= e($r['skp_no'] ?: '—') ?></td><td><?= $r['next_due'] ? e(fdate($r['next_due'])) : '—' ?></td>
      <td><?= badge($r['test_status']) ?></td><td><?= badge($r['operator_status']) ?></td></tr>
  <?php endforeach ?></tbody></table></div>
</section>
<p class="muted" style="margin-top:10px"><?= count($rows) ?> alat · dicetak <?= e(fdate(date('Y-m-d'))) ?> <?= e(date('H:i')) ?> WIB oleh <?= e(user()['name']) ?>. Status uji dan operator dihitung otomatis dari riwayat pemeriksaan dan SIO.</p>
<?php layout_bottom();
