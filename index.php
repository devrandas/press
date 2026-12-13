<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/charts.php';
require_once __DIR__ . '/includes/inspeksi.php';
require_once __DIR__ . '/includes/mobile.php';
mobile_autoland();   // HP: otomatis ke beranda lapangan (?desktop=1 untuk versi lengkap)
require_login();
$pdo = db(); $one = fn($sql, $p = []) => (function () use ($pdo, $sql, $p) { $s = $pdo->prepare($sql); $s->execute($p); return $s->fetchColumn(); })();
$ym = date('Y-m');

$incMonth = (int)$one("SELECT COUNT(*) FROM incidents WHERE deleted_at IS NULL AND DATE_FORMAT(incident_date,'%Y-%m')=?", [$ym]);
$highRisk = (int)$one("SELECT COUNT(*) FROM hira WHERE deleted_at IS NULL AND " . hira_cur_level_sql() . " IN ('Tinggi','Ekstrem') AND status<>'Ditutup'");
$capaOpen = (int)$one("SELECT COUNT(*) FROM capa WHERE deleted_at IS NULL AND status<>'Selesai'");
$capaLate = (int)$one("SELECT COUNT(*) FROM capa WHERE deleted_at IS NULL AND status<>'Selesai' AND due_date<CURDATE()");
$lastLti = $one("SELECT MAX(incident_date) FROM incidents WHERE deleted_at IS NULL AND " . k3_lti_sql());
$safeDays = $lastLti ? (int)floor((time() - strtotime($lastLti)) / 86400) : null;
$trainTot = (int)$one("SELECT COUNT(*) FROM training_records WHERE deleted_at IS NULL"); $trainOk = (int)$one("SELECT COUNT(*) FROM training_records WHERE deleted_at IS NULL AND result='Lulus' AND (expiry_date IS NULL OR expiry_date>=CURDATE())");
$trainPct = $trainTot ? round(100 * $trainOk / $trainTot) : 0;
$ppeLow = (int)$one("SELECT COUNT(*) FROM ppe_items WHERE deleted_at IS NULL AND stock<=min_stock");
$ncOpen = (int)$one("SELECT COUNT(*) FROM findings WHERE deleted_at IS NULL AND status<>'Selesai'");
$b3 = lb3_ready() ? (float)$one("SELECT COALESCE(SUM(weight_kg),0) FROM lb3_entries WHERE deleted_at IS NULL AND DATE_FORMAT(waste_date,'%Y-%m')=?", [$ym]) : 0.0;   // logbook B3 (kg)
if ($b3 <= 0) $b3 = (float)$one("SELECT COALESCE(SUM(quantity),0) FROM waste WHERE deleted_at IS NULL AND category='B3' AND DATE_FORMAT(waste_date,'%Y-%m')=?", [$ym]);   // arsip B3 lama

// tren 6 bulan
$labels = []; $tot = []; $lti = [];
for ($i = 5; $i >= 0; $i--) { $t = strtotime("first day of -$i month"); $k = date('Y-m', $t); $labels[] = BULAN[(int)date('n', $t)];
    $tot[] = (int)$one("SELECT COUNT(*) FROM incidents WHERE deleted_at IS NULL AND DATE_FORMAT(incident_date,'%Y-%m')=?", [$k]);
    $lti[] = (int)$one("SELECT COUNT(*) FROM incidents WHERE deleted_at IS NULL AND " . k3_lti_sql() . " AND DATE_FORMAT(incident_date,'%Y-%m')=?", [$k]); }
$lvlCol = ['Rendah' => '#16a34a', 'Sedang' => '#eab308', 'Tinggi' => '#c98324', 'Ekstrem' => '#dc2626'];
$risk = []; foreach ($lvlCol as $l => $c) $risk[$l] = [(int)$one("SELECT COUNT(*) FROM hira WHERE deleted_at IS NULL AND " . hira_cur_level_sql() . "=?", [$l]), $c];
$cat = $pdo->query("SELECT category, COUNT(*) n FROM incidents WHERE deleted_at IS NULL GROUP BY category ORDER BY n DESC")->fetchAll(PDO::FETCH_KEY_PAIR);
$recent = $pdo->query("SELECT i.*, (SELECT name FROM employees e WHERE e.id=i.person_id) pn FROM incidents i WHERE i.deleted_at IS NULL ORDER BY incident_date DESC, id DESC LIMIT 5")->fetchAll();
$rem = reminders(8);
$IS = insp_ready() ? insp_stats() : null;
$hr = (int)date('G'); $sap = $hr < 11 ? 'Selamat pagi' : ($hr < 15 ? 'Selamat siang' : ($hr < 18 ? 'Selamat sore' : 'Selamat malam'));
layout_top('Dashboard', 'dashboard');
?>
<div class="page-head">
  <div><p class="mono eyebrow"><?= e(strtoupper(HARI[(int)date('w')] . ', ' . date('d') . ' ' . BULAN_PANJANG[(int)date('n')] . ' ' . date('Y'))) ?></p>
    <h1 class="hello"><?= $sap ?>, <?= e(explode(' ', user()['name'])[0]) ?></h1>
    <p class="muted">Berikut ringkasan kinerja QHSES <?= e(brand_company()) ?> hari ini.</p></div>
  <div class="head-acts"><?php if (menu_can('dashboard_terpadu')): ?><a class="btn" href="dashboard_terpadu.php"><?= icon('chart', 15) ?> Dashboard Terpadu</a><?php endif ?>
  <?php if (can_write()): ?><a class="btn primary" href="module.php?m=incidents&a=new"><?= icon('plus', 16) ?> Lapor Insiden</a><?php endif ?></div>
</div>

<?php [$extOpen, $extLate] = ext_summary(); if ($extOpen > 0 && menu_can('incidents')): ?><div class="alert <?= $extLate ? 'red' : 'amber-note' ?>"><b>Lapor eksternal:</b> <?= $extOpen ?> laporan ke Disnaker / BPJS belum dicatat<?= $extLate ? ', ' . $extLate . ' di antaranya sudah melewati 2 x 24 jam' : '' ?>. <a class="lnk" href="lapor_eksternal.php">Lihat daftar</a></div><?php endif ?>
<div class="kpis">
  <a class="kpi" href="module.php?m=incidents"><span class="ki teal"><?= icon('siren', 20) ?></span><p>Insiden Bulan Ini</p><div><b><?= $incMonth ?></b><small><?= $incMonth ? 'perlu ditinjau' : 'nihil' ?></small></div></a>
  <a class="kpi" href="module.php?m=hira"><span class="ki amber"><?= icon('alert', 20) ?></span><p>Risiko Tinggi / Ekstrem Aktif</p><div><b><?= $highRisk ?></b><small class="<?= $highRisk ? 'red' : '' ?>">butuh pengendalian</small></div></a>
  <a class="kpi" href="module.php?m=capa"><span class="ki blue"><?= icon('check', 20) ?></span><p>CAPA Terbuka</p><div><b><?= $capaOpen ?></b><small class="<?= $capaLate ? 'red' : '' ?>"><?= $capaLate ?> terlambat</small></div></a>
  <a class="kpi" href="analytics.php"><span class="ki red"><?= icon('shield', 20) ?></span><p>Hari Tanpa LTI</p><div><b><?= $safeDays ?? '—' ?></b><small>sejak <?= $lastLti ? e(fdate($lastLti)) : 'awal pencatatan' ?></small></div></a>
</div>
<div class="kpis mini">
  <a class="kpi" href="module.php?m=training_records"><p>Kepatuhan Pelatihan</p><div><b><?= $trainPct ?>%</b></div></a>
  <a class="kpi" href="module.php?m=ppe_items"><p>APD Stok Menipis</p><div><b><?= $ppeLow ?></b><small class="<?= $ppeLow ? 'red' : '' ?>">item</small></div></a>
  <a class="kpi" href="module.php?m=findings"><p>Temuan Audit Terbuka</p><div><b><?= $ncOpen ?></b></div></a>
  <a class="kpi" href="module.php?m=waste"><p>Limbah B3 Bulan Ini</p><div><b><?= number_format($b3, 0, ',', '.') ?></b><small>kg/liter</small></div></a>
</div>

<?php $DC = doc_stats(); ?>
<div class="kpis mini">
  <a class="kpi" href="dokumen_daftar.php"><p>Dokumen Berlaku</p><div><b><?= $DC['active'] ?></b><small>SOP · IK · Form</small></div></a>
  <a class="kpi" href="dokumen_daftar.php?status=Berlaku"><p>Tinjau Ulang ≤ 30 Hari</p><div><b><?= $DC['due'] ?></b><small class="<?= $DC['due'] ? 'red' : '' ?>">dokumen</small></div></a>
  <a class="kpi" href="dokumen_daftar.php?status=Perlu+Ditinjau"><p>Lewat Jadwal Tinjau</p><div><b><?= $DC['overdue'] ?></b><small class="<?= $DC['overdue'] ? 'red' : '' ?>">dokumen</small></div></a>
  <a class="kpi" href="module.php?m=documents"><p>Revisi Menunggu Persetujuan</p><div><b><?= $DC['pending'] ?></b><small>revisi</small></div></a>
</div>

<?php $PD = (pdp_ensure_schema() && menu_can('pdp_breaches')) ? pdp_stats() : null; if ($PD): ?>
<div class="kpis mini">
  <a class="kpi" href="module.php?m=pdp_breaches"><p>Kebocoran Data Terbuka</p><div><b><?= $PD['breach_open'] ?></b><small class="<?= $PD['breach_overdue'] ? 'red' : '' ?>"><?= $PD['breach_overdue'] ?> lewat batas 3x24 jam</small></div></a>
  <a class="kpi" href="module.php?m=pdp_ropa"><p>Data Spesifik Tanpa DPIA</p><div><b><?= $PD['ropa_no_dpia'] ?></b><small class="<?= $PD['ropa_no_dpia'] ? 'red' : '' ?>">pemrosesan</small></div></a>
  <a class="kpi" href="pdp_retensi.php"><p>Data Melewati Retensi</p><div><b><?= $PD['retention_over'] ?></b><small>catatan</small></div></a>
  <a class="kpi" href="pdp_retensi.php"><p>Jenis Data Tanpa Jadwal Retensi</p><div><b><?= $PD['unscheduled'] ?></b><small class="<?= $PD['unscheduled'] ? 'red' : '' ?>">perlu jadwal</small></div></a>
</div>

<?php endif ?>

<?php $MC = moc_ensure_schema() ? moc_stats() : null; if ($MC): ?>
<div class="kpis mini">
  <a class="kpi" href="module.php?m=moc"><p>MOC Berjalan</p><div><b><?= $MC['open'] ?></b><small class="<?= $MC['high'] ? 'red' : '' ?>"><?= $MC['high'] ?> risiko tinggi</small></div></a>
  <a class="kpi" href="persetujuan.php"><p>MOC Menunggu Persetujuan</p><div><b><?= $MC['pending'] ?></b><small>perubahan</small></div></a>
  <a class="kpi" href="module.php?m=moc"><p>Perubahan Sementara Lewat Batas</p><div><b><?= $MC['temp_due'] ?></b><small class="<?= $MC['temp_due'] ? 'red' : '' ?>">kembalikan / jadikan permanen</small></div></a>
  <a class="kpi" href="module.php?m=moc_tasks"><p>Tindak Lanjut MOC Terlambat</p><div><b><?= $MC['tasks_late'] ?></b><small class="<?= $MC['tasks_late'] ? 'red' : '' ?>">tindakan</small></div></a>
</div>

<?php endif ?>

<?php $MU = mutu_ensure_schema() ? mutu_stats() : null; if ($MU): ?>
<div class="kpis mini">
  <a class="kpi" href="module.php?m=ncr"><p>NCR Terbuka</p><div><b><?= $MU['ncr_open'] ?></b><small class="<?= $MU['ncr_late'] ? 'red' : '' ?>"><?= $MU['ncr_late'] ?> melewati target</small></div></a>
  <a class="kpi" href="module.php?m=measuring_instruments"><p>Alat Ukur Tidak Laik Pakai</p><div><b><?= $MU['cal_bad'] ?></b><small class="<?= $MU['cal_bad'] ? 'red' : '' ?>"><?= $MU['cal_soon'] ?> jatuh tempo ≤ 30 hari</small></div></a>
  <a class="kpi" href="module.php?m=complaints"><p>Keluhan Pelanggan Terbuka</p><div><b><?= $MU['cmp_open'] ?></b><small class="<?= $MU['cmp_late'] ? 'red' : '' ?>"><?= $MU['cmp_late'] ?> belum ditanggapi</small></div></a>
  <a class="kpi" href="module.php?m=suppliers"><p>Skor Rata-rata Pemasok</p><div><b><?= $MU['sup_avg'] ?? '—' ?></b><small class="<?= $MU['sup_cond'] ? 'red' : '' ?>"><?= $MU['sup_cond'] ?> bersyarat / tidak lulus</small></div></a>
</div>
<?php endif ?>

<?php $SD = sasaran_ready() ? sasaran_dash() : null; if ($SD): ?>
<div class="kpis mini">
  <a class="kpi" href="sasaran_capaian.php"><p>Sasaran HSE <?= $SD['year'] ?></p><div><b><?= $SD['score'] === null ? '—' : $SD['score'] . '%' ?></b><small><?= $SD['ok'] ?> dari <?= $SD['total'] ?> tercapai / dalam jalur</small></div></a>
  <a class="kpi" href="sasaran_capaian.php"><p>Sasaran Tidak Tercapai</p><div><b><?= $SD['gagal'] ?></b><small class="<?= $SD['gagal'] ? 'red' : '' ?>">sasaran</small></div></a>
  <a class="kpi" href="<?= $SD['rev_id'] ? 'tinjauan_view.php?id=' . (int)$SD['rev_id'] : 'module.php?m=management_reviews' ?>"><p>Tinjauan Manajemen Terakhir</p><div><b style="font-size:16px"><?= $SD['rev_status'] ? e($SD['rev_status']) : 'Belum ada' ?></b><small><?= $SD['rev_date'] ? e(fdate($SD['rev_date'])) : '' ?></small></div></a>
  <a class="kpi" href="module.php?m=review_actions"><p>Tindak Lanjut Tinjauan Terbuka</p><div><b><?= $SD['act_open'] ?></b><small class="<?= $SD['act_late'] ? 'red' : '' ?>"><?= $SD['act_late'] ?> terlambat</small></div></a>
</div>
<?php endif ?>

<?php $PK = p2k3_ready() ? p2k3_dash() : null; if ($PK && menu_can('p2k3')): ?>
<div class="kpis mini">
  <a class="kpi" href="p2k3.php"><p>P2K3 / Komite K3 Aktif</p><div><b><?= $PK['aktif'] ?></b><small class="<?= $PK['aktif'] ? '' : 'red' ?>"><?= $PK['aktif'] ? ($PK['next'] ? 'rapat berikutnya ' . e(fdate($PK['next'])) : 'belum ada rapat terjadwal') : ($PK['total'] ? 'belum ada yang aktif' : 'belum dibentuk') ?></small></div></a>
  <a class="kpi" href="p2k3.php"><p>Bulan Tanpa Rapat P2K3 (12 bln)</p><div><b><?= $PK['miss'] ?></b><small class="<?= $PK['miss'] ? 'red' : '' ?>">kewajiban rapat bulanan</small></div></a>
  <a class="kpi" href="module.php?m=p2k3_actions"><p>Usulan Pekerja Terbuka</p><div><b><?= $PK['w_open'] ?></b><small><?= $PK['w_answered'] ?> dari <?= $PK['w_total'] ?> usulan <?= $PK['year'] ?> sudah ditanggapi</small></div></a>
  <a class="kpi" href="module.php?m=p2k3_actions"><p>Tindak Lanjut P2K3 Terbuka</p><div><b><?= $PK['act_open'] ?></b><small class="<?= $PK['act_late'] ? 'red' : '' ?>"><?= $PK['act_late'] ?> terlambat</small></div></a>
</div>
<?php endif ?>

<?php $PJ = pjk_ready() ? pjk_stats() : null; if ($PJ && menu_can('pjk3')): ?>
<div class="kpis mini">
  <a class="kpi" href="pjk3.php"><p>Pesawat &amp; Instalasi Wajib Periksa</p><div><b><?= $PJ['active'] ?></b><small>beroperasi</small></div></a>
  <a class="kpi" href="pjk3.php#jadwal"><p>Uji Jatuh Tempo / Belum Diuji</p><div><b><?= $PJ['overdue'] + $PJ['never'] ?></b><small class="<?= ($PJ['overdue'] + $PJ['never']) ? 'red' : '' ?>"><?= $PJ['soon'] ?> segera jatuh tempo</small></div></a>
  <a class="kpi" href="pjk3.php#jadwal"><p>Hasil Uji Tidak Layak</p><div><b><?= $PJ['unfit'] ?></b><small class="<?= $PJ['unfit'] ? 'red' : '' ?>">hentikan pemakaian</small></div></a>
  <a class="kpi" href="pjk3.php#operator"><p>Tanpa Operator SIO Valid</p><div><b><?= $PJ['no_op'] ?></b><small class="<?= ($PJ['no_op'] + $PJ['sio_exp']) ? 'red' : '' ?>"><?= $PJ['sio_exp'] ?> SIO kedaluwarsa · <?= $PJ['sio_soon'] ?> segera</small></div></a>
</div>
<?php endif ?>

<?php $RGS = rg_ready() ? rg_stats() : null; if ($RGS && menu_can('regulasi')): ?>
<div class="kpis mini">
  <a class="kpi" href="regulasi.php"><p>Kepatuhan Hukum Terbukti</p><div><b><?= $RGS['pct_ok'] === null ? '—' : $RGS['pct_ok'] . '%' ?></b><small><?= $RGS['ok'] ?> dari <?= $RGS['obl'] ?> kewajiban</small></div></a>
  <a class="kpi" href="regulasi.php#tindakan"><p>Belum Dievaluasi / Terlambat</p><div><b><?= $RGS['never'] + $RGS['overdue'] ?></b><small class="<?= $RGS['overdue'] ? 'red' : '' ?>"><?= $RGS['overdue'] ?> terlambat · <?= $RGS['soon'] ?> segera</small></div></a>
  <a class="kpi" href="regulasi.php#tindakan"><p>Tidak Patuh / Sebagian</p><div><b><?= $RGS['bad'] + $RGS['partial'] ?></b><small class="<?= $RGS['bad'] ? 'red' : '' ?>"><?= $RGS['actions_late'] ?> tindak lanjut terlambat</small></div></a>
  <?php $IZS = izn_ready() ? izn_stats() : null; if ($IZS && menu_can('izin')): ?><a class="kpi" href="izin.php#perlu"><p>Izin &amp; Sertifikat Kedaluwarsa / Segera</p><div><b><?= $IZS['expired'] + $IZS['soon'] ?></b><small class="<?= $IZS['expired'] ? 'red' : '' ?>"><?= $IZS['expired'] ?> kedaluwarsa · <?= $IZS['soon'] ?> segera</small></div></a><?php endif ?>
</div>
<?php endif ?>

<?php $KM = kim_ready() ? kim_stats() : null; if ($KM && menu_can('kimia')): ?>
<div class="kpis mini">
  <a class="kpi" href="kimia.php"><p>Bahan Kimia Aktif</p><div><b><?= $KM['active'] ?></b><small><?= $KM['b3'] ?> termasuk B3</small></div></a>
  <a class="kpi" href="kimia.php#sds"><p>Tanpa SDS / SDS Kedaluwarsa</p><div><b><?= $KM['no_sds'] + $KM['sds_exp'] ?></b><small class="<?= ($KM['no_sds'] + $KM['sds_exp']) ? 'red' : '' ?>"><?= $KM['sds_soon'] ?> segera kedaluwarsa</small></div></a>
  <a class="kpi" href="kimia.php#konflik"><p>Penyimpanan Kimia Tidak Sesuai</p><div><b><?= $KM['conf_loc'] ?></b><small class="<?= $KM['conf_loc'] ? 'red' : '' ?>">lokasi dengan bahan bertentangan</small></div></a>
  <a class="kpi" href="kimia.php#fasilitas"><p>Lokasi Simpan Fasilitas Kurang</p><div><b><?= $KM['fac_bad'] ?></b><small class="<?= $KM['fac_bad'] ? 'red' : '' ?>"><?= $KM['stock_exp'] ?> stok kedaluwarsa</small></div></a>
</div>
<?php endif ?>

<?php $LB = lb3_ready() ? lb3_stats() : null; if ($LB && menu_can('limbah')): ?>
<div class="kpis mini">
  <a class="kpi" href="limbah.php#stok"><p>Stok Limbah B3 di TPS</p><div><b><?= e(lb3_qty($LB['stock_kg'])) ?></b><small>kg</small></div></a>
  <a class="kpi" href="limbah.php#batas"><p>Limbah B3 Melebihi Batas Simpan</p><div><b><?= $LB['over'] ?></b><small class="<?= $LB['over'] ? 'red' : '' ?>"><?= $LB['near'] ?> mendekati batas</small></div></a>
  <a class="kpi" href="limbah.php#izin"><p>Izin Pengelola Limbah Bermasalah</p><div><b><?= $LB['permit_bad'] + $LB['permit_none'] ?></b><small class="<?= ($LB['permit_bad'] + $LB['permit_none']) ? 'red' : '' ?>"><?= $LB['permit_soon'] ?> segera berakhir</small></div></a>
  <a class="kpi" href="limbah_simpel.php"><p>Laporan SIMPEL</p><div><b><?= $LB['rpt_late'] + $LB['rpt_missing'] ?></b><small class="<?= ($LB['rpt_late'] + $LB['rpt_missing']) ? 'red' : '' ?>"><?= $LB['rpt_missing'] ? e($LB['rpt_period']) . ' belum terkirim' : 'tidak ada tunggakan' ?></small></div></a>
</div>
<?php endif ?>

<?php $KT = kont_ready() ? kont_stats() : null; if ($KT): ?>
<div class="kpis mini">
  <a class="kpi" href="module.php?m=contractors"><p>Kontraktor Boleh Bekerja</p><div><b><?= $KT['ctr_ok'] ?>/<?= $KT['ctr_total'] ?></b><small class="<?= $KT['ctr_block'] ? 'red' : '' ?>"><?= $KT['ctr_block'] ?> ditangguhkan / belum prakualifikasi</small></div></a>
  <a class="kpi" href="module.php?m=contractor_docs"><p>Dokumen &amp; Sertifikat Kedaluwarsa</p><div><b><?= $KT['docs_bad'] + $KT['cert_bad'] ?></b><small class="<?= ($KT['docs_bad'] + $KT['cert_bad']) ? 'red' : '' ?>"><?= $KT['docs_bad'] ?> kontraktor · <?= $KT['cert_bad'] ?> pekerja (<?= $KT['docs_soon'] + $KT['cert_soon'] ?> segera berakhir)</small></div></a>
  <a class="kpi" href="gate.php"><p>Di Lokasi Sekarang</p><div><b><?= $KT['onsite_v'] + $KT['onsite_w'] ?></b><small class="<?= $KT['stale'] ? 'red' : '' ?>"><?= $KT['onsite_v'] ?> tamu · <?= $KT['onsite_w'] ?> pekerja<?= $KT['stale'] ? ' · ' . $KT['stale'] . ' lupa check-out' : '' ?></small></div></a>
  <a class="kpi" href="module.php?m=visits"><p>Tamu Hari Ini</p><div><b><?= $KT['visit_today'] ?></b><small class="<?= $KT['visit_wait'] ? 'red' : '' ?>"><?= $KT['visit_wait'] ?> menunggu induksi</small></div></a>
</div>
<?php endif ?>

<?php $CS = csms_ready() ? csms_stats() : null; if ($CS && ($CS['active'] || $CS['viol_open'])): ?>
<div class="kpis mini">
  <a class="kpi" href="csms.php"><p>CSMS · Kontraktor Aktif</p><div><b><?= (int)$CS['active'] ?></b><small class="<?= $CS['blocked'] ? 'red' : '' ?>"><?= (int)$CS['blocked'] ?> ditangguhkan</small></div></a>
  <a class="kpi" href="module.php?m=contractor_violations"><p>Sanksi Kontraktor Aktif</p><div><b><?= (int)$CS['viol_open'] ?></b><small class="<?= $CS['viol_open'] ? 'red' : '' ?>">belum ditutup</small></div></a>
  <a class="kpi" href="module.php?m=contractor_perf"><p>Evaluasi Kinerja Terlambat</p><div><b><?= (int)$CS['perf_late'] ?></b><small class="<?= $CS['perf_late'] ? 'red' : '' ?>">kontraktor</small></div></a>
  <a class="kpi" href="csms.php#kinerja"><p>LTIFR Kontraktor (12 bln)</p><div><b><?= $CS['ltifr'] === null ? '—' : e(number_format($CS['ltifr'], 2, ',', '.')) ?></b><small>per 1 juta jam</small></div></a>
</div>
<?php endif ?>

<?php if ($IS): ?>
<div class="kpis mini">
  <a class="kpi" href="inspeksi_aset.php"><p>Kepatuhan Inspeksi Aset</p><div><b><?= $IS['compliance'] ?>%</b><small class="<?= $IS['overdue'] ? 'red' : '' ?>"><?= $IS['overdue'] ?> terlambat</small></div></a>
  <a class="kpi" href="inspeksi_aset.php#prioritas"><p>Aset Tidak Laik</p><div><b><?= $IS['unfit'] ?></b><small class="<?= $IS['unfit'] ? 'red' : '' ?>">perlu tindakan</small></div></a>
  <a class="kpi" href="module.php?m=capa"><p>CAPA Temuan Inspeksi Aset</p><div><b><?= $IS['capa_open'] ?></b><small class="<?= $IS['capa_late'] ? 'red' : '' ?>"><?= $IS['capa_late'] ?> terlambat</small></div></a>
  <a class="kpi" href="inspeksi_aset.php#prioritas"><p>Menunggu Verifikasi Ulang</p><div><b><?= $IS['verify'] ?></b><small>aset</small></div></a>
</div>
<?php endif ?>

<div class="g3">
  <section class="card pad"><p class="mono eyebrow">INSIDEN</p><h3>Tren insiden 6 bulan</h3>
    <div class="legend inline"><span><i style="background:#0f766e"></i>Total</span><span><i style="background:#dc2626"></i>LTI</span></div>
    <?= chart_area($labels, ['Total' => $tot, 'LTI' => $lti], ['#0f766e', '#dc2626']) ?></section>
  <section class="card pad"><p class="mono eyebrow">MANAJEMEN RISIKO</p><h3>Level risiko HIRA</h3><?= chart_donut($risk) ?></section>
  <section class="card pad"><p class="mono eyebrow">KATEGORI</p><h3>Insiden per kategori</h3><?= chart_hbars($cat, '#1780a8') ?></section>
</div>

<div class="g2">
  <section class="card pad"><div class="row-h"><div><p class="mono eyebrow">LAPORAN TERBARU</p><h3>Insiden terakhir</h3></div><a class="lnk" href="module.php?m=incidents">Semua <?= icon('arrow', 13) ?></a></div>
    <?php foreach ($recent as $r): ?>
      <div class="li"><i class="dot b-<?= badge_class($r['severity'] ?? '') ?>"></i><div class="li-m"><b><?= e($r['code']) ?> · <?= e($r['location']) ?></b><small><?= e(fdate($r['incident_date'])) ?> · <?= e($r['pn'] ?: 'Tanpa korban') ?> · <?= e(mb_strimwidth($r['description'], 0, 60, '…')) ?></small></div><?= badge($r['category']) ?></div>
    <?php endforeach; if (!$recent) echo '<p class="muted">Belum ada insiden.</p>'; ?></section>
  <section class="card pad" id="pengingat"><div class="row-h"><div><p class="mono eyebrow">PENGINGAT</p><h3>Jatuh tempo &amp; perlu tindakan</h3></div></div>
    <?php foreach ($rem as $r): ?>
      <a class="li" href="<?= e($r['href']) ?>"><i class="dot b-<?= $r['lvl'] ?>"></i><div class="li-m"><b><?= e($r['title']) ?></b><small><?= e($r['sub']) ?></small></div><span class="mono dt"><?= $r['date'] ? e(fdate($r['date'])) : '' ?></span></a>
    <?php endforeach; if (!$rem) echo '<p class="muted">Tidak ada pengingat. Semua aman.</p>'; ?></section>
</div>
<?php layout_bottom();
