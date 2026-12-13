<?php
// Daftar PTW Kontraktor (Izin Kerja Tipe 2) untuk pengguna internal. Pemohon dan Safety kontraktor memakai portal (ptw2_kontraktor.php).
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';
require_login();
menu_require('ptw2');   // Akses Menu User
$ready = ptw2_ready();
$u = user();
$fs = (string)($_GET['s'] ?? ''); if ($fs !== '' && !in_array($fs, PTW2_STATUSES, true)) $fs = '';
$q = trim((string)($_GET['q'] ?? ''));
$rows = []; $cnt = array_fill_keys(PTW2_STATUSES, 0);
if ($ready) {
    foreach (ptw2_q('SELECT status, COUNT(*) n FROM ptw2_permits GROUP BY status') as $r) $cnt[$r['status']] = (int)$r['n'];
    $w = []; $a = [];
    if ($fs !== '') { $w[] = 'p.status = ?'; $a[] = $fs; }
    if ($q !== '') { $w[] = '(p.code LIKE ? OR p.location LIKE ? OR p.requester_name LIKE ? OR c.name LIKE ?)'; $like = '%' . $q . '%'; array_push($a, $like, $like, $like, $like); }
    $rows = ptw2_q('SELECT p.*, s.name AS site_name, c.name AS contractor_name,
        (SELECT i.is_safe FROM ptw2_inspections i WHERE i.permit_id = p.id ORDER BY i.id DESC LIMIT 1) AS last_safe
        FROM ptw2_permits p LEFT JOIN hse_sites s ON s.id = p.site_id LEFT JOIN contractors c ON c.id = p.contractor_id'
        . ($w ? ' WHERE ' . implode(' AND ', $w) : '') . ' ORDER BY p.id DESC LIMIT 300', $a);
}
$mine = 0;
foreach ($rows as &$r) {
    $r['mine'] = false;
    if ($r['status'] === 'Menunggu HSE') $r['mine'] = ptw2_sign_right($r, $u, 1)[0];
    elseif ($r['status'] === 'Menunggu Persetujuan Akhir') $r['mine'] = ptw2_sign_right($r, $u, 2)[0];
    if ($r['mine']) $mine++;
} unset($r);
$def = ptw2_default_type();
$fl = flash();
layout_top('PTW Kontraktor (Tipe 2)', 'ptw2');
if ($fl): ?><div class="alert <?= $fl[1] === 'ok' ? 'green' : 'red' ?>"><?= e($fl[0]) ?></div><?php endif ?>
<div class="page-head">
  <div><p class="mono eyebrow">MANAJEMEN RISIKO · IZIN KERJA TIPE 2</p><h1>PTW Kontraktor</h1>
    <p class="muted">Pemohon: Pekerja Kontraktor berjabatan <?= e(PTW2_REQUESTER_TEXT) ?> (lewat portal). Inspeksi area oleh Safety kontraktor. Persetujuan oleh HSE Officer dan Ship Repair Manager / Project Superintendent berdasarkan Mandat per Site. PTW Standar tetap ada di menu <a class="lnk" href="module.php?m=permits">Izin Kerja (PTW)</a>.</p></div>
  <div class="head-acts">
    <?php if (in_array((string)($u['role'] ?? ''), ['admin', 'hse_manager'], true)): ?><a class="btn" href="ptw2_admin.php"><?= icon('shieldcheck', 15) ?> Pengaturan PTW Tipe 2</a><?php endif ?>
  </div>
</div>
<?php if (!$ready): ?><div class="alert red">Tabel PTW Kontraktor belum bisa dibuat otomatis (user MySQL tanpa hak CREATE / ALTER, atau modul Kontraktor belum siap). Jalankan <code>migrate_ptw2.sql</code> di phpMyAdmin.</div><?php else: ?>
<div class="alert amber-note">Tipe izin kerja default saat ini: <b>Tipe <?= $def ?> (<?= $def === 2 ? 'PTW Kontraktor' : 'PTW Standar' ?>)</b>. Admin dapat mengubahnya, termasuk pengecualian per site, di Pengaturan PTW Tipe 2.<?= $mine ? ' <b>' . $mine . ' izin menunggu tanda tangan Anda.</b>' : '' ?></div>
<div class="kpis">
  <div class="kpi"><p>MENUNGGU INSPEKSI</p><div><b><?= $cnt['Menunggu Inspeksi'] ?></b><small>oleh Safety kontraktor</small></div></div>
  <div class="kpi"><p>MENUNGGU HSE</p><div><b><?= $cnt['Menunggu HSE'] ?></b><small>HSE Officer bermandat</small></div></div>
  <div class="kpi"><p>MENUNGGU TAHAP AKHIR</p><div><b><?= $cnt['Menunggu Persetujuan Akhir'] ?></b><small>Ship Repair Mgr / Proj. Supt.</small></div></div>
  <div class="kpi"><p>DISETUJUI</p><div><b><?= $cnt['Disetujui'] ?></b><small><?= $cnt['Selesai'] ?> selesai · <?= $cnt['Ditolak'] ?> ditolak</small></div></div>
</div>
<div class="card" style="margin-top:16px">
  <form method="get" class="toolbar" style="gap:10px;flex-wrap:wrap">
    <div class="search"><?= icon('search', 16) ?><input type="text" name="q" value="<?= e($q) ?>" placeholder="Cari nomor, lokasi, pemohon, kontraktor"></div>
    <select name="s" onchange="this.form.submit()"><option value="">Semua status</option><?php foreach (PTW2_STATUSES as $s): ?><option<?= $fs === $s ? ' selected' : '' ?>><?= e($s) ?></option><?php endforeach ?></select>
    <button class="btn sm" type="submit">Cari</button><span class="muted" style="margin-left:auto"><?= count($rows) ?> izin</span>
  </form>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Nomor</th><th>Site</th><th>Kontraktor</th><th>Pekerjaan</th><th>Pemohon</th><th>Masa berlaku</th><th>Inspeksi</th><th>Status</th><th></th></tr></thead><tbody>
  <?php foreach ($rows as $r): ?><tr>
    <td class="mono"><a class="lnk" href="ptw2_view.php?id=<?= (int)$r['id'] ?>"><?= e($r['code']) ?></a></td><td><?= e((string)$r['site_name']) ?></td><td><?= e((string)$r['contractor_name']) ?></td>
    <td><?= e($r['work_type']) ?><br><small class="muted"><?= e($r['location']) ?></small></td><td><?= e($r['requester_name']) ?><br><small class="muted"><?= e((string)$r['requester_position']) ?></small></td>
    <td><?= e(fdate($r['start_date'])) ?><br><small class="muted">s.d. <?= e(fdate($r['end_date'])) ?></small></td>
    <td><?= $r['last_safe'] === null ? '<span class="muted">—</span>' : ((int)$r['last_safe'] === 1 ? '<span class="badge b-green">Aman</span>' : '<span class="badge b-red">Tidak aman</span>') ?></td>
    <td><?= ptw2_badge((string)$r['status']) ?><?= $r['mine'] ? '<br><span class="badge b-blue">Menunggu TTD Anda</span>' : '' ?></td>
    <td><a href="ptw2_view.php?id=<?= (int)$r['id'] ?>" title="Lihat"><?= icon('file', 16) ?></a></td></tr><?php endforeach ?>
  <?php if (!$rows): ?><tr><td class="empty" colspan="9">Belum ada PTW Kontraktor.</td></tr><?php endif ?></tbody></table></div>
</div>
<?php endif ?>
<?php layout_bottom();
