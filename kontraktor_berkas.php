<?php
// Berkas scan untuk dokumen perusahaan kontraktor (?e=doc) dan sertifikat pekerja (?e=cert). Unggah / hapus = staf; unduh = semua pengguna login.
// Berkas disimpan di uploads/doc dengan nama acak, isinya diperiksa, dan sidik SHA-256 dicatat. Berkas lama tidak pernah dihapus dari server.
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';
require_login();
menu_require('contractor_docs');   // Akses Menu User
if (!kont_ensure_schema()) { http_response_code(500); exit('Database belum dimigrasi. Jalankan migrate_kontraktor.sql (lihat README).'); }

$e = (string)($_GET['e'] ?? ''); $id = (int)($_GET['id'] ?? 0);
if (!in_array($e, ['doc', 'cert'], true)) { http_response_code(404); exit('Jenis tidak dikenal.'); }
$tbl = $e === 'doc' ? 'contractor_docs' : 'contractor_certs';
$s = db()->prepare("SELECT * FROM `$tbl` WHERE id = ? AND deleted_at IS NULL"); $s->execute([$id]);
$r = $s->fetch();
if (!$r) { http_response_code(404); exit('Data tidak ditemukan.'); }
if ($e === 'doc') {
    $x = db()->prepare('SELECT name FROM contractors WHERE id = ?'); $x->execute([(int)$r['contractor_id']]);
    $owner = (string)$x->fetchColumn(); $type = (string)$r['doc_type']; $no = (string)$r['doc_no']; $back = 'module.php?m=contractor_docs';
} else {
    $x = db()->prepare('SELECT w.name, c.name AS cn FROM contractor_workers w LEFT JOIN contractors c ON c.id = w.contractor_id WHERE w.id = ?'); $x->execute([(int)$r['worker_id']]);
    $o = $x->fetch() ?: ['name' => '', 'cn' => '']; $owner = $o['name'] . ' (' . $o['cn'] . ')'; $type = (string)$r['cert_type']; $no = (string)$r['cert_no']; $back = 'module.php?m=contractor_certs';
}
$label = $owner . ' · ' . $type . ($no !== '' ? ' · ' . $no : '');
$self = 'kontraktor_berkas.php?e=' . $e . '&id=' . $id;

// ---------- unduh
if (isset($_GET['dl'])) {
    $path = doc_file_path($r['file_stored']);
    if (!$path || !is_file($path)) { http_response_code(404); exit('Berkas tidak ditemukan.'); }
    $ext = doc_ext((string)$r['file_orig']); $mime = DOC_EXT[$ext] ?? 'application/octet-stream';
    $inline = in_array($ext, ['pdf', 'png', 'jpg', 'jpeg'], true);
    $dl = preg_replace('/[^A-Za-z0-9._-]+/', '_', $type . '_' . ($no !== '' ? $no : $id)) . '.' . $ext;
    while (ob_get_level()) ob_end_clean();
    header('Content-Type: ' . $mime); header('Content-Length: ' . filesize($path));
    header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . $dl . '"');
    header('X-Content-Type-Options: nosniff'); header('Cache-Control: private, no-store');
    readfile($path); exit;
}

// ---------- unggah / hapus (staf)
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
                db()->prepare("UPDATE `$tbl` SET file_stored=?, file_orig=?, file_size=?, file_sha256=? WHERE id=?")->execute([$meta['file_stored'], $meta['file_orig'], $meta['file_size'], $meta['file_sha256'], $id]);
                audit_log('file_add', $tbl, $id, $label, 'Berkas diunggah: ' . $meta['file_orig'] . ' (' . doc_size_text((int)$meta['file_size']) . ', SHA-256 ' . substr($meta['file_sha256'], 0, 12) . '…)');
                flash('Berkas tersimpan.');
            }
        }
    } elseif ($do === 'remove' && !empty($r['file_stored'])) {
        db()->prepare("UPDATE `$tbl` SET file_stored=NULL, file_orig=NULL, file_size=NULL, file_sha256=NULL WHERE id=?")->execute([$id]);
        audit_log('file_delete', $tbl, $id, $label, 'Berkas dilepas dari data: ' . $r['file_orig'] . ' (berkas tetap tersimpan di server)');
        flash('Berkas dilepas dari data ini.');
    }
    header('Location: ' . $self); exit;
}

$has = !empty($r['file_stored']) && is_file((string)doc_file_path($r['file_stored']));
$stt = kont_date_status($r['expiry_date'] ?: null);
layout_top('Berkas ' . ($e === 'doc' ? 'Dokumen Kontraktor' : 'Sertifikat Pekerja'), $e === 'doc' ? 'contractor_docs' : 'contractor_certs');
$fl = flash();
if ($fl): ?><div class="alert <?= $fl[1] === 'ok' ? 'green' : 'red' ?>"><?= e($fl[0]) ?></div><?php endif ?>
<div class="page-head"><div><p class="mono eyebrow">KONTRAKTOR &amp; TAMU · BERKAS</p><h1><?= e($type) ?></h1><p class="muted"><?= e($owner) ?><?= $no !== '' ? ' · ' . e($no) : '' ?></p></div>
  <div class="head-acts"><a class="btn" href="<?= e($back) ?>"><?= icon('back', 15) ?> Kembali</a></div></div>
<div class="g2 wide-left">
  <section class="card pad"><h3>Berkas scan <?= badge($stt) ?></h3>
    <dl class="dl">
      <div><dt>Berlaku sampai</dt><dd><?= e($r['expiry_date'] ? fdate($r['expiry_date']) : 'Tanpa batas waktu') ?></dd></div>
      <div><dt>Penerbit</dt><dd><?= e($r['issuer'] ?: '—') ?></dd></div>
      <div><dt>Berkas</dt><dd><?php if ($has): ?><a href="<?= e($self) ?>&dl=1" target="_blank" rel="noopener"><?= icon('download', 15) ?> <?= e($r['file_orig']) ?></a><small><?= e(doc_size_text((int)$r['file_size'])) ?> · SHA-256 <?= e(substr((string)$r['file_sha256'], 0, 16)) ?>…</small><?php else: ?><span class="muted">Belum ada berkas</span><?php endif ?></dd></div>
    </dl></section>
  <?php if (can_write()): ?>
  <section class="card pad"><h3><?= $has ? 'Ganti berkas' : 'Unggah berkas' ?></h3>
    <form method="post" enctype="multipart/form-data"><input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="upload">
      <p><input type="file" name="file" accept=".pdf,.png,.jpg,.jpeg,.doc,.docx,.xls,.xlsx" required></p>
      <p class="muted">PDF / gambar / Word / Excel, maks. <?= (int)(DOC_MAX_BYTES / 1048576) ?> MB. Isi berkas diperiksa; berkas lama tetap tersimpan di server.</p>
      <button class="btn primary"><?= icon('plus', 15) ?> Simpan berkas</button></form>
    <?php if ($has): ?><form method="post" style="margin-top:12px" onsubmit="return confirm('Lepas berkas dari data ini?')"><input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="remove"><button class="btn danger-o">Lepas berkas</button></form><?php endif ?>
  </section>
  <?php endif ?>
</div>
<?php layout_bottom();
