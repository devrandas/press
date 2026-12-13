<?php
// Desain Kartu ID Karyawan: unggah gambar latar (depan & belakang) yang berlaku untuk semua kartu.
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/hooks.php';
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/idcard.php';
require_login();
menu_require('employees');   // Akses Menu User
emp_require_ready();

$self = 'karyawan_desain.php';
$sides = ['front' => 'Depan', 'back' => 'Belakang'];

// ---------- POST: unggah / hapus latar, atur warna teks
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$_POST && !$_FILES && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        flash('Ukuran file melebihi batas server (' . ini_get('post_max_size') . '). Pilih gambar yang lebih kecil.', 'red');
        header('Location: ' . $self); exit;
    }
    csrf_check(); if (!can_write()) { http_response_code(403); exit('Akses ditolak'); }
    $do = $_POST['do'] ?? ''; $side = emp_bg_side((string)($_POST['side'] ?? 'front')); $lbl = mb_strtolower($sides[$side]);
    if ($do === 'bg') {
        $files = capa_files('emp_bg');
        if (!$files) flash('Pilih file gambar terlebih dahulu.', 'red');
        else { $err = emp_bg_set($side, $files[0]); flash($err ? 'Latar gagal disimpan: ' . $err . '.' : 'Latar kartu ' . $lbl . ' berhasil disimpan.', $err ? 'red' : 'ok'); }
    } elseif ($do === 'bg_del') {
        emp_bg_set($side, null, true); flash('Latar kartu ' . $lbl . ' dihapus. Kartu kembali memakai desain standar.');
    } elseif ($do === 'text') {
        emp_bg_set_text((string)($_POST['text'] ?? 'auto')); flash('Warna teks kartu disimpan.');
    }
    header('Location: ' . $self); exit;
}

$bg = emp_bg(true);
$hasAny = $bg['front'] || $bg['back'];
$url = emp_verify_url('0123456789abcdef0123456789abcdef');   // QR contoh pada pratinjau
$co = brand_company();

layout_top('Desain Kartu ID', 'employees');
$fl = flash();
if ($fl): ?><div class="alert <?= $fl[1] === 'ok' ? 'green' : 'red' ?>"><?= e($fl[0]) ?></div><?php endif ?>
<div class="page-head">
  <div><p class="mono eyebrow">MASTER · KARYAWAN · DESAIN KARTU ID</p>
    <h1>Desain Kartu ID</h1>
    <p class="muted">Gambar latar berlaku untuk <b>semua</b> Kartu ID karyawan (pratinjau di layar dan PDF cetak).</p></div>
  <div class="head-acts"><a class="btn" href="module.php?m=employees"><?= icon('back', 15) ?> Kembali ke Karyawan</a></div>
</div>

<div class="alert amber-note" style="margin-bottom:16px">
  Ukuran kartu CR80 potret (54 x 85,6 mm, rasio 5 : 8). Siapkan gambar ber-rasio sama (mis. <b>638 x 1011 px</b> atau lebih besar) agar tidak terpotong; gambar lain dipotong di bagian tengah.
  Biarkan area <b>foto</b> (tengah-atas), <b>nama</b> dan <b>NIK</b> (bawah) tidak terlalu ramai agar tulisan tetap terbaca. Kotak foto dan kotak QR tetap putih.
</div>

<div class="ptw-grid">
  <div>
    <section class="card pad">
      <h3>Pratinjau kartu</h3>
      <div class="idc-wrap">
        <?php [$fc, $fs] = emp_bg_css('front'); ?>
        <div class="idc<?= $fc ?>"<?= $fs ?>>
          <div class="idc-top"><?= brand_logo_html() ?><div><b><?= e(mb_strtoupper($co)) ?></b><small>KARTU IDENTITAS KARYAWAN</small></div></div>
          <div class="idc-ph"><span>NK</span></div>
          <div class="idc-nm">NAMA KARYAWAN</div>
          <div class="idc-sub">Jabatan<br>Departemen</div>
          <div class="idc-nik">NIK 0000000000</div>
        </div>
        <?php [$bc, $bs] = emp_bg_css('back'); ?>
        <div class="idc back<?= $bc ?>"<?= $bs ?>>
          <div class="idc-top">VERIFIKASI KARTU</div>
          <div class="idc-qr"><?= QrCode::svg($url, 132) ?></div>
          <div class="idc-cap">PINDAI UNTUK VERIFIKASI</div>
          <p>Halaman verifikasi terbuka untuk umum, tanpa login.</p>
          <p style="margin-top:auto;margin-bottom:20px">Kartu ini milik <?= e($co) ?>. Bila ditemukan, mohon kembalikan ke HSE / HR.</p>
        </div>
      </div>
      <p class="muted" style="text-align:center;margin:10px 0 0;font-size:12px">Data pada pratinjau hanya contoh. Kartu asli ada di halaman detail tiap karyawan.</p>
    </section>
  </div>

  <aside class="card pad qr-card">
    <h3>Gambar latar</h3>
    <?php if (!can_write()): ?><p class="muted">Anda hanya dapat melihat desain. Mengubah latar membutuhkan peran Admin, HSE Manager, atau Supervisor.</p><?php endif ?>
    <?php foreach ($sides as $sd => $name): $has = (bool)$bg[$sd]; ?>
      <?php if (can_write()): ?>
      <form method="post" enctype="multipart/form-data" class="emp-photo-form"<?= $sd === 'front' ? ' style="border:0;margin-top:0;padding-top:0"' : '' ?>>
        <input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="bg"><input type="hidden" name="side" value="<?= $sd ?>">
        <h4>Kartu <?= e(mb_strtolower($name)) ?></h4>
        <small><?= $has ? 'Latar sudah terpasang.' : 'Belum ada latar: memakai desain standar.' ?> JPG / PNG / WebP, maks. 10 MB.</small>
        <input type="file" name="emp_bg" accept="image/*" required>
        <div class="row"><button class="btn primary"><?= icon('upload', 15) ?> <?= $has ? 'Ganti latar' : 'Unggah latar' ?></button></div>
      </form>
      <?php if ($has): ?>
      <form method="post" class="emp-photo-form" style="border:0;padding-top:0;margin-top:6px" onsubmit="return confirm('Hapus latar kartu <?= e(mb_strtolower($name)) ?>?')">
        <input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="bg_del"><input type="hidden" name="side" value="<?= $sd ?>">
        <div class="row"><button class="btn"><?= icon('trash', 15) ?> Hapus latar <?= e(mb_strtolower($name)) ?></button></div>
      </form>
      <?php endif ?>
      <?php endif ?>
    <?php endforeach ?>
    <?php if (can_write() && $hasAny): ?>
    <form method="post" class="emp-photo-form">
      <input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="text">
      <h4>Warna teks pada kartu</h4>
      <small>Otomatis memilih teks gelap untuk latar terang dan teks putih untuk latar gelap. Ubah bila hasilnya kurang terbaca.</small>
      <select name="text">
        <?php foreach (['auto' => 'Otomatis', 'dark' => 'Gelap (untuk latar terang)', 'light' => 'Putih (untuk latar gelap)'] as $k => $t): ?>
        <option value="<?= $k ?>"<?= $bg['text'] === $k ? ' selected' : '' ?>><?= e($t) ?></option>
        <?php endforeach ?>
      </select>
      <div class="row"><button class="btn">Simpan warna teks</button></div>
    </form>
    <?php endif ?>
  </aside>
</div>
<?php layout_bottom();
