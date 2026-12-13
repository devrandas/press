<?php
// Foto Pekerja Kontraktor (untuk kartu QR dan verifikasi). ?id=PEKERJA -> halaman unggah (staf); &img=1 -> gambar (hanya pengguna login berwenang).
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';
require_login();
if (!kont_ensure_schema()) { http_response_code(500); exit('Database belum dimigrasi. Jalankan migrate_kontraktor.sql.'); }
kfoto_ensure_column();

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$s = db()->prepare('SELECT w.*, c.name AS contractor_name FROM contractor_workers w LEFT JOIN contractors c ON c.id = w.contractor_id WHERE w.id = ? AND w.deleted_at IS NULL');
$s->execute([$id]); $w = $s->fetch();
if (!$w) { http_response_code(404); exit('Pekerja tidak ditemukan.'); }

if (isset($_GET['img'])) {
    if (!kfoto_can_view()) { http_response_code(403); exit('Akses ditolak'); }
    kfoto_send((string)($w['photo_file'] ?? ''));
}

if (!can_write()) { http_response_code(403); exit('Akses ditolak'); }
$self = 'pekerja_foto.php?id=' . $id;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$_POST && !$_FILES && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) { flash('Ukuran foto melebihi batas server (' . ini_get('post_max_size') . ').', 'red'); header('Location: ' . $self); exit; }
    csrf_check();
    $do = (string)($_POST['do'] ?? '');
    if ($do === 'upload') { $err = kfoto_set($id, hazard_file('photo')); flash($err ?: 'Foto pekerja tersimpan.', $err ? 'red' : 'ok'); }
    elseif ($do === 'remove') { kfoto_set($id, null, true); flash('Foto dilepas dari data pekerja.'); }
    header('Location: ' . $self); exit;
}

$has = kfoto_has($w);
$fl = flash();
layout_top('Foto Pekerja Kontraktor', 'contractor_workers');
if ($fl): ?><div class="alert <?= $fl[1] === 'ok' ? 'green' : 'red' ?>"><?= e($fl[0]) ?></div><?php endif ?>
<div class="page-head"><div><p class="mono eyebrow">KONTRAKTOR &amp; TAMU · FOTO</p><h1><?= e($w['name']) ?></h1>
  <p class="muted"><?= e((string)$w['contractor_name']) ?> · <?= e((string)$w['position']) ?> · <span class="mono"><?= e((string)$w['code']) ?></span></p></div>
  <div class="head-acts"><a class="btn" href="module.php?m=contractor_workers"><?= icon('back', 15) ?> Kembali</a>
    <?php if ($has): ?><a class="btn primary" href="kartu_pekerja.php?id=<?= $id ?>" target="_blank" rel="noopener"><?= icon('qr', 15) ?> Cetak kartu</a><?php endif ?></div></div>
<div class="g2 wide-left">
  <section class="card pad"><h3>Foto saat ini <?= $has ? badge('Aktif') : '<span class="badge b-red">Belum ada</span>' ?></h3>
    <?php if ($has): ?><img src="<?= e(kfoto_url($w)) ?>" alt="Foto <?= e($w['name']) ?>" style="width:180px;height:230px;object-fit:cover;border-radius:10px;border:1px solid var(--line,#ddd)">
    <?php else: ?><p class="muted">Pekerja tanpa foto <?= kfoto_required() ? '<b>tidak dapat dicetak kartunya</b> dan berstatus <b>Tidak Boleh Masuk</b>' : 'belum dapat diverifikasi wajahnya' ?>. Unggah foto di samping.</p><?php endif ?>
    <?php if ($has): ?><form method="post" style="margin-top:10px" onsubmit="return confirm('Lepas foto dari data pekerja?')"><input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="do" value="remove"><button class="btn sm">Lepas foto</button></form><?php endif ?></section>
  <section class="card pad"><h3><?= $has ? 'Ganti foto' : 'Unggah foto' ?></h3>
    <form method="post" enctype="multipart/form-data" class="upl-form"><input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="do" value="upload">
      <label><span>Foto wajah *</span><input type="file" name="photo" accept="image/*" required></label>
      <button class="btn primary">Simpan foto</button></form>
    <p class="muted" style="font-size:12px">Foto wajah dari depan, jelas, tanpa kacamata gelap atau masker, latar polos. Format JPG / PNG / WebP. Foto dipakai di kartu QR dan hanya tampil bagi petugas yang login saat QR dipindai (UU PDP). Perubahan tercatat di Jejak Audit.</p></section>
</div>
<?php layout_bottom();
