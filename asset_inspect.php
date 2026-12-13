<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/hooks.php';
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/inspeksi.php';
require_login();
insp_require_ready();

$id = (int)($_GET['id'] ?? 0);
$r = insp_fetch($id);
if (!$r) { http_response_code(404); exit('Inspeksi tidak ditemukan.'); }
$self = 'asset_inspect.php?id=' . $id;
$canW = can_write();
$draft = $r['status'] === 'Draft';

// ---------- POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$_POST && !$_FILES && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        flash('Ukuran total file melebihi batas server (' . ini_get('post_max_size') . '). Unggah lebih sedikit foto sekaligus lalu simpan draf.', 'red');
        header('Location: ' . $self); exit;
    }
    csrf_check();
    if (!$canW) { http_response_code(403); exit('Akses ditolak'); }
    $do = (string)($_POST['do'] ?? '');

    if ($do === 'again') { // inspeksi ulang untuk aset yang sama (verifikasi setelah perbaikan)
        [$nid, $err] = insp_create((int)$r['equipment_id'], (int)$r['template_id'] ?: null, date('Y-m-d'), (int)$r['inspector_id'] ?: null);
        if ($err) { flash($err, 'red'); header('Location: ' . $self); exit; }
        header('Location: asset_inspect.php?id=' . $nid); exit;
    }
    if (!$draft) { flash('Inspeksi ini sudah diselesaikan dan tidak dapat diubah.', 'red'); header('Location: ' . $self); exit; }

    $items = insp_items($id);
    insp_save_answers($id, $_POST, $items);
    $del = array_map('intval', (array)($_POST['del_photo'] ?? []));
    if ($del) insp_delete_photos($del, $id);
    $warn = [];
    foreach ($items as $it) {
        $files = capa_files('ph_' . (int)$it['id']);
        if (!$files) continue;
        [, $errs] = insp_save_photos($id, (int)$it['id'], $files, (string)(user()['name'] ?? ''));
        foreach ($errs as $x) $warn[] = 'Butir ' . (int)$it['seq'] . ': ' . $x;
    }
    if ($do === 'finish') {
        $errs = insp_validate_finish($id);
        if ($errs) {
            flash('Inspeksi belum dapat diselesaikan. ' . implode(' ', $errs) . ($warn ? ' Foto bermasalah: ' . implode('; ', $warn) . '.' : ''), 'red');
        } else {
            [$ok, $msg, $n] = insp_finish($id, (int)($_POST['pic_id'] ?? 0) ?: null);
            if ($ok) flash('Inspeksi selesai: ' . $msg . '. ' . ($n ? $n . ' CAPA diterbitkan otomatis.' : 'Tidak ada temuan, jadwal berikutnya diperbarui.') . ($warn ? ' Catatan foto: ' . implode('; ', $warn) . '.' : ''), $warn ? 'red' : 'ok');
            else flash($msg, 'red');
        }
    } else {
        flash($warn ? 'Draf disimpan, tetapi sebagian foto tidak dapat diproses: ' . implode('; ', $warn) . '.' : 'Draf inspeksi disimpan.', $warn ? 'red' : 'ok');
    }
    header('Location: ' . $self); exit;
}

$items = insp_items($id);
$photos = insp_photos($id);
$tally = insp_tally($items);
$st = insp_state($r);
[$capaTot, $capaDone] = insp_capa_progress($items);
$emps = $draft ? db()->query("SELECT id, CONCAT(nik,' - ',name) AS l FROM employees WHERE deleted_at IS NULL OR id = " . (int)$r['inspector_id'] . " ORDER BY l")->fetchAll() : [];
$ins = $r['ins_name'] ? e(($r['ins_nik'] ? $r['ins_nik'] . ' - ' : '') . $r['ins_name']) . '<small>' . e($r['ins_pos'] ?: '') . '</small>' : '—';

layout_top('Inspeksi Aset', 'asset_insp');
$fl = flash();
?>
<?php if ($fl): ?><div class="alert <?= $fl[1] === 'ok' ? 'green' : 'red' ?>"><?= e($fl[0]) ?></div><?php endif ?>

<div class="print-only print-head">
  <div class="ph-brand"><?= brand_logo_html('ph') ?><div><b><?= e(mb_strtoupper(brand_company())) ?></b><span><?= e(brand()['system']) ?></span></div></div>
  <div class="ph-title"><span>INSPEKSI ASET KESELAMATAN</span><b><?= e($r['code']) ?></b></div>
</div>

<div class="page-head">
  <div><p class="mono eyebrow">INSPEKSI &amp; KEPATUHAN · INSPEKSI ASET</p>
    <h1><?= e($r['code']) ?></h1>
    <p class="muted"><?= e($r['eq_code'] . ' · ' . $r['eq_name']) ?><?= $r['template_name'] ? ' · ' . e($r['template_name']) : '' ?></p></div>
  <div class="head-acts">
    <a class="btn" href="inspeksi_aset.php"><?= icon('back', 15) ?> Kembali</a>
    <?php if (!$draft): ?>
      <button type="button" class="btn" onclick="window.print()"><?= icon('printer', 15) ?> Cetak</button>
      <a class="btn primary" href="asset_inspect_pdf.php?id=<?= $id ?>"><?= icon('download', 16) ?> Unduh PDF</a>
    <?php endif ?>
  </div>
</div>

<div class="ptw-state <?= e($st['tone']) ?>"><span class="dot-s"></span><b><?= e($st['label']) ?></b><span><?= e($st['note']) ?></span></div>

<?php if ($draft && $canW): ?>
<form method="post" enctype="multipart/form-data" id="insp-form">
  <input type="hidden" name="_csrf" value="<?= csrf() ?>">
<?php endif ?>

<section class="card pad">
  <h3>Informasi inspeksi</h3>
  <dl class="dl">
    <div><dt>Aset</dt><dd><?= e($r['eq_code'] . ' · ' . $r['eq_name']) ?><small><?= e(trim(($r['eq_type'] ?: '') . ' · ' . ($r['eq_loc'] ?: ''), ' ·')) ?></small></dd></div>
    <div><dt>Kondisi aset saat ini</dt><dd><?= badge($r['eq_cond']) ?></dd></div>
    <?php if ($draft && $canW): ?>
    <div><dt>Tanggal inspeksi</dt><dd><input type="date" name="inspect_date" value="<?= e($r['inspect_date']) ?>" required></dd></div>
    <div><dt>Inspektor</dt><dd><select name="inspector_id"><option value="">— pilih —</option>
      <?php foreach ($emps as $q): ?><option value="<?= (int)$q['id'] ?>"<?= (int)$r['inspector_id'] === (int)$q['id'] ? ' selected' : '' ?>><?= e($q['l']) ?></option><?php endforeach ?></select></dd></div>
    <?php else: ?>
    <div><dt>Tanggal inspeksi</dt><dd><?= e(fdate($r['inspect_date'])) ?></dd></div>
    <div><dt>Inspektor</dt><dd><?= $ins ?></dd></div>
    <div><dt>Hasil</dt><dd><?= $draft ? badge('Draft') : badge($r['result']) ?></dd></div>
    <div><dt>Skor kepatuhan</dt><dd><?= $r['score'] !== null ? (int)$r['score'] . '%' : '—' ?><small><?= $tally['ok'] ?> sesuai · <?= $tally['fail'] ?> tidak sesuai · <?= $tally['na'] ?> N/A</small></dd></div>
    <?php endif ?>
  </dl>
</section>

<section class="card pad">
  <h3>Checklist <span class="muted pcount-h"><?= $tally['total'] ?> butir<?= $draft ? ' · ' . ($tally['total'] - $tally['blank']) . ' terjawab' : '' ?></span></h3>
  <?php if ($draft && $canW): ?><div class="alert amber-note">Jawab setiap butir. Butir <b>Tidak Sesuai</b> wajib diberi catatan dan minimal satu foto; saat inspeksi diselesaikan, CAPA diterbitkan otomatis untuk tiap temuan.</div><?php endif ?>
  <div class="ck-list">
  <?php foreach ($items as $it): $iid = (int)$it['id']; $res = (string)($it['result'] ?? ''); $ph = $photos[$iid] ?? [];
      $cls = $res === 'Tidak Sesuai' ? 'fail' : ($res === 'Sesuai' ? 'pass' : ''); ?>
    <div class="ck-row <?= $cls ?>">
      <div class="ck-head">
        <div class="ck-q"><span class="ck-no"><?= (int)$it['seq'] ?></span><?= e($it['question']) ?> <?= !empty($it['critical']) ? '<span class="badge b-red">Kritis</span>' : '' ?>
          <?php if (!empty($it['criteria'])): ?><small>Kriteria: <?= e($it['criteria']) ?></small><?php endif ?></div>
        <?php if (!$draft || !$canW): ?><div><?= $res !== '' ? badge($res) : '<span class="muted">Belum dijawab</span>' ?></div><?php endif ?>
      </div>

      <?php if ($draft && $canW): ?>
        <div class="ck-opts">
          <?php foreach ([['Sesuai', 'ok'], ['Tidak Sesuai', 'bad'], ['N/A', 'na']] as [$v, $k]): ?>
            <label class="ck-opt"><input type="radio" name="res[<?= $iid ?>]" value="<?= e($v) ?>"<?= $res === $v ? ' checked' : '' ?>><span class="<?= $k ?>"><?= e($v) ?></span></label>
          <?php endforeach ?>
        </div>
        <input type="text" class="ck-note" name="note[<?= $iid ?>]" value="<?= e($it['note'] ?? '') ?>" maxlength="500" placeholder="Catatan / uraian temuan (wajib bila Tidak Sesuai)">
        <?php if ($ph): ?><div class="pgrid mini">
          <?php foreach ($ph as $p): ?>
          <label class="pfig"><img src="asset_inspect_photo.php?id=<?= (int)$p['id'] ?>" alt="" loading="lazy">
            <span class="pdelchk"><b>Foto</b><span><input type="checkbox" name="del_photo[]" value="<?= (int)$p['id'] ?>"> Hapus</span></span></label>
          <?php endforeach ?></div><?php endif ?>
        <label class="ck-file"><span><?= icon('camera', 14) ?> Foto bukti</span><input type="file" name="ph_<?= $iid ?>[]" accept="image/*" multiple></label>
      <?php else: ?>
        <?php if (!empty($it['note'])): ?><p class="prose" style="margin:8px 0 0"><?= e($it['note']) ?></p><?php endif ?>
        <?php if ($ph): ?><div class="pgrid mini">
          <?php foreach ($ph as $p): ?><a class="pfig" href="asset_inspect_photo.php?id=<?= (int)$p['id'] ?>" target="_blank" rel="noopener"><img src="asset_inspect_photo.php?id=<?= (int)$p['id'] ?>" alt="" loading="lazy"></a><?php endforeach ?></div><?php endif ?>
        <?php if (!empty($it['capa_id'])): $cs = capa_state(['status' => $it['capa_status'], 'due_date' => $it['capa_due'], 'completed_date' => $it['capa_completed']]); ?>
          <p class="ck-capa"><?= icon('check', 14) ?> Tindak lanjut: <a class="lnk" href="capa_view.php?id=<?= (int)$it['capa_id'] ?>"><?= e($it['capa_code']) ?></a>
            <span class="badge b-<?= e($cs['tone']) ?>"><?= e($cs['label']) ?></span> <span class="muted"><?= e($cs['note']) ?></span></p>
        <?php endif ?>
      <?php endif ?>
    </div>
  <?php endforeach ?>
  </div>
</section>

<?php if ($draft && $canW): ?>
<section class="card pad no-print">
  <h3>Catatan &amp; penyelesaian</h3>
  <div class="fgrid" style="margin-top:12px">
    <label class="full"><span>Catatan umum inspektor (opsional)</span><textarea name="notes" rows="3"><?= e($r['notes'] ?? '') ?></textarea></label>
    <label><span>PIC untuk CAPA yang diterbitkan</span><select name="pic_id"><option value="">— belum ditentukan —</option>
      <?php foreach ($emps as $q): ?><option value="<?= (int)$q['id'] ?>"<?= (int)$r['inspector_id'] === (int)$q['id'] ? ' selected' : '' ?>><?= e($q['l']) ?></option><?php endforeach ?></select></label>
  </div>
  <p class="muted" style="margin:12px 0 0;font-size:12px">Butir kritis: target CAPA <?= INSP_DUE_CRITICAL ?> hari, butir lain <?= INSP_DUE_NORMAL ?> hari. Setelah selesai, kondisi aset dan jadwal inspeksi berikutnya diperbarui otomatis (temuan kritis menjadi <b>Rusak</b> dan dijadwalkan ulang ≤ <?= INSP_REINSPECT_CRITICAL ?> hari).</p>
  <div class="form-foot"><a class="btn" href="inspeksi_aset.php">Tutup</a>
    <button class="btn" name="do" value="save"><?= icon('edit', 15) ?> Simpan draf</button>
    <button class="btn primary" name="do" value="finish" onclick="return confirm('Selesaikan inspeksi? Setelah selesai, jawaban tidak dapat diubah dan CAPA akan diterbitkan untuk setiap temuan.')"><?= icon('shieldcheck', 15) ?> Selesaikan inspeksi</button></div>
</section>
</form>
<?php else: ?>
  <?php if (trim((string)$r['notes']) !== ''): ?><section class="card pad"><h3>Catatan inspektor</h3><p class="prose"><?= nl2br(e($r['notes'])) ?></p></section><?php endif ?>

  <?php if (!$draft): ?>
  <section class="card pad no-print">
    <h3>Tindak lanjut</h3>
    <?php if ($capaTot): ?>
      <p class="prose"><b><?= $capaDone ?> dari <?= $capaTot ?></b> CAPA hasil inspeksi ini sudah selesai.
        <?= $capaDone === $capaTot ? 'Seluruh perbaikan selesai. Lakukan inspeksi ulang untuk memverifikasi dan memulihkan kondisi aset.' : 'Pantau CAPA yang masih terbuka di menu Tindakan Korektif.' ?></p>
    <?php else: ?><p class="prose">Tidak ada temuan. Jadwal inspeksi berikutnya aset ini: <b><?php $s = db()->prepare('SELECT next_inspection FROM equipment WHERE id=?'); $s->execute([$r['equipment_id']]); echo e(fdate($s->fetchColumn())); ?></b>.</p><?php endif ?>
    <div class="head-acts" style="justify-content:flex-start;margin-top:10px">
      <a class="btn" href="inspeksi_aset.php?equipment=<?= (int)$r['equipment_id'] ?>#riwayat">Riwayat aset ini</a>
      <?php if ($canW): ?><form method="post"><input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="again"><button class="btn primary"><?= icon('clipboard', 15) ?> Inspeksi ulang aset ini</button></form><?php endif ?>
    </div>
  </section>
  <?php endif ?>
<?php endif ?>

<div class="print-only print-sign">
  <?php foreach ([['Inspektor', (string)$r['ins_name']], ['Verifikator HSE', ''], ['Disetujui · HSE Manager', '']] as [$role, $nm]): ?>
    <div><b><?= e(mb_strtoupper($role)) ?></b><span>Tanggal : ...... / ...... / ..........</span><i></i><em><?= e($nm !== '' ? $nm : '(................................)') ?></em></div>
  <?php endforeach ?>
</div>
<p class="print-only print-foot">Dicetak oleh <?= e(user()['name']) ?> · <?= e(fdate(date('Y-m-d')) . ' ' . date('H.i')) ?> · <?= e(brand_company()) ?> · QHSES ERP</p>
<?php layout_bottom();
