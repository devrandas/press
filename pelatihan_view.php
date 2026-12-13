<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/hooks.php';
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/pelatihan.php';
require_login();
menu_require('training_records');
if (!trn_ensure_schema()) { http_response_code(500); exit('Pembaruan database diperlukan: jalankan migrate_pelatihan.sql di phpMyAdmin.'); }

$r = trn_fetch_by_id((int)($_GET['id'] ?? 0));
if (!$r) { http_response_code(404); exit('Catatan pelatihan tidak ditemukan.'); }
$v = trn_validity($r);
$url = trn_verify_url((string)$r['verify_token']);
$localhost = (bool)preg_match('#^https?://(localhost|127\.|\[::1\])#i', $url);
$id = (int)$r['id'];

layout_top('Catatan Pelatihan', 'training_records');
?>
<div class="page-head">
  <div><p class="mono eyebrow">PELATIHAN & KOMPETENSI · CATATAN PELATIHAN</p>
    <h1><?= e(trn_cert_no($r)) ?></h1>
    <p class="muted"><?= e($r['emp_name'] ?: '—') ?> · <?= e($r['t_title'] ?: '—') ?></p></div>
  <div class="head-acts">
    <a class="btn" href="module.php?m=training_records"><?= icon('back', 15) ?> Kembali</a>
    <?php if (can_write()): ?><a class="btn" href="module.php?m=training_records&a=edit&id=<?= $id ?>"><?= icon('edit', 15) ?> Ubah</a><?php endif ?>
    <a class="btn primary" href="pelatihan_pdf.php?id=<?= $id ?>"><?= icon('download', 15) ?> Unduh Sertifikat PDF</a>
  </div>
</div>

<div class="ptw-state <?= e($v['tone']) ?>"><span class="dot-s"></span><b><?= e($v['label']) ?></b><span><?= e($v['note']) ?></span></div>
<?php if ($localhost): ?>
<div class="alert red">Alamat QR saat ini memakai <b>localhost</b>, sehingga tidak dapat dibuka dari perangkat lain. Isi <code>APP_URL</code> di <code>.env</code> dengan alamat publik aplikasi sebelum mencetak sertifikat.</div>
<?php endif ?>

<div class="ptw-grid">
  <section class="card pad">
    <h3>Informasi pelatihan</h3>
    <dl class="dl">
      <div><dt>No. sertifikat</dt><dd><span class="mono code"><?= e(trn_cert_no($r)) ?></span></dd></div>
      <div><dt>Peserta</dt><dd><?= e(trim(($r['nik'] ? $r['nik'] . ' - ' : '') . $r['emp_name'])) ?><small><?= e(implode(' · ', array_filter([(string)$r['emp_pos'], (string)$r['emp_dept']]))) ?></small></dd></div>
      <div><dt>Pelatihan</dt><dd><?= e($r['t_title'] ?: '—') ?><small><?= e(implode(' · ', array_filter([(string)$r['t_code'], (string)$r['t_cat'], (string)$r['t_provider'], $r['t_duration'] ? $r['t_duration'] . ' jam' : '']))) ?></small></dd></div>
      <div><dt>Tanggal</dt><dd><?= e(fdate($r['training_date'])) ?></dd></div>
      <div><dt>Berlaku sampai</dt><dd><?= e(fdate($r['expiry_date'])) ?></dd></div>
      <div><dt>Nilai</dt><dd><?= e($r['score'] !== null && $r['score'] !== '' ? (string)$r['score'] : '—') ?></dd></div>
      <div><dt>Hasil</dt><dd><?= badge($r['result']) ?></dd></div>
    </dl>
  </section>

  <aside class="card pad qr-card">
    <h3>QR Code verifikasi</h3>
    <div class="qr-box"><?= QrCode::svg($url, 200) ?></div>
    <p class="muted qr-help">Pindai untuk memeriksa keaslian sertifikat. Halaman verifikasi terbuka untuk umum, tanpa login. QR yang sama tercetak pada sertifikat PDF.</p>
    <div class="url-box"><input type="text" id="vurl" value="<?= e($url) ?>" readonly onclick="this.select()"><button type="button" class="btn" id="copyBtn" title="Salin tautan"><?= icon('copy', 15) ?></button></div>
    <div class="qr-acts">
      <a class="btn" href="<?= e($url) ?>" target="_blank" rel="noopener"><?= icon('external', 15) ?> Buka halaman verifikasi</a>
      <a class="btn primary" href="pelatihan_pdf.php?id=<?= $id ?>"><?= icon('download', 15) ?> Unduh PDF</a>
    </div>
  </aside>
</div>
<script>
document.getElementById('copyBtn').addEventListener('click', function () {
  var i = document.getElementById('vurl'); i.select();
  (navigator.clipboard ? navigator.clipboard.writeText(i.value) : Promise.reject()).catch(function () { document.execCommand('copy'); });
  var b = this, h = b.innerHTML; b.textContent = 'Tersalin'; setTimeout(function () { b.innerHTML = h; }, 1400);
});
</script>
<?php layout_bottom();
