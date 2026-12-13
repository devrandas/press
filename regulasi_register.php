<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';
require_login();
menu_require('regulations');   // Akses Menu User
if (!rg_ready()) { http_response_code(500); exit('Tabel modul Kepatuhan Hukum belum ada. Jalankan migrate_regulasi.sql.'); }
$rows = rg_register_rows();

layout_top('Register Kewajiban Hukum', 'regulations');
?>
<style>@media print{@page{size:A4 landscape;margin:10mm}.reg td,.reg th{font-size:8pt}}</style>
<div class="print-only print-head">
  <div class="ph-brand"><?= brand_logo_html('ph') ?><div><b><?= e(mb_strtoupper(brand_company())) ?></b><span><?= e(brand()['system']) ?></span></div></div>
  <div class="ph-title"><span>REGISTER PERSYARATAN HUKUM &amp; EVALUASI KEPATUHAN</span><b><?= e(fdate(date('Y-m-d'))) ?></b></div>
</div>
<div class="page-head no-print">
  <div><p class="mono eyebrow">KEPATUHAN HUKUM</p><h1>Register Persyaratan Hukum</h1>
    <p class="muted">Informasi terdokumentasi ISO 45001 6.1.3 dan 9.1.2: peraturan, kewajiban, penanggung jawab, bukti, dan hasil evaluasi terakhir. Cetak atau simpan sebagai PDF dari dialog cetak browser (lanskap).</p></div>
  <div class="head-acts"><a class="btn" href="regulasi.php"><?= icon('back', 15) ?> Papan</a><button type="button" class="btn primary" onclick="window.print()"><?= icon('printer', 15) ?> Cetak / PDF</button></div>
</div>
<section class="card">
  <div class="tbl-wrap"><table class="tbl reg"><thead><tr>
    <th>No</th><th>Peraturan</th><th>Keberlakuan</th><th>Kode / pasal</th><th>Kewajiban</th><th>Penanggung jawab</th><th>Bukti diperlukan</th><th>Siklus</th><th>Evaluasi terakhir</th><th>Hasil</th><th>Berikutnya</th>
  </tr></thead><tbody>
  <?php if (!$rows): ?><tr><td colspan="11" class="empty">Belum ada peraturan terdaftar.</td></tr><?php endif ?>
  <?php $last = 0; $i = 0; foreach ($rows as $r): $first = (int)$r['reg_id'] !== $last; $last = (int)$r['reg_id']; if ($first) $i++; ?>
    <tr><td><?= $first ? $i : '' ?></td>
      <td><?php if ($first): ?><b><?= e($r['title']) ?></b><small class="muted"><?= e($r['number']) ?> · <?= e($r['category']) ?></small><?php if ($r['law_status'] !== 'Berlaku'): ?><small class="err"><?= e($r['law_status']) ?><?= $r['amended_by'] ? ': ' . e($r['amended_by']) : '' ?></small><?php endif ?><?php endif ?></td>
      <td><?php if ($first): ?><?= e($r['applicability']) ?><?= $r['reg_owner'] ? '<small class="muted">PJ ' . e($r['reg_owner']) . '</small>' : '' ?><?php endif ?></td>
      <?php if ($r['obl_id']): ?>
      <td class="mono"><?= e($r['code']) ?><small class="muted"><?= e($r['clause'] ?: '') ?></small></td>
      <td><?= nl2br(e($r['obligation'])) ?><?= $r['obl_applicability'] === 'Tidak Berlaku' ? '<small class="err">Tidak berlaku: ' . e($r['na_reason']) . '</small>' : '' ?></td>
      <td><?= e($r['owner_name'] ?: '—') ?></td><td><?= e($r['evidence_required'] ?: '—') ?></td><td><?= (int)$r['frequency_months'] ?> bln</td>
      <td><?= $r['last_eval_date'] ? e(fdate($r['last_eval_date'])) : '—' ?></td><td><?= e($r['compliance']) ?></td><td><?= $r['next_eval_date'] ? e(fdate($r['next_eval_date'])) : '—' ?></td>
      <?php else: ?><td colspan="8" class="muted">Belum ada kewajiban diuraikan. Status manual: <?= e($r['reg_compliance'] ?: '—') ?></td><?php endif ?></tr>
  <?php endforeach ?></tbody></table></div>
</section>
<p class="muted" style="margin-top:10px">Dicetak <?= e(fdate(date('Y-m-d'))) ?> <?= e(date('H:i')) ?> WIB oleh <?= e(user()['name']) ?>. Status kepatuhan dihitung otomatis dari evaluasi; siklus evaluasi adalah kebijakan internal.</p>
<?php layout_bottom();
