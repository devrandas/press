<?php
// Papan CSMS (Contractor Safety Management System): status 6 tahap per kontraktor, LTIFR / TRIR 12 bulan, dan hal yang perlu ditindak.
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';
require_login();
menu_require('csms');

if (!kont_ready() || !csms_ensure_schema()) {
    layout_top('Papan CSMS', 'csms');
    echo '<div class="alert red">Modul CSMS membutuhkan tabel kontraktor dan tabel CSMS. Aplikasi tidak dapat membuatnya otomatis (user MySQL tanpa hak CREATE). Jalankan <code>migrate_kontraktor.sql</code> lalu <code>migrate_csms.sql</code> di phpMyAdmin.</div>';
    layout_bottom(); exit;
}

$all = !empty($_GET['all']);
$rows = csms_board($all);
$st = csms_stats();
$rates = csms_rates();
$due = csms_perf_due();
$canW = can_write();
$stages = [1 => 'Risiko', 2 => 'Prakualifikasi', 3 => 'Persiapan', 4 => 'Pelaksanaan', 5 => 'Evaluasi', 6 => 'Penutupan'];
$tone = ['green' => 'b-green', 'amber' => 'b-amber', 'red' => 'b-red', 'gray' => 'b-gray'];
$cell = fn(array $s): string => '<span class="badge ' . ($tone[$s[0]] ?? 'b-gray') . '">' . e($s[1] ?: '—') . '</span>';

layout_top('Papan CSMS', 'csms');
?>
<div class="page-head">
  <div><p class="mono eyebrow">KONTRAKTOR &amp; TAMU · CSMS</p><h1>Papan CSMS</h1>
    <p class="muted">Siklus keselamatan kontraktor dari penilaian risiko, prakualifikasi, persiapan, pelaksanaan, evaluasi kinerja, sampai penutupan kontrak. Status dihitung otomatis dari data modul terkait.</p></div>
  <div class="head-acts">
    <a class="btn" href="csms.php<?= $all ? '' : '?all=1' ?>"><?= $all ? 'Hanya kontraktor aktif' : 'Tampilkan semua kontraktor' ?></a>
    <?php if ($canW): ?><a class="btn" href="module.php?m=contractor_violations&amp;a=new"><?= icon('alert', 15) ?> Catat Pelanggaran</a><a class="btn primary" href="module.php?m=contractor_perf&amp;a=new"><?= icon('plus', 16) ?> Evaluasi Kinerja</a><?php endif ?>
  </div>
</div>

<div class="kpis mini">
  <a class="kpi" href="module.php?m=contractors"><p>Kontraktor Aktif</p><div><b><?= (int)$st['active'] ?></b><small class="<?= $st['blocked'] ? 'red' : '' ?>"><?= (int)$st['blocked'] ?> ditangguhkan / belum prakualifikasi</small></div></a>
  <a class="kpi" href="module.php?m=contractor_violations"><p>Sanksi &amp; Pelanggaran Aktif</p><div><b><?= (int)$st['viol_open'] ?></b><small class="<?= $st['viol_open'] ? 'red' : '' ?>">belum ditutup</small></div></a>
  <a class="kpi" href="module.php?m=contractor_perf"><p>Evaluasi Kinerja Terlambat</p><div><b><?= (int)$st['perf_late'] ?></b><small class="<?= $st['perf_late'] ? 'red' : '' ?>">berkala tiap 6 bulan</small></div></a>
  <a class="kpi" href="#kinerja"><p>LTIFR Kontraktor (12 bln)</p><div><b><?= $st['ltifr'] === null ? '—' : e(number_format($st['ltifr'], 2, ',', '.')) ?></b><small>per 1 juta jam kerja</small></div></a>
</div>

<div class="card">
  <div class="tbl-wrap"><table class="tbl">
    <thead><tr><th>Kontraktor</th><?php foreach ($stages as $n => $l): ?><th><?= $n ?>. <?= e($l) ?></th><?php endforeach ?><th class="r">Aksi</th></tr></thead>
    <tbody>
    <?php if (!$rows): ?><tr><td colspan="8" class="empty">Belum ada kontraktor<?= $all ? '' : ' aktif' ?>. Tambahkan di menu Kontraktor.</td></tr><?php endif ?>
    <?php foreach ($rows as $r): $c = $r['c']; $cid = (int)$c['id']; ?>
      <tr>
        <td><a href="kontraktor_view.php?id=<?= $cid ?>"><b><?= e($c['name']) ?></b></a><br><small class="muted"><span class="mono"><?= e($c['code']) ?></span><?= $c['status'] !== 'Aktif' ? ' · ' . e($c['status']) : '' ?></small>
          <?php if ($r['reasons']): ?><br><small class="err"><?= e($r['reasons'][0]) ?></small><?php elseif ($r['warnings']): ?><br><small class="muted"><?= e($r['warnings'][0]) ?></small><?php endif ?></td>
        <?php foreach ([1, 2, 3, 4, 5, 6] as $n): ?><td><?= $cell($r['s' . $n]) ?></td><?php endforeach ?>
        <td class="r acts">
          <a href="module.php?m=contractor_violations&amp;contractor_id=<?= $cid ?>" title="Pelanggaran &amp; sanksi"><?= icon('alert', 16) ?></a>
          <a href="module.php?m=contractor_perf&amp;contractor_id=<?= $cid ?>" title="Evaluasi kinerja"><?= icon('chart', 16) ?></a>
          <a href="module.php?m=contractor_closeouts&amp;contractor_id=<?= $cid ?>" title="Penutupan kontrak"><?= icon('file', 16) ?></a>
          <?php if ($canW): ?><a href="module.php?m=contractor_perf&amp;a=new&amp;contractor_id=<?= $cid ?>" title="Buat evaluasi kinerja"><?= icon('plus', 16) ?></a><?php endif ?>
        </td>
      </tr>
    <?php endforeach ?>
    </tbody></table></div>
</div>

<?php if ($due): ?>
<section class="card pad" style="margin-top:16px"><p class="mono eyebrow">PERLU TINDAKAN</p><h3>Evaluasi kinerja terlambat</h3>
  <ul style="margin:8px 0 0;padding-left:18px">
  <?php foreach ($due as $d): ?><li><a href="module.php?m=contractor_perf&amp;a=new&amp;contractor_id=<?= (int)$d['c']['id'] ?>"><b><?= e($d['c']['name']) ?></b></a> · <?= $d['kind'] === 'akhir' ? 'evaluasi Akhir Kontrak belum Final (kontrak berakhir ' . e(fdate($d['c']['contract_end'])) . ')' : ($d['last'] ? 'evaluasi terakhir ' . e(fdate($d['last'])) : 'belum pernah dievaluasi') . ' · terlambat ' . (int)$d['late_days'] . ' hari' ?></li><?php endforeach ?>
  </ul></section>
<?php endif ?>

<section class="card pad" id="kinerja" style="margin-top:16px"><p class="mono eyebrow">KINERJA 12 BULAN TERAKHIR</p><h3>LTIFR &amp; TRIR per kontraktor</h3>
  <?php if (!csms_links_ready()): ?><p class="muted">Kolom Kontraktor pada Insiden dan Jam Kerja belum ada. Jalankan <code>migrate_csms.sql</code> di phpMyAdmin.</p>
  <?php elseif (!$rates): ?><p class="muted">Belum ada jam kerja atau insiden kontraktor. Catat jam kerja kontraktor di menu Jam Kerja (pilih Kontraktor) dan pilih Kontraktor pada laporan insiden yang melibatkan pekerjanya.</p>
  <?php else: ?>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Kontraktor</th><th class="r">Jam kerja</th><th class="r">Insiden</th><th class="r">LTI</th><th class="r">Cedera tercatat</th><th class="r">LTIFR</th><th class="r">TRIR</th><th class="r">Pelanggaran</th></tr></thead><tbody>
  <?php foreach ($rates as $r): ?><tr><td><?= e($r['c']['name']) ?></td><td class="r"><?= number_format($r['man_hours'], 0, ',', '.') ?></td><td class="r"><?= (int)$r['incidents_n'] ?></td><td class="r"><?= (int)$r['lti_n'] ?></td><td class="r"><?= (int)$r['recordable_n'] ?></td>
    <td class="r"><?= $r['ltifr'] === null ? '—' : e(number_format($r['ltifr'], 2, ',', '.')) ?></td><td class="r"><?= $r['trir'] === null ? '—' : e(number_format($r['trir'], 2, ',', '.')) ?></td><td class="r"><?= (int)$r['violation_n'] ?></td></tr><?php endforeach ?>
  </tbody></table></div>
  <p class="muted" style="margin-top:8px"><small>LTIFR = LTI x 1.000.000 / jam kerja; TRIR = cedera tercatat (LTI, Medical Treatment, Restricted Work) x 1.000.000 / jam kerja. Kontraktor tanpa jam kerja tercatat menampilkan "—".</small></p>
  <?php endif ?>
</section>
<?php layout_bottom();
