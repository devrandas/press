<?php
// HSE Manager / admin: memberi mandat (penugasan) HSE Officer pada tiap site / lokasi. Lihat includes/hse_mandat.php.
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/hse_mandat.php';
require_login();
if (!hse_mandat_can_manage()) { http_response_code(403); exit('Akses ditolak. Hanya admin dan HSE Manager.'); }
$ok = hse_mandat_ensure_schema();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (!$ok) { flash('Tabel mandat belum ada. Jalankan migrate_hse_mandat.sql.', 'red'); header('Location: hse_mandat.php'); exit; }
    $a = (string)($_POST['a'] ?? '');
    try {
        if ($a === 'site') [$r, $m] = hse_site_save($_POST);
        elseif ($a === 'toggle') [$r, $m] = hse_site_toggle((int)($_POST['id'] ?? 0));
        elseif ($a === 'assign') [$r, $m] = hse_mandate_create($_POST);
        elseif ($a === 'wsites') [$r, $m] = kmp_assign_sites((int)($_POST['worker_id'] ?? 0), (array)($_POST['sites'] ?? []));
        elseif ($a === 'revoke') [$r, $m] = hse_mandate_revoke((int)($_POST['id'] ?? 0));
        else [$r, $m] = [false, 'Aksi tidak dikenal.'];
    } catch (Throwable $e) { error_log('QHSES hse_mandat: ' . $e->getMessage()); [$r, $m] = [false, 'Gagal menyimpan. Coba lagi.']; }
    flash($m, $r ? 'ok' : 'red'); header('Location: hse_mandat.php'); exit;
}

$sites = $ok ? hse_sites(false) : [];
$cands = $ok ? hse_officer_candidates() : [];
$today = date('Y-m-d');
$mand = [];
if ($ok) $mand = db()->query("SELECT m.*, s.name AS site, e.name AS emp, e.nik, a.name AS by_name FROM hse_mandates m
    JOIN hse_sites s ON s.id = m.site_id JOIN employees e ON e.id = m.employee_id LEFT JOIN users a ON a.id = m.assigned_by
    ORDER BY (m.status = 'Aktif') DESC, s.name, m.duty = 'Utama' DESC, m.start_date DESC LIMIT 300")->fetchAll();
$uncovered = $ok ? array_column(hse_sites_uncovered($today), 'id') : [];
$safetyWorkers = $ok ? kmp_safety_workers() : [];
$fl = flash();
layout_top('Mandat HSE Officer per Site', 'hse_mandat');
?>
<div class="page-head"><div><p class="mono eyebrow">PENGATURAN · ADMIN &amp; HSE MANAGER</p><h1>Mandat HSE Officer per Site</h1>
  <p class="muted">HSE Manager menugaskan HSE Officer untuk tiap site / lokasi. Officer berperan <b>Utama</b> menjadi penanggung jawab Laporan HSE Harian, Mingguan, dan Bulanan site itu; <b>Pendamping</b> membantu. Satu site hanya boleh punya satu Officer Utama pada tanggal yang sama. Pencabutan tidak menghapus riwayat, dan semua perubahan tercatat di Jejak Audit.</p></div></div>
<?php if ($fl): ?><div class="alert <?= $fl[1] === 'ok' ? 'green' : 'red' ?>"><?= e($fl[0]) ?></div><?php endif ?>
<?php if (!$ok): ?><div class="alert red">Tabel mandat belum bisa dibuat otomatis (user MySQL tanpa hak CREATE). Jalankan <code>migrate_hse_mandat.sql</code> di phpMyAdmin, lalu muat ulang.</div><?php endif ?>
<?php if ($ok && $uncovered): ?><div class="alert red">Hari ini <?= count($uncovered) ?> site aktif belum punya HSE Officer Utama: <b><?= e(implode(', ', array_map(fn($s) => $s['name'], array_filter($sites, fn($s) => in_array($s['id'], $uncovered)))) ) ?></b>. Berikan mandat di bawah.</div><?php endif ?>

<div class="card pad" style="margin-bottom:14px">
  <h3>1. Daftar Site / Lokasi</h3>
  <form method="post" class="upl-form" style="margin-bottom:12px">
    <input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="a" value="site">
    <label><span>Kode (opsional)</span><input name="code" maxlength="40" placeholder="SITE-A"></label>
    <label><span>Nama site *</span><input name="name" maxlength="190" required placeholder="Kantor Pusat"></label>
    <label><span>Nama proyek (untuk formulir)</span><input name="project_name" maxlength="190" placeholder="Pembangunan Terminal …"></label>
    <label><span>Kata kunci lokasi (pisah koma)</span><input name="keywords" maxlength="400" placeholder="Gudang 1, Workshop"></label>
    <button class="btn primary"<?= $ok ? '' : ' disabled' ?>>Tambah site</button>
  </form>
  <p class="muted" style="font-size:12px;margin:0 0 8px">Modul insiden, PTW, inspeksi, CAPA, temuan, simulasi, tamu, limbah, pelatihan, dan jam kerja kini punya kolom <b>Site</b> di formulirnya; Laporan HSE menyaring berdasarkan kolom itu. Untuk data lama yang belum diberi Site, insiden, PTW, dan inspeksi tetap ikut bila kolom lokasinya memuat salah satu kata kunci di atas (nama site ikut dihitung).</p>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Kode</th><th>Site</th><th>Kata kunci</th><th>Status</th><th>HSE Officer Utama hari ini</th><th></th></tr></thead><tbody>
  <?php foreach ($sites as $s): $duty = array_values(array_filter(hse_on_duty((int)$s['id'], $today, $today), fn($m) => $m['duty'] === 'Utama')); ?>
    <tr><td class="mono"><?= e((string)$s['code']) ?></td><td><b><?= e($s['name']) ?></b></td><td><?= e((string)$s['keywords']) ?></td><td><?= badge($s['status']) ?></td>
      <td><?= $duty ? e($duty[0]['name']) : ($s['status'] === 'Aktif' ? '<span class="badge b-red">Belum ada</span>' : '<span class="muted">—</span>') ?></td>
      <td><form method="post" style="margin:0"><input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="a" value="toggle"><input type="hidden" name="id" value="<?= (int)$s['id'] ?>"><button class="btn sm"><?= $s['status'] === 'Aktif' ? 'Nonaktifkan' : 'Aktifkan' ?></button></form></td></tr>
  <?php endforeach ?>
  <?php if (!$sites): ?><tr><td class="empty" colspan="6">Belum ada site. Tambahkan site pertama di atas.</td></tr><?php endif ?>
  </tbody></table></div>
</div>

<div class="card pad" style="margin-bottom:14px">
  <h3>2. Beri Mandat</h3>
  <?php $activeSites = array_values(array_filter($sites, fn($s) => $s['status'] === 'Aktif')); ?>
  <?php if (!$cands): ?><p class="muted">Belum ada HSE Officer yang memenuhi syarat. Pastikan karyawan berjabatan "HSE Officer", aktif, dan berdepartemen HSE &amp; Kualitas (Master &gt; Karyawan).</p>
  <?php else: ?>
  <form method="post" class="upl-form">
    <input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="a" value="assign">
    <label><span>Site *</span><select name="site_id" required><option value="">Pilih site…</option><?php foreach ($activeSites as $s): ?><option value="<?= (int)$s['id'] ?>"><?= e($s['name']) ?></option><?php endforeach ?></select></label>
    <label><span>HSE Officer *</span><select name="employee_id" required><option value="">Pilih officer…</option><?php foreach ($cands as $c): ?><option value="<?= (int)$c['id'] ?>"><?= e($c['name'] . ' · ' . $c['position']) ?></option><?php endforeach ?></select></label>
    <label><span>Peran</span><select name="duty"><option>Utama</option><option>Pendamping</option></select></label>
    <label><span>Mulai *</span><input type="date" name="start_date" value="<?= e($today) ?>" required></label>
    <label><span>Sampai (kosong = tanpa batas)</span><input type="date" name="end_date"></label>
    <label><span>Catatan</span><input name="notes" maxlength="400" placeholder="mis. shift pagi"></label>
    <button class="btn primary"<?= $activeSites ? '' : ' disabled' ?>>Beri mandat</button>
  </form>
  <?php endif ?>
</div>

<div class="card">
  <div style="padding:16px 20px 0"><h3 style="margin:0">3. Daftar Mandat</h3></div>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Site</th><th>HSE Officer</th><th>Peran</th><th>Masa tugas</th><th>Status</th><th>Diberikan oleh</th><th></th></tr></thead><tbody>
  <?php foreach ($mand as $m):
      $live = $m['status'] === 'Aktif' && $m['start_date'] <= $today && (!$m['end_date'] || $m['end_date'] >= $today);
      $stLabel = $m['status'] !== 'Aktif' ? 'Dicabut' : ($live ? 'Bertugas' : ($m['start_date'] > $today ? 'Terjadwal' : 'Berakhir')); ?>
    <tr><td><b><?= e($m['site']) ?></b></td><td><?= e($m['emp']) ?><br><small class="muted mono"><?= e((string)$m['nik']) ?></small></td><td><?= e($m['duty']) ?></td>
      <td><?= e(fdate($m['start_date'])) ?> – <?= $m['end_date'] ? e(fdate($m['end_date'])) : 'tanpa batas' ?><?= $m['notes'] ? '<br><small class="muted">' . e($m['notes']) . '</small>' : '' ?></td>
      <td><span class="badge b-<?= $stLabel === 'Bertugas' ? 'green' : ($stLabel === 'Terjadwal' ? 'blue' : 'gray') ?>"><?= e($stLabel) ?></span></td>
      <td><?= e((string)$m['by_name']) ?><br><small class="muted"><?= e(fdate((string)$m['assigned_at'])) ?></small></td>
      <td><?php if ($m['status'] === 'Aktif'): ?><form method="post" style="margin:0" onsubmit="return confirm('Cabut mandat ini?')"><input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="a" value="revoke"><input type="hidden" name="id" value="<?= (int)$m['id'] ?>"><button class="btn sm">Cabut</button></form><?php endif ?></td></tr>
  <?php endforeach ?>
  <?php if (!$mand): ?><tr><td class="empty" colspan="7">Belum ada mandat.</td></tr><?php endif ?>
  </tbody></table></div>
</div>
<div class="card" style="margin-top:14px">
  <div style="padding:16px 20px 0"><h3 style="margin:0">4. Site Jaga Safety Kontraktor</h3>
    <p class="muted" style="font-size:12px;margin:4px 0 0">Tentukan site yang dijaga tiap Pekerja Kontraktor berjabatan Safety. Safety memilih site pada Hazard Observation (otomatis bila hanya satu site) dan mengirim manpower harian per site; kirimannya ditarik HSE Officer ke Formulir HSE Harian. Safety tanpa pilihan site dapat memilih semua site aktif.</p></div>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Kontraktor</th><th>Safety</th><th>Site yang dijaga</th><th></th></tr></thead><tbody>
  <?php foreach ($safetyWorkers as $sw): $fid = 'ws' . (int)$sw['id']; ?>
    <tr><td><?= e($sw['contractor_name']) ?></td><td><b><?= e($sw['name']) ?></b><br><small class="muted"><?= e((string)$sw['position']) ?></small></td>
      <td><?php foreach ($activeSites ?? array_values(array_filter($sites, fn($x) => $x['status'] === 'Aktif')) as $st): ?>
        <label style="display:inline-block;margin:0 10px 4px 0"><input type="checkbox" form="<?= $fid ?>" name="sites[]" value="<?= (int)$st['id'] ?>"<?= in_array((int)$st['id'], $sw['site_ids'], true) ? ' checked' : '' ?>> <?= e($st['name']) ?></label>
      <?php endforeach ?><?= $sw['site_ids'] ? '' : '<br><small class="muted">Belum dipetakan: boleh memilih semua site aktif.</small>' ?></td>
      <td><form method="post" id="<?= $fid ?>" style="margin:0"><input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="a" value="wsites"><input type="hidden" name="worker_id" value="<?= (int)$sw['id'] ?>"><button class="btn sm">Simpan</button></form></td></tr>
  <?php endforeach ?>
  <?php if (!$safetyWorkers): ?><tr><td class="empty" colspan="4">Belum ada Pekerja Kontraktor aktif berjabatan Safety.</td></tr><?php endif ?>
  </tbody></table></div>
</div>
<?php layout_bottom();
