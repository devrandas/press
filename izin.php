<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';
require_login();
menu_require('izin');   // Akses Menu User
if (!izn_ready()) { http_response_code(500); exit('Tabel Perizinan & Sertifikasi belum ada. Jalankan migrate_perizinan.sql.'); }

$canW = can_write();
$st = izn_stats(); $ov = izn_overview();
layout_top('Papan Perizinan & Sertifikasi', 'izin');
$fl = flash();
if ($fl): ?><div class="alert <?= $fl[1] === 'ok' ? 'green' : 'red' ?>"><?= e($fl[0]) ?></div><?php endif ?>
<div class="page-head">
  <div><p class="mono eyebrow">PERIZINAN &amp; SERTIFIKASI</p><h1>Papan Perizinan &amp; Sertifikasi</h1>
    <p class="muted">NIB, perizinan berusaha, SLO, izin / persetujuan limbah B3, sertifikat SMK3, ISO 9001 / 14001 / 45001: masa berlaku, penanggung jawab, berkas, dan pengingat kedaluwarsa (bawaan <?= (int)$st['warn_days'] ?> hari sebelum berakhir, dapat diatur per izin; <code>PERIZINAN_WARN_DAYS</code> di <code>.env</code>).</p></div>
  <div class="head-acts">
    <a class="btn" href="module.php?m=company_permits"><?= icon('award', 15) ?> Register</a>
    <a class="btn" href="izin_register.php" target="_blank" rel="noopener"><?= icon('printer', 15) ?> Cetak Register</a>
    <?php if ($canW): ?><a class="btn primary" href="module.php?m=company_permits&amp;a=new"><?= icon('plus', 16) ?> Izin Baru</a><?php endif ?>
  </div>
</div>
<div class="kpis">
  <a class="kpi" href="#semua"><p>Izin &amp; Sertifikat Aktif</p><div><b><?= $st['active'] ?></b><small><?= $st['no_owner'] ?> tanpa penanggung jawab</small></div></a>
  <a class="kpi" href="#perlu"><p>Kedaluwarsa</p><div><b><?= $st['expired'] ?></b><small class="<?= $st['expired'] ? 'red' : '' ?>">segera perpanjang</small></div></a>
  <a class="kpi" href="#perlu"><p>Segera Berakhir</p><div><b><?= $st['soon'] ?></b><small><?= $st['renewing'] ?> perpanjangan diproses</small></div></a>
  <a class="kpi" href="#semua"><p>Tanpa Berkas Scan</p><div><b><?= $st['no_file'] ?></b><small class="<?= $st['no_file'] ? 'red' : '' ?>">bukti belum dilampirkan</small></div></a>
</div>

<section class="card pad" id="perlu" style="margin-top:16px">
  <p class="mono eyebrow">PENGINGAT KEDALUWARSA</p><h3>Perlu tindakan <span class="badge b-gray"><?= count($ov['attention']) ?></span></h3>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Izin / sertifikat</th><th>Jenis</th><th>Nomor</th><th>Berlaku sampai</th><th>Sisa</th><th>Status</th><th>Perpanjangan</th><th>Penanggung jawab</th><th class="r">Detail</th></tr></thead><tbody>
  <?php if (!$ov['attention']): ?><tr><td colspan="9" class="empty">Tidak ada izin yang kedaluwarsa atau segera berakhir.</td></tr><?php endif ?>
  <?php foreach ($ov['attention'] as $r): ?>
    <tr><td><b><?= e($r['title']) ?></b><small class="muted"><?= e($r['code']) ?></small></td><td><?= e($r['doc_type']) ?></td><td><?= e($r['doc_no']) ?></td><td><?= e(fdate($r['expiry_date'])) ?></td>
      <td><?= e(izn_days_text(izn_days_left($r['expiry_date']))) ?></td><td><?= badge($r['validity_status']) ?></td><td><?= badge($r['renewal_status']) ?></td><td><?= e($r['owner_name'] ?: '—') ?></td>
      <td class="r acts"><a href="izin_berkas.php?id=<?= (int)$r['id'] ?>" title="Rincian &amp; berkas"><?= icon('file', 16) ?></a></td></tr>
  <?php endforeach ?></tbody></table></div>
</section>

<?php if ($ov['audits']): ?>
<section class="card pad" style="margin-top:16px">
  <p class="mono eyebrow">AUDIT SURVEILANS / EVALUASI</p><h3>Jadwal mendekat atau terlewat <span class="badge b-gray"><?= count($ov['audits']) ?></span></h3>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Izin / sertifikat</th><th>Jenis</th><th>Tanggal</th><th>Penanggung jawab</th><th class="r">Detail</th></tr></thead><tbody>
  <?php foreach ($ov['audits'] as $r): ?>
    <tr><td><b><?= e($r['title']) ?></b><small class="muted"><?= e($r['code']) ?></small></td><td><?= e($r['doc_type']) ?></td><td<?= $r['audit_date'] < date('Y-m-d') ? ' class="err"' : '' ?>><?= e(fdate($r['audit_date'])) ?></td><td><?= e($r['owner_name'] ?: '—') ?></td>
      <td class="r acts"><a href="izin_berkas.php?id=<?= (int)$r['id'] ?>"><?= icon('file', 16) ?></a></td></tr>
  <?php endforeach ?></tbody></table></div>
</section>
<?php endif ?>

<section class="card pad" id="semua" style="margin-top:16px">
  <p class="mono eyebrow">REGISTER</p><h3>Semua izin &amp; sertifikat aktif <span class="badge b-gray"><?= count($ov['all']) ?></span></h3>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Jenis</th><th>Izin / sertifikat</th><th>Nomor</th><th>Penerbit</th><th>Terbit</th><th>Berlaku sampai</th><th>Status</th><th>Berkas</th><th class="r">Detail</th></tr></thead><tbody>
  <?php if (!$ov['all']): ?><tr><td colspan="9" class="empty">Belum ada izin atau sertifikat terdaftar.</td></tr><?php endif ?>
  <?php foreach ($ov['all'] as $r): ?>
    <tr><td><?= e($r['doc_type']) ?></td><td><b><?= e($r['title']) ?></b><small class="muted"><?= e($r['code']) ?> · PJ <?= e($r['owner_name'] ?: '—') ?></small></td><td><?= e($r['doc_no']) ?></td><td><?= e($r['issuer'] ?: '—') ?></td>
      <td><?= $r['issue_date'] ? e(fdate($r['issue_date'])) : '—' ?></td><td><?= $r['expiry_date'] ? e(fdate($r['expiry_date'])) : 'tanpa batas' ?></td><td><?= badge($r['validity_status']) ?></td>
      <td><?= $r['file_stored'] ? 'Ada' : '<span class="err">Belum</span>' ?></td><td class="r acts"><a href="izin_berkas.php?id=<?= (int)$r['id'] ?>"><?= icon('file', 16) ?></a></td></tr>
  <?php endforeach ?></tbody></table></div>
</section>

<section class="card pad" style="margin-top:16px">
  <p class="mono eyebrow">KELENGKAPAN JENIS UTAMA</p><h3>Jenis utama yang belum terdaftar <span class="badge b-gray"><?= count($ov['core_missing']) ?></span></h3>
  <?php if (!$ov['core_missing']): ?><p class="muted">Semua jenis utama sudah punya catatan aktif.</p>
  <?php else: ?>
  <p class="muted" style="margin:0 0 8px">Informasi saja, bukan penetapan kewajiban: tidak semua usaha memerlukan semua jenis ini. Daftarkan yang berlaku bagi usaha Anda.</p>
  <ul><?php foreach ($ov['core_missing'] as $t): ?><li><?= e($t) ?></li><?php endforeach ?></ul><?php endif ?>
</section>
<?php layout_bottom();
