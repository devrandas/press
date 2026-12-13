<?php
// Notifikasi Pengingat (Admin & HSE Manager): cek kesiapan email / WhatsApp / cron, cakupan penerima per jenis,
// pratinjau pengingat yang akan dikirim cron berikutnya, pesan uji, dan log pengiriman. Halaman ini TIDAK mengirim pengingat
// sungguhan dan TIDAK mencatat apa pun ke reminder_log; pengiriman hanya oleh cron_notifikasi.php.
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/notifikasi.php';
require_login();
if (!can_delete()) { http_response_code(403); exit('Akses ditolak'); }   // admin & HSE manager
$pdo = db(); $u = user();
function nf_mask_mail(string $m): string { [$a, $b] = array_pad(explode('@', $m, 2), 2, ''); return mb_substr($a, 0, 2) . '***@' . $b; }
function nf_mask_wa(string $w): string { return substr($w, 0, 4) . '****' . substr($w, -3); }

// ---- pesan uji
$ownWa = null;
if (!empty($u['employee_id'])) { $s = $pdo->prepare('SELECT phone FROM employees WHERE id = ? AND deleted_at IS NULL'); $s->execute([(int)$u['employee_id']]); $ownWa = notif_wa_norm($s->fetchColumn() ?: null); }
$waTargets = array_values(array_unique(array_filter(array_merge($ownWa ? [$ownWa] : [], notif_fallback()['wa']))));
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $do = (string)($_POST['do'] ?? '');
    if ($do === 'test_mail') {
        $st = $pdo->prepare('SELECT email FROM users WHERE id = ?'); $st->execute([(int)$u['id']]);
        $to = (string)($st->fetchColumn() ?: '');
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) flash('Akun Anda belum punya email yang valid (isi di Keamanan Pengguna / profil).', 'red');
        elseif (sec_send_mail($to, 'Uji notifikasi ' . brand_title(), "Ini email uji dari menu Notifikasi Pengingat.\nBila Anda menerimanya, pengiriman email siap dipakai.\n")) flash('Email uji dikirim ke ' . nf_mask_mail($to) . '. Cek kotak masuk / spam.', 'ok');
        else flash('Email gagal dikirim. Periksa MAIL_FROM dan konfigurasi mail() / sendmail di server.', 'red');
    } elseif ($do === 'test_wa') {
        $to = (string)($_POST['to'] ?? '');
        if (!in_array($to, $waTargets, true)) flash('Pilih nomor yang tersedia (nomor Anda atau REMINDER_WA).', 'red');
        elseif ((string)env('WA_TOKEN', '') === '') flash('WA_TOKEN belum diisi di .env.', 'red');
        elseif (notif_send_wa($to, 'Uji notifikasi ' . brand_title() . ': pengiriman WhatsApp siap dipakai.')) flash('WhatsApp uji dikirim ke ' . nf_mask_wa($to) . '.', 'ok');
        else flash('WhatsApp gagal dikirim. Periksa WA_TOKEN, WA_API_URL, dan status perangkat di gateway.', 'red');
    }
    header('Location: notifikasi.php'); exit;
}

$logOk = true; try { notif_ensure_log(); } catch (Throwable $e) { $logOk = false; }
$errors = []; $items = $logOk ? notif_collect($errors) : []; $plan = $logOk ? notif_plan($items) : ['mail' => [], 'wa' => [], 'items' => [], 'no_recipient' => [], 'skipped_sent' => 0];
$rules = notif_rules(); $enabled = notif_enabled();
$last = notif_last_run(); $lastAge = $last ? (time() - strtotime($last)) / 3600 : null;
$cfg = [
    'Email (MAIL_FROM)' => filter_var((string)env('MAIL_FROM', ''), FILTER_VALIDATE_EMAIL) ? [true, (string)env('MAIL_FROM')] : [false, 'belum diisi / tidak valid'],
    'WhatsApp (WA_TOKEN)' => (string)env('WA_TOKEN', '') !== '' ? [true, 'terisi · ' . (function_exists('curl_init') ? 'curl aktif' : 'EKSTENSI curl BELUM aktif')] : [false, 'belum diisi'],
    'Tautan di pesan (APP_URL)' => APP_URL !== '' ? [true, APP_URL] : [false, 'kosong: pesan tanpa tautan'],
    'Penerima cadangan' => (notif_fallback()['mail'] || notif_fallback()['wa']) ? [true, count(notif_fallback()['mail']) . ' email, ' . count(notif_fallback()['wa']) . ' WA'] : [false, 'REMINDER_EMAIL / REMINDER_WA kosong'],
];
$byRule = [];
foreach ($items as $i) {
    $r = &$byRule[$i['rule']]; $r = $r ?? ['win' => 0, 'late' => 0, 'norcpt' => 0, 'fallback' => 0];
    if ($i['days'] < 0) $r['late']++;
    if ($i['bucket'] !== null) { $r['win']++; $c = notif_contact($i['emp']); if (!$c['own']) { if ($c['mail'] || $c['wa']) $r['fallback']++; else $r['norcpt']++; } }
    unset($r);
}
$digestUsers = notif_digest_users();
$log = $logOk ? $pdo->query("SELECT item_type, item_id, due_date, bucket, sent_at, channels FROM reminder_log WHERE item_type <> 'heartbeat' ORDER BY sent_at DESC, id DESC LIMIT 30")->fetchAll() : [];

layout_top('Notifikasi Pengingat', 'notifikasi');
$fl = flash(); if ($fl): ?><div class="alert <?= $fl[1] === 'ok' ? 'green' : 'red' ?>"><?= e($fl[0]) ?></div><?php endif; ?>
<div class="page-head">
  <div><p class="mono eyebrow">PENGATURAN</p><h1>Notifikasi Pengingat</h1>
    <p class="muted">Email &amp; WhatsApp otomatis untuk item yang jatuh tempo atau terlambat, plus ringkasan harian untuk manajemen. Pengiriman dilakukan oleh cron; halaman ini hanya memantau dan menguji.</p></div>
</div>

<div class="g2">
  <section class="card pad">
    <p class="mono eyebrow">KESIAPAN</p><h3>Konfigurasi &amp; cron</h3>
    <?php foreach ($cfg as $k => [$ok, $v]): ?><div class="li" style="cursor:default"><i class="dot b-<?= $ok ? 'green' : 'amber' ?>"></i><div class="li-m"><b><?= e($k) ?></b><small><?= e($v) ?></small></div></div><?php endforeach ?>
    <div class="li" style="cursor:default"><i class="dot b-<?= $last === null ? 'red' : ($lastAge > 36 ? 'red' : 'green') ?>"></i><div class="li-m"><b>Cron notifikasi terakhir berjalan</b>
      <small><?= $last ? e(date('d-m-Y H:i', strtotime($last))) . ($lastAge > 36 ? ' · sudah lebih dari 36 jam, periksa jadwal cron' : '') : 'belum pernah berjalan: jadwalkan cron di bawah' ?></small></div></div>
    <div class="li" style="cursor:default"><i class="dot b-<?= notif_digest_enabled() ? 'green' : 'gray' ?>"></i><div class="li-m"><b>Ringkasan manajemen</b>
      <small><?= notif_digest_enabled() ? count($digestUsers) . ' penerima (' . e((string)env('NOTIF_DIGEST_ROLES', 'admin,hse_manager')) . ') · hari kerja' : 'dimatikan (NOTIF_DIGEST=0)' ?></small></div></div>
    <p class="muted" style="font-size:12.5px;margin:12px 0 4px">Jadwalkan sekali sehari (mis. 07:15), berdampingan dengan <code>cron_pengingat.php</code>:</p>
    <pre class="pre-box">15 7 * * *  php <?= e(__DIR__) ?>/cron_notifikasi.php &gt;&gt; /var/log/qhses-notif.log 2&gt;&amp;1</pre>
    <p class="muted" style="font-size:12px;margin:6px 0 0">Uji tanpa mengirim: <code>php cron_notifikasi.php --dry-run</code></p>
  </section>
  <section class="card pad">
    <p class="mono eyebrow">UJI</p><h3>Kirim pesan uji</h3>
    <form method="post" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-bottom:12px"><input type="hidden" name="_csrf" value="<?= csrf() ?>">
      <button class="btn" name="do" value="test_mail">Kirim email uji ke akun saya</button><span class="muted" style="font-size:12.5px">memakai email di akun Anda</span></form>
    <form method="post" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center"><input type="hidden" name="_csrf" value="<?= csrf() ?>">
      <select name="to" required><?php foreach ($waTargets as $w): ?><option value="<?= e($w) ?>"><?= e(nf_mask_wa($w)) ?><?= $w === $ownWa ? ' (nomor saya)' : ' (REMINDER_WA)' ?></option><?php endforeach ?><?php if (!$waTargets): ?><option value="">Belum ada nomor</option><?php endif ?></select>
      <button class="btn" name="do" value="test_wa" <?= $waTargets ? '' : 'disabled' ?>>Kirim WhatsApp uji</button></form>
    <?php if (!$waTargets): ?><p class="muted" style="font-size:12.5px">Isi No. HP pada data karyawan yang tertaut ke akun Anda, atau isi REMINDER_WA di .env.</p><?php endif ?>
    <p class="muted" style="font-size:12px;margin-top:12px">Nomor uji dibatasi ke nomor Anda dan REMINDER_WA agar token gateway tidak dipakai mengirim ke nomor sembarangan.</p>
  </section>
</div>

<?php if (!$logOk): ?><div class="alert red" style="margin-top:16px">Tabel reminder_log tidak dapat disiapkan (hak CREATE database kurang). Jalankan cron_pengingat.php sekali atau buat tabelnya manual.</div><?php endif ?>
<?php foreach ($errors as $k => $m): ?><div class="alert amber-note" style="margin-top:16px">Jenis <b><?= e($rules[$k]['title']) ?></b> belum dapat dibaca (modul / kolom belum ada): <?= e(APP_DEBUG ? $m : 'cek migrasi database') ?></div><?php endforeach ?>

<section class="card pad" style="margin-top:16px">
  <p class="mono eyebrow">CAKUPAN</p><h3>Jenis pengingat &amp; penerimanya</h3>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Jenis</th><th class="r">Dalam jendela pengingat</th><th class="r">Terlambat</th><th class="r">PIC tanpa kontak (pakai cadangan)</th><th class="r">Tanpa penerima sama sekali</th></tr></thead><tbody>
  <?php foreach ($enabled as $k): $r = $byRule[$k] ?? ['win' => 0, 'late' => 0, 'norcpt' => 0, 'fallback' => 0]; ?>
    <tr><td><b><?= e($rules[$k]['title']) ?></b><br><small class="muted">ambang: <?= e(implode(' / ', array_map(fn($s) => $s === 0 ? 'hari-H' : 'H-' . $s, array_reverse($rules[$k]['steps'])))) ?>, lalu mingguan bila lewat</small></td>
      <td class="r"><?= $r['win'] ?></td><td class="r"><?= $r['late'] ? '<span class="badge b-red">' . $r['late'] . '</span>' : 0 ?></td>
      <td class="r"><?= $r['fallback'] ? '<span class="badge b-amber">' . $r['fallback'] . '</span>' : 0 ?></td><td class="r"><?= $r['norcpt'] ? '<span class="badge b-red">' . $r['norcpt'] . '</span>' : 0 ?></td></tr>
  <?php endforeach ?></tbody></table></div>
  <p class="muted" style="font-size:12.5px;margin:10px 0 0">PIC tanpa kontak = tidak ada akun beremail tertaut ke karyawan itu dan/atau No. HP kosong. Item itu dikirim ke penerima cadangan. "Tanpa penerima sama sekali" tidak terkirim sampai kontak PIC atau REMINDER_EMAIL / REMINDER_WA diisi.</p>
</section>

<section class="card pad" style="margin-top:16px">
  <p class="mono eyebrow">PRATINJAU</p><h3>Yang akan dikirim cron berikutnya (<?= count($plan['items']) ?> item)</h3>
  <p class="muted" style="font-size:12.5px"><?= $plan['skipped_sent'] ?> item sudah pernah diingatkan pada ambang yang sama dan tidak dikirim ulang.</p>
  <?php if (!$plan['items']): ?><p class="muted">Tidak ada pengingat baru saat ini.</p><?php else: ?>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Jenis</th><th>Item</th><th>Jatuh tempo</th><th>Penerima</th></tr></thead><tbody>
  <?php $shown = 0; foreach ($plan['items'] as $key => $it): if (++$shown > 100) break;
      $rc = []; foreach ($plan['mail'] as $m => $rows) foreach ($rows as $r) if ($r[0] === $key) $rc[] = nf_mask_mail($m);
      foreach ($plan['wa'] as $w => $rows) foreach ($rows as $r) if ($r[0] === $key) $rc[] = nf_mask_wa($w); ?>
    <tr><td><span class="badge b-gray"><?= e($it['tag']) ?></span></td><td><?= e($it['ref']) ?> <span class="muted"><?= e(mb_strimwidth($it['txt'], 0, 60, '…')) ?></span></td>
      <td><?= e(date('d-m-Y', strtotime($it['due']))) ?> <span class="<?= $it['days'] < 0 ? 'badge b-red' : 'muted' ?>"><?= e(notif_days_text($it['days'])) ?></span></td><td class="muted"><?= e(implode(', ', array_unique($rc))) ?></td></tr>
  <?php endforeach ?></tbody></table></div>
  <?php if (count($plan['items']) > 100): ?><p class="muted">Menampilkan 100 pertama.</p><?php endif; endif ?>
</section>

<section class="card pad" style="margin-top:16px">
  <p class="mono eyebrow">RIWAYAT</p><h3>30 pengiriman terakhir</h3>
  <?php if (!$log): ?><p class="muted">Belum ada pengiriman tercatat.</p><?php else: ?>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Waktu</th><th>Jenis</th><th>ID item</th><th>Jatuh tempo</th><th>Ambang</th><th>Kanal</th></tr></thead><tbody>
  <?php foreach ($log as $l): ?><tr><td class="mono"><?= e(date('d-m-Y H:i', strtotime($l['sent_at']))) ?></td><td><?= e($rules[$l['item_type']]['title'] ?? $l['item_type']) ?></td><td><?= (int)$l['item_id'] ?></td><td><?= e(date('d-m-Y', strtotime($l['due_date']))) ?></td><td class="mono"><?= e($l['bucket']) ?></td><td><?= e((string)$l['channels']) ?></td></tr><?php endforeach ?></tbody></table></div><?php endif ?>
  <p class="muted" style="font-size:12px;margin:8px 0 0">Ambang: D7 = H-7 · D0 = hari-H · L0 = terlambat 1-6 hari, L1 = 7-13 hari, dst. (satu pengingat per minggu). Pengingat izin &amp; evaluasi hukum dari cron_pengingat.php juga tampil di sini.</p>
</section>
<?php layout_bottom();
