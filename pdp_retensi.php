<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';
require_login();
menu_require('pdp_retensi');   // Akses Menu User
pdp_require_ready();

$scan = pdp_retention_scan();
$unsched = pdp_unscheduled_scopes();
$total = array_sum(array_map(fn($x) => (int)($x['n'] ?? 0), $scan));

// Pemegang akses data medis (menu Hasil MCU / Penyakit Akibat Kerja)
$holders = [];
foreach (db()->query("SELECT id, name, email, role FROM users WHERE deleted_at IS NULL AND is_active = 1 ORDER BY FIELD(role,'admin','hse_manager','supervisor','foreman','viewer'), name")->fetchAll() as $u) {
    $keys = $u['role'] === 'admin' ? pdp_medical_modules() : array_intersect(pdp_medical_modules(), menu_allowed_keys($u));
    if ($keys) $holders[] = $u + ['keys' => $keys];
}
$views30 = 0;
try { $s = db()->prepare("SELECT COUNT(*) FROM audit_log WHERE action = 'view' AND created_at >= ?"); $s->execute([date('Y-m-d 00:00:00', strtotime('-30 days'))]); $views30 = (int)$s->fetchColumn(); } catch (Throwable $e) {}
$roleLbl = ['admin' => 'Admin', 'hse_manager' => 'HSE Manager', 'supervisor' => 'Supervisor', 'foreman' => 'Foreman', 'viewer' => 'Viewer'];

layout_top('Laporan Retensi Data Pribadi', 'pdp_retensi');
?>
<div class="page-head">
  <div><p class="mono eyebrow">PERLINDUNGAN DATA PRIBADI · UU NO. 27 TAHUN 2022</p>
    <h1>Laporan Retensi Data</h1>
    <p class="muted">Data pribadi tidak boleh disimpan melebihi tujuan dan masa retensinya. Laporan ini hanya menampilkan; penghapusan atau anonimisasi dilakukan lewat modul asalnya setelah ditinjau.</p></div>
  <div class="head-acts">
    <a class="btn" href="module.php?m=pdp_retention"><?= icon('clipboard', 15) ?> Jadwal Retensi</a>
    <a class="btn" href="module.php?m=pdp_ropa"><?= icon('file', 15) ?> Catatan Pemrosesan</a>
  </div>
</div>

<?php if ($total): ?><div class="alert amber-note"><b><?= $total ?> catatan</b> sudah melewati masa retensi yang Anda tetapkan. Tinjau lalu hapus / anonimkan sesuai tindakan pada jadwal retensi.</div><?php endif ?>
<?php if ($unsched): ?><div class="alert amber-note"><b>Belum ada jadwal retensi aktif</b> untuk: <?= e(implode(', ', $unsched)) ?>. Data jenis ini tersimpan tanpa batas waktu sampai jadwal dibuat di menu Jadwal Retensi.</div><?php endif ?>

<section class="card pad">
  <h3>Pemindaian per jadwal retensi</h3>
  <?php if (!$scan): ?><p class="muted">Belum ada jadwal retensi aktif. Tambahkan di menu Jadwal Retensi.</p><?php else: ?>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Jenis data</th><th>Lama simpan</th><th>Tindakan</th><th>Batas tanggal</th><th>Melewati retensi</th><th>Terlama</th><th>PJ</th><th class="r">Tinjau</th></tr></thead><tbody>
  <?php foreach ($scan as $x): $r = $x['ret']; ?>
    <tr>
      <td><b><?= e($r['scope']) ?></b><small class="muted" style="display:block"><?= e($r['code']) ?></small></td>
      <td><?= (int)$r['retention_years'] ?> tahun</td>
      <td><?= e($r['action_after'] ?: '—') ?></td>
      <td><?= $x['cutoff'] ? e(fdate($x['cutoff'])) : '—' ?></td>
      <td><?php if (!$x['auto']): ?><span class="muted">tidak dipindai otomatis</span><?php else: ?><span class="badge b-<?= $x['n'] ? 'amber' : 'green' ?>"><?= (int)$x['n'] ?> catatan</span><?php endif ?></td>
      <td><?= $x['oldest'] ? e(fdate($x['oldest'])) : '—' ?></td>
      <td><?= e($r['owner_name'] ?: '—') ?></td>
      <td class="r acts"><?php if ($x['module'] && menu_can($x['module'])): ?><a href="module.php?m=<?= e($x['module']) ?>" title="Buka modul"><?= icon('file', 16) ?></a><?php endif ?></td>
    </tr>
  <?php endforeach ?></tbody></table></div>
  <?php endif ?>
</section>

<section class="card pad">
  <h3>Pemegang akses data medis <span class="muted pcount-h"><?= count($holders) ?> akun</span></h3>
  <p class="muted">Hasil MCU dan penyakit akibat kerja termasuk data kesehatan (data pribadi yang bersifat spesifik). Akses hanya untuk Admin dan HSE Manager; akun lain hanya jika diberi menu secara khusus di Pengaturan &gt; Akses Menu User. <?= $views30 ?> pembukaan data medis tercatat dalam 30 hari terakhir (<a class="lnk" href="audit_log.php?a=view&amp;from=<?= e(date('Y-m-d', strtotime('-30 days'))) ?>">lihat Jejak Audit</a>).</p>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Akun</th><th>Peran</th><th>Modul medis</th></tr></thead><tbody>
  <?php foreach ($holders as $u): ?>
    <tr><td><?= e($u['name']) ?><small class="muted" style="display:block"><?= e($u['email']) ?></small></td><td><?= e($roleLbl[$u['role']] ?? $u['role']) ?></td><td><?= e(implode(', ', $u['keys'])) ?></td></tr>
  <?php endforeach ?></tbody></table></div>
</section>
<?php layout_bottom();
