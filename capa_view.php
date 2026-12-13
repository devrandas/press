<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/hooks.php';
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/capa.php';
require_once __DIR__ . '/includes/approval_ui.php';
require_login();
menu_require('capa');   // Akses Menu User
capa_require_ready();

$id = (int)($_GET['id'] ?? 0);
$r = capa_fetch($id);
if (!$r) { http_response_code(404); exit('CAPA tidak ditemukan.'); }
$self = 'capa_view.php?id=' . $id;
$canW = can_write();

// ---------- POST: unggah / hapus foto
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$_POST && !$_FILES && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        flash('Ukuran total file melebihi batas server (' . ini_get('post_max_size') . '). Unggah lebih sedikit foto sekaligus.', 'red');
        header('Location: ' . $self); exit;
    }
    csrf_check();
    if (!$canW) { http_response_code(403); exit('Akses ditolak'); }
    $do = $_POST['do'] ?? '';
    if ($do === 'upload') {
        $kind = (string)($_POST['kind'] ?? '');
        $files = capa_files('photos');
        if (!$files) flash('Pilih minimal satu foto.', 'red');
        else {
            [$n, $errs] = capa_save_uploads($id, $kind, $files, trim((string)($_POST['caption'] ?? '')), user()['name']);
            if ($errs) flash(($n ? $n . ' foto tersimpan. ' : '') . 'Tidak dapat diproses: ' . implode('; ', $errs) . '.', 'red');
            else flash($n . ' foto berhasil diunggah.');
        }
    } elseif ($do === 'delete_photo') {
        flash(capa_delete_photos([(int)($_POST['photo_id'] ?? 0)], $id) ? 'Foto dihapus.' : 'Foto tidak ditemukan.', 'ok');
    } elseif ($do === 'caption') {
        $pid = (int)($_POST['photo_id'] ?? 0); $cap = mb_substr(trim((string)($_POST['caption'] ?? '')), 0, 255) ?: null;
        $o = db()->prepare('SELECT caption, orig_name FROM capa_photos WHERE id=? AND capa_id=? AND deleted_at IS NULL'); $o->execute([$pid, $id]); $oldPh = $o->fetch();
        db()->prepare('UPDATE capa_photos SET caption=? WHERE id=? AND capa_id=? AND deleted_at IS NULL')->execute([$cap, $pid, $id]);
        if ($oldPh && (string)$oldPh['caption'] !== (string)$cap)
            audit_log('update', 'capa', $id, audit_code_of('capa', $id), 'Keterangan foto diubah', ['caption' => ['label' => 'Keterangan foto ' . $oldPh['orig_name'], 'old' => $oldPh['caption'], 'new' => $cap]]);
        flash('Keterangan foto disimpan.');
    }
    header('Location: ' . $self); exit;
}

$st = capa_state($r);
$photos = capa_photos($id);
$groups = ['Sebelum' => [], 'Sesudah' => []];
foreach ($photos as $ph) $groups[$ph['kind'] === 'Sesudah' ? 'Sesudah' : 'Sebelum'][] = $ph;
$titles = ['Sebelum' => 'Foto sebelum · kondisi temuan', 'Sesudah' => 'Foto sesudah · bukti penyelesaian'];
$pic = $r['pic_name'] ? e(($r['pic_nik'] ? $r['pic_nik'] . ' - ' : '') . $r['pic_name']) . '<small>' . e(implode(' · ', array_filter([$r['pic_pos'], $r['pic_dept']]))) . '</small>' : '—';
$inc = $r['inc_code'] ? e($r['inc_code'] . ($r['inc_loc'] ? ' · ' . $r['inc_loc'] : '')) : '—';

layout_top('Tindakan Korektif (CAPA)', 'capa');
$fl = flash();
?>
<?php if ($fl): ?><div class="alert <?= $fl[1] === 'ok' ? 'green' : 'red' ?>"><?= e($fl[0]) ?></div><?php endif ?>

<div class="print-only print-head">
  <div class="ph-brand"><?= brand_logo_html('ph') ?><div><b><?= e(mb_strtoupper(brand_company())) ?></b><span><?= e(brand()['system']) ?></span></div></div>
  <div class="ph-title"><span>LAPORAN TINDAKAN KOREKTIF &amp; PREVENTIF (CAPA)</span><b><?= e($r['code']) ?></b></div>
</div>

<div class="page-head">
  <div><p class="mono eyebrow">MANAJEMEN INSIDEN · CAPA</p>
    <h1><?= e($r['code']) ?></h1>
    <p class="muted"><?= e(mb_strimwidth((string)$r['action'], 0, 110, '…')) ?></p></div>
  <div class="head-acts">
    <a class="btn" href="module.php?m=capa"><?= icon('back', 15) ?> Kembali</a>
    <?php if ($canW): ?><a class="btn" href="module.php?m=capa&a=edit&id=<?= $id ?>"><?= icon('edit', 15) ?> Ubah</a><?php endif ?>
    <button type="button" class="btn" onclick="window.print()"><?= icon('printer', 15) ?> Cetak</button>
    <a class="btn primary" href="capa_pdf.php?id=<?= $id ?>"><?= icon('download', 15) ?> Unduh PDF</a>
  </div>
</div>

<div class="ptw-state <?= e($st['tone']) ?>"><span class="dot-s"></span><b><?= e($st['label']) ?></b><span><?= e($st['note']) ?></span></div>

<section class="card pad">
  <h3>Informasi CAPA</h3>
  <dl class="dl">
    <div><dt>Kode</dt><dd><span class="mono code"><?= e($r['code']) ?></span></dd></div>
    <div><dt>Sumber</dt><dd><?= e($r['source'] ?: '—') ?></dd></div>
    <div><dt>Insiden terkait</dt><dd><?= $inc ?></dd></div>
    <?php if (!empty($r['insp_code'])): ?><div><dt>Inspeksi aset</dt><dd><a class="lnk" href="asset_inspect.php?id=<?= (int)$r['inspection_id'] ?>"><?= e($r['insp_code']) ?></a><small><?= e(trim(($r['eq_code'] ?? '') . ' · ' . ($r['eq_name'] ?? ''), ' ·')) ?></small></dd></div><?php endif ?>
    <?php if (!empty($r['fnd_code'])): ?><div><dt>Temuan audit</dt><dd><a class="lnk" href="module.php?m=findings&amp;q=<?= urlencode($r['fnd_code']) ?>"><?= e($r['fnd_code']) ?></a><small><?= e(implode(' · ', array_filter([$r['fnd_grade'], $r['fnd_clause'] ? 'Klausul ' . $r['fnd_clause'] : '', $r['fnd_audit'], 'Status temuan: ' . $r['fnd_status']]))) ?></small></dd></div><?php endif ?>
    <div><dt>PIC</dt><dd><?= $pic ?></dd></div>
    <div><dt>Target selesai</dt><dd><?= e(fdate($r['due_date'])) ?></dd></div>
    <div><dt>Tanggal selesai</dt><dd><?= e(fdate($r['completed_date'])) ?></dd></div>
    <div><dt>Status</dt><dd><?= badge($r['status']) ?></dd></div>
  </dl>
  <h3 class="sub">Tindakan korektif</h3>
  <p class="prose"><?= nl2br(e($r['action'])) ?></p>
  <?php if (!empty($r['fnd_desc'])): ?><h3 class="sub">Uraian temuan audit terkait</h3><p class="prose muted"><?= nl2br(e($r['fnd_desc'])) ?></p><?php endif ?>
  <?php if (!empty($r['inc_desc'])): ?><h3 class="sub">Uraian insiden terkait</h3><p class="prose muted"><?= nl2br(e($r['inc_desc'])) ?></p><?php endif ?>
</section>

<?php approval_panel('capa', $r); ?>

<section class="card pad photo-sec">
  <h3>Dokumentasi foto <span class="muted pcount-h"><?= count($photos) ?> foto</span></h3>
  <?php if (!$photos): ?>
    <div class="alert amber-note">Belum ada foto yang dilampirkan. Foto bukti wajib ada sebelum CAPA ditandai <b>Selesai</b>.</div>
  <?php endif ?>
  <?php foreach ($groups as $kind => $list): if (!$list) continue; ?>
    <h4 class="pkind <?= $kind === 'Sesudah' ? 'after' : 'before' ?>"><?= e($titles[$kind]) ?> <small>(<?= count($list) ?>)</small></h4>
    <div class="pgrid">
    <?php foreach ($list as $i => $ph): ?>
      <figure class="pfig">
        <a href="capa_photo.php?id=<?= (int)$ph['id'] ?>" target="_blank" rel="noopener" title="Buka ukuran penuh"><img src="capa_photo.php?id=<?= (int)$ph['id'] ?>" alt="<?= e($kind . ' ' . ($i + 1)) ?>" loading="lazy"></a>
        <figcaption>
          <span class="pk"><?= e($kind) ?> · Foto <?= $i + 1 ?></span>
          <?php if (!empty($ph['caption'])): ?><span class="pcap"><?= e($ph['caption']) ?></span><?php endif ?>
          <span class="pmeta"><?= e(fdate(substr((string)$ph['created_at'], 0, 10))) ?><?= $ph['uploaded_by'] ? ' · ' . e($ph['uploaded_by']) : '' ?></span>
          <?php if ($canW): ?>
          <form method="post" class="pcap-form no-print">
            <input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="caption"><input type="hidden" name="photo_id" value="<?= (int)$ph['id'] ?>">
            <input type="text" name="caption" value="<?= e($ph['caption'] ?? '') ?>" maxlength="255" placeholder="Keterangan foto">
            <button class="btn sm" title="Simpan keterangan">Simpan</button>
          </form>
          <form method="post" class="no-print" onsubmit="return confirm('Hapus foto ini?')">
            <input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="delete_photo"><input type="hidden" name="photo_id" value="<?= (int)$ph['id'] ?>">
            <button class="pdel" title="Hapus foto"><?= icon('trash', 14) ?> Hapus</button>
          </form>
          <?php endif ?>
        </figcaption>
      </figure>
    <?php endforeach ?>
    </div>
  <?php endforeach ?>
</section>

<?php if ($canW): ?>
<section class="card pad no-print">
  <h3>Tambah foto</h3>
  <form method="post" enctype="multipart/form-data" class="upl-form">
    <input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="upload">
    <label><span>Jenis foto</span>
      <select name="kind"><option value="Sebelum">Sebelum (kondisi temuan)</option><option value="Sesudah"<?= $r['status'] === 'Selesai' ? ' selected' : '' ?>>Sesudah (bukti penyelesaian)</option></select></label>
    <label class="grow"><span>Keterangan (opsional, berlaku untuk semua foto yang dipilih)</span><input type="text" name="caption" maxlength="255" placeholder="mis. Pemasangan pelindung gerinda"></label>
    <label class="grow"><span>Pilih foto (bisa banyak, JPG / PNG / WebP)</span><input type="file" name="photos[]" accept="image/*" multiple required></label>
    <button class="btn primary"><?= icon('camera', 15) ?> Unggah</button>
  </form>
  <p class="muted" style="margin:10px 0 0;font-size:12px">Foto otomatis diperkecil (maks. <?= CAPA_MAX_SIDE ?> px) dan dikonversi ke JPG. Maksimum <?= CAPA_MAX_PHOTOS ?> foto per CAPA. Di ponsel, pilihan ini juga dapat membuka kamera.</p>
</section>
<?php endif ?>

<?php approval_print_sign('capa', $r, [1 => (string)$r['pic_name']]); ?>
<p class="print-only print-foot">Dicetak oleh <?= e(user()['name']) ?> · <?= e(fdate(date('Y-m-d')) . ' ' . date('H.i')) ?> · <?= e(brand_company()) ?> · QHSES ERP</p>
<?php layout_bottom();
