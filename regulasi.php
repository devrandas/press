<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';
require_login();
menu_require('regulasi');   // Akses Menu User
if (!rg_ready()) { http_response_code(500); exit('Tabel modul Kepatuhan Hukum belum ada. Jalankan migrate_regulasi.sql.'); }

$canW = can_write();
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['do'] ?? '') === 'load_starter') {
    csrf_check(); if (!$canW) { http_response_code(403); exit('Akses ditolak'); }
    try {
        $x = rg_load_starter();
        audit_log('create', 'regulations', null, null, 'Daftar awal regulasi dimuat: ' . $x['regs'] . ' peraturan baru, ' . $x['obl'] . ' kewajiban awal, ' . $x['skipped'] . ' peraturan sudah ada');
        flash('Daftar awal dimuat: ' . $x['regs'] . ' peraturan baru, ' . $x['obl'] . ' kewajiban awal (' . $x['skipped'] . ' peraturan sudah ada, nomornya dilewati). Semua masih USULAN: verifikasi ke JDIH / ahli, tetapkan keberlakuan dan penanggung jawab.');
    } catch (Throwable $e) { flash('Daftar awal gagal dimuat.' . (APP_DEBUG ? ' ' . $e->getMessage() : ''), 'red'); }
    header('Location: regulasi.php'); exit;
}
$st = rg_stats(); $ov = rg_overview();
layout_top('Papan Kepatuhan Hukum', 'regulasi');
$fl = flash();
if ($fl): ?><div class="alert <?= $fl[1] === 'ok' ? 'green' : 'red' ?>"><?= e($fl[0]) ?></div><?php endif ?>
<div class="page-head">
  <div><p class="mono eyebrow">KEPATUHAN HUKUM · ISO 45001 6.1.3 &amp; 9.1.2</p><h1>Papan Kepatuhan Hukum</h1>
    <p class="muted">Daftar persyaratan hukum, kewajiban per pasal, penanggung jawab, bukti pemenuhan, dan evaluasi kepatuhan berkala. Siklus evaluasi adalah kebijakan internal; peringatan <?= (int)$st['warn_days'] ?> hari sebelum jadwal (<code>REG_WARN_DAYS</code> di <code>.env</code>).</p></div>
  <div class="head-acts">
    <a class="btn" href="module.php?m=regulations"><?= icon('book', 15) ?> Register Regulasi</a>
    <a class="btn" href="module.php?m=reg_obligations"><?= icon('clipboard', 15) ?> Kewajiban Hukum</a>
    <a class="btn" href="regulasi_2026.php"><?= icon('book', 15) ?> Perubahan K3 &amp; SMK3 2026</a>
    <a class="btn" href="regulasi_register.php" target="_blank" rel="noopener"><?= icon('printer', 15) ?> Cetak Register</a>
    <?php if ($canW): ?><a class="btn primary" href="module.php?m=regulations&amp;a=new"><?= icon('plus', 16) ?> Peraturan Baru</a><?php endif ?>
  </div>
</div>

<div class="kpis">
  <a class="kpi" href="module.php?m=regulations"><p>Peraturan Berlaku</p><div><b><?= $st['regs'] ?></b><small><?= $st['regs_all'] ?> terdaftar</small></div></a>
  <a class="kpi" href="module.php?m=reg_obligations"><p>Kewajiban Hukum</p><div><b><?= $st['obl'] ?></b><small><?= $st['no_owner'] ?> tanpa penanggung jawab</small></div></a>
  <a class="kpi" href="#tindakan"><p>Patuh Terbukti</p><div><b><?= $st['pct_ok'] === null ? '—' : $st['pct_ok'] . '%' ?></b><small><?= $st['ok'] ?> dari <?= $st['obl'] ?> kewajiban</small></div></a>
  <a class="kpi" href="#tindakan"><p>Belum Dievaluasi</p><div><b><?= $st['never'] ?></b><small class="<?= $st['never'] ? 'red' : '' ?>">cakupan evaluasi <?= $st['pct_eval'] === null ? '—' : $st['pct_eval'] . '%' ?></small></div></a>
</div>
<div class="kpis mini">
  <a class="kpi" href="#tindakan"><p>Tidak Patuh / Sebagian</p><div><b><?= $st['bad'] + $st['partial'] ?></b><small class="<?= $st['bad'] ? 'red' : '' ?>"><?= $st['bad'] ?> tidak patuh · <?= $st['partial'] ?> sebagian</small></div></a>
  <a class="kpi" href="#tindakan"><p>Evaluasi Terlambat / Segera</p><div><b><?= $st['overdue'] + $st['soon'] ?></b><small class="<?= $st['overdue'] ? 'red' : '' ?>"><?= $st['overdue'] ?> terlambat · <?= $st['soon'] ?> segera</small></div></a>
  <a class="kpi" href="#tindakan"><p>Tindak Lanjut Terlambat</p><div><b><?= $st['actions_late'] ?></b><small class="<?= $st['actions_late'] ? 'red' : '' ?>">dari temuan evaluasi</small></div></a>
  <a class="kpi" href="#kajian"><p>Perlu Dikaji / Dicek Pembaruannya</p><div><b><?= $st['regs_study'] + $st['regs_stale'] ?></b><small><?= $st['regs_study'] ?> dalam kajian · <?= $st['regs_stale'] ?> perlu dicek</small></div></a>
</div>

<?php if ($canW && $st['regs_all'] < 10): ?>
<section class="card pad" style="margin-top:16px">
  <h3>Mulai dari daftar awal</h3>
  <p class="muted" style="margin:0 0 10px">Muat daftar awal peraturan K3 / lingkungan yang lazim beserta kewajiban umumnya sebagai <b>usulan</b>. Keberlakuan diisi <i>Dalam Kajian</i> dan penanggung jawab dikosongkan. Nomor, status berlaku (diubah / dicabut), dan penerapannya wajib diverifikasi ke JDIH / ahli hukum / ahli K3; ini bukan nasihat hukum. Peraturan yang nomornya sudah ada tidak diganti; status kepatuhannya kemudian dihitung dari kewajiban (menggantikan nilai contoh lama).</p>
  <form method="post" onsubmit="return confirm('Muat daftar awal peraturan dan kewajiban? Peraturan yang nomornya sudah terdaftar tidak ditimpa.')"><input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="load_starter"><button class="btn primary"><?= icon('plus', 15) ?> Muat daftar awal</button></form>
</section>
<?php endif ?>

<section class="card pad" id="tindakan" style="margin-top:16px">
  <p class="mono eyebrow">PERLU TINDAKAN</p><h3>Kewajiban yang perlu tindakan <span class="badge b-gray"><?= count($ov['attention']) ?></span></h3>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Kode</th><th>Peraturan / pasal</th><th>Kewajiban</th><th>Penanggung jawab</th><th>Kepatuhan</th><th>Jadwal</th><th class="r">Evaluasi</th></tr></thead><tbody>
  <?php if (!$ov['attention']): ?><tr><td colspan="7" class="empty">Semua kewajiban berlaku sudah dievaluasi Patuh dan sesuai jadwal.</td></tr><?php endif ?>
  <?php foreach ($ov['attention'] as $r): ?>
    <tr><td class="mono"><?= e($r['code']) ?></td><td><a class="lnk" href="regulasi_view.php?id=<?= (int)$r['reg_id'] ?>"><?= e($r['reg_number'] ?: $r['reg_title']) ?></a><?= $r['clause'] ? '<small class="muted">' . e($r['clause']) . '</small>' : '' ?></td>
      <td><?= e(mb_strimwidth((string)$r['obligation'], 0, 90, '…')) ?></td><td><?= $r['owner_name'] ? e($r['owner_name']) : '<span class="err">Belum ditetapkan</span>' ?></td>
      <td><?= badge($r['compliance']) ?></td><td><?= badge($r['eval_status']) ?><?= $r['next_eval_date'] ? '<small class="muted">' . e(fdate($r['next_eval_date'])) . '</small>' : '' ?></td>
      <td class="r acts"><a href="regulasi_eval.php?id=<?= (int)$r['id'] ?>#evaluasi" title="Evaluasi kepatuhan"><?= icon('clipboard', 16) ?></a></td></tr>
  <?php endforeach ?></tbody></table></div>
</section>

<section class="card pad" id="peraturan" style="margin-top:16px">
  <p class="mono eyebrow">RINGKASAN</p><h3>Status per peraturan</h3>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Peraturan</th><th>Kategori</th><th>Keberlakuan</th><th>Kewajiban</th><th>Patuh</th><th>Kesenjangan</th><th>Belum dievaluasi</th><th>Terlambat</th><th>Status</th></tr></thead><tbody>
  <?php if (!$ov['by_reg']): ?><tr><td colspan="9" class="empty">Belum ada peraturan berlaku.</td></tr><?php endif ?>
  <?php foreach ($ov['by_reg'] as $r): ?>
    <tr><td><a class="lnk" href="regulasi_view.php?id=<?= (int)$r['id'] ?>"><b><?= e($r['title']) ?></b></a><small class="muted"><?= e($r['number']) ?></small></td><td><?= e($r['category']) ?></td><td><?= badge($r['applicability']) ?></td>
      <td><?= (int)$r['total'] ?></td><td><?= (int)$r['ok'] ?></td><td<?= $r['gap'] ? ' class="err"' : '' ?>><?= (int)$r['gap'] ?></td><td><?= (int)$r['never'] ?></td><td<?= $r['overdue'] ? ' class="err"' : '' ?>><?= (int)$r['overdue'] ?></td><td><?= badge($r['compliance']) ?></td></tr>
  <?php endforeach ?></tbody></table></div>
</section>

<section class="card pad" id="penanggungjawab" style="margin-top:16px">
  <p class="mono eyebrow">AKUNTABILITAS</p><h3>Beban per penanggung jawab</h3>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Penanggung jawab</th><th>Kewajiban</th><th>Patuh</th><th>Kesenjangan</th><th>Belum dievaluasi</th><th>Terlambat</th></tr></thead><tbody>
  <?php if (!$ov['by_owner']): ?><tr><td colspan="6" class="empty">Belum ada kewajiban.</td></tr><?php endif ?>
  <?php foreach ($ov['by_owner'] as $r): ?>
    <tr><td><b><?= e($r['owner_name']) ?></b></td><td><?= (int)$r['total'] ?></td><td><?= (int)$r['ok'] ?></td><td<?= $r['gap'] ? ' class="err"' : '' ?>><?= (int)$r['gap'] ?></td><td><?= (int)$r['never'] ?></td><td<?= $r['overdue'] ? ' class="err"' : '' ?>><?= (int)$r['overdue'] ?></td></tr>
  <?php endforeach ?></tbody></table></div>
</section>

<section class="card pad" id="kajian" style="margin-top:16px">
  <p class="mono eyebrow">6.1.3 · MENJAGA PERSYARATAN TETAP MUTAKHIR</p><h3>Perlu dikaji atau dicek pembaruannya</h3>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Peraturan</th><th>Masalah</th><th>Tenggat</th></tr></thead><tbody>
  <?php $n = 0; foreach ($ov['study'] as $r): $n++; ?><tr><td><a class="lnk" href="regulasi_view.php?id=<?= (int)$r['id'] ?>"><?= e($r['title']) ?></a><small class="muted"><?= e($r['number']) ?></small></td><td>Keberlakuan bagi organisasi belum ditetapkan</td><td>—</td></tr><?php endforeach ?>
  <?php foreach ($ov['stale'] as $r): $n++; ?><tr><td><a class="lnk" href="regulasi_view.php?id=<?= (int)$r['id'] ?>"><?= e($r['title']) ?></a><small class="muted"><?= e($r['number']) ?></small></td><td>Cek pembaruan terlewat (terakhir dicek: <?= $r['checked_date'] ? e(fdate($r['checked_date'])) : 'belum pernah' ?>)</td><td class="err"><?= e(fdate($r['review_date'])) ?></td></tr><?php endforeach ?>
  <?php foreach ($ov['no_obl'] as $r): $n++; ?><tr><td><a class="lnk" href="regulasi_view.php?id=<?= (int)$r['id'] ?>"><?= e($r['title']) ?></a><small class="muted"><?= e($r['number']) ?></small></td><td>Belum diuraikan kewajibannya, jadi belum bisa dievaluasi</td><td>—</td></tr><?php endforeach ?>
  <?php if (!$n): ?><tr><td colspan="3" class="empty">Semua peraturan sudah ditetapkan keberlakuannya, dicek pembaruannya, dan diuraikan kewajibannya.</td></tr><?php endif ?>
  </tbody></table></div>
</section>
<?php layout_bottom();
