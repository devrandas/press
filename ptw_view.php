<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/hooks.php';
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/ptw.php';
require_once __DIR__ . '/includes/approval_ui.php';
require_login();
menu_require('permits');   // Akses Menu User

$r = ptw_fetch_by_id((int)($_GET['id'] ?? 0));
if (!$r) { http_response_code(404); exit('Izin kerja tidak ditemukan.'); }

$v = ptw_validity($r);
$url = ptw_verify_url($r['verify_token']);
$req = $r['req_name'] ? e(($r['req_nik'] ? $r['req_nik'] . ' - ' : '') . $r['req_name']) . '<small>' . e(implode(' · ', array_filter([$r['req_pos'], $r['req_dept']]))) . '</small>' : '—';
$appr = $r['appr_name'] ? e($r['appr_name']) . '<small>' . e((string)$r['appr_pos']) . '</small>' : '<span class="muted">Belum ditetapkan</span>';
$items = ptw_items($r['precautions']);
$cs = ptw_is_confined($r);
$gas = $cs ? ptw_gas_list((int)$r['id']) : [];
$gasWhy = $cs ? ptw_gas_create_problem($r) : null;
$gasL = ptw_gas_limits();
$localhost = (bool)preg_match('#^https?://(localhost|127\.|\[::1\])#i', $url);

layout_top('Izin Kerja (PTW)', 'permits');
$fl = flash();
if ($fl): ?><div class="alert <?= $fl[1] === 'ok' ? 'green' : 'red' ?>"><?= e($fl[0]) ?></div><?php endif ?>
<div class="page-head">
  <div><p class="mono eyebrow">MANAJEMEN RISIKO · IZIN KERJA (PTW)</p>
    <h1><?= e($r['code']) ?></h1>
    <p class="muted"><?= e($r['work_type']) ?><?= $r['location'] ? ' · ' . e($r['location']) : '' ?></p></div>
  <div class="head-acts">
    <a class="btn" href="module.php?m=permits"><?= icon('back', 15) ?> Kembali</a>
    <?php if (module_can_write('permits') && row_can_edit('permits', $r)): ?><a class="btn" href="module.php?m=permits&a=edit&id=<?= (int)$r['id'] ?>"><?= icon('edit', 15) ?> Ubah</a><?php endif ?>
    <a class="btn primary" href="ptw_pdf.php?id=<?= (int)$r['id'] ?>"><?= icon('download', 15) ?> Unduh PDF</a>
  </div>
</div>

<div class="ptw-state <?= e($v['tone']) ?>"><span class="dot-s"></span><b><?= e($v['label']) ?></b><span><?= e($v['note']) ?></span></div>
<?php if ($localhost): ?>
<div class="alert red">Alamat QR saat ini memakai <b>localhost</b>, sehingga tidak dapat dibuka dari perangkat lain. Isi <code>APP_URL</code> di <code>.env</code> dengan alamat publik aplikasi sebelum mencetak izin untuk dipakai di lapangan.</div>
<?php endif ?>

<div class="ptw-grid">
  <section class="card pad">
    <h3>Informasi pekerjaan</h3>
    <dl class="dl">
      <div><dt>Nomor izin</dt><dd><span class="mono code"><?= e($r['code']) ?></span></dd></div>
      <div><dt>Jenis pekerjaan</dt><dd><?= e($r['work_type']) ?></dd></div>
      <div><dt>Lokasi</dt><dd><?= e($r['location'] ?: '—') ?></dd></div>
      <div><dt>Pemohon</dt><dd><?= $req ?></dd></div>
      <div><dt>Penyetuju</dt><dd><?= $appr ?></dd></div>
      <div><dt>Periode berlaku</dt><dd><?= e(fdate($r['start_date'])) ?> <span class="muted">s/d</span> <?= e(fdate($r['end_date'])) ?></dd></div>
      <div><dt>JSA</dt><dd><?php if (!empty($r['jsa_code'])): ?><span class="mono code"><?= e($r['jsa_code']) ?></span><small><?= e($r['jsa_title']) ?> · <?= e((string)$r['jsa_status']) ?></small><?php else: ?><span class="muted">Belum ada JSA</span><?php endif ?></dd></div>
      <?php if ($cs): ?><div><dt>Standby Man</dt><dd><?php if (trim((string)$r['standby_man']) !== ''): ?><?= e($r['standby_man']) ?><small>Disediakan foreman</small><?php else: ?><span class="badge b-red">Belum diisi</span><?php endif ?></dd></div><?php endif ?>
      <div><dt>Status</dt><dd><?= badge($r['status']) ?></dd></div>
    </dl>
    <?php if (!empty($r['work_desc'])): ?><h3 class="sub">Uraian pekerjaan</h3><p class="prose"><?= nl2br(e($r['work_desc'])) ?></p><?php endif ?>
    <h3 class="sub">Tindakan pencegahan</h3>
    <?php if ($items): ?><ul class="chk"><?php foreach ($items as $it): ?><li><?= icon('check', 15) ?><?= e($it) ?></li><?php endforeach ?></ul>
    <?php else: ?><p class="muted">Belum diisi.</p><?php endif ?>
  </section>

  <aside class="card pad qr-card">
    <h3>QR Code verifikasi</h3>
    <div class="qr-box"><?= QrCode::svg($url, 200) ?></div>
    <p class="muted qr-help">Pindai untuk memeriksa keaslian dan status izin. Halaman verifikasi terbuka untuk umum, tanpa login.</p>
    <div class="url-box"><input type="text" id="vurl" value="<?= e($url) ?>" readonly onclick="this.select()"><button type="button" class="btn" id="copyBtn" title="Salin tautan"><?= icon('copy', 15) ?></button></div>
    <div class="qr-acts">
      <a class="btn" href="<?= e($url) ?>" target="_blank" rel="noopener"><?= icon('external', 15) ?> Buka halaman verifikasi</a>
      <a class="btn primary" href="ptw_pdf.php?id=<?= (int)$r['id'] ?>"><?= icon('download', 15) ?> Unduh PDF</a>
    </div>
  </aside>
</div>
<?php if ($jsa = ptw_jsa_detail($r)): ?>
<section class="card pad" style="margin-top:16px" id="jsa">
  <h3>Job Safety Analysis (JSA) · <?= e($jsa['code']) ?></h3>
  <p class="muted"><?= e($jsa['job_title']) ?> · disusun oleh <?= e($jsa['prep_name'] ?: '—') ?> · <?= e(fdate($jsa['jsa_date'])) ?> · <?= badge($jsa['status']) ?></p>
  <h3 class="sub">Langkah kerja</h3><p class="prose"><?= nl2br(e((string)$jsa['steps'])) ?></p>
  <h3 class="sub">Bahaya per langkah</h3><p class="prose"><?= nl2br(e((string)$jsa['hazards'])) ?></p>
  <h3 class="sub">Tindakan pengendalian</h3><p class="prose"><?= nl2br(e((string)$jsa['controls'])) ?></p>
</section>
<?php endif ?>
<?php if ($cs): ?>
<section class="card pad" style="margin-top:16px" id="gas">
  <h3>Gas Testing Result (lampiran PTW Ruang Terbatas)</h3>
  <p class="muted">Wajib dibuat oleh HSE yang menyetujui sebelum tahap HSE ditandatangani. Batas aman: O2 <?= e($gasL['o2_min']) ?>-<?= e($gasL['o2_max']) ?>%, LEL ≤ <?= e($gasL['lel_max']) ?>%, H2S ≤ <?= e($gasL['h2s_max']) ?> ppm, CO ≤ <?= e($gasL['co_max']) ?> ppm. Hasil dinilai otomatis oleh sistem dari bacaan.</p>
  <?php if ($gas): ?>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Waktu</th><th>Titik</th><th>O2 %</th><th>LEL %</th><th>H2S ppm</th><th>CO ppm</th><th>Alat / Kalibrasi</th><th>Penguji</th><th>Hasil</th></tr></thead><tbody>
  <?php foreach ($gas as $g): ?><tr>
    <td><?= e(fdate($g['tested_at'])) ?> <?= e(date('H.i', strtotime($g['tested_at']))) ?></td><td><?= e($g['test_point']) ?></td>
    <td><?= e($g['o2'] ?? '—') ?></td><td><?= e($g['lel'] ?? '—') ?></td><td><?= e($g['h2s'] ?? '—') ?></td><td><?= e($g['co'] ?? '—') ?></td>
    <td><?= e($g['instrument']) ?><small class="muted" style="display:block"><?= e(fdate($g['calibration_date'])) ?></small></td><td><?= e($g['tester_name']) ?></td>
    <td><span class="badge b-<?= $g['result'] === 'Aman' ? 'green' : 'red' ?>"><?= e($g['result']) ?></span></td></tr>
  <?php endforeach ?></tbody></table></div>
  <?php else: ?><p class="muted"><b>Belum ada Gas Testing Result.</b> Tahap HSE belum dapat ditandatangani.</p><?php endif ?>
  <?php if (!$gasWhy): ?>
  <h3 class="sub">Buat Gas Testing Result</h3>
  <form method="post" action="ptw_gas.php" class="form-grid" autocomplete="off">
    <input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="permit_id" value="<?= (int)$r['id'] ?>">
    <label><span>Waktu pengujian <em>*</em></span><input type="datetime-local" name="tested_at" value="<?= e(date('Y-m-d\TH:i')) ?>" required></label>
    <label><span>Titik pengujian <em>*</em></span><input type="text" name="test_point" maxlength="190" placeholder="Pintu masuk / tengah / dasar" required></label>
    <label><span>Alat gas detector <em>*</em></span><input type="text" name="instrument" maxlength="190" placeholder="Merek / nomor seri" required></label>
    <label><span>Tanggal kalibrasi alat <em>*</em></span><input type="date" name="calibration_date" required></label>
    <label><span>O2 (%) <em>*</em></span><input type="text" inputmode="decimal" name="o2" required></label>
    <label><span>LEL (%) <em>*</em></span><input type="text" inputmode="decimal" name="lel" required></label>
    <label><span>H2S (ppm) <em>*</em></span><input type="text" inputmode="decimal" name="h2s" required></label>
    <label><span>CO (ppm) <em>*</em></span><input type="text" inputmode="decimal" name="co" required></label>
    <label class="full"><span>Catatan</span><textarea name="notes" rows="2"></textarea></label>
    <div class="full"><button class="btn primary" type="submit"><?= icon('check', 15) ?> Simpan Gas Testing Result</button></div>
  </form>
  <?php elseif (in_array($r['status'], ['Diajukan', 'Disetujui'], true)): ?><p class="muted" style="margin-top:10px"><?= e($gasWhy) ?></p><?php endif ?>
</section>
<?php endif ?>
<?php approval_panel('permit', $r); ?>
<script>
document.getElementById('copyBtn').addEventListener('click', function () {
  var i = document.getElementById('vurl'); i.select();
  (navigator.clipboard ? navigator.clipboard.writeText(i.value) : Promise.reject()).catch(function () { document.execCommand('copy'); });
  var b = this, h = b.innerHTML; b.textContent = 'Tersalin'; setTimeout(function () { b.innerHTML = h; }, 1400);
});
</script>
<?php layout_bottom();
