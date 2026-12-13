<?php
// Keputusan admin atas QR yang di-flag otomatis di Gerbang (QR ganda). Lihat includes/gate_dup.php.
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';
require_login();
if (!ptw_hse_can_manage() && (user()['role'] ?? '') !== 'admin') { http_response_code(403); exit('Akses ditolak'); }
if (!kont_ensure_schema() || !gate_flag_ready()) { http_response_code(500); exit('Tabel belum siap. Jalankan migrate_qr_flag.sql.'); }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    [$ok, $m] = gate_flag_decide((int)($_POST['id'] ?? 0), (string)($_POST['decision'] ?? ''), (string)($_POST['note'] ?? ''));
    flash($m, $ok ? 'ok' : 'red'); header('Location: qr_flag.php' . (isset($_GET['all']) ? '?all=1' : '')); exit;
}
$all = isset($_GET['all']);
$rows = db()->query('SELECT * FROM qr_flags' . ($all ? '' : " WHERE status = 'Terbuka'") . ' ORDER BY (status = \'Terbuka\') DESC, last_at DESC LIMIT 300')->fetchAll();
$labels = gate_flag_reasons(); $fl = flash();
layout_top('Flag QR Ganda', 'gate');
if ($fl): ?><div class="alert <?= $fl[1] === 'ok' ? 'green' : 'red' ?>"><?= e($fl[0]) ?></div><?php endif ?>
<div class="page-head"><div><p class="mono eyebrow">KONTRAKTOR &amp; TAMU · GERBANG</p><h1>Flag QR Ganda</h1>
  <p class="muted">QR yang dipindai ulang beruntun, dipakai di gerbang lain, atau dipakai check-in padahal orangnya sudah di lokasi. Pindai berikutnya wajib verifikasi ulang sampai Anda memutuskan.</p></div>
  <div class="head-acts"><a class="btn" href="gate.php"><?= icon('back', 15) ?> Gerbang</a>
  <a class="btn" href="qr_flag.php<?= $all ? '' : '?all=1' ?>"><?= $all ? 'Hanya yang terbuka' : 'Tampilkan semua' ?></a></div></div>
<div class="card"><div class="tbl-wrap"><table class="tbl"><thead><tr><th>Orang</th><th>Alasan</th><th>Terakhir</th><th>Kali</th><th>Status</th><th>Keputusan</th></tr></thead><tbody>
<?php foreach ($rows as $f): $open = $f['status'] === 'Terbuka'; ?>
  <tr><td><b><?= e($f['subject_name']) ?></b><br><small class="muted"><?= $f['subject_type'] === 'visit' ? 'Tamu' : 'Pekerja' ?> · <?= e((string)$f['company']) ?> · <span class="mono"><?= e((string)$f['subject_code']) ?></span></small></td>
    <td><?= e(implode('; ', array_map(fn($c) => $labels[$c] ?? $c, explode(',', (string)$f['reasons'])))) ?><br><small class="muted"><?= e((string)$f['detail']) ?></small></td>
    <td><?= e(substr((string)$f['last_at'], 0, 16)) ?><br><small class="muted"><?= e((string)$f['last_user']) ?></small></td><td><?= (int)$f['hits'] ?>×</td>
    <td><?= $open ? '<span class="badge b-red">Terbuka</span>' : '<span class="badge b-gray">' . e($f['status']) . '</span>' ?></td>
    <td><?php if ($open): ?>
      <form method="post" style="display:flex;gap:6px;flex-wrap:wrap;align-items:center"><input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="id" value="<?= (int)$f['id'] ?>">
        <input type="text" name="note" placeholder="Catatan keputusan" maxlength="500" style="min-width:160px">
        <button class="btn sm" name="decision" value="sah" onclick="return confirm('Nyatakan QR ini sah dan tutup flag?')">QR sah</button>
        <button class="btn sm danger" name="decision" value="ganti" onclick="return confirm('Ganti QR? QR lama langsung tidak berlaku; kartu / pass harus dicetak ulang.')">Ganti QR</button></form>
      <?php else: ?><small class="muted"><?= e((string)$f['reviewed_by']) ?> · <?= e(substr((string)$f['reviewed_at'], 0, 16)) ?><br><?= e((string)$f['review_note']) ?></small><?php endif ?></td></tr>
<?php endforeach ?>
<?php if (!$rows): ?><tr><td class="empty" colspan="6">Tidak ada flag<?= $all ? '' : ' terbuka' ?>.</td></tr><?php endif ?>
</tbody></table></div></div>
<?php layout_bottom();
