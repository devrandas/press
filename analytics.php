<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/charts.php';
require_login();
menu_require('analytics');   // Akses Menu User
$pdo = db(); $yr = (int)($_GET['y'] ?? date('Y'));
$val = function ($sql, $p = []) use ($pdo) { $s = $pdo->prepare($sql); $s->execute($p); return $s->fetchColumn(); };
$mh = (float)$val("SELECT COALESCE(SUM(man_hours),0) FROM manhours WHERE deleted_at IS NULL AND period LIKE ?", ["$yr-%"]);
$lti = (int)$val("SELECT COUNT(*) FROM incidents WHERE deleted_at IS NULL AND " . k3_lti_sql() . " AND YEAR(incident_date)=?", [$yr]);
$rec = (int)$val("SELECT COUNT(*) FROM incidents WHERE deleted_at IS NULL AND " . k3_recordable_sql() . " AND YEAR(incident_date)=?", [$yr]);
$dang = (int)$val("SELECT COUNT(*) FROM incidents WHERE deleted_at IS NULL AND category='Dangerous Occurrence' AND YEAR(incident_date)=?", [$yr]);
$ld = (int)$val("SELECT COALESCE(SUM(lost_days),0) FROM incidents WHERE deleted_at IS NULL AND YEAR(incident_date)=?", [$yr]);
$ltifr = (float)k3_rate($lti, $mh); $trir = (float)k3_rate($rec, $mh); $sr = (float)k3_rate($ld, $mh, 1);

$labels = []; $tot = []; $ltim = [];
for ($m = 1; $m <= 12; $m++) { $labels[] = BULAN[$m]; $k = sprintf('%d-%02d', $yr, $m);
    $tot[] = (int)$val("SELECT COUNT(*) FROM incidents WHERE deleted_at IS NULL AND DATE_FORMAT(incident_date,'%Y-%m')=?", [$k]);
    $ltim[] = (int)$val("SELECT COUNT(*) FROM incidents WHERE deleted_at IS NULL AND " . k3_lti_sql() . " AND DATE_FORMAT(incident_date,'%Y-%m')=?", [$k]); }
$cells = []; foreach ($pdo->query("SELECT " . hira_cur_l_sql() . " l, " . hira_cur_s_sql() . " s, COUNT(*) n FROM hira WHERE deleted_at IS NULL AND status<>'Ditutup' GROUP BY l, s") as $r) $cells[(int)$r['l']][(int)$r['s']] = (int)$r['n'];
$byDept = $pdo->prepare("SELECT COALESCE(d.name,'Tanpa departemen') n, COUNT(*) c FROM incidents i LEFT JOIN departments d ON d.id=i.department_id WHERE i.deleted_at IS NULL AND YEAR(i.incident_date)=? GROUP BY n ORDER BY c DESC");
$byDept->execute([$yr]); $byDept = $byDept->fetchAll(PDO::FETCH_KEY_PAIR);
$capaS = ['Open' => [0, '#1780a8'], 'Progress' => [0, '#eab308'], 'Selesai' => [0, '#16a34a'], 'Terlambat' => [0, '#dc2626']];
foreach ($pdo->query("SELECT status, COUNT(*) n FROM capa WHERE deleted_at IS NULL GROUP BY status") as $r) if (isset($capaS[$r['status']])) $capaS[$r['status']][0] = (int)$r['n'];
$pct = fn($a, $b) => $b ? round(100 * $a / $b) : 0;
$comp = [
 'Monitoring lingkungan memenuhi' => $pct((int)$val("SELECT COUNT(*) FROM env_monitoring WHERE deleted_at IS NULL AND result='Memenuhi'"), (int)$val("SELECT COUNT(*) FROM env_monitoring WHERE deleted_at IS NULL")),
 'Paparan kerja memenuhi NAB' => $pct((int)$val("SELECT COUNT(*) FROM exposure WHERE deleted_at IS NULL AND result='Memenuhi'"), (int)$val("SELECT COUNT(*) FROM exposure WHERE deleted_at IS NULL")),
 'MCU hasil Fit' => $pct((int)$val("SELECT COUNT(*) FROM mcu WHERE deleted_at IS NULL AND result LIKE 'Fit%'"), (int)$val("SELECT COUNT(*) FROM mcu WHERE deleted_at IS NULL")),
 'Sertifikasi pelatihan berlaku' => $pct((int)$val("SELECT COUNT(*) FROM training_records WHERE deleted_at IS NULL AND (expiry_date>=CURDATE() OR expiry_date IS NULL)"), (int)$val("SELECT COUNT(*) FROM training_records WHERE deleted_at IS NULL")),
 'Regulasi berstatus patuh' => $pct((int)$val("SELECT COUNT(*) FROM regulations WHERE deleted_at IS NULL AND compliance='Patuh'" . rg_live_where()), (int)$val("SELECT COUNT(*) FROM regulations WHERE deleted_at IS NULL" . rg_live_where())),
 'Rata-rata skor inspeksi' => (int)round((float)$val("SELECT COALESCE(AVG(score),0) FROM inspections WHERE deleted_at IS NULL AND YEAR(inspect_date)=?", [$yr])),
];
$wB = []; $wN = [];
for ($m = 1; $m <= 12; $m++) { $k = sprintf('%d-%02d', $yr, $m);
    $b3n = lb3_ready() ? (float)$val("SELECT COALESCE(SUM(weight_kg),0) FROM lb3_entries WHERE deleted_at IS NULL AND DATE_FORMAT(waste_date,'%Y-%m')=?", [$k]) : 0.0;   // logbook B3 (kg)
    $wB[] = $b3n > 0 ? $b3n : (float)$val("SELECT COALESCE(SUM(quantity),0) FROM waste WHERE deleted_at IS NULL AND category='B3' AND DATE_FORMAT(waste_date,'%Y-%m')=?", [$k]);   // arsip B3 lama bila logbook kosong
    $wN[] = (float)$val("SELECT COALESCE(SUM(quantity),0) FROM waste WHERE deleted_at IS NULL AND category='Non-B3' AND DATE_FORMAT(waste_date,'%Y-%m')=?", [$k]); }
$lead = [
 'Laporan Near Miss' => (int)$val("SELECT COUNT(*) FROM incidents WHERE deleted_at IS NULL AND category='Near Miss' AND YEAR(incident_date)=?", [$yr]),
 'Inspeksi K3' => (int)$val("SELECT COUNT(*) FROM inspections WHERE deleted_at IS NULL AND YEAR(inspect_date)=?", [$yr]),
 'Simulasi darurat' => (int)$val("SELECT COUNT(*) FROM drills WHERE deleted_at IS NULL AND YEAR(drill_date)=?", [$yr]),
 'Sesi pelatihan' => (int)$val("SELECT COUNT(*) FROM training_records WHERE deleted_at IS NULL AND YEAR(training_date)=?", [$yr]),
 'Audit terlaksana' => (int)$val("SELECT COUNT(*) FROM audits WHERE deleted_at IS NULL AND status='Selesai' AND YEAR(audit_date)=?", [$yr]),
 'Izin kerja diterbitkan' => (int)$val("SELECT COUNT(*) FROM permits WHERE deleted_at IS NULL AND YEAR(start_date)=?", [$yr]),
];
layout_top('Analitik HSE', 'analytics');
?>
<div class="page-head"><div><p class="mono eyebrow">DASHBOARD &amp; ANALITIK</p><h1>Analitik HSE <?= $yr ?></h1>
  <p class="muted">Indikator lagging &amp; leading dihitung otomatis dari data seluruh modul. Isi jam kerja pada menu <a class="lnk" href="module.php?m=manhours">Jam Kerja</a>.</p></div>
  <form method="get"><select name="y" onchange="this.form.submit()" class="sel"><?php for ($y = (int)date('Y'); $y >= (int)date('Y') - 4; $y--): ?><option <?= $y === $yr ? 'selected' : '' ?>><?= $y ?></option><?php endfor ?></select></form></div>
<div class="kpis">
  <div class="kpi"><span class="ki teal"><?= icon('calendar', 20) ?></span><p>Total Jam Kerja</p><div><b><?= number_format($mh, 0, ',', '.') ?></b><small>jam</small></div></div>
  <div class="kpi"><span class="ki red"><?= icon('shield', 20) ?></span><p>LTIFR</p><div><b><?= $ltifr ?></b><small><?= $lti ?> LTI × 10⁶ / jam kerja</small></div></div>
  <div class="kpi"><span class="ki amber"><?= icon('activity', 20) ?></span><p>TRIR</p><div><b><?= $trir ?></b><small><?= $rec ?> recordable × 10⁶ / jam kerja</small></div></div>
  <div class="kpi"><span class="ki blue"><?= icon('chart', 20) ?></span><p>Severity Rate</p><div><b><?= $sr ?></b><small><?= $ld ?> hari hilang</small></div></div>
</div>
<p class="muted" style="font-size:12px;margin:-4px 0 14px">Definisi: <?= e(implode(' ', array_map(fn($d) => $d[0] . ': ' . $d[1], array_slice(k3_definitions(), 0, 6)))) ?> <?= $dang ?> Dangerous Occurrence tahun ini (dihitung terpisah).</p>
<div class="g2 wide-left">
  <section class="card pad"><p class="mono eyebrow">INSIDEN</p><h3>Tren bulanan <?= $yr ?></h3><div class="legend inline"><span><i style="background:#0f766e"></i>Total</span><span><i style="background:#dc2626"></i>LTI</span></div><?= chart_area($labels, ['Total' => $tot, 'LTI' => $ltim], ['#0f766e', '#dc2626']) ?></section>
  <section class="card pad"><p class="mono eyebrow">MANAJEMEN RISIKO</p><h3>Matriks risiko 5×5</h3><?= risk_matrix($cells) ?></section>
</div>
<div class="g3">
  <section class="card pad"><p class="mono eyebrow">INSIDEN</p><h3>Per departemen</h3><?= chart_hbars($byDept, '#c98324') ?></section>
  <section class="card pad"><p class="mono eyebrow">CAPA</p><h3>Status tindakan korektif</h3><?= chart_donut($capaS) ?></section>
  <section class="card pad"><p class="mono eyebrow">KEPATUHAN</p><h3>Indikator kepatuhan</h3><?= chart_hbars($comp, '#0f766e', '%') ?></section>
</div>
<div class="g2">
  <section class="card pad"><p class="mono eyebrow">LINGKUNGAN</p><h3>Volume limbah bulanan</h3><div class="legend inline"><span><i style="background:#c98324"></i>B3</span><span><i style="background:#1780a8"></i>Non-B3</span></div><?= chart_area($labels, ['B3' => $wB, 'Non-B3' => $wN], ['#c98324', '#1780a8']) ?></section>
  <section class="card pad"><p class="mono eyebrow">LEADING INDICATORS</p><h3>Aktivitas pencegahan <?= $yr ?></h3><?= chart_hbars($lead, '#16a34a') ?></section>
</div>
<?php layout_bottom();
