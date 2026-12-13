<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/hooks.php';
require_once __DIR__ . '/includes/layout.php';
require_login();
menu_require('p2k3_committees');   // Akses Menu User
if (!p2k3_ready()) { http_response_code(500); exit('Tabel modul P2K3 belum ada. Jalankan migrate_p2k3.sql.'); }

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$self = 'p2k3_view.php?id=' . $id;
$c = p2k3_committee($id);
if (!$c) { http_response_code(404); exit('P2K3 tidak ditemukan.'); }

// ---------- POST: anggota & jadwal rapat
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $hash = '';
    switch ((string)($_POST['do'] ?? '')) {
        case 'add_member': $res = p2k3_add_member($id, $_POST); $hash = '#susunan'; break;
        case 'end_member': $res = p2k3_end_member((int)($_POST['member_id'] ?? 0), $id); $hash = '#susunan'; break;
        case 'schedule':   $res = p2k3_generate_schedule($id, $_POST); $hash = '#rapat'; break;
        default: $res = [false, 'Aksi tidak dikenal.'];
    }
    flash($res[1], $res[0] ? 'ok' : 'red');
    header('Location: ' . $self . $hash); exit;
}

$canW = can_write();
$open = $c['status'] !== 'Berakhir';
$members = p2k3_members($id);
$comp = p2k3_compliance($c);
$okN = count(array_filter($comp, fn($x) => $x[1]));
$grid = p2k3_grid_for($c);
$meetings = p2k3_q('SELECT * FROM p2k3_meetings WHERE committee_id = ? AND deleted_at IS NULL ORDER BY meeting_date DESC, id DESC', [$id]);
$att = p2k3_att_summary(array_column($meetings, 'id'));
$activeCount = count(array_filter($members, fn($m) => $m['status'] === 'Aktif' && $m['emp_status'] !== 'Nonaktif'));
$nextMonth = date('Y-m', strtotime('first day of next month'));

layout_top('P2K3 ' . $c['code'], 'p2k3_committees');
$fl = flash();
if ($fl): ?><div class="alert <?= $fl[1] === 'ok' ? 'green' : 'red' ?>"><?= e($fl[0]) ?></div><?php endif ?>
<div class="page-head">
  <div><p class="mono eyebrow"><?= e($c['code']) ?> · P2K3 / KOMITE K3</p><h1><?= e($c['title']) ?> <?= badge($c['status']) ?></h1>
    <p class="muted"><?= e($c['location'] ?: 'Seluruh tempat kerja') ?> · masa bakti <?= e(fdate($c['period_start'])) ?> – <?= e(fdate($c['period_end'])) ?><?= $c['worker_count'] !== null ? ' · ' . (int)$c['worker_count'] . ' pekerja' : '' ?></p></div>
  <div class="head-acts">
    <a class="btn" href="p2k3.php"><?= icon('back', 15) ?> Papan</a>
    <?php if ($canW): ?><a class="btn" href="module.php?m=p2k3_committees&amp;a=edit&amp;id=<?= $id ?>"><?= icon('edit', 15) ?> Ubah Data &amp; Status</a><?php endif ?>
    <a class="btn primary" href="p2k3_laporan.php?c=<?= $id ?>"><?= icon('printer', 15) ?> Laporan Kegiatan</a>
  </div>
</div>

<div class="g2 wide-left">
  <section class="card pad"><p class="mono eyebrow">KEPATUHAN</p><h3>Susunan, pengesahan &amp; rapat <span class="badge b-<?= $okN === count($comp) ? 'green' : 'amber' ?>"><?= $okN ?>/<?= count($comp) ?></span></h3>
    <?= p2k3_checklist_html($comp) ?>
    <?php if ($c['status'] === 'Draft' && $okN < count($comp)): ?><p class="muted" style="margin:12px 0 0">P2K3 berstatus Draft. Ubah menjadi <b>Aktif</b> setelah Ketua, Sekretaris, dan wakil pengusaha &amp; pekerja lengkap.</p><?php endif ?></section>
  <section class="card pad"><p class="mono eyebrow">RAPAT BULANAN</p><h3>12 bulan terakhir</h3>
    <?= p2k3_grid_html($grid) ?>
    <p class="muted" style="margin:12px 0 0">Rapat berstatus Dilaksanakan / Disahkan dalam bulan itu dihitung terlaksana (minimal <?= p2k3_min_meetings() ?> per bulan).</p></section>
</div>

<section class="card pad" id="susunan" style="margin-top:16px"><p class="mono eyebrow">SUSUNAN PENGURUS</p><h3>Ketua, Sekretaris &amp; anggota <span class="badge b-gray"><?= $activeCount ?> aktif</span></h3>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Peran</th><th>Nama</th><th>Jabatan</th><th>Unsur</th><th>Keahlian / sertifikasi K3</th><th>Menjabat</th><th>Status</th><?php if ($canW && $open): ?><th class="r">Aksi</th><?php endif ?></tr></thead><tbody>
  <?php if (!$members): ?><tr><td colspan="8" class="empty">Belum ada anggota. Tambahkan Ketua dan Sekretaris lebih dulu.</td></tr><?php endif ?>
  <?php foreach ($members as $m): $act = $m['status'] === 'Aktif'; ?>
    <tr<?= $act ? '' : ' style="opacity:.6"' ?>><td><?= badge($m['role_in']) ?></td><td><b><?= e($m['name']) ?></b><small class="muted"><?= e($m['nik']) ?></small></td><td><?= e($m['position'] ?: '—') ?></td><td><?= e($m['element']) ?></td><td><?= e($m['expertise'] ?: '—') ?></td>
      <td><?= e(fdate($m['start_date'])) ?><?= $m['end_date'] ? ' – ' . e(fdate($m['end_date'])) : '' ?></td><td><?= badge($m['status']) ?></td>
      <?php if ($canW && $open): ?><td class="r acts"><a href="module.php?m=p2k3_members&amp;a=edit&amp;id=<?= (int)$m['id'] ?>" title="Ubah"><?= icon('edit', 16) ?></a>
        <?php if ($act): ?><form method="post" onsubmit="return confirm('Nonaktifkan anggota ini? Riwayat kehadirannya tetap tersimpan.')"><input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="end_member"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="member_id" value="<?= (int)$m['id'] ?>"><button title="Nonaktifkan" class="danger"><?= icon('shieldx', 16) ?></button></form><?php endif ?></td><?php endif ?></tr>
  <?php endforeach ?></tbody></table></div>
  <?php if ($canW && $open): ?>
  <form method="post" class="appr-form" style="margin-top:14px"><input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="add_member"><input type="hidden" name="id" value="<?= $id ?>">
    <div class="appr-fields">
      <label class="grow"><span>Karyawan</span><select name="employee_id" required><option value="">— pilih —</option><?php foreach (p2k3_employee_options() as $r): ?><option value="<?= (int)$r['id'] ?>"><?= e($r['l']) ?></option><?php endforeach ?></select></label>
      <label><span>Peran</span><select name="role_in"><?php foreach (P2K3_ROLES as $r): ?><option<?= $r === 'Anggota' ? ' selected' : '' ?>><?= e($r) ?></option><?php endforeach ?></select></label>
      <label><span>Unsur</span><select name="element"><?php foreach (P2K3_ELEMENTS as $r): ?><option><?= e($r) ?></option><?php endforeach ?></select></label>
      <label class="grow"><span>Keahlian / sertifikasi K3 (wajib untuk Sekretaris)</span><input type="text" name="expertise" maxlength="255" placeholder="Mis. Ahli K3 Umum, SK Kemnaker No. …"></label>
      <label><span>Mulai menjabat</span><input type="date" name="start_date" value="<?= e(date('Y-m-d')) ?>"></label>
    </div><button class="btn primary"><?= icon('plus', 15) ?> Tambah anggota</button></form>
  <?php elseif (!$open): ?><p class="muted" style="margin:10px 0 0">P2K3 sudah Berakhir: susunannya terkunci sebagai arsip.</p><?php endif ?>
</section>

<section class="card pad" id="rapat" style="margin-top:16px"><p class="mono eyebrow">JADWAL &amp; RIWAYAT RAPAT</p><h3>Rapat P2K3 <span class="badge b-gray"><?= count($meetings) ?></span></h3>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Kode</th><th>Tanggal</th><th>Jenis</th><th>Judul</th><th>Hadir</th><th>Status</th><th class="r">Detail</th></tr></thead><tbody>
  <?php if (!$meetings): ?><tr><td colspan="7" class="empty">Belum ada rapat. Buat jadwal rapat rutin di bawah.</td></tr><?php endif ?>
  <?php foreach ($meetings as $m): $s = $att[(int)$m['id']] ?? null; ?>
    <tr><td class="mono"><?= e($m['code']) ?></td><td><?= e(fdate($m['meeting_date'])) ?><?= $m['start_time'] ? '<small class="muted">' . e(substr((string)$m['start_time'], 0, 5)) . ' WIB</small>' : '' ?></td><td><?= e($m['meeting_type']) ?></td><td><?= e($m['title']) ?></td>
      <td><?= $s ? $s['hadir'] . ' / ' . $s['dicatat'] : '—' ?></td><td><?= badge($m['status']) ?></td><td class="r acts"><a href="p2k3_rapat.php?id=<?= (int)$m['id'] ?>" title="Daftar hadir, notulen &amp; pengesahan"><?= icon('file', 16) ?></a></td></tr>
  <?php endforeach ?></tbody></table></div>
  <?php if ($canW && $open): ?>
  <form method="post" class="appr-form" style="margin-top:14px"><input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="schedule"><input type="hidden" name="id" value="<?= $id ?>">
    <p class="muted" style="margin:0 0 10px">Buat jadwal rapat rutin bulanan sekaligus. Bulan yang sudah punya rapat rutin atau di luar masa bakti dilewati. Rapat khusus dibuat dari <a class="lnk" href="module.php?m=p2k3_meetings&amp;a=new">Rapat &amp; Notulen</a>.</p>
    <div class="appr-fields">
      <label><span>Mulai bulan</span><input type="month" name="start_month" value="<?= e($nextMonth) ?>" required></label>
      <label><span>Jumlah bulan (1–12)</span><input type="number" name="months" min="1" max="12" value="12" required></label>
      <label><span>Tanggal tiap bulan (1–28)</span><input type="number" name="day" min="1" max="28" value="15" required></label>
      <label><span>Jam mulai</span><input type="time" name="start_time" value="09:00"></label>
      <label class="grow"><span>Tempat rapat (opsional)</span><input type="text" name="location" maxlength="190" placeholder="<?= e($c['location'] ?: 'Ruang rapat') ?>"></label>
    </div><button class="btn primary"><?= icon('calendar', 15) ?> Buat jadwal rapat rutin</button></form>
  <?php endif ?>
</section>

<?php if ($c['notes'] || $c['auth_agency']): ?>
<section class="card pad" style="margin-top:16px"><p class="mono eyebrow">CATATAN</p>
  <?php if ($c['auth_agency']): ?><p style="margin:0 0 6px"><b>Instansi pengesah:</b> <?= e($c['auth_agency']) ?></p><?php endif ?>
  <?php if ($c['notes']): ?><p style="margin:0;white-space:pre-wrap"><?= e($c['notes']) ?></p><?php endif ?></section>
<?php endif ?>
<?php layout_bottom();
