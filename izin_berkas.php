<?php
// Rincian izin / sertifikat perusahaan dan berkas scan-nya. Unggah / lepas = staf; lihat & unduh = pemegang menu Perizinan & Sertifikasi.
// Berkas disimpan di uploads/perizinan dengan nama acak, isinya diperiksa, dan sidik SHA-256 dicatat. Berkas lama tidak pernah dihapus dari server.
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';
require_login();
menu_require('company_permits');   // Akses Menu User
if (!izn_ready()) { http_response_code(500); exit('Tabel Perizinan & Sertifikasi belum ada. Jalankan migrate_perizinan.sql.'); }

$id = (int)($_GET['id'] ?? 0);
$r = izn_fetch($id);
if (!$r) { http_response_code(404); exit('Data tidak ditemukan.'); }
$label = $r['code'] . ' · ' . $r['title'];
$self = 'izin_berkas.php?id=' . $id;

if (isset($_GET['dl'])) {
    $path = rg_upload_path('perizinan', $r['file_stored']);
    if (!$path || !is_file($path)) { http_response_code(404); exit('Berkas tidak ditemukan.'); }
    rg_send_file($path, (string)$r['file_orig'], 'Izin_' . $r['code']); exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$_POST && !$_FILES && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) { flash('Ukuran berkas melebihi batas server (' . ini_get('post_max_size') . ').', 'red'); header('Location: ' . $self); exit; }
    csrf_check(); if (!can_write()) { http_response_code(403); exit('Akses ditolak'); }
    $do = (string)($_POST['do'] ?? '');
    if ($do === 'upload') {
        $f = doc_upload_field('file');
        if (!$f) flash('Pilih berkas terlebih dahulu.', 'red');
        else {
            [$meta, $err] = rg_store_upload($f, 'perizinan', IZN_EXT, 'izin_berkas.php');
            if ($err) flash($err, 'red');
            else {
                db()->prepare('UPDATE company_permits SET file_stored=?, file_orig=?, file_size=?, file_sha256=? WHERE id=?')->execute([$meta['file_stored'], $meta['file_orig'], $meta['file_size'], $meta['file_sha256'], $id]);
                audit_log('file_add', 'company_permits', $id, $label, 'Berkas diunggah: ' . $meta['file_orig'] . ' (' . doc_size_text((int)$meta['file_size']) . ', SHA-256 ' . substr($meta['file_sha256'], 0, 12) . '…)');
                flash('Berkas tersimpan.');
            }
        }
    } elseif ($do === 'remove' && !empty($r['file_stored'])) {
        db()->prepare('UPDATE company_permits SET file_stored=NULL, file_orig=NULL, file_size=NULL, file_sha256=NULL WHERE id=?')->execute([$id]);
        audit_log('file_delete', 'company_permits', $id, $label, 'Berkas dilepas dari data: ' . $r['file_orig'] . ' (berkas tetap tersimpan di server)');
        flash('Berkas dilepas dari data ini.');
    } elseif ($do === 'renewal' && in_array((string)($_POST['renewal_status'] ?? ''), IZN_RENEWAL, true)) {
        $ns = (string)$_POST['renewal_status'];
        db()->prepare('UPDATE company_permits SET renewal_status=? WHERE id=?')->execute([$ns, $id]);
        audit_log('update', 'company_permits', $id, $label, 'Status perpanjangan: ' . $r['renewal_status'] . ' → ' . $ns);
        flash('Status perpanjangan diperbarui.');
    }
    header('Location: ' . $self); exit;
}

$canW = can_write();
$has = !empty($r['file_stored']) && is_file((string)rg_upload_path('perizinan', $r['file_stored']));
$st = (string)$r['validity_status'];
$tone = ['Berlaku' => 'green', 'Segera Berakhir' => 'amber', 'Kedaluwarsa' => 'red'][$st] ?? 'gray';
$left = izn_days_left($r['expiry_date']);
$links = izn_linked_obligations($id);
layout_top('Rincian Izin & Sertifikat', 'company_permits');
$fl = flash();
if ($fl): ?><div class="alert <?= $fl[1] === 'ok' ? 'green' : 'red' ?>"><?= e($fl[0]) ?></div><?php endif ?>
<div class="page-head"><div><p class="mono eyebrow">PERIZINAN &amp; SERTIFIKASI · <?= e(strtoupper($r['doc_type'])) ?></p><h1><?= e($r['title']) ?></h1><p class="muted"><span class="mono code"><?= e($r['code']) ?></span> · <?= e($r['doc_no']) ?></p></div>
  <div class="head-acts"><a class="btn" href="module.php?m=company_permits"><?= icon('back', 15) ?> Kembali</a>
    <?php if ($canW): ?><a class="btn" href="module.php?m=company_permits&amp;a=edit&amp;id=<?= $id ?>"><?= icon('edit', 15) ?> Ubah data / perpanjangan</a><?php endif ?>
    <a class="btn" href="izin.php"><?= icon('award', 15) ?> Papan</a></div></div>

<div class="ptw-state <?= e($tone) ?>"><span class="dot-s"></span><b><?= e($st ?: '—') ?></b>
  <span><?php
    if ($st === 'Kedaluwarsa') echo 'Berakhir ' . e(fdate($r['expiry_date'])) . ' (' . e(izn_days_text($left)) . '). Kegiatan yang bergantung pada izin ini berisiko melanggar hukum: percepat perpanjangan.';
    elseif ($st === 'Segera Berakhir') echo 'Berakhir ' . e(fdate($r['expiry_date'])) . ' (' . e(izn_days_text($left)) . '). Proses perpanjangan' . ($r['renewal_status'] === 'Sedang Diproses' ? ' sedang berjalan.' : ' belum dimulai.');
    elseif ($st === 'Berlaku') echo $r['expiry_date'] ? 'Berlaku sampai ' . e(fdate($r['expiry_date'])) . ' (' . e(izn_days_text($left)) . ').' : 'Berlaku selama kegiatan usaha berjalan.';
    else echo 'Catatan ini tidak dipantau masa berlakunya.';
  ?></span></div>

<div class="g2 wide-left">
  <section class="card pad"><h3>Rincian</h3>
    <dl class="dl">
      <div><dt>Penerbit</dt><dd><?= e($r['issuer'] ?: '—') ?><?= $r['legal_basis'] ? '<small>' . e($r['legal_basis']) . '</small>' : '' ?></dd></div>
      <div><dt>Ruang lingkup</dt><dd><?= $r['scope'] ? nl2br(e($r['scope'])) : '—' ?></dd></div>
      <div><dt>Masa berlaku</dt><dd><?= e($r['issue_date'] ? fdate($r['issue_date']) : '—') ?> s.d. <?= e($r['expiry_date'] ? fdate($r['expiry_date']) : 'tanpa batas waktu') ?><small>Pengingat <?= izn_remind_days($r) ?> hari sebelum berakhir</small></dd></div>
      <div><dt>Penanggung jawab</dt><dd><?= $r['owner_name'] ? e($r['owner_name']) : '<span class="muted">Belum ditetapkan</span>' ?><?= $r['dept_name'] ? '<small>' . e($r['dept_name']) . '</small>' : '' ?></dd></div>
      <?php if ($r['audit_date']): ?><div><dt>Audit surveilans</dt><dd><?= e(fdate($r['audit_date'])) ?><?= $r['audit_date'] < date('Y-m-d') ? ' <span class="err">terlewat</span>' : '' ?></dd></div><?php endif ?>
      <div><dt>Status perpanjangan</dt><dd><?= badge($r['renewal_status']) ?>
        <?php if ($canW && in_array($st, ['Segera Berakhir', 'Kedaluwarsa'], true)): ?>
        <form method="post" style="display:inline-flex;gap:6px;margin-left:8px"><input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="renewal">
          <select name="renewal_status"><?php foreach (IZN_RENEWAL as $o): ?><option<?= $o === $r['renewal_status'] ? ' selected' : '' ?>><?= e($o) ?></option><?php endforeach ?></select><button class="btn sm">Simpan</button></form><?php endif ?></dd></div>
      <div><dt>Status catatan</dt><dd><?= badge($r['record_status']) ?></dd></div>
      <div><dt>Berkas</dt><dd><?php if ($has): ?><a href="<?= e($self) ?>&amp;dl=1" target="_blank" rel="noopener"><?= icon('download', 15) ?> <?= e($r['file_orig']) ?></a><small><?= e(doc_size_text((int)$r['file_size'])) ?> · SHA-256 <?= e(substr((string)$r['file_sha256'], 0, 16)) ?>…</small><?php else: ?><span class="muted">Belum ada berkas</span><?php endif ?></dd></div>
      <?php if ($links): ?><div><dt>Dipakai sebagai bukti</dt><dd><?php foreach ($links as $l): ?><a class="lnk" href="regulasi_eval.php?id=<?= (int)$l['id'] ?>"><?= e($l['code']) ?></a> <?= badge($l['compliance']) ?><small><?= e($l['reg_number'] . ($l['clause'] ? ' ' . $l['clause'] : '')) ?></small><?php endforeach ?></dd></div><?php endif ?>
      <?php if ($r['notes']): ?><div><dt>Catatan</dt><dd><?= nl2br(e($r['notes'])) ?></dd></div><?php endif ?>
    </dl></section>
  <?php if ($canW): ?>
  <section class="card pad"><h3><?= $has ? 'Ganti berkas' : 'Unggah berkas' ?></h3>
    <form method="post" enctype="multipart/form-data"><input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="upload">
      <p><input type="file" name="file" accept=".<?= e(implode(',.', IZN_EXT)) ?>" required></p>
      <p class="muted">Jenis berkas: <?= e(implode(', ', IZN_EXT)) ?> (PDF disarankan), maksimum <?= DOC_MAX_BYTES / 1048576 ?> MB. Isi berkas diperiksa, bukan hanya ekstensinya. Berkas lama tetap tersimpan di server dan tercatat di Jejak Audit.</p>
      <button class="btn primary"><?= icon('plus', 15) ?> Simpan berkas</button></form>
    <?php if ($has): ?><form method="post" style="margin-top:12px" onsubmit="return confirm('Lepaskan berkas dari data ini? Berkas tetap tersimpan di server.')"><input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="remove"><button class="btn sm"><?= icon('trash', 14) ?> Lepas berkas</button></form><?php endif ?>
  </section>
  <?php endif ?>
</div>
<?php layout_bottom();
