<?php
// Berkas scan izin / rekomendasi pihak pengelola limbah B3. Unggah / lepas = staf; unduh = pengguna yang punya menu Izin Limbah B3.
// Berkas disimpan di uploads/doc dengan nama acak, isinya diperiksa, dan sidik SHA-256 dicatat. Berkas lama tidak pernah dihapus dari server.
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';
require_login();
menu_require('lb3_permits');   // Akses Menu User
if (!lb3_ready()) { http_response_code(500); exit('Database belum dimigrasi. Jalankan migrate_limbah.sql (lihat README).'); }

$id = (int)($_GET['id'] ?? 0);
$s = db()->prepare('SELECT p.*, t.name AS partner_name FROM lb3_permits p LEFT JOIN lb3_partners t ON t.id = p.partner_id WHERE p.id = ? AND p.deleted_at IS NULL'); $s->execute([$id]);
$r = $s->fetch();
if (!$r) { http_response_code(404); exit('Data tidak ditemukan.'); }
$label = $r['partner_name'] . ' · ' . $r['doc_type'] . ' · ' . $r['doc_no'];
$self = 'limbah_berkas.php?id=' . $id;

if (isset($_GET['dl'])) {
    $path = doc_file_path($r['file_stored']);
    if (!$path || !is_file($path)) { http_response_code(404); exit('Berkas tidak ditemukan.'); }
    $ext = doc_ext((string)$r['file_orig']); $mime = DOC_EXT[$ext] ?? 'application/octet-stream';
    $inline = in_array($ext, ['pdf', 'png', 'jpg', 'jpeg'], true);
    $dl = preg_replace('/[^A-Za-z0-9._-]+/', '_', 'Izin_LB3_' . $r['doc_no']) . '.' . $ext;
    while (ob_get_level()) ob_end_clean();
    header('Content-Type: ' . $mime); header('Content-Length: ' . filesize($path));
    header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . $dl . '"');
    header('X-Content-Type-Options: nosniff'); header('Cache-Control: private, no-store');
    readfile($path); exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$_POST && !$_FILES && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) { flash('Ukuran berkas melebihi batas server (' . ini_get('post_max_size') . ').', 'red'); header('Location: ' . $self); exit; }
    csrf_check(); if (!can_write()) { http_response_code(403); exit('Akses ditolak'); }
    $do = (string)($_POST['do'] ?? '');
    if ($do === 'upload') {
        $f = doc_upload_field('file');
        if (!$f) flash('Pilih berkas terlebih dahulu.', 'red');
        else {
            [$meta, $err] = doc_store_file($f);
            if ($err) flash($err, 'red');
            else {
                db()->prepare('UPDATE lb3_permits SET file_stored=?, file_orig=?, file_size=?, file_sha256=? WHERE id=?')->execute([$meta['file_stored'], $meta['file_orig'], $meta['file_size'], $meta['file_sha256'], $id]);
                audit_log('file_add', 'lb3_permits', $id, $label, 'Berkas diunggah: ' . $meta['file_orig'] . ' (' . doc_size_text((int)$meta['file_size']) . ', SHA-256 ' . substr($meta['file_sha256'], 0, 12) . '…)');
                flash('Berkas tersimpan.');
            }
        }
    } elseif ($do === 'remove' && !empty($r['file_stored'])) {
        db()->prepare('UPDATE lb3_permits SET file_stored=NULL, file_orig=NULL, file_size=NULL, file_sha256=NULL WHERE id=?')->execute([$id]);
        audit_log('file_delete', 'lb3_permits', $id, $label, 'Berkas dilepas dari data: ' . $r['file_orig'] . ' (berkas tetap tersimpan di server)');
        flash('Berkas dilepas dari data ini.');
    }
    header('Location: ' . $self); exit;
}

$has = !empty($r['file_stored']) && is_file((string)doc_file_path($r['file_stored']));
layout_top('Berkas Izin Limbah B3', 'lb3_permits');
$fl = flash();
if ($fl): ?><div class="alert <?= $fl[1] === 'ok' ? 'green' : 'red' ?>"><?= e($fl[0]) ?></div><?php endif ?>
<div class="page-head"><div><p class="mono eyebrow">LIMBAH B3 · BERKAS IZIN</p><h1><?= e($r['doc_type']) ?></h1><p class="muted"><?= e($r['partner_name']) ?> · <?= e($r['doc_no']) ?></p></div>
  <div class="head-acts"><a class="btn" href="module.php?m=lb3_permits"><?= icon('back', 15) ?> Kembali</a></div></div>
<div class="g2 wide-left">
  <section class="card pad"><h3>Berkas scan <?= badge($r['status']) ?></h3>
    <dl class="dl">
      <div><dt>Berlaku</dt><dd><?= e(fdate($r['issue_date'])) ?> s.d. <?= e($r['expiry_date'] ? fdate($r['expiry_date']) : 'tanpa batas waktu') ?></dd></div>
      <div><dt>Kode limbah tercakup</dt><dd><?= e($r['scope_codes'] ?: '—') ?></dd></div>
      <div><dt>Berkas</dt><dd><?php if ($has): ?><a href="<?= e($self) ?>&amp;dl=1" target="_blank" rel="noopener"><?= icon('download', 15) ?> <?= e($r['file_orig']) ?></a><small><?= e(doc_size_text((int)$r['file_size'])) ?> · SHA-256 <?= e(substr((string)$r['file_sha256'], 0, 16)) ?>…</small><?php else: ?><span class="muted">Belum ada berkas</span><?php endif ?></dd></div>
    </dl></section>
  <?php if (can_write()): ?>
  <section class="card pad"><h3><?= $has ? 'Ganti berkas' : 'Unggah berkas' ?></h3>
    <form method="post" enctype="multipart/form-data"><input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="upload">
      <p><input type="file" name="file" accept=".pdf,.png,.jpg,.jpeg,.doc,.docx" required></p>
      <p class="muted">PDF / gambar / Word, maks. <?= (int)(DOC_MAX_BYTES / 1048576) ?> MB. Isi berkas diperiksa; berkas lama tetap tersimpan di server.</p>
      <button class="btn primary"><?= icon('plus', 15) ?> Simpan berkas</button></form>
    <?php if ($has): ?><form method="post" style="margin-top:12px" onsubmit="return confirm('Lepas berkas dari data ini?')"><input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="remove"><button class="btn danger-o">Lepas berkas</button></form><?php endif ?>
  </section>
  <?php endif ?>
</div>
<?php layout_bottom();
