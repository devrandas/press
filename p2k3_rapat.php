<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/hooks.php';
require_once __DIR__ . '/includes/layout.php';
require_login();
menu_require('p2k3_meetings');   // Akses Menu User
if (!p2k3_ready()) { http_response_code(500); exit('Tabel modul P2K3 belum ada. Jalankan migrate_p2k3.sql.'); }

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$self = 'p2k3_rapat.php?id=' . $id;
$m = p2k3_meeting($id);
if (!$m) { http_response_code(404); exit('Rapat tidak ditemukan.'); }
$c = p2k3_committee((int)$m['committee_id']);

// ---------- POST: daftar hadir, tindak lanjut, alur status
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $do = (string)($_POST['do'] ?? ''); $hash = '';
    switch ($do) {
        case 'attendance': $res = p2k3_save_attendance($id, $_POST); $hash = '#hadir'; break;
        case 'add_action': $res = p2k3_add_action($id, $_POST); $hash = '#tindak-lanjut'; break;
        case 'set_action': $res = p2k3_set_action((int)($_POST['action_id'] ?? 0), $_POST); $hash = '#tindak-lanjut'; break;
        case 'finish':     $res = p2k3_finish($id); break;
        case 'unfinish':   $res = p2k3_unfinish($id); break;
        case 'approve':    $res = p2k3_approve($id, ['password' => (string)($_POST['sign_password'] ?? ''), 'totp' => (string)($_POST['sign_totp'] ?? ''), 'note' => (string)($_POST['note'] ?? '')]); break;
        case 'reopen':     $res = p2k3_reopen($id, (string)($_POST['reason'] ?? '')); break;
        case 'cancel':     $res = p2k3_cancel($id, (string)($_POST['reason'] ?? '')); break;
        case 'reschedule': $res = p2k3_reschedule($id); break;
        default: $res = [false, 'Aksi tidak dikenal.'];
    }
    flash($res[1], $res[0] ? 'ok' : 'red');
    header('Location: ' . $self . $hash); exit;
}

$canW = can_write(); $st = $m['status'];
$members = $c ? p2k3_members((int)$c['id'], true) : [];
$attRows = p2k3_attendance($id);
$attBy = []; foreach ($attRows as $a) $attBy[(int)$a['employee_id']] = $a;
$guests = array_filter($attRows, fn($a) => (int)$a['is_member'] === 0);
$memberIds = array_map(fn($x) => (int)$x['employee_id'], $members);
$actions = p2k3_actions_of($id);
$integrity = p2k3_integrity($m);
$problems = $st === 'Dijadwalkan' ? p2k3_finish_problems($m) : [];
$canApprove = $c ? p2k3_can_approve($c) : false;
$totp = !empty($_SESSION['sec']['totp']);
$editAtt = $canW && in_array($st, ['Dijadwalkan', 'Dilaksanakan'], true);
$hadir = count(array_filter($attRows, fn($a) => $a['status'] === 'Hadir'));
$steps = ['Dijadwalkan', 'Dilaksanakan', 'Disahkan']; $cur = array_search($st, $steps, true);
$employees = $editAtt ? p2k3_employee_options() : [];
$guestIds = array_map(fn($a) => (int)$a['employee_id'], $guests);

layout_top('Rapat ' . $m['code'], 'p2k3_meetings');
$fl = flash();
if ($fl): ?><div class="alert <?= $fl[1] === 'ok' ? 'green' : 'red' ?>"><?= e($fl[0]) ?></div><?php endif ?>
<div class="print-only print-head">
  <div class="ph-brand"><?= brand_logo_html('ph') ?><div><b><?= e(mb_strtoupper(brand_company())) ?></b><span><?= e(brand()['system']) ?></span></div></div>
  <div class="ph-title"><span>NOTULEN RAPAT P2K3</span><b><?= e($m['code']) ?></b></div>
</div>
<div class="page-head">
  <div><p class="mono eyebrow"><?= e($m['code']) ?> · RAPAT P2K3 · <?= e(strtoupper($m['meeting_type'])) ?></p><h1><?= e($m['title']) ?> <?= badge($st) ?></h1>
    <p class="muted"><?= $c ? e($c['code'] . ' · ' . $c['title']) : '—' ?> · <?= e(fdate($m['meeting_date'])) ?><?= $m['start_time'] ? ' · ' . e(substr((string)$m['start_time'], 0, 5)) . ($m['end_time'] ? '–' . e(substr((string)$m['end_time'], 0, 5)) : '') . ' WIB' : '' ?><?= $m['location'] ? ' · ' . e($m['location']) : '' ?></p></div>
  <div class="head-acts">
    <?php if ($c): ?><a class="btn" href="p2k3_view.php?id=<?= (int)$c['id'] ?>#rapat"><?= icon('back', 15) ?> P2K3</a><?php endif ?>
    <?php if ($canW && !in_array($st, ['Disahkan', 'Dibatalkan'], true)): ?><a class="btn" href="module.php?m=p2k3_meetings&amp;a=edit&amp;id=<?= $id ?>"><?= icon('edit', 15) ?> Ubah Agenda &amp; Notulen</a><?php endif ?>
    <button class="btn primary" type="button" onclick="window.print()"><?= icon('printer', 15) ?> Cetak Notulen</button>
  </div>
</div>
<?php if ($integrity): ?><div class="alert red"><b>Integritas gagal.</b> <?= e($integrity) ?></div><?php endif ?>

<div class="card pad">
  <?php if ($st === 'Dibatalkan'): ?><p class="muted" style="margin:0">Rapat dibatalkan<?= $m['cancel_reason'] ? ': ' . e($m['cancel_reason']) : '' ?>.</p>
  <?php else: ?><div class="tm-steps"><?php foreach ($steps as $i => $s): ?><div class="tm-step <?= $i < $cur ? 'done' : ($i === $cur ? 'now' : '') ?>"><i><?= $i < $cur ? '✓' : $i + 1 ?></i><span><?= e($s) ?></span></div><?php endforeach ?></div><?php endif ?>
  <dl class="dl" style="margin-top:14px">
    <div><dt>Kehadiran</dt><dd><?= $attRows ? $hadir . ' hadir dari ' . count($attRows) . ' tercatat' : 'Belum dicatat' ?><small><?= count($members) ?> anggota aktif</small></dd></div>
    <?php if ($m['finished_by']): ?><div><dt>Dilaksanakan</dt><dd><?= e($m['finished_by']) ?><small><?= e(fdate(substr((string)$m['finished_at'], 0, 10))) ?></small></dd></div><?php endif ?>
    <?php if ($st === 'Disahkan'): ?><div><dt>Disahkan</dt><dd><?= e($m['approved_by']) ?><small><?= e(fdate(substr((string)$m['approved_at'], 0, 10)) . ' ' . substr((string)$m['approved_at'], 11, 5)) ?> WIB · kode verifikasi <span class="mono"><?= e(tm_verify_code($m['content_hash'])) ?></span><?= $m['approval_note'] ? ' · ' . e($m['approval_note']) : '' ?></small></dd></div><?php endif ?>
    <?php if ($m['next_meeting_date']): ?><div><dt>Rapat berikutnya</dt><dd><?= e(fdate($m['next_meeting_date'])) ?></dd></div><?php endif ?>
  </dl>
</div>

<section class="card pad" style="margin-top:16px"><p class="mono eyebrow">AGENDA, MASUKAN PEKERJA &amp; NOTULEN</p>
  <h3>Agenda rapat</h3><p style="white-space:pre-wrap;margin:0 0 14px"><?= trim((string)$m['agenda']) !== '' ? e($m['agenda']) : '<span class="muted">Belum diisi.</span>' ?></p>
  <h3>Masukan / usulan pekerja yang dibahas</h3><p style="white-space:pre-wrap;margin:0 0 14px"><?= trim((string)$m['worker_input']) !== '' ? e($m['worker_input']) : '<span class="muted">Belum diisi. Catat masukan pekerja di sini atau sebagai tindak lanjut bersumber &quot;Usulan Pekerja&quot;.</span>' ?></p>
  <h3>Notulen: pembahasan dan kesimpulan</h3><p style="white-space:pre-wrap;margin:0"><?= trim((string)$m['minutes']) !== '' ? e($m['minutes']) : '<span class="muted">Belum diisi.</span>' ?></p>
</section>

<section class="card pad p2-att" id="hadir" style="margin-top:16px"><p class="mono eyebrow">DAFTAR HADIR</p><h3>Anggota &amp; peserta <span class="badge b-gray"><?= count($attRows) ?></span></h3>
  <?php if ($editAtt): ?>
  <form method="post"><input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="attendance"><input type="hidden" name="id" value="<?= $id ?>">
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Nama</th><th>Peran</th><th>Unsur</th><th>Kehadiran</th><th>Keterangan</th></tr></thead><tbody>
  <?php if (!$members): ?><tr><td colspan="5" class="empty">P2K3 belum punya anggota aktif.</td></tr><?php endif ?>
  <?php foreach ($members as $mm): $eid = (int)$mm['employee_id']; $cur2 = $attBy[$eid]['status'] ?? ''; ?>
    <tr><td><b><?= e($mm['name']) ?></b><small class="muted"><?= e($mm['position']) ?></small></td><td><?= badge($mm['role_in']) ?></td><td><?= e($mm['element']) ?></td>
      <td><select name="att[<?= $eid ?>]"><option value="">— belum dicatat —</option><?php foreach (P2K3_ATT as $o): ?><option<?= $cur2 === $o ? ' selected' : '' ?>><?= e($o) ?></option><?php endforeach ?></select></td>
      <td><input type="text" name="note[<?= $eid ?>]" maxlength="190" value="<?= e($attBy[$eid]['note'] ?? '') ?>"></td></tr>
  <?php endforeach ?></tbody></table></div>
  <div class="appr-fields" style="margin-top:12px"><label class="grow"><span>Peserta tambahan / undangan (bukan anggota; tahan Ctrl untuk memilih banyak)</span>
    <select name="guests[]" multiple size="5"><?php foreach ($employees as $r): if (in_array((int)$r['id'], $memberIds, true)) continue; ?><option value="<?= (int)$r['id'] ?>"<?= in_array((int)$r['id'], $guestIds, true) ? ' selected' : '' ?>><?= e($r['l']) ?></option><?php endforeach ?></select></label></div>
  <div class="head-acts" style="justify-content:flex-start"><button class="btn primary"><?= icon('check', 15) ?> Simpan daftar hadir</button>
    <button class="btn" type="button" onclick="document.querySelectorAll('.p2-att select[name^=att]').forEach(function(s){if(!s.value)s.value='Hadir'})">Tandai yang belum dicatat = Hadir</button></div>
  </form>
  <?php else: ?>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Nama</th><th>Jabatan</th><th>Kedudukan</th><th>Kehadiran</th><th>Keterangan</th></tr></thead><tbody>
  <?php if (!$attRows): ?><tr><td colspan="5" class="empty">Daftar hadir belum dicatat.</td></tr><?php endif ?>
  <?php foreach ($attRows as $a): ?><tr><td><b><?= e($a['name']) ?></b></td><td><?= e($a['position'] ?: '—') ?></td><td><?= (int)$a['is_member'] ? 'Anggota' : 'Undangan' ?></td><td><?= badge($a['status']) ?></td><td><?= e($a['note'] ?: '—') ?></td></tr><?php endforeach ?></tbody></table></div>
  <?php endif ?>
</section>

<section class="card pad" id="tindak-lanjut" style="margin-top:16px"><p class="mono eyebrow">KEPUTUSAN</p><h3>Tindak lanjut &amp; tanggapan untuk pekerja <span class="badge b-gray"><?= count($actions) ?></span></h3>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Kode</th><th>Tindak lanjut</th><th>Sumber</th><th>PIC</th><th>Target</th><th>Status</th><?php if ($canW && $st !== 'Dibatalkan'): ?><th class="r">Perbarui</th><?php endif ?></tr></thead><tbody>
  <?php if (!$actions): ?><tr><td colspan="7" class="empty">Belum ada tindak lanjut. Catat keputusan dan usulan pekerja yang dihasilkan rapat.</td></tr><?php endif ?>
  <?php foreach ($actions as $a): ?><tr><td class="mono"><?= e($a['code']) ?></td>
    <td><?= e($a['item']) ?><?php if ($a['raised_name']): ?><small class="muted">Diusulkan: <?= e($a['raised_name']) ?></small><?php endif ?><?php if ($a['capa_code']): ?><small class="muted">CAPA <?= e($a['capa_code']) ?></small><?php endif ?><?php if (trim((string)$a['response']) !== ''): ?><small class="muted">Tanggapan: <?= e($a['response']) ?></small><?php endif ?></td>
    <td><?= e($a['source']) ?></td><td><?= e($a['pic_name'] ?: '—') ?></td><td><?= e(fdate($a['due_date'])) ?></td><td><?= badge($a['status']) ?></td>
    <?php if ($canW && $st !== 'Dibatalkan'): ?><td class="r"><form method="post" class="tm-inline"><input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="set_action"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action_id" value="<?= (int)$a['id'] ?>">
      <select name="status"><?php foreach (['Open', 'Progress', 'Selesai', 'Dibatalkan'] as $o): ?><option<?= $a['status'] === $o || ($o === 'Open' && $a['status'] === 'Terlambat') ? ' selected' : '' ?>><?= $o ?></option><?php endforeach ?></select>
      <input type="date" name="completed_date" value="<?= e($a['completed_date']) ?>" title="Tanggal selesai (bila Selesai)">
      <input type="text" name="response" value="<?= e($a['response']) ?>" maxlength="1000" placeholder="Tanggapan untuk pengusul" title="Wajib untuk usulan pekerja yang ditutup"><button class="btn">Simpan</button></form></td><?php endif ?></tr><?php endforeach ?></tbody></table></div>
  <?php if ($canW && !in_array($st, ['Disahkan', 'Dibatalkan'], true)): ?>
  <form method="post" class="appr-form" style="margin-top:14px"><input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="add_action"><input type="hidden" name="id" value="<?= $id ?>">
    <div class="appr-fields">
      <label class="grow"><span>Tindak lanjut / keputusan / usulan pekerja</span><textarea name="item" rows="2" required placeholder="Mis. Pasang penerangan tambahan di jalur pejalan kaki gudang B, selesai sebelum akhir bulan"></textarea></label>
      <label><span>Sumber</span><select name="source"><?php foreach (P2K3_SOURCES as $o): ?><option><?= e($o) ?></option><?php endforeach ?></select></label>
      <label><span>Diusulkan oleh (opsional)</span><select name="raised_by_id"><option value="">— tidak dicatat —</option><?php foreach (p2k3_employee_options() as $r): ?><option value="<?= (int)$r['id'] ?>"><?= e($r['l']) ?></option><?php endforeach ?></select></label>
      <label><span>PIC</span><select name="pic_id"><option value="">— pilih —</option><?php foreach (p2k3_employee_options() as $r): ?><option value="<?= (int)$r['id'] ?>"><?= e($r['l']) ?></option><?php endforeach ?></select></label>
      <label><span>Target selesai</span><input type="date" name="due_date"></label>
    </div><button class="btn primary"><?= icon('plus', 15) ?> Catat tindak lanjut</button></form>
  <?php elseif ($st === 'Disahkan'): ?><p class="muted" style="margin:10px 0 0">Notulen sudah disahkan: tindak lanjut tidak dapat ditambah, tetapi status, tanggal selesai, dan tanggapan tetap dapat diperbarui.</p><?php endif ?>
</section>

<div class="p2-sign"><div><b>Sekretaris P2K3</b></div><div><b>Ketua P2K3</b></div></div>

<?php if ($canW || $canApprove): ?>
<section class="card pad no-print" style="margin-top:16px"><p class="mono eyebrow">ALUR</p><h3>Tindakan</h3>
  <?php if ($st === 'Dijadwalkan'): ?>
    <p class="muted">Setelah rapat berlangsung dan daftar hadir serta notulen terisi, tandai <b>Dilaksanakan</b>. Notulen lalu disahkan Ketua P2K3 / Admin / HSE Manager.</p>
    <?php if ($problems): ?><div class="alert amber-note" style="margin-bottom:12px">Belum dapat ditandai dilaksanakan: <?= e(implode('; ', $problems)) ?>.</div><?php endif ?>
    <?php if ($canW): ?><div class="head-acts" style="justify-content:flex-start">
      <form method="post" onsubmit="return confirm('Tandai rapat ini Dilaksanakan?')"><input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="finish"><input type="hidden" name="id" value="<?= $id ?>"><button class="btn primary"<?= $problems ? ' disabled' : '' ?>><?= icon('check', 15) ?> Tandai Dilaksanakan</button></form>
      <form method="post" class="tm-inline" onsubmit="return confirm('Batalkan rapat ini?')"><input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="cancel"><input type="hidden" name="id" value="<?= $id ?>"><input type="text" name="reason" maxlength="300" placeholder="Alasan pembatalan (wajib)" required><button class="btn">Batalkan rapat</button></form></div><?php endif ?>
  <?php elseif ($st === 'Dilaksanakan'): ?>
    <?php if ($canW): ?><form method="post" style="margin-bottom:14px" onsubmit="return confirm('Kembalikan ke Dijadwalkan?')"><input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="unfinish"><input type="hidden" name="id" value="<?= $id ?>"><button class="btn">Kembalikan ke Dijadwalkan</button></form><?php endif ?>
    <?php if ($canApprove): ?>
    <form method="post" class="appr-form"><input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="approve"><input type="hidden" name="id" value="<?= $id ?>">
      <p class="muted" style="margin:0 0 10px">Pengesahan oleh Ketua P2K3 / Admin / HSE Manager mengunci notulen, daftar hadir, dan keputusan. Perlu konfirmasi password<?= $totp ? ' dan kode 2FA' : '' ?>.<?= p2k3_allow_self_approve() ? '' : ' Pengesah harus pengguna lain dari yang menandai Dilaksanakan.' ?></p>
      <div class="appr-fields"><label><span>Password Anda</span><input type="password" name="sign_password" autocomplete="current-password"></label>
        <?php if ($totp): ?><label><span>Kode 2FA (6 digit)</span><input type="text" name="sign_totp" inputmode="numeric" maxlength="7" autocomplete="one-time-code"></label><?php endif ?>
        <label class="grow"><span>Catatan pengesahan (opsional)</span><input type="text" name="note" maxlength="500"></label></div>
      <button class="btn primary"><?= icon('shieldcheck', 15) ?> Sahkan notulen</button></form>
    <?php else: ?><p class="muted">Menunggu pengesahan Ketua P2K3 / Admin / HSE Manager.</p><?php endif ?>
  <?php elseif ($st === 'Disahkan'): ?>
    <p class="muted">Notulen disahkan dan terkunci.</p>
    <?php if ((user()['role'] ?? '') === 'admin'): ?>
    <form method="post" class="appr-form" onsubmit="return confirm('Buka kembali pengesahan? Kode verifikasi lama menjadi tidak berlaku.')"><input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="reopen"><input type="hidden" name="id" value="<?= $id ?>">
      <div class="appr-fields"><label class="grow"><span>Alasan membuka kembali (wajib, tercatat di jejak audit)</span><input type="text" name="reason" maxlength="300" required></label></div><button class="btn">Buka kembali pengesahan</button></form>
    <?php endif ?>
  <?php else: ?>
    <?php if ($canW): ?><form method="post"><input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="reschedule"><input type="hidden" name="id" value="<?= $id ?>"><button class="btn"><?= icon('calendar', 15) ?> Jadwalkan kembali</button></form><?php endif ?>
  <?php endif ?>
</section>
<?php endif ?>
<?php layout_bottom();
