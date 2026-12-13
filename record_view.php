<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/hooks.php';
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/records.php';
require_once __DIR__ . '/includes/approval_ui.php';
require_login();
rec_require_ready();

$e = (string)($_GET['e'] ?? '');
$def = rec_def($e);
if (!$def) { http_response_code(404); exit('Jenis laporan tidak dikenal.'); }
menu_require($e === 'investigation' ? 'investigations' : 'incidents');   // Akses Menu User
$id = (int)($_GET['id'] ?? 0);
$r = rec_fetch($e, $id);
if (!$r) { http_response_code(404); exit('Laporan tidak ditemukan.'); }
$self = 'record_view.php?e=' . $e . '&id=' . $id;
$listUrl = 'module.php?m=' . $def['module'];
$canW = can_write();

// ---------- POST: unggah / hapus foto / keterangan
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$_POST && !$_FILES && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        flash('Ukuran total file melebihi batas server (' . ini_get('post_max_size') . '). Unggah lebih sedikit foto sekaligus.', 'red');
        header('Location: ' . $self); exit;
    }
    csrf_check();
    if (!$canW) { http_response_code(403); exit('Akses ditolak'); }
    $do = $_POST['do'] ?? '';
    if ($do === 'upload') {
        $files = capa_files('photos');
        if (!$files) flash('Pilih minimal satu foto.', 'red');
        else {
            [$n, $errs] = rec_save_uploads($e, $id, (string)($_POST['kind'] ?? ''), $files, trim((string)($_POST['caption'] ?? '')), user()['name']);
            if ($errs) flash(($n ? $n . ' foto tersimpan. ' : '') . 'Tidak dapat diproses: ' . implode('; ', $errs) . '.', 'red');
            else flash($n . ' foto berhasil diunggah.');
        }
    } elseif ($do === 'delete_photo') {
        flash(rec_delete_photos($e, [(int)($_POST['photo_id'] ?? 0)], $id) ? 'Foto dihapus.' : 'Foto tidak ditemukan.', 'ok');
    } elseif ($do === 'caption') {
        $pid = (int)($_POST['photo_id'] ?? 0); $cap = mb_substr(trim((string)($_POST['caption'] ?? '')), 0, 255) ?: null;
        $o = db()->prepare('SELECT caption, orig_name FROM record_photos WHERE id=? AND entity=? AND record_id=? AND deleted_at IS NULL'); $o->execute([$pid, $e, $id]); $oldPh = $o->fetch();
        db()->prepare('UPDATE record_photos SET caption=? WHERE id=? AND entity=? AND record_id=? AND deleted_at IS NULL')->execute([$cap, $pid, $e, $id]);
        if ($oldPh && (string)$oldPh['caption'] !== (string)$cap) {
            $tb = (string)$def['table'];
            audit_log('update', $tb, $id, audit_code_of($tb, $id), 'Keterangan foto diubah', ['caption' => ['label' => 'Keterangan foto ' . $oldPh['orig_name'], 'old' => $oldPh['caption'], 'new' => $cap]]);
        }
        flash('Keterangan foto disimpan.');
    }
    header('Location: ' . $self); exit;
}

$st = rec_state($e, $r);
$photos = rec_photos($e, $id);
$groups = rec_group($e, $photos);
$month = substr((string)($e === 'incident' ? $r['incident_date'] : $r['inv_date']), 0, 7);
$rcas = $e === 'incident' ? rec_rcas($id) : [];
$printTitle = $e === 'incident' ? 'LAPORAN INSIDEN' : 'INVESTIGASI INSIDEN · ROOT CAUSE ANALYSIS (RCA)';

layout_top($def['label'], $def['module']);
$fl = flash();
?>
<?php if ($fl): ?><div class="alert <?= $fl[1] === 'ok' ? 'green' : 'red' ?>"><?= e($fl[0]) ?></div><?php endif ?>

<div class="print-only print-head">
  <div class="ph-brand"><?= brand_logo_html('ph') ?><div><b><?= e(mb_strtoupper(brand_company())) ?></b><span><?= e(brand()['system']) ?></span></div></div>
  <div class="ph-title"><span><?= e($printTitle) ?></span><b><?= e($r['code']) ?></b></div>
</div>

<div class="page-head">
  <div><p class="mono eyebrow"><?= e($def['eyebrow']) ?></p>
    <h1><?= e($r['code']) ?></h1>
    <p class="muted"><?= e(mb_strimwidth(rec_title($e, $r), 0, 110, '…')) ?></p></div>
  <div class="head-acts">
    <a class="btn" href="<?= e($listUrl) ?>"><?= icon('back', 15) ?> Kembali</a>
    <?php if ($canW): ?><a class="btn" href="module.php?m=<?= e($def['module']) ?>&a=edit&id=<?= $id ?>"><?= icon('edit', 15) ?> Ubah</a><?php endif ?>
    <?php if ($month): ?><a class="btn" href="report_month.php?e=<?= e($e) ?>&month=<?= e($month) ?>"><?= icon('file', 15) ?> Rekap Bulan Ini</a><?php endif ?>
    <button type="button" class="btn" onclick="window.print()"><?= icon('printer', 15) ?> Cetak</button>
    <a class="btn primary" href="record_pdf.php?e=<?= e($e) ?>&id=<?= $id ?>"><?= icon('download', 15) ?> Unduh PDF</a>
  </div>
</div>

<div class="ptw-state <?= e($st[2]) ?>"><span class="dot-s"></span><b><?= e($st[0]) ?></b><span><?= e(rec_title($e, $r)) ?></span></div>

<section class="card pad">
  <h3><?= $e === 'incident' ? 'Informasi insiden' : 'Informasi investigasi' ?></h3>
  <?php rec_html_info($e, $r); ?>
  <?php if ($e === 'investigation' && !empty($r['incident_id'])): ?>
    <p class="muted no-print" style="margin:14px 0 0"><a href="record_view.php?e=incident&id=<?= (int)$r['incident_id'] ?>">Buka laporan insiden <?= e($r['inc_code']) ?> →</a></p>
  <?php endif ?>
</section>

<?php if ($e === 'incident') approval_panel('incident', $r); ?>
<?php if ($e === 'incident') echo ext_panel_html($r, $self); ?>

<section class="card pad photo-sec">
  <h3>Dokumentasi foto <span class="muted pcount-h"><?= count($photos) ?> foto</span></h3>
  <?php if (!$photos): ?>
    <div class="alert amber-note"><?= $e === 'incident' ? 'Belum ada foto yang dilampirkan. Laporan insiden wajib dilengkapi foto.' : 'Belum ada foto yang dilampirkan. RCA wajib dilengkapi foto bukti.' ?></div>
  <?php endif ?>
  <?php rec_html_photos($e, $groups, $canW, $self); ?>
</section>

<?php if ($e === 'incident'): foreach ($rcas as $v): $vg = rec_group('investigation', rec_photos('investigation', (int)$v['id'])); ?>
<section class="card pad rca-box">
  <h3>Investigasi / RCA terkait · <span class="mono code"><?= e($v['code']) ?></span> <?= badge($v['status']) ?>
    <a class="no-print" style="font-size:12px;font-weight:500;margin-left:10px" href="record_view.php?e=investigation&id=<?= (int)$v['id'] ?>">Buka →</a></h3>
  <p class="muted" style="margin:0 0 6px"><?= e(($v['method'] ?: '—') . ' · Ketua tim: ' . rec_person($v['lead_nik'], $v['lead_name'], $v['lead_pos']) . ' · ' . fdate($v['inv_date'])) ?></p>
  <?php foreach (rec_sections('investigation', $v) as $s): ?>
    <h4 class="pkind before"><?= e($s[0]) ?></h4><p class="prose"><?= $s[1] !== '' ? nl2br(e($s[1])) : '<span class="muted">—</span>' ?></p>
  <?php endforeach ?>
  <?php if (!$vg): ?><div class="alert amber-note" style="margin-top:10px">RCA ini belum dilengkapi foto.</div><?php endif ?>
  <?php rec_html_photos('investigation', $vg, false, ''); ?>
</section>
<?php endforeach; endif ?>

<?php if ($canW): ?>
<section class="card pad no-print">
  <h3>Tambah foto</h3>
  <form method="post" enctype="multipart/form-data" class="upl-form">
    <input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="upload">
    <label><span>Jenis foto</span>
      <select name="kind"><?php foreach ($def['kinds'] as $k): ?><option><?= e($k) ?></option><?php endforeach ?></select></label>
    <label class="grow"><span>Keterangan (opsional, berlaku untuk semua foto yang dipilih)</span><input type="text" name="caption" maxlength="255" placeholder="mis. Kondisi lantai licin di area pencucian"></label>
    <label class="grow"><span>Pilih foto (bisa banyak, JPG / PNG / WebP)</span><input type="file" name="photos[]" accept="image/*" multiple required></label>
    <button class="btn primary"><?= icon('camera', 15) ?> Unggah</button>
  </form>
  <p class="muted" style="margin:10px 0 0;font-size:12px">Foto otomatis diperkecil (maks. <?= CAPA_MAX_SIDE ?> px) dan dikonversi ke JPG. Maksimum <?= REC_MAX_PHOTOS ?> foto per laporan. Di ponsel, pilihan ini juga dapat membuka kamera.</p>
</section>
<?php endif ?>

<?php if ($e === 'incident'): approval_print_sign('incident', $r, [1 => (string)($r['rep_name'] ?? '')]); else: ?>
<div class="print-only print-sign">
  <?php foreach (rec_signers($e, $r) as $b): ?>
    <div><b><?= e(mb_strtoupper($b[0])) ?></b><span>Tanggal : ...... / ...... / ..........</span><i></i><em><?= e($b[1] !== '' ? $b[1] : '(................................)') ?></em></div>
  <?php endforeach ?>
</div>
<?php endif ?>
<p class="print-only print-foot">Dicetak oleh <?= e(user()['name']) ?> · <?= e(fdate(date('Y-m-d')) . ' ' . date('H.i')) ?> · <?= e(brand_company()) ?> · QHSES ERP</p>
<?php layout_bottom();
