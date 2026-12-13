<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';
require_login();
menu_require('company_permits');   // Akses Menu User
if (!izn_ready()) { http_response_code(500); exit('Tabel Perizinan & Sertifikasi belum ada. Jalankan migrate_perizinan.sql.'); }
$all = ($_GET['semua'] ?? '') === '1';
$rows = izn_register_rows(!$all);
layout_top('Register Perizinan & Sertifikasi', 'company_permits');
?>
<style>@media print{@page{size:A4 landscape;margin:10mm}.reg td,.reg th{font-size:8.5pt}}</style>
<div class="print-only print-head">
  <div class="ph-brand"><?= brand_logo_html('ph') ?><div><b><?= e(mb_strtoupper(brand_company())) ?></b><span><?= e(brand()['system']) ?></span></div></div>
  <div class="ph-title"><span>REGISTER PERIZINAN &amp; SERTIFIKASI</span><b><?= e(fdate(date('Y-m-d'))) ?></b></div>
</div>
<div class="page-head no-print">
  <div><p class="mono eyebrow">PERIZINAN &amp; SERTIFIKASI</p><h1>Register Perizinan &amp; Sertifikasi</h1><p class="muted">Cetak atau simpan sebagai PDF dari dialog cetak browser (lanskap).</p></div>
  <div class="head-acts"><a class="btn" href="izin.php"><?= icon('back', 15) ?> Papan</a><button type="button" class="btn primary" onclick="window.print()"><?= icon('printer', 15) ?> Cetak / PDF</button></div>
</div>
<form method="get" class="no-print card pad" style="margin-bottom:16px;display:flex;gap:18px;flex-wrap:wrap;align-items:center">
  <label style="display:flex;gap:6px;align-items:center"><input type="checkbox" name="semua" value="1"<?= $all ? ' checked' : '' ?>> Termasuk catatan Digantikan / Dicabut / Tidak Digunakan</label><button class="btn sm">Terapkan</button>
</form>
<section class="card"><div class="tbl-wrap"><table class="tbl reg"><thead><tr>
  <th>No</th><th>Kode</th><th>Jenis</th><th>Izin / sertifikat</th><th>Nomor</th><th>Penerbit</th><th>Ruang lingkup</th><th>Terbit</th><th>Berlaku sampai</th><th>Penanggung jawab</th><th>Status</th>
</tr></thead><tbody>
<?php if (!$rows): ?><tr><td colspan="11" class="empty">Belum ada izin atau sertifikat terdaftar.</td></tr><?php endif ?>
<?php foreach ($rows as $i => $r): ?>
  <tr><td><?= $i + 1 ?></td><td class="mono"><?= e($r['code']) ?></td><td><?= e($r['doc_type']) ?></td><td><b><?= e($r['title']) ?></b></td><td><?= e($r['doc_no']) ?></td><td><?= e($r['issuer'] ?: '—') ?></td>
    <td><?= e(mb_strimwidth((string)$r['scope'], 0, 90, '…') ?: '—') ?></td><td><?= $r['issue_date'] ? e(fdate($r['issue_date'])) : '—' ?></td><td><?= $r['expiry_date'] ? e(fdate($r['expiry_date'])) : 'tanpa batas' ?></td>
    <td><?= e($r['owner_name'] ?: '—') ?></td><td><?= e($r['validity_status']) ?></td></tr>
<?php endforeach ?></tbody></table></div></section>
<p class="muted" style="margin-top:10px"><?= count($rows) ?> catatan · dicetak <?= e(fdate(date('Y-m-d'))) ?> <?= e(date('H:i')) ?> WIB oleh <?= e(user()['name']) ?>. Status masa berlaku dihitung otomatis dari tanggal berakhir.</p>
<?php layout_bottom();
