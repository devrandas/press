<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/hooks.php';
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/idcard.php';
require_login();
menu_require('employees');   // Akses Menu User
emp_require_ready();

$id = (int)($_GET['id'] ?? 0);
$self = 'karyawan_view.php?id=' . $id;

// ---------- POST: unggah / hapus foto, terbitkan ulang QR
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$_POST && !$_FILES && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        flash('Ukuran file melebihi batas server (' . ini_get('post_max_size') . '). Pilih foto yang lebih kecil.', 'red');
        header('Location: ' . $self); exit;
    }
    csrf_check(); if (!can_write()) { http_response_code(403); exit('Akses ditolak'); }
    if (!emp_fetch('e.id = ?', [$id])) { http_response_code(404); exit('Karyawan tidak ditemukan.'); }
    $do = $_POST['do'] ?? '';
    if ($do === 'photo') {
        $files = capa_files('emp_photo');
        if (!$files) flash('Pilih file foto terlebih dahulu.', 'red');
        else { $err = emp_set_photo($id, $files[0]); flash($err ? 'Foto gagal disimpan: ' . $err . '.' : 'Foto karyawan berhasil disimpan.', $err ? 'red' : 'ok'); }
    } elseif ($do === 'photo_del') {
        emp_set_photo($id, null, true); flash('Foto karyawan dihapus.');
    } elseif ($do === 'regen') {
        emp_regen_token($id); flash('Kode QR baru diterbitkan. QR pada kartu lama sudah tidak berlaku, cetak ulang kartunya.');
    }
    header('Location: ' . $self); exit;
}

$r = emp_fetch_by_id($id);
if (!$r) { http_response_code(404); exit('Karyawan tidak ditemukan.'); }

$v = emp_validity($r);
$url = emp_verify_url($r['verify_token']);
$hasPhoto = !empty($r['photo_file']) && is_file((string)emp_path($r['photo_file']));
$photoSrc = 'emp_photo.php?id=' . (int)$r['id'] . '&v=' . substr((string)$r['photo_file'], 0, 8);
$localhost = (bool)preg_match('#^https?://(localhost|127\.|\[::1\])#i', $url);
$off = $r['status'] !== 'Aktif';
[$fgC, $fgS] = emp_bg_css('front'); [$bkC, $bkS] = emp_bg_css('back');   // latar kartu (Desain Kartu ID)

layout_top('Kartu ID Karyawan', 'employees');
$fl = flash();
if ($fl): ?><div class="alert <?= $fl[1] === 'ok' ? 'green' : 'red' ?>"><?= e($fl[0]) ?></div><?php endif ?>
<div class="page-head">
  <div><p class="mono eyebrow">MASTER · KARYAWAN · KARTU ID</p>
    <h1><?= e($r['name']) ?></h1>
    <p class="muted">NIK <?= e($r['nik'] ?: '—') ?><?= $r['position'] ? ' · ' . e($r['position']) : '' ?></p></div>
  <div class="head-acts">
    <a class="btn" href="module.php?m=employees"><?= icon('back', 15) ?> Kembali</a>
    <?php if (can_write()): ?><a class="btn" href="module.php?m=employees&a=edit&id=<?= (int)$r['id'] ?>"><?= icon('edit', 15) ?> Ubah</a><?php endif ?>
    <a class="btn" href="karyawan_desain.php"><?= icon('image', 15) ?> Desain Kartu</a>
    <a class="btn primary" href="karyawan_pdf.php?id=<?= (int)$r['id'] ?>"><?= icon('download', 15) ?> Unduh PDF Kartu</a>
  </div>
</div>

<div class="ptw-state <?= e($v['tone']) ?>"><span class="dot-s"></span><b><?= e($v['label']) ?></b><span><?= e($v['note']) ?></span></div>
<?php if ($localhost): ?>
<div class="alert red">Alamat QR saat ini memakai <b>localhost</b>, sehingga tidak dapat dibuka dari perangkat lain. Isi <code>APP_URL</code> di <code>.env</code> dengan alamat publik aplikasi sebelum mencetak kartu.</div>
<?php endif ?>
<?php if (!$hasPhoto): ?><div class="alert amber-note" style="margin-bottom:16px">Karyawan ini belum punya foto. Unggah foto di panel kanan agar tampil pada kartu dan halaman verifikasi.</div><?php endif ?>

<div class="ptw-grid">
  <div>
    <section class="card pad">
      <h3>Pratinjau kartu</h3>
      <div class="idc-wrap">
        <div class="idc<?= $off ? ' off' : '' ?><?= $fgC ?>"<?= $fgS ?>>
          <div class="idc-top"><?= brand_logo_html() ?><div><b><?= e(mb_strtoupper(brand_company())) ?></b><small>KARTU IDENTITAS KARYAWAN</small></div></div>
          <div class="idc-ph"><?php if ($hasPhoto): ?><img src="<?= e($photoSrc) ?>" alt="Foto <?= e($r['name']) ?>"><?php else: ?><span><?= e(emp_initials((string)$r['name'])) ?></span><?php endif ?></div>
          <div class="idc-nm"><?= e($r['name']) ?></div>
          <div class="idc-sub"><?= e($r['position'] ?: '—') ?><?= $r['dept_name'] ? '<br>' . e($r['dept_name']) : '' ?></div>
          <div class="idc-nik">NIK <?= e($r['nik'] ?: '—') ?></div>
        </div>
        <div class="idc back<?= $off ? ' off' : '' ?><?= $bkC ?>"<?= $bkS ?>>
          <div class="idc-top">VERIFIKASI KARTU</div>
          <div class="idc-qr"><?= QrCode::svg($url, 132) ?></div>
          <div class="idc-cap">PINDAI UNTUK VERIFIKASI</div>
          <p>Halaman verifikasi terbuka untuk umum, tanpa login.</p>
          <p style="margin-top:auto;margin-bottom:20px">Kartu ini milik <?= e(brand_company()) ?>. Bila ditemukan, mohon kembalikan ke HSE / HR.</p>
        </div>
      </div>
    </section>
    <section class="card pad">
      <h3>Data karyawan</h3>
      <dl class="dl">
        <div><dt>NIK</dt><dd><span class="mono code"><?= e($r['nik'] ?: '—') ?></span></dd></div>
        <div><dt>Nama lengkap</dt><dd><?= e($r['name']) ?></dd></div>
        <div><dt>Jabatan</dt><dd><?= e($r['position'] ?: '—') ?></dd></div>
        <div><dt>Departemen</dt><dd><?= e($r['dept_name'] ?: '—') ?></dd></div>
        <div><dt>No. HP</dt><dd><?= e($r['phone'] ?: '—') ?></dd></div>
        <div><dt>Tanggal masuk</dt><dd><?= e(fdate($r['join_date'])) ?></dd></div>
        <div><dt>Status</dt><dd><?= badge($r['status']) ?></dd></div>
      </dl>
    </section>
  </div>

  <aside class="card pad qr-card">
    <h3>QR Code verifikasi</h3>
    <div class="qr-box"><?= QrCode::svg($url, 200) ?></div>
    <p class="muted qr-help">Pindai untuk memeriksa keaslian kartu. Halaman verifikasi terbuka untuk umum: menampilkan foto, nama, jabatan, departemen, NIK tersamar, dan status. No. HP dan tanggal masuk tidak ditampilkan.</p>
    <div class="url-box"><input type="text" id="vurl" value="<?= e($url) ?>" readonly onclick="this.select()"><button type="button" class="btn" id="copyBtn" title="Salin tautan"><?= icon('copy', 15) ?></button></div>
    <div class="qr-acts">
      <a class="btn" href="<?= e($url) ?>" target="_blank" rel="noopener"><?= icon('external', 15) ?> Buka halaman verifikasi</a>
      <a class="btn primary" href="karyawan_pdf.php?id=<?= (int)$r['id'] ?>"><?= icon('download', 15) ?> Unduh PDF Kartu</a>
    </div>
    <?php if (can_write()): ?>
    <form method="post" enctype="multipart/form-data" class="emp-photo-form">
      <input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="photo">
      <h4>Foto karyawan</h4>
      <div class="emp-mini"><div class="ph"><?php if ($hasPhoto): ?><img src="<?= e($photoSrc) ?>" alt=""><?php else: ?><b><?= e(emp_initials((string)$r['name'])) ?></b><?php endif ?></div>
        <small>JPG / PNG / WebP. Otomatis dipotong potret 3:4 dan diperkecil. Di ponsel, tombol ini juga membuka kamera.</small></div>
      <input type="file" name="emp_photo" accept="image/*" required>
      <div class="row"><button class="btn primary"><?= icon('camera', 15) ?> <?= $hasPhoto ? 'Ganti foto' : 'Unggah foto' ?></button></div>
    </form>
    <?php if ($hasPhoto): ?>
    <form method="post" class="emp-photo-form" style="border:0;padding-top:0;margin-top:6px" onsubmit="return confirm('Hapus foto karyawan ini?')">
      <input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="photo_del">
      <div class="row"><button class="btn"><?= icon('trash', 15) ?> Hapus foto</button></div>
    </form>
    <?php endif ?>
    <form method="post" class="emp-photo-form" onsubmit="return confirm('Terbitkan kode QR baru? QR pada kartu lama akan langsung tidak berlaku.')">
      <input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="regen">
      <h4>Kartu hilang?</h4><small>Terbitkan kode QR baru; QR pada kartu lama otomatis tidak berlaku.</small>
      <div class="row"><button class="btn">Terbitkan ulang QR</button></div>
    </form>
    <?php endif ?>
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
