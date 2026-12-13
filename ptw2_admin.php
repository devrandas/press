<?php
// Pengaturan PTW Tipe 2: (1) tipe izin kerja yang berlaku (admin), (2) Mandat Ship Repair Manager / Project Superintendent per Site,
// (3) akses portal Pekerja Kontraktor (PIN). Admin dan HSE Manager.
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';
require_login();
$role = (string)(user()['role'] ?? '');
if (!in_array($role, ['admin', 'hse_manager'], true)) { http_response_code(403); exit('Akses ditolak. Hanya admin dan HSE Manager.'); }
$isAdmin = $role === 'admin';
$ready = ptw2_ready();
$tab = (string)($_GET['tab'] ?? $_POST['tab'] ?? 'tipe'); if (!in_array($tab, ['tipe', 'mandat', 'portal'], true)) $tab = 'tipe';
$self = 'ptw2_admin.php?tab=' . $tab;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (!$ready) { flash('Tabel PTW Kontraktor belum ada. Jalankan migrate_ptw2.sql.', 'red'); header('Location: ' . $self); exit; }
    $do = (string)($_POST['do'] ?? '');
    if ($do === 'tipe') {
        if (!$isAdmin) { http_response_code(403); exit('Hanya admin yang dapat mengubah tipe izin kerja.'); }
        [$ok, $m] = ptw2_type_save((int)($_POST['default'] ?? 0), (array)($_POST['site'] ?? []));
        flash($m, $ok ? 'ok' : 'red');
    } elseif ($do === 'mandate_add') { [$ok, $m] = ptw2_mandate_create($_POST); flash($m, $ok ? 'ok' : 'red'); }
    elseif ($do === 'mandate_revoke') { [$ok, $m] = ptw2_mandate_revoke((int)($_POST['id'] ?? 0)); flash($m, $ok ? 'ok' : 'red'); }
    elseif ($do === 'pin_issue') {
        $wid = (int)($_POST['worker_id'] ?? 0); [$ok, $m] = ptw2_pin_issue($wid);
        if ($ok) { $w = ptw2_worker($wid); $_SESSION['_ptw2_pin'] = ['name' => $w['name'], 'contractor' => $w['contractor_name'], 'pin' => $m, 'url' => ptw2_portal_url(kont_ensure_token('contractor_workers', $w))]; flash('PIN diterbitkan. Salin sekarang: PIN hanya ditampilkan sekali.'); }
        else flash($m, 'red');
    } elseif ($do === 'pin_revoke') { [$ok, $m] = ptw2_pin_revoke((int)($_POST['worker_id'] ?? 0)); flash($m, $ok ? 'ok' : 'red'); }
    header('Location: ' . $self); exit;
}

$fl = flash();
$pinShow = $_SESSION['_ptw2_pin'] ?? null; unset($_SESSION['_ptw2_pin']);
layout_top('Pengaturan PTW Tipe 2', 'ptw2_admin');
if ($fl): ?><div class="alert <?= $fl[1] === 'ok' ? 'green' : 'red' ?>"><?= e($fl[0]) ?></div><?php endif ?>
<div class="page-head"><div><p class="mono eyebrow">PENGATURAN · ADMIN &amp; HSE MANAGER</p><h1>Pengaturan PTW Tipe 2 (PTW Kontraktor)</h1>
  <p class="muted">Pilih tipe izin kerja yang berlaku, tetapkan Ship Repair Manager / Project Superintendent per site, dan beri akses portal kepada Pekerja Kontraktor.</p></div>
  <div class="head-acts"><a class="btn" href="ptw2.php"><?= icon('back', 15) ?> Daftar PTW Kontraktor</a><a class="btn" href="hse_mandat.php">Mandat HSE Officer per Site</a></div></div>
<?php if (!$ready): ?><div class="alert red">Tabel PTW Kontraktor belum bisa dibuat otomatis (user MySQL tanpa hak CREATE / ALTER, atau modul Kontraktor belum siap). Jalankan <code>migrate_ptw2.sql</code> di phpMyAdmin, lalu muat ulang.</div><?php endif ?>
<div style="display:flex;gap:8px;margin:0 0 14px;flex-wrap:wrap">
  <?php foreach (['tipe' => 'Tipe Izin Kerja', 'mandat' => 'Mandat Ship Repair Mgr / Proj. Supt.', 'portal' => 'Akses Portal Kontraktor'] as $k => $l): ?><a class="btn sm<?= $tab === $k ? ' primary' : '' ?>" href="ptw2_admin.php?tab=<?= $k ?>"><?= e($l) ?></a><?php endforeach ?>
</div>

<?php if ($ready && $tab === 'tipe'):
  $def = ptw2_default_type(); $sites = hse_sites(false); ?>
<section class="card pad"><p class="mono eyebrow">TIPE IZIN KERJA YANG BERLAKU</p><h3 style="margin-top:2px">Tipe 1 atau Tipe 2</h3>
  <ul style="margin:6px 0 12px;padding-left:20px;line-height:1.7">
    <li><b>Tipe 1 · PTW Standar</b> (menu Izin Kerja): diajukan karyawan, tahap Pengaju, Supervisor, HSE, Penyetuju. Tidak diubah.</li>
    <li><b>Tipe 2 · PTW Kontraktor</b>: diajukan Pekerja Kontraktor berjabatan <?= e(PTW2_REQUESTER_TEXT) ?>; inspeksi area oleh Safety kontraktor; disetujui HSE Officer dan Ship Repair Manager / Project Superintendent berdasarkan mandat per site.</li>
  </ul>
  <?php if (!$isAdmin): ?><div class="alert amber-note">Hanya admin yang dapat mengubah tipe izin kerja. Tampilan ini hanya baca.</div><?php endif ?>
  <form method="post" action="ptw2_admin.php?tab=tipe" class="appr-form"><input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="tipe"><input type="hidden" name="tab" value="tipe">
    <div class="appr-fields"><label class="grow"><span>Tipe default (berlaku bila site tidak punya pengecualian)</span>
      <select name="default"<?= $isAdmin ? '' : ' disabled' ?>><option value="1"<?= $def === 1 ? ' selected' : '' ?>>Tipe 1 · PTW Standar</option><option value="2"<?= $def === 2 ? ' selected' : '' ?>>Tipe 2 · PTW Kontraktor</option></select></label></div>
    <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Site</th><th>Status</th><th>Tipe untuk site ini</th><th>Berlaku sekarang</th></tr></thead><tbody>
    <?php foreach ($sites as $s): $own = ($s['ptw_type'] ?? null) === null ? '' : (string)(int)$s['ptw_type']; ?>
      <tr><td><b><?= e($s['name']) ?></b></td><td><?= badge($s['status']) ?></td>
        <td><select name="site[<?= (int)$s['id'] ?>]"<?= $isAdmin ? '' : ' disabled' ?>><option value="">Ikut default</option><option value="1"<?= $own === '1' ? ' selected' : '' ?>>Tipe 1 · PTW Standar</option><option value="2"<?= $own === '2' ? ' selected' : '' ?>>Tipe 2 · PTW Kontraktor</option></select></td>
        <td>Tipe <?= ptw2_site_type((int)$s['id']) ?></td></tr>
    <?php endforeach ?>
    <?php if (!$sites): ?><tr><td class="empty" colspan="4">Belum ada site. Tambahkan di Mandat HSE Officer per Site.</td></tr><?php endif ?></tbody></table></div>
    <?php if ($isAdmin): ?><div style="margin-top:12px"><button class="btn primary">Simpan tipe izin kerja</button> <small class="muted">Berlaku untuk pengajuan baru. PTW Standar yang sudah ada tetap dapat diselesaikan. Site bertipe 2 menolak pembuatan PTW Standar baru; site bertipe 1 menolak pengajuan Tipe 2.</small></div><?php endif ?>
  </form>
</section>

<?php elseif ($ready && $tab === 'mandat'):
  $sites = hse_sites(true); $cands = ptw2_mandate_candidates(); $ms = ptw2_mandates_all(); $today = date('Y-m-d'); ?>
<section class="card pad"><p class="mono eyebrow">MANDAT PER SITE</p><h3 style="margin-top:2px">Ship Repair Manager / Project Superintendent</h3>
  <p class="muted" style="margin:0 0 12px">Yang sedang diberi mandat untuk sebuah site berhak menandatangani tahap akhir PTW Tipe 2 di site itu. Pencabutan langsung berlaku. Mandat HSE Officer diatur di <a class="lnk" href="hse_mandat.php">Mandat HSE Officer per Site</a>.</p>
  <form method="post" action="ptw2_admin.php?tab=mandat" class="appr-form"><input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="mandate_add"><input type="hidden" name="tab" value="mandat">
    <div class="appr-fields">
      <label class="grow"><span>Site</span><select name="site_id" required><option value="">— pilih —</option><?php foreach ($sites as $s): ?><option value="<?= (int)$s['id'] ?>"><?= e($s['name']) ?></option><?php endforeach ?></select></label>
      <label class="grow"><span>Karyawan</span><select name="employee_id" required><option value="">— pilih —</option><?php foreach ($cands as $c): ?><option value="<?= (int)$c['id'] ?>"<?= $c['user_id'] ? '' : ' disabled' ?>><?= e($c['name'] . ($c['position'] ? ' · ' . $c['position'] : '') . ($c['user_id'] ? '' : ' (belum punya akun)')) ?></option><?php endforeach ?></select></label>
      <label class="grow"><span>Peran</span><select name="duty" required><?php foreach (PTW2_DUTIES as $d): ?><option><?= e($d) ?></option><?php endforeach ?></select></label>
      <label class="grow"><span>Mulai</span><input type="date" name="start_date" value="<?= e($today) ?>" required></label>
      <label class="grow"><span>Selesai (kosong = tanpa batas)</span><input type="date" name="end_date"></label>
      <label class="grow"><span>Catatan</span><input type="text" name="notes" maxlength="400"></label>
    </div><button class="btn primary">Beri mandat</button></form>
</section>
<section class="card pad" style="margin-top:16px"><h3 style="margin-top:0">Daftar mandat</h3>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Site</th><th>Karyawan</th><th>Peran</th><th>Masa tugas</th><th>Status</th><th></th></tr></thead><tbody>
  <?php foreach ($ms as $m): $live = $m['status'] === 'Aktif' && $m['start_date'] <= $today && ($m['end_date'] === null || $m['end_date'] >= $today); ?>
    <tr><td><?= e($m['site_name']) ?></td><td><b><?= e($m['emp_name']) ?></b><br><small class="muted"><?= e((string)$m['position']) ?></small></td><td><?= e($m['duty']) ?></td>
      <td><?= e(fdate($m['start_date'])) ?> s.d. <?= $m['end_date'] ? e(fdate($m['end_date'])) : 'tanpa batas' ?></td>
      <td><?= $m['status'] === 'Aktif' ? ($live ? '<span class="badge b-green">Bertugas</span>' : '<span class="badge b-amber">Belum / lewat masa tugas</span>') : '<span class="badge b-gray">Dicabut</span>' ?></td>
      <td><?php if ($m['status'] === 'Aktif'): ?><form method="post" action="ptw2_admin.php?tab=mandat"><input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="mandate_revoke"><input type="hidden" name="tab" value="mandat"><input type="hidden" name="id" value="<?= (int)$m['id'] ?>"><button class="btn sm" onclick="return confirm('Cabut mandat ini?')">Cabut</button></form><?php endif ?></td></tr>
  <?php endforeach ?>
  <?php if (!$ms): ?><tr><td class="empty" colspan="6">Belum ada mandat.</td></tr><?php endif ?></tbody></table></div>
</section>

<?php elseif ($ready && $tab === 'portal'):
  $q = trim((string)($_GET['q'] ?? ''));
  $ws = ptw2_q("SELECT w.id, w.contractor_id, w.name, w.position, w.status, w.pass_status, c.name AS contractor_name, c.status AS cstatus, p.active AS p_active, p.issued_at, p.last_login_at
      FROM contractor_workers w JOIN contractors c ON c.id = w.contractor_id AND c.deleted_at IS NULL LEFT JOIN ptw2_portal p ON p.worker_id = w.id
      WHERE w.deleted_at IS NULL AND w.status = 'Aktif' ORDER BY c.name, w.name LIMIT 1500");
  $ws = array_values(array_filter($ws, function ($w) use ($q) {
      if (!ptw2_is_requester_position($w['position']) && !ptw2_is_safety_position($w['position'])) return false;
      return $q === '' || mb_stripos($w['name'] . ' ' . $w['contractor_name'] . ' ' . $w['position'], $q) !== false;
  })); ?>
<?php if ($pinShow): ?><div class="alert green" style="font-size:14px"><b>PIN untuk <?= e($pinShow['name']) ?> (<?= e($pinShow['contractor']) ?>):</b> <span class="mono" style="font-size:20px;letter-spacing:3px"><?= e($pinShow['pin']) ?></span><br>Tautan portal: <span class="mono"><?= e($pinShow['url']) ?></span><br><div style="margin:10px 0;line-height:0;width:160px"><?= QrCode::svg($pinShow['url'], 160) ?></div><small>Pindai QR ini untuk membuka portal (PIN tidak ada di dalam QR). </small><br><small>Kirim tautan dan PIN lewat saluran terpisah (mis. PIN lewat telepon). PIN tidak dapat dilihat lagi; bila hilang, terbitkan ulang.</small></div><?php endif ?>
<section class="card pad"><p class="mono eyebrow">AKSES PORTAL KONTRAKTOR</p><h3 style="margin-top:2px">Pekerja yang memenuhi syarat jabatan</h3>
  <p class="muted" style="margin:0 0 12px">Hanya Pekerja Kontraktor aktif berjabatan pemohon (<?= e(PTW2_REQUESTER_TEXT) ?>) atau Safety yang ditampilkan. Satu tautan pribadi + PIN 6 digit berlaku untuk PTW Kontraktor (pemohon) dan Hazard Observation (Safety). Pekerja masuk dengan tautan pribadi dan PIN 6 digit (5 kali salah = terkunci sementara). Jabatan diatur di Master Pekerja Kontraktor.</p>
  <form method="get" class="toolbar" style="gap:10px"><input type="hidden" name="tab" value="portal"><div class="search"><?= icon('search', 16) ?><input type="text" name="q" value="<?= e($q) ?>" placeholder="Cari nama, kontraktor, jabatan"></div><button class="btn sm">Cari</button><a class="btn sm" target="_blank" rel="noopener" href="ptw2_qr.php?all=1">Cetak semua QR</a><span class="muted" style="margin-left:auto"><?= count($ws) ?> pekerja</span></form>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Pekerja</th><th>Kontraktor</th><th>Peran</th><th>Akses portal</th><th></th></tr></thead><tbody>
  <?php foreach ($ws as $w): $r = ptw2_worker_roles($w); $block = ptw2_worker_block($w); ?>
    <tr><td><b><?= e($w['name']) ?></b><br><small class="muted"><?= e((string)$w['position']) ?></small></td><td><?= e($w['contractor_name']) ?></td>
      <td><?= $r['requester'] ? '<span class="badge b-blue">Pemohon</span> ' : '' ?><?= $r['safety'] ? '<span class="badge b-green">Safety</span> <span class="badge b-gray">Hazard Observation</span>' : '' ?></td>
      <td><?php if ($w['p_active'] === null): ?><span class="badge b-gray">Belum ada</span><?php elseif ((int)$w['p_active'] === 1): ?><span class="badge b-green">Aktif</span><br><small class="muted">PIN <?= e(ptw2_dt($w['issued_at'])) ?><?= $w['last_login_at'] ? ' · masuk ' . e(ptw2_dt($w['last_login_at'])) : '' ?></small><?php else: ?><span class="badge b-amber">Dicabut</span><?php endif ?>
        <?= $block ? '<br><small class="muted">Tertahan: ' . e($block) . '</small>' : '' ?></td>
      <td style="white-space:nowrap"><form method="post" action="ptw2_admin.php?tab=portal" style="display:inline"><input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="tab" value="portal"><input type="hidden" name="worker_id" value="<?= (int)$w['id'] ?>">
        <button class="btn sm" name="do" value="pin_issue"<?= $block ? ' title="' . e($block) . '" style="opacity:.6"' : '' ?>><?= $w['p_active'] === null ? 'Terbitkan PIN' : 'Reset PIN' ?></button>
        <a class="btn sm" target="_blank" rel="noopener" href="ptw2_qr.php?id=<?= (int)$w['id'] ?>"<?= $block ? ' style="opacity:.6" title="' . e($block) . '"' : '' ?>>QR</a>
        <?php if ($w['p_active'] !== null && (int)$w['p_active'] === 1): ?><button class="btn sm" name="do" value="pin_revoke" onclick="return confirm('Cabut akses portal pekerja ini?')">Cabut</button><?php endif ?></form></td></tr>
  <?php endforeach ?>
  <?php if (!$ws): ?><tr><td class="empty" colspan="5">Tidak ada pekerja kontraktor aktif berjabatan pemohon atau Safety. Periksa kolom Jabatan di menu Pekerja Kontraktor.</td></tr><?php endif ?></tbody></table></div>
</section>
<?php endif ?>
<?php layout_bottom();
