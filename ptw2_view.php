<?php
// Rincian PTW Kontraktor, tanda tangan HSE Officer dan tahap akhir (Ship Repair Manager / Project Superintendent), dan penutupan izin.
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';
require_login();
menu_require('ptw2');   // Akses Menu User
if (!ptw2_ready()) { http_response_code(500); exit('Tabel PTW Kontraktor belum ada. Jalankan migrate_ptw2.sql.'); }
$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$p = ptw2_permit($id);
if (!$p) { http_response_code(404); exit('Izin tidak ditemukan.'); }
$u = user();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $do = (string)($_POST['do'] ?? '');
    if ($do === 'sign') $res = ptw2_sign($id, (int)($_POST['step'] ?? 0), (string)($_POST['decision'] ?? ''), (string)($_POST['note'] ?? ''), (string)($_POST['password'] ?? ''), (string)($_POST['totp'] ?? ''));
    elseif ($do === 'complete') $res = ptw2_complete_internal($id);
    elseif ($do === 'gas') {
        $g = ptw2_gas_save($p, $_POST);
        $res = $g[0] ? [true, 'Gas Testing Result ' . $g[2] . ' tersimpan.' . ($g[3] ? ' (' . implode('; ', $g[3]) . ')' : '')] : [false, (string)$g[1]];
    }
    else $res = [false, 'Aksi tidak dikenal.'];
    flash($res[1], $res[0] ? 'ok' : 'red');
    header('Location: ptw2_view.php?id=' . $id); exit;
}

$insp = ptw2_latest_inspection($id);
$step = $p['status'] === 'Menunggu HSE' ? 1 : ($p['status'] === 'Menunggu Persetujuan Akhir' ? 2 : 0);
$right = $step ? ptw2_sign_right($p, $u, $step) : [false, null, ''];
$today = date('Y-m-d');
$hseDuty = hse_on_duty((int)$p['site_id'], $today, $today); $srmDuty = ptw2_srm_on_duty((int)$p['site_id'], $today, $today);
$canClose = $p['status'] === 'Disetujui' && (in_array((string)($u['role'] ?? ''), ['admin', 'hse_manager'], true) || ptw2_sign_right(array_merge($p, ['status' => 'Menunggu HSE']), $u, 1)[0]);
$fl = flash();
layout_top('PTW Kontraktor ' . $p['code'], 'ptw2');
if ($fl): ?><div class="alert <?= $fl[1] === 'ok' ? 'green' : 'red' ?>"><?= e($fl[0]) ?></div><?php endif ?>
<div class="page-head">
  <div><p class="mono eyebrow"><?= e($p['code']) ?> · IZIN KERJA TIPE 2</p><h1>PTW Kontraktor <?= ptw2_badge((string)$p['status']) ?></h1><p class="muted"><?= e($p['work_type']) ?> · <?= e((string)$p['site_name']) ?> · <?= e((string)$p['contractor_name']) ?></p></div>
  <div class="head-acts"><a class="btn" href="ptw2.php"><?= icon('back', 15) ?> Daftar</a><a class="btn" href="#qr-verifikasi">QR Code</a><a class="btn" href="ptw2_pdf.php?id=<?= $id ?>">Unduh PDF</a><a class="btn primary" href="ptw2_cetak.php?id=<?= $id ?>" target="_blank"><?= icon('printer', 15) ?> Cetak</a></div>
</div>
<?php if ($insp && (int)$insp['is_safe'] === 0 && in_array($p['status'], PTW2_OPEN, true)): ?><div class="alert red"><b>Safety kontraktor menyatakan area TIDAK AMAN.</b> Keputusan izin tetap pada HSE Officer dan Ship Repair Manager / Project Superintendent; baca alasan inspeksi di bawah.</div><?php endif ?>
<section class="card pad"><?php ptw2_detail_html($p, fn(int $pid): string => 'ptw2_foto.php?id=' . $pid, 'ptw2_pdf.php?id=' . $id); ?></section>

<?php if ($step === 1 && ptw2_is_confined($p) && $right[0]): $lim = ptw_gas_limits(); ?>
<section class="card pad" style="margin-top:16px" id="gas"><p class="mono eyebrow">RUANG TERBATAS</p><h3 style="margin-top:2px">Buat Gas Testing Result</h3>
  <p class="muted" style="margin:0 0 10px">Wajib sebelum Anda menyetujui. Hasil ditentukan sistem dari bacaan: Aman bila O2 <?= e((string)$lim['o2_min']) ?>-<?= e((string)$lim['o2_max']) ?>%, LEL &le; <?= e((string)$lim['lel_max']) ?>%, H2S &le; <?= e((string)$lim['h2s_max']) ?> ppm, CO &le; <?= e((string)$lim['co_max']) ?> ppm (semua gas terisi).</p>
  <form method="post" action="ptw2_view.php?id=<?= $id ?>#gas" class="appr-form"><input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="gas"><input type="hidden" name="id" value="<?= $id ?>">
    <div class="appr-fields">
      <label class="grow"><span>Waktu pengujian</span><input type="datetime-local" name="tested_at" value="<?= e(date('Y-m-d\TH:i')) ?>" required></label>
      <label class="grow"><span>Titik pengujian</span><input type="text" name="test_point" maxlength="190" required></label>
      <label class="grow"><span>Alat (merek / no. seri)</span><input type="text" name="instrument" maxlength="190" required></label>
      <label class="grow"><span>Tanggal kalibrasi alat</span><input type="date" name="calibration_date" required></label>
      <label class="grow"><span>O2 (%)</span><input type="text" name="o2" inputmode="decimal" required></label>
      <label class="grow"><span>LEL (%)</span><input type="text" name="lel" inputmode="decimal" required></label>
      <label class="grow"><span>H2S (ppm)</span><input type="text" name="h2s" inputmode="decimal" required></label>
      <label class="grow"><span>CO (ppm)</span><input type="text" name="co" inputmode="decimal" required></label>
      <label class="grow"><span>Catatan</span><input type="text" name="notes" maxlength="500"></label>
    </div><button class="btn primary">Simpan Gas Testing Result</button></form>
</section>
<?php endif ?>
<?php if ($step): ?>
<section class="card pad" style="margin-top:16px" id="persetujuan"><p class="mono eyebrow">TAHAP <?= $step === 1 ? 'HSE OFFICER' : 'AKHIR' ?></p><h3 style="margin-top:2px"><?= e(ptw2_step_label($step)) ?></h3>
  <?php if ($right[0]): ?>
  <p class="muted" style="margin:0 0 10px">Anda berhak menandatangani sebagai <b><?= e($right[2]) ?></b>. Keputusan dikonfirmasi dengan password<?= '' ?> (dan kode 2FA bila akun Anda memakainya).</p>
  <form method="post" action="ptw2_view.php?id=<?= $id ?>" class="appr-form"><input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="sign"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="step" value="<?= $step ?>">
    <div class="appr-fields">
      <label class="grow"><span>Keputusan</span><select name="decision"><option>Setuju</option><option>Tolak</option><?= $step === 1 ? '<option>Inspeksi Ulang</option>' : '' ?></select></label>
      <label class="grow"><span>Catatan (wajib untuk Tolak / Inspeksi Ulang, atau bila inspeksi menyatakan tidak aman)</span><input type="text" name="note" maxlength="1000"></label>
      <label class="grow"><span>Password</span><input type="password" name="password" autocomplete="current-password" required></label>
      <label class="grow"><span>Kode 2FA (bila aktif)</span><input type="text" name="totp" inputmode="numeric" maxlength="8" autocomplete="one-time-code"></label>
    </div>
    <button class="btn primary" onclick="return confirm('Simpan tanda tangan? Keputusan tidak dapat diubah.')">Tanda tangani</button></form>
  <?php else: ?>
  <p class="muted" style="margin:0"><?= e((string)$right[1]) ?></p>
  <p class="muted" style="margin:8px 0 0;font-size:12.5px">Bertugas hari ini di site ini: HSE Officer: <?= $hseDuty ? e(implode(', ', array_map(fn($m) => $m['name'], $hseDuty))) : '<i>belum ada mandat</i>' ?>. Ship Repair Manager / Project Superintendent: <?= $srmDuty ? e(implode(', ', array_map(fn($m) => $m['name'] . ' (' . $m['duty'] . ')', $srmDuty))) : '<i>belum ada mandat</i>' ?>.</p>
  <?php endif ?>
</section>
<?php elseif ($p['status'] === 'Menunggu Inspeksi'): ?>
<section class="card pad" style="margin-top:16px"><p class="muted" style="margin:0">Menunggu inspeksi area kerja oleh Pekerja Kontraktor berjabatan Safety (lewat portal). Setelah inspeksi, izin diteruskan ke HSE Officer.</p></section>
<?php endif ?>
<?php if ($canClose): ?>
<section class="card pad" style="margin-top:16px"><form method="post" action="ptw2_view.php?id=<?= $id ?>"><input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="complete"><input type="hidden" name="id" value="<?= $id ?>">
  <button class="btn" onclick="return confirm('Tutup izin ini (pekerjaan selesai)?')">Tutup izin (pekerjaan selesai)</button></form></section>
<?php endif ?>
<?php layout_bottom();
