<?php
// Verifikasi PUBLIK PTW Kontraktor (dibuka dari QR / tautan verifikasi). Menampilkan status keabsahan saat ini; tanpa login.
require_once __DIR__ . '/includes/bootstrap.php';
kont_pub_headers();
$t = strtolower(trim((string)($_GET['t'] ?? '')));
$p = ptw2_ready() ? ptw2_permit_by_token($t) : null;
if (!$p) { http_response_code(404);
    kont_pub_top('Izin tidak dikenal', 'id'); ?>
  <div class="vf-ico red"><?= icon('shieldx', 38) ?></div><h1>Izin tidak dikenal</h1><p class="vf-note">Kode verifikasi tidak valid.</p>
<?php kont_pub_bottom(); exit; }
$sigs = ptw2_signatures((int)$p['id']); $v = ptw2_validity($p, $sigs);
kont_pub_top('Verifikasi PTW Kontraktor', 'id', true); ?>
  <div class="vf-ico <?= $v['tone'] === 'green' ? '' : e($v['tone']) ?>"><?= icon($v['tone'] === 'green' ? 'shieldcheck' : 'shieldx', 38) ?></div>
  <p class="vf-eyebrow"><?= e(mb_strtoupper($v['label'])) ?></p><h1><?= e($v['headline']) ?></h1>
  <p class="vf-note"><?= e($v['note']) ?></p>
  <dl class="vf-rows">
    <div class="vf-row"><dt>Nomor izin</dt><dd><?= e($p['code']) ?></dd></div>
    <div class="vf-row"><dt>Site</dt><dd><?= e((string)$p['site_name']) ?></dd></div>
    <div class="vf-row"><dt>Kontraktor</dt><dd><?= e((string)$p['contractor_name']) ?></dd></div>
    <div class="vf-row"><dt>Pekerjaan</dt><dd><?= e($p['work_type']) ?></dd></div>
    <div class="vf-row"><dt>Lokasi</dt><dd><?= e($p['location']) ?></dd></div>
    <div class="vf-row"><dt>Pemohon</dt><dd><?= e(kont_mask_name((string)$p['requester_name'])) ?></dd></div>
    <div class="vf-row"><dt>Masa berlaku</dt><dd><?= e(fdate($p['start_date'])) ?> s.d. <?= e(fdate($p['end_date'])) ?></dd></div>
    <?php foreach ($sigs as $s): ?><div class="vf-row"><dt><?= e(ptw2_step_label((int)$s['step'])) ?></dt><dd><?= e($s['decision']) ?> · <?= e(kont_mask_name((string)$s['signer_name'])) ?><br><small class="muted"><?= e(ptw2_dt($s['signed_at'])) ?> · <?= e($s['code']) ?></small></dd></div><?php endforeach ?>
  </dl>
  <p class="vf-time">Diperiksa <?= e(ptw2_dt(date('Y-m-d H:i:s'))) ?></p>
<?php kont_pub_bottom();
