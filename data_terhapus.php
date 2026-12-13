<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';
require_login();
if (!can_delete()) { http_response_code(403); exit('Akses ditolak'); }   // admin & HSE manager
$pdo = db(); $src = audit_trash_sources();
$exists = $pdo->query('SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()')->fetchAll(PDO::FETCH_COLUMN);
foreach ($src as $t => $_) if (!in_array($t, $exists, true)) unset($src[$t]);

// ---------- pulihkan
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['do'] ?? '') === 'restore') {
    csrf_check();
    $t = (string)($_POST['t'] ?? ''); $id = (int)($_POST['id'] ?? 0);
    if (!isset($src[$t])) { http_response_code(400); exit('Jenis data tidak dikenal.'); }
    $restored = audit_restore($t, $id);
    if ($restored) kim_after_change($t, $id, null);
    if ($restored) lb3_after_change($t, $id, null);   // Limbah B3: sisa FIFO, status batas simpan & izin ikut disesuaikan
    if ($restored) rg_after_change($t, $id, null);    // Kepatuhan Hukum: status kewajiban / peraturan ikut disesuaikan
    if ($restored) izn_after_change($t, $id, null);   // Perizinan: status masa berlaku ikut disesuaikan
    if ($restored) pjk_after_change($t, $id, null);   // Pesawat & Instalasi PJK3: pemeriksaan aktif, jatuh tempo, operator ikut disesuaikan   // Bahan Kimia & SDS: SDS aktif, total stok, kompatibilitas ikut disesuaikan (abaikan tabel lain)
    if ($restored) flash('Data dipulihkan.' . ($t === 'users' ? ' Akun tetap Nonaktif: aktifkan lewat menu Pengguna bila perlu.' : ''));
    else flash('Data tidak ditemukan atau sudah dipulihkan.', 'red');
    header('Location: data_terhapus.php?t=' . urlencode($t)); exit;
}

// ---------- jumlah per jenis data
$counts = [];
foreach ($src as $t => $_) { try { $counts[$t] = (int)$pdo->query("SELECT COUNT(*) FROM `$t` WHERE deleted_at IS NOT NULL")->fetchColumn(); } catch (Throwable $e) { $counts[$t] = 0; } }
$cur = (string)($_GET['t'] ?? '');
if (!isset($src[$cur])) { $cur = ''; foreach ($counts as $t => $n) if ($n > 0) { $cur = $t; break; } }
$rows = [];
if ($cur !== '') {
    $rows = $pdo->query("SELECT * FROM `$cur` WHERE deleted_at IS NOT NULL ORDER BY deleted_at DESC LIMIT 200")->fetchAll();
    $ids = array_values(array_unique(array_filter(array_map(fn($r) => (int)($r['deleted_by'] ?? 0), $rows))));
    $names = [];
    if ($ids) { $in = implode(',', array_fill(0, count($ids), '?')); $s = $pdo->prepare("SELECT id, name FROM users WHERE id IN ($in)"); $s->execute($ids); $names = $s->fetchAll(PDO::FETCH_KEY_PAIR); }
}
$fl = flash();
layout_top('Data Terhapus', 'data_terhapus');
?>
<div class="page-head"><div><p class="mono eyebrow">PENGATURAN · KEPATUHAN</p><h1>Data Terhapus</h1>
  <p class="muted">Data yang dihapus hanya disembunyikan: tidak tampil di daftar, laporan, dasbor, dan verifikasi QR, tetapi tetap tersimpan untuk keperluan audit dan dapat dipulihkan. Aplikasi tidak menyediakan hapus permanen.</p></div></div>
<?php if ($fl): ?><div class="alert <?= $fl[1] === 'ok' ? 'green' : 'red' ?>"><?= e($fl[0]) ?></div><?php endif ?>
<div class="card">
  <form class="toolbar" method="get"><select name="t" onchange="this.form.submit()">
    <?php foreach ($src as $t => $x): ?><option value="<?= e($t) ?>"<?= $t === $cur ? ' selected' : '' ?>><?= e($x['title']) ?> (<?= $counts[$t] ?>)</option><?php endforeach ?></select>
    <span class="muted"><?= array_sum($counts) ?> data terhapus di semua jenis</span></form>
  <div class="tbl-wrap"><table class="tbl">
    <thead><tr><th>Data</th><th>Dihapus</th><th>Oleh</th><th class="r">Aksi</th></tr></thead><tbody>
    <?php if (!$rows): ?><tr><td colspan="4" class="empty">Tidak ada data terhapus pada jenis ini.</td></tr><?php endif ?>
    <?php foreach ($rows as $r): $par = $src[$cur]['parent']; ?>
      <tr><td><b><?= e(audit_record_label($cur, $r)) ?></b><?php if ($par && !empty($r[$par[0]])): ?><br><small class="muted"><?= e($par[1] . (int)$r[$par[0]]) ?></small><?php endif ?>
        <br><a class="lnk" href="audit_log.php?e=<?= e($cur) ?>&rid=<?= (int)$r['id'] ?>">Riwayat</a></td>
        <td class="mono"><?= e(fdate($r['deleted_at'])) ?> <small class="muted"><?= e(date('H:i', strtotime($r['deleted_at']))) ?></small></td>
        <td><?= e($names[(int)($r['deleted_by'] ?? 0)] ?? '—') ?></td>
        <td class="r"><form method="post" onsubmit="return confirm('Pulihkan data ini?')"><input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="restore"><input type="hidden" name="t" value="<?= e($cur) ?>"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="btn sm">Pulihkan</button></form></td></tr>
    <?php endforeach ?></tbody></table></div>
</div>
<?php layout_bottom();
