<?php
// Verifikasi QR kartu pekerja kontraktor / pass tamu. PUBLIK: hanya ringkasan status (nama disamarkan, tanpa nomor identitas / HP).
// Petugas yang login melihat detail lengkap dan tombol Check-in / Check-out.
require_once __DIR__ . '/includes/bootstrap.php';
kont_pub_headers();

if (user()) require_login(false);   // segarkan akun petugas (akun dinonaktifkan / wajib ganti password)
$t = strtolower(trim((string)($_GET['t'] ?? $_POST['t'] ?? '')));
$hit = kont_ready() ? kont_find_by_token($t) : null;
$staff = user() && kont_gate_can_operate();
$self = 'verify_akses.php?t=' . $t;

if ($hit && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$staff) { http_response_code(403); exit('Akses ditolak'); }
    csrf_check();
    $do = (string)($_POST['do'] ?? '');
    $confirm = ($_POST['confirm'] ?? '') === '1';   // petugas sudah verifikasi ulang identitas setelah peringatan QR ganda
    if (($_POST['auto'] ?? '') === '1' && (gate_auto_enabled() || $confirm)) {   // pindai QR -> check-in / check-out otomatis (lihat includes/gate_auto.php)
        [$ok, $m] = gate_auto_run($hit['type'], $hit['row'], $t, null, $confirm);
        flash($m, $ok ? 'ok' : 'red');
        header('Location: ' . $self . '&done=1'); exit;
    }
    if (in_array($do, ['in', 'out'], true)) {
        [$ok, $m] = kont_gate_action($hit['type'], (int)$hit['row']['id'], $do);
        flash($m, $ok ? 'ok' : 'red');
    }
    header('Location: ' . $self); exit;
}

// Gambar foto pekerja untuk halaman ini (<img src="verify_akses.php?t=...&img=1">): cukup token QR yang sah, tanpa login.
if ($hit && isset($_GET['img'])) {
    if ($hit['type'] !== 'worker' || !(kfoto_public_enabled() || $staff)) { http_response_code(403); exit('Akses ditolak'); }
    kfoto_send((string)($hit['row']['photo_file'] ?? ''));
}

if (!$hit) { http_response_code(404); $tone = 'red'; $headline = 'Kode tidak dikenali'; }
else {
    $type = $hit['type']; $r = $hit['row'];
    $dec = $type === 'visit' ? kont_visit_decision($r) : kont_worker_decision($r);
    $tone = $dec['tone']; $headline = $dec['label'];
    $name = (string)($type === 'visit' ? $r['visitor_name'] : $r['name']);
    $company = (string)($type === 'visit' ? $r['company'] : ($r['contractor_name'] ?? ''));
    $certs = $type === 'worker' ? kont_worker_certs((int)$r['id']) : [];
}
// QR ganda: sudah dipindai sebelumnya (atau ber-flag terbuka) -> flag otomatis + petugas wajib verifikasi ulang sebelum dicatat
$needVerify = false; $dupInfo = null; $openFlag = null;
if ($hit && $staff && empty($_GET['done'])) {
    $dupInfo = gate_dup_check($type, (int)$r['id'], time(), (int)user()['id']);
    if ($dupInfo) gate_flag_raise($type, (int)$r['id'], $dupInfo['reason'], $dupInfo['detail']);
    $openFlag = gate_flag_open($type, (int)$r['id']);
    $needVerify = $dupInfo || $openFlag;
}
$ovsCrit = $hit && overstay_enabled() && $type === 'worker' && (int)$r['on_site'] === 1 && overstay_elapsed((string)($r['last_in_at'] ?? '')) >= overstay_critical_hours() * 3600;   // > 24 jam: tahan otomatis, tampilkan pop-up durasi
$autoGo = $hit && $staff && !$ovsCrit && gate_auto_enabled() && empty($_GET['manual']) && empty($_GET['done']) && !$needVerify
    && ((int)$r['on_site'] === 1 || $dec['ok']);   // yang tidak boleh masuk tidak diproses otomatis
$icon = ['green' => 'shieldcheck', 'amber' => 'shieldalert', 'red' => 'shieldx', 'gray' => 'shieldcheck'][$tone];
$fl = $staff ? flash() : null;

kont_pub_top('Verifikasi Akses', 'id');
?>
  <div class="vf-ico <?= $tone === 'green' ? 'green' : ($tone === 'amber' ? 'amber' : 'red') ?>"><?= icon($icon, 38) ?></div>
  <p class="vf-eyebrow"><?= $hit ? ($type === 'visit' ? 'PASS TAMU' : 'KARTU PEKERJA KONTRAKTOR') : 'TIDAK DITEMUKAN' ?></p>
  <h1><?= e($headline) ?></h1>
<?php if ($fl): ?><div class="alert <?= $fl[1] === 'ok' ? 'green' : 'red' ?>" style="text-align:left"><?= e($fl[0]) ?></div><?php endif ?>
<?php if (!$hit): ?>
  <p class="vf-note">Kode pada QR ini tidak cocok dengan pass atau kartu mana pun. Dokumen mungkin tidak asli, sudah dihapus, atau kode sudah tidak berlaku.</p>
<?php else: ?>
  <?php overstay_verify_popup($type, $r, $staff) ?>
  <?php if ($needVerify): ?>
    <div class="alert red" style="text-align:left;border-width:2px"><b>QR INI SUDAH DIPINDAI SEBELUMNYA — VERIFIKASI ULANG</b><br>
      <?= e($dupInfo['detail'] ?? 'QR ini ber-flag dan menunggu keputusan admin.') ?><br>
      Pastikan orang di depan Anda sama dengan foto dan ID-nya sebelum melanjutkan. QR ini sudah <b>otomatis di-flag</b> untuk ditinjau admin<?= $openFlag ? ' (dipindai mencurigakan ' . (int)$openFlag['hits'] . '×)' : '' ?>.</div>
    <?php if ((int)$r['on_site'] === 1 || $dec['ok']): ?>
    <form method="post" class="pub-acts"><input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="t" value="<?= e($t) ?>"><input type="hidden" name="auto" value="1"><input type="hidden" name="confirm" value="1">
      <button class="btn primary wide" onclick="return confirm('Identitas sudah diverifikasi ulang dan sesuai?')"><?= icon((int)$r['on_site'] === 1 ? 'logout' : 'login', 16) ?> Identitas cocok — lanjutkan <?= (int)$r['on_site'] === 1 ? 'check-out' : 'check-in' ?></button></form>
    <?php endif ?>
  <?php endif ?>
  <?php if ($autoGo): ?>
    <form method="post" id="af" class="pub-acts"><input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="t" value="<?= e($t) ?>"><input type="hidden" name="auto" value="1">
      <p class="vf-note"><b><?= (int)$r['on_site'] === 1 ? 'Check-out' : 'Check-in' ?> otomatis dalam <span id="afc">2</span> detik…</b> <a href="<?= e($self) ?>&amp;manual=1">Batalkan</a></p></form>
    <script>(function(){var n=2,s=document.getElementById('afc'),i=setInterval(function(){n--;s.textContent=n;if(n<=0){clearInterval(i);document.getElementById('af').submit();}},1000);})();</script>
  <?php endif ?>
  <?php if ($type === 'worker' && (kfoto_public_enabled() || $staff)): ?>
    <div style="text-align:center;margin:0 0 12px"><?php if (kfoto_has($r)): ?><img src="<?= e(kfoto_verify_url($t, $r)) ?>" alt="Foto pekerja" style="width:150px;height:196px;object-fit:cover;border-radius:12px;border:2px solid var(--line,#d5e0dd);background:#eef2f1"><br><small class="muted">Cocokkan wajah dengan orang di depan Anda</small>
      <?php else: ?><span class="badge b-red">Foto pekerja belum ada</span><?php endif ?></div>
  <?php endif ?>
  <dl class="vf-rows">
    <div class="vf-row"><dt>Nama</dt><dd><?= e($staff ? $name : kont_mask_name($name)) ?></dd></div>
    <div class="vf-row"><dt><?= $type === 'visit' ? 'Instansi' : 'Kontraktor' ?></dt><dd><?= e($company ?: '—') ?></dd></div>
    <?php if ($type === 'visit'): $to = (string)(($r['valid_until'] ?? '') ?: $r['visit_date']); ?>
      <div class="vf-row"><dt>Kunjungan</dt><dd><?= e(fdate($r['visit_date'])) ?><?= $to !== (string)$r['visit_date'] ? ' – ' . e(fdate($to)) : '' ?></dd></div>
      <div class="vf-row"><dt>Induksi</dt><dd><?= badge($r['induction_status']) ?></dd></div>
      <?php if ($staff): ?>
        <div class="vf-row"><dt>Tuan rumah</dt><dd><?= e($r['host_name'] ?: '—') ?></dd></div>
        <div class="vf-row"><dt>Area</dt><dd><?= e($r['area_risk'] ?: '—') ?></dd></div>
        <div class="vf-row"><dt>ID (4 digit)</dt><dd><?= e($r['id_last4'] ?: '—') ?></dd></div>
        <div class="vf-row"><dt>No. HP</dt><dd><?= e($r['phone'] ?: '—') ?></dd></div>
        <div class="vf-row"><dt>Kendaraan</dt><dd><?= e($r['vehicle_no'] ?: '—') ?></dd></div>
        <div class="vf-row"><dt>Sumber</dt><dd><?= e($r['source']) ?></dd></div>
      <?php endif ?>
    <?php else: ?>
      <div class="vf-row"><dt>Jabatan</dt><dd><?= e($r['position'] ?: '—') ?></dd></div>
      <div class="vf-row"><dt>Foto</dt><dd><?= kfoto_has($r) ? '<span class="badge b-green">Terdaftar</span>' : '<span class="badge b-red">Belum ada</span>' ?></dd></div>
      <div class="vf-row"><dt>Induksi</dt><dd><?= badge(kont_induction_label($r)) ?> <?= $r['induction_expiry'] ? '<small class="muted">s.d. ' . e(fdate($r['induction_expiry'])) . '</small>' : '' ?></dd></div>
      <?php foreach ($certs as $c): $st = kont_date_status($c['expiry_date'] ?: null); ?>
        <div class="vf-row"><dt><?= e($c['cert_type']) ?></dt><dd><?= badge($st) ?><?= $c['expiry_date'] ? ' <small class="muted">' . e(fdate($c['expiry_date'])) . '</small>' : '' ?></dd></div>
      <?php endforeach ?>
    <?php endif ?>
    <div class="vf-row"><dt>Di lokasi</dt><dd><?= (int)$r['on_site'] === 1 ? 'Ya, sejak ' . e(date('H.i', strtotime((string)$r['last_in_at']))) . ' WIB' . ($type === 'worker' ? ' (' . e(overstay_fmt(overstay_elapsed((string)$r['last_in_at']))) . ')' : '') : 'Tidak' ?></dd></div>
  </dl>
  <?php if ($dec['reasons']): ?><p class="vf-state"><?= e(implode(' ', $dec['reasons'])) ?></p><?php endif ?>
  <?php foreach ($dec['warnings'] as $w): ?><p class="vf-note txt-amber"><?= e($w) ?></p><?php endforeach ?>

  <?php $needInd = $type === 'visit' ? ($r['induction_status'] ?? '') !== 'Lulus' : (empty($r['induction_expiry']) || $r['induction_expiry'] < date('Y-m-d'));
  if ($needInd && ($r['status'] ?? '') !== 'Dibatalkan'): ?>
    <p class="pub-acts"><a class="btn primary" href="induksi.php?t=<?= e($t) ?>"><?= icon('book', 16) ?> Mulai induksi keselamatan</a></p>
  <?php endif ?>
  <?php if ($staff): ?>
    <?php if (!$needVerify): ?>
    <form method="post" class="pub-acts"><input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="t" value="<?= e($t) ?>">
      <?php if ((int)$r['on_site'] === 1): ?><button class="btn primary wide" name="do" value="out"><?= icon('logout', 16) ?> Check-out</button>
      <?php else: ?><button class="btn primary wide" name="do" value="in"<?= $dec['ok'] ? '' : ' disabled' ?>><?= icon('login', 16) ?> Check-in</button><?php endif ?>
    </form>
    <?php endif ?>
    <p class="pub-acts"><a class="btn wide" href="gate.php"><?= icon('qr', 16) ?> Kembali ke Gerbang</a></p>
  <?php else: ?>
    <p class="vf-note">Informasi ini hanya ringkasan status. Petugas gerbang yang login dapat melakukan check-in / check-out.</p>
    <a class="btn primary vf-btn" href="login.php?next=<?= rawurlencode('verify_akses.php?t=' . $t) ?>"><?= icon('login', 16) ?> Masuk sebagai petugas</a>
  <?php endif ?>
  <p class="vf-time">Diperiksa <?= e(fdate(date('Y-m-d'))) ?>, pukul <?= e(date('H.i')) ?> WIB</p>
<?php endif;
kont_pub_bottom();
