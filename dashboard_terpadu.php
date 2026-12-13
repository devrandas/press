<?php
// Dashboard Terpadu: satu layar untuk Mutu (ISO 9001), Lingkungan (ISO 14001), K3 (ISO 45001) dan Tata Kelola & Kepatuhan.
// Semua angka dibaca dari data & fungsi statistik modul yang sudah ada; indikator hanya tampil bila modulnya aktif
// dan menu terkait boleh dibuka akun ini (menu_can). Tidak ada tabel baru.
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/charts.php';
require_once __DIR__ . '/includes/inspeksi.php';
require_login();
menu_require('dashboard_terpadu');   // Akses Menu User

$pdo = db();
$one = function (string $sql, array $p = []) use ($pdo) { $s = $pdo->prepare($sql); $s->execute($p); return $s->fetchColumn(); };
$ym = date('Y-m'); $yr = (int)date('Y');

// ------------------------------------------------------------------ pembantu
/** merah bila ada yang parah, kuning bila ada yang perlu diperhatikan, selain itu hijau */
function ipd_t(int $red, int $amber = 0): string { return $red > 0 ? 'red' : ($amber > 0 ? 'amber' : 'green'); }
function ipd_n($v, int $dec = 0): string { return number_format((float)$v, $dec, ',', '.'); }
/** satu indikator; null bila menu terkait tidak boleh dibuka akun ini */
function ipd_ind(string $label, string $value, string $sub, string $tone, string $href, ?string $key = null): ?array
{
    if ($key !== null && !menu_can($key)) return null;
    return ['label' => $label, 'value' => $value, 'sub' => $sub, 'tone' => $tone, 'href' => $href];
}
function ipd_add(array &$list, ?array $ind): void { if ($ind) $list[] = $ind; }
function ipd_try(callable $f): void { try { $f(); } catch (Throwable $e) { error_log('QHSES dashboard terpadu: ' . $e->getMessage()); } }
function ipd_status(array $items): array
{
    if (!$items) return ['gray', 'Tidak ada data', 0, 0];
    $r = count(array_filter($items, fn($i) => $i['tone'] === 'red')); $a = count(array_filter($items, fn($i) => $i['tone'] === 'amber'));
    return $r ? ['red', 'Perlu tindakan', $r, $a] : ($a ? ['amber', 'Perhatian', 0, $a] : ['green', 'Terkendali', 0, 0]);
}
/** beberapa grafik area dalam satu halaman: beri id gradien unik agar warnanya tidak tertukar */
function ipd_chart(string $svg, int $n): string { return str_replace(['id="ga"', 'url(#ga)'], ['id="ga' . $n . '"', 'url(#ga' . $n . ')'], $svg); }

$P = [
    'mutu' => ['title' => 'Mutu', 'std' => 'ISO 9001', 'items' => []],
    'env'  => ['title' => 'Lingkungan', 'std' => 'ISO 14001', 'items' => []],
    'k3'   => ['title' => 'K3', 'std' => 'ISO 45001', 'items' => []],
    'gov'  => ['title' => 'Tata Kelola & Kepatuhan', 'std' => 'Lintas standar', 'items' => []],
];

// ------------------------------------------------------------------ MUTU
ipd_try(function () use (&$P) {
    if (mutu_ensure_schema()) {
        $m = mutu_stats(); $it = &$P['mutu']['items'];
        ipd_add($it, ipd_ind('NCR terbuka', (string)$m['ncr_open'], $m['ncr_late'] . ' melewati target', ipd_t((int)$m['ncr_late'], (int)$m['ncr_open']), 'module.php?m=ncr', 'ncr'));
        ipd_add($it, ipd_ind('Keluhan pelanggan terbuka', (string)$m['cmp_open'], $m['cmp_late'] . ' belum ditanggapi', ipd_t((int)$m['cmp_late'], (int)$m['cmp_open']), 'module.php?m=complaints', 'complaints'));
        ipd_add($it, ipd_ind('Alat ukur tidak laik pakai', (string)$m['cal_bad'], $m['cal_soon'] . ' jatuh tempo ≤ 30 hari', ipd_t((int)$m['cal_bad'], (int)$m['cal_soon']), 'module.php?m=measuring_instruments', 'measuring_instruments'));
        ipd_add($it, ipd_ind('Skor rata-rata pemasok', $m['sup_avg'] === null ? '—' : ipd_n($m['sup_avg'], 1), $m['sup_cond'] . ' bersyarat / tidak lulus', $m['sup_avg'] === null ? 'gray' : ipd_t(0, (int)$m['sup_cond']), 'module.php?m=suppliers', 'suppliers'));
    }
    $DC = doc_stats(); $it = &$P['mutu']['items'];
    ipd_add($it, ipd_ind('Dokumen lewat jadwal tinjau', (string)$DC['overdue'], $DC['due'] . ' tinjau ≤ 30 hari · ' . $DC['pending'] . ' revisi menunggu', ipd_t((int)$DC['overdue'], (int)$DC['due'] + (int)$DC['pending']), 'dokumen_daftar.php', 'dokumen_daftar'));
    if (sasaran_ready()) {
        $SD = sasaran_dash();
        ipd_add($it, ipd_ind('Sasaran HSE ' . $SD['year'], $SD['score'] === null ? '—' : $SD['score'] . '%', $SD['ok'] . ' dari ' . $SD['total'] . ' tercapai / dalam jalur', $SD['score'] === null ? 'gray' : ipd_t((int)$SD['gagal'], (int)$SD['act_late']), 'sasaran_capaian.php', 'sasaran_capaian'));
    }
});

// ------------------------------------------------------------------ LINGKUNGAN
$b3Now = 0.0;
ipd_try(function () use (&$P, $one, $ym, &$b3Now) {
    $it = &$P['env']['items'];
    $b3 = lb3_ready() ? (float)$one("SELECT COALESCE(SUM(weight_kg),0) FROM lb3_entries WHERE deleted_at IS NULL AND DATE_FORMAT(waste_date,'%Y-%m')=?", [$ym]) : 0.0;
    if ($b3 <= 0) $b3 = (float)$one("SELECT COALESCE(SUM(quantity),0) FROM waste WHERE deleted_at IS NULL AND category='B3' AND DATE_FORMAT(waste_date,'%Y-%m')=?", [$ym]);
    $b3Now = $b3;
    ipd_add($it, ipd_ind('Limbah B3 bulan ini', ipd_n($b3), 'kg / liter tercatat', 'gray', 'limbah.php', 'limbah'));
    if (lb3_ready()) {
        $L = lb3_stats();
        ipd_add($it, ipd_ind('B3 melewati batas simpan', (string)$L['over'], $L['near'] . ' mendekati batas', ipd_t((int)$L['over'], (int)$L['near']), 'limbah.php#batas', 'limbah'));
        $pb = (int)$L['permit_bad'] + (int)$L['permit_none'];
        ipd_add($it, ipd_ind('Izin pengelola limbah bermasalah', (string)$pb, $L['permit_soon'] . ' segera berakhir', ipd_t($pb, (int)$L['permit_soon']), 'limbah.php#izin', 'limbah'));
        $rl = (int)$L['rpt_late'] + (int)$L['rpt_missing'];
        ipd_add($it, ipd_ind('Laporan SIMPEL', (string)$rl, $rl ? 'terlambat / belum dibuat' : 'tidak ada tunggakan', ipd_t($rl), 'limbah_simpel.php', 'limbah'));
    }
    if (kim_ready()) {
        $K = kim_stats(); $sd = (int)$K['no_sds'] + (int)$K['sds_exp'];
        ipd_add($it, ipd_ind('Bahan kimia tanpa SDS / kedaluwarsa', (string)$sd, $K['sds_soon'] . ' segera kedaluwarsa', ipd_t($sd, (int)$K['sds_soon']), 'kimia.php#sds', 'kimia'));
        ipd_add($it, ipd_ind('Penyimpanan kimia tidak sesuai', (string)$K['conf_loc'], 'lokasi dengan bahan bertentangan', ipd_t((int)$K['conf_loc'], (int)$K['fac_bad']), 'kimia.php#konflik', 'kimia'));
    }
    $mt = (int)$one("SELECT COUNT(*) FROM env_monitoring WHERE deleted_at IS NULL"); $ok = (int)$one("SELECT COUNT(*) FROM env_monitoring WHERE deleted_at IS NULL AND result='Memenuhi'");
    $over = (int)$one("SELECT COUNT(*) FROM env_monitoring WHERE deleted_at IS NULL AND result='Melebihi'");
    ipd_add($it, ipd_ind('Monitoring lingkungan memenuhi', $mt ? round(100 * $ok / $mt) . '%' : '—', $over . ' melebihi baku mutu', $mt ? ipd_t($over) : 'gray', 'module.php?m=env_monitoring', 'env_monitoring'));
    if (izn_ready()) {
        $Z = izn_stats(); $ze = (int)$Z['expired'] + (int)$Z['soon'];
        ipd_add($it, ipd_ind('Izin & sertifikat perusahaan', (string)$ze, $Z['expired'] . ' kedaluwarsa · ' . $Z['soon'] . ' segera', ipd_t((int)$Z['expired'], (int)$Z['soon']), 'izin.php#perlu', 'izin'));
    }
});

// ------------------------------------------------------------------ K3
$lastLti = null; $safeDays = null; $trir = null; $trainPct = null;
ipd_try(function () use (&$P, $one, $ym, $yr, &$lastLti, &$safeDays, &$trir, &$trainPct) {
    $it = &$P['k3']['items'];
    $incM = (int)$one("SELECT COUNT(*) FROM incidents WHERE deleted_at IS NULL AND DATE_FORMAT(incident_date,'%Y-%m')=?", [$ym]);
    $ltiM = (int)$one("SELECT COUNT(*) FROM incidents WHERE deleted_at IS NULL AND " . k3_lti_sql() . " AND DATE_FORMAT(incident_date,'%Y-%m')=?", [$ym]);
    ipd_add($it, ipd_ind('Insiden bulan ini', (string)$incM, $ltiM . ' LTI', ipd_t($ltiM, $incM), 'module.php?m=incidents', 'incidents'));
    $lastLti = $one("SELECT MAX(incident_date) FROM incidents WHERE deleted_at IS NULL AND " . k3_lti_sql());
    $safeDays = $lastLti ? (int)floor((time() - strtotime($lastLti)) / 86400) : null;
    ipd_add($it, ipd_ind('Hari tanpa LTI', $safeDays === null ? '—' : ipd_n($safeDays), $lastLti ? 'sejak ' . fdate($lastLti) : 'belum ada LTI tercatat', 'gray', 'analytics.php', 'analytics'));
    $mh = (float)$one("SELECT COALESCE(SUM(man_hours),0) FROM manhours WHERE deleted_at IS NULL AND period LIKE ?", [$yr . '-%']);
    $rec = (int)$one("SELECT COUNT(*) FROM incidents WHERE deleted_at IS NULL AND " . k3_recordable_sql() . " AND YEAR(incident_date)=?", [$yr]);
    $trir = k3_rate($rec, $mh);
    ipd_add($it, ipd_ind('TRIR ' . $yr, $trir === null ? '—' : ipd_n($trir, 2), $mh > 0 ? ipd_n($mh) . ' jam kerja' : 'jam kerja belum diinput', 'gray', 'analytics.php', 'analytics'));
    $hr = (int)$one("SELECT COUNT(*) FROM hira WHERE deleted_at IS NULL AND " . hira_cur_level_sql() . " IN ('Tinggi','Ekstrem') AND status<>'Ditutup'");
    ipd_add($it, ipd_ind('Risiko tinggi / ekstrem aktif', (string)$hr, 'butuh pengendalian', ipd_t(0, $hr), 'module.php?m=hira', 'hira'));
    $tt = (int)$one("SELECT COUNT(*) FROM training_records WHERE deleted_at IS NULL");
    $to = (int)$one("SELECT COUNT(*) FROM training_records WHERE deleted_at IS NULL AND result='Lulus' AND (expiry_date IS NULL OR expiry_date>=CURDATE())");
    $trainPct = $tt ? (int)round(100 * $to / $tt) : null;
    ipd_add($it, ipd_ind('Kepatuhan pelatihan', $trainPct === null ? '—' : $trainPct . '%', ($tt - $to) . ' kedaluwarsa / belum lulus', $trainPct === null ? 'gray' : ($trainPct < 80 ? 'red' : ($trainPct < 95 ? 'amber' : 'green')), 'module.php?m=training_records', 'training_records'));
    if (pjk_ready()) {
        $J = pjk_stats(); $od = (int)$J['overdue'] + (int)$J['never'];
        ipd_add($it, ipd_ind('Uji pesawat & instalasi jatuh tempo', (string)$od, $J['unfit'] . ' hasil tidak layak · ' . $J['soon'] . ' segera', ipd_t($od + (int)$J['unfit'], (int)$J['soon']), 'pjk3.php#jadwal', 'pjk3'));
    }
    if (p2k3_ready()) {
        $K = p2k3_dash();
        ipd_add($it, ipd_ind('Bulan tanpa rapat P2K3 (12 bln)', (string)$K['miss'], $K['act_late'] . ' tindak lanjut terlambat', ipd_t((int)$K['miss'] + (int)$K['act_late']), 'p2k3.php', 'p2k3'));
    }
    $ppe = (int)$one("SELECT COUNT(*) FROM ppe_items WHERE deleted_at IS NULL AND stock<=min_stock");
    ipd_add($it, ipd_ind('APD stok menipis', (string)$ppe, 'item di bawah stok minimum', ipd_t(0, $ppe), 'module.php?m=ppe_items', 'ppe_items'));
});

// ------------------------------------------------------------------ TATA KELOLA
$RGS = null; $IS = null;
ipd_try(function () use (&$P, $one, &$RGS, &$IS) {
    $it = &$P['gov']['items'];
    $co = (int)$one("SELECT COUNT(*) FROM capa WHERE deleted_at IS NULL AND status<>'Selesai'");
    $cl = (int)$one("SELECT COUNT(*) FROM capa WHERE deleted_at IS NULL AND status<>'Selesai' AND due_date<CURDATE()");
    ipd_add($it, ipd_ind('CAPA terbuka', (string)$co, $cl . ' terlambat', ipd_t($cl, $co), 'module.php?m=capa', 'capa'));
    $fo = (int)$one("SELECT COUNT(*) FROM findings WHERE deleted_at IS NULL AND status<>'Selesai'");
    ipd_add($it, ipd_ind('Temuan audit terbuka', (string)$fo, 'belum ditutup', ipd_t(0, $fo), 'module.php?m=findings', 'findings'));
    if (rg_ready()) {
        $RGS = rg_stats();
        ipd_add($it, ipd_ind('Kepatuhan hukum terbukti', $RGS['pct_ok'] === null ? '—' : $RGS['pct_ok'] . '%', $RGS['ok'] . ' dari ' . $RGS['obl'] . ' kewajiban · ' . $RGS['overdue'] . ' evaluasi terlambat', $RGS['pct_ok'] === null ? 'gray' : ipd_t((int)$RGS['bad'] + (int)$RGS['actions_late'], (int)$RGS['overdue'] + (int)$RGS['partial'] + (int)$RGS['never']), 'regulasi.php', 'regulasi'));
    }
    if (moc_ensure_schema()) {
        $M = moc_stats();
        ipd_add($it, ipd_ind('MOC berjalan', (string)$M['open'], $M['high'] . ' risiko tinggi · ' . $M['temp_due'] . ' sementara lewat batas', ipd_t((int)$M['temp_due'] + (int)$M['tasks_late'], (int)$M['pending']), 'module.php?m=moc', 'moc'));
    }
    if (kont_ready()) {
        $T = kont_stats();
        ipd_add($it, ipd_ind('Kontraktor boleh bekerja', $T['ctr_ok'] . '/' . $T['ctr_total'], $T['ctr_block'] . ' ditangguhkan / belum prakualifikasi · ' . ((int)$T['onsite_v'] + (int)$T['onsite_w']) . ' di lokasi', ipd_t((int)$T['ctr_block'] + (int)$T['docs_bad'] + (int)$T['cert_bad'], (int)$T['docs_soon'] + (int)$T['cert_soon']), 'module.php?m=contractors', 'contractors'));
    }
    if (csms_ready()) {
        $C = csms_stats();
        if ($C['active'] || $C['viol_open'])
            ipd_add($it, ipd_ind('Sanksi kontraktor aktif', (string)$C['viol_open'], $C['perf_late'] . ' evaluasi kinerja terlambat', ipd_t((int)$C['viol_open'], (int)$C['perf_late']), 'module.php?m=contractor_violations', 'contractor_violations'));
    }
    if (pdp_ensure_schema()) {
        $D = pdp_stats();
        ipd_add($it, ipd_ind('Kebocoran data terbuka', (string)$D['breach_open'], $D['breach_overdue'] . ' lewat batas 3x24 jam', ipd_t((int)$D['breach_overdue'], (int)$D['breach_open']), 'module.php?m=pdp_breaches', 'pdp_breaches'));
    }
    if (insp_ready()) $IS = insp_stats();
});

// ------------------------------------------------------------------ kepatuhan terukur (batang)
$bars = [];
ipd_try(function () use (&$bars, $one, $trainPct, $RGS, $IS) {
    $pct = fn(int $a, int $b): ?int => $b ? (int)round(100 * $a / $b) : null;
    $add = function (string $label, ?int $v, string $key) use (&$bars) { if ($v !== null && menu_can($key)) $bars[$label] = $v; };
    $add('Monitoring lingkungan memenuhi', $pct((int)$one("SELECT COUNT(*) FROM env_monitoring WHERE deleted_at IS NULL AND result='Memenuhi'"), (int)$one("SELECT COUNT(*) FROM env_monitoring WHERE deleted_at IS NULL")), 'env_monitoring');
    $add('Paparan kerja memenuhi NAB', $pct((int)$one("SELECT COUNT(*) FROM exposure WHERE deleted_at IS NULL AND result='Memenuhi'"), (int)$one("SELECT COUNT(*) FROM exposure WHERE deleted_at IS NULL")), 'exposure');
    $add('Sertifikasi pelatihan berlaku', $trainPct, 'training_records');
    $add('Kepatuhan hukum terbukti', $RGS && $RGS['pct_ok'] !== null ? (int)$RGS['pct_ok'] : null, 'regulasi');
    $add('Kepatuhan inspeksi aset', $IS ? (int)$IS['compliance'] : null, 'asset_insp');
});

// ------------------------------------------------------------------ tren 6 bulan
$labels = []; $incT = []; $ltiT = []; $ncrT = []; $cmpT = []; $b3T = [];
$mutuOk = false; ipd_try(function () use (&$mutuOk) { $mutuOk = mutu_ensure_schema(); });
ipd_try(function () use ($one, &$labels, &$incT, &$ltiT, &$ncrT, &$cmpT, &$b3T, &$mutuOk) {
    for ($i = 5; $i >= 0; $i--) {
        $t = strtotime("first day of -$i month"); $k = date('Y-m', $t); $labels[] = BULAN[(int)date('n', $t)];
        $incT[] = (int)$one("SELECT COUNT(*) FROM incidents WHERE deleted_at IS NULL AND DATE_FORMAT(incident_date,'%Y-%m')=?", [$k]);
        $ltiT[] = (int)$one("SELECT COUNT(*) FROM incidents WHERE deleted_at IS NULL AND " . k3_lti_sql() . " AND DATE_FORMAT(incident_date,'%Y-%m')=?", [$k]);
        $ncrT[] = $mutuOk ? (int)$one("SELECT COUNT(*) FROM ncr WHERE deleted_at IS NULL AND DATE_FORMAT(ncr_date,'%Y-%m')=?", [$k]) : 0;
        $cmpT[] = $mutuOk ? (int)$one("SELECT COUNT(*) FROM complaints WHERE deleted_at IS NULL AND DATE_FORMAT(received_date,'%Y-%m')=?", [$k]) : 0;
        $b = lb3_ready() ? (float)$one("SELECT COALESCE(SUM(weight_kg),0) FROM lb3_entries WHERE deleted_at IS NULL AND DATE_FORMAT(waste_date,'%Y-%m')=?", [$k]) : 0.0;
        $b3T[] = $b > 0 ? $b : (float)$one("SELECT COALESCE(SUM(quantity),0) FROM waste WHERE deleted_at IS NULL AND category='B3' AND DATE_FORMAT(waste_date,'%Y-%m')=?", [$k]);
    }
});

$rem = []; ipd_try(function () use (&$rem) { $rem = reminders(10); });
$tot = ['red' => 0, 'amber' => 0];
foreach ($P as $p) { [$tn, , $r, $a] = ipd_status($p['items']); $tot['red'] += $r; $tot['amber'] += $a; }
$badgeCls = ['red' => 'b-red', 'amber' => 'b-amber', 'green' => 'b-green', 'gray' => 'b-gray'];

layout_top('Dashboard Terpadu', 'dashboard_terpadu');
?>
<style>
.ipd-sum{display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:14px;margin-bottom:16px}
.ipd-sum a{display:block;background:#fff;border:1px solid var(--line);border-top:4px solid #94a3b8;border-radius:12px;padding:14px 16px;color:inherit;text-decoration:none}
.ipd-sum a.s-red{border-top-color:#dc2626}.ipd-sum a.s-amber{border-top-color:#c98324}.ipd-sum a.s-green{border-top-color:#16a34a}
.ipd-sum small{display:block;color:var(--mut);font-size:11px;letter-spacing:.08em;text-transform:uppercase}
.ipd-sum b{display:block;font-size:18px;margin:2px 0 6px}
.ipd-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,520px),1fr));gap:16px;margin-bottom:16px}
.ipd-h{display:flex;justify-content:space-between;align-items:flex-start;gap:10px;margin-bottom:12px}
.ipd-h h3{margin:0}.ipd-h p{margin:2px 0 0}
.ipd-i-wrap{display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:10px}
.ipd-i{display:flex;flex-direction:column;gap:2px;background:#f5f8f7;border-left:4px solid #94a3b8;border-radius:8px;padding:10px 12px;color:inherit;text-decoration:none;min-height:44px}
.ipd-i:hover{background:#edf3f1}
.ipd-i.t-red{border-left-color:#dc2626}.ipd-i.t-amber{border-left-color:#c98324}.ipd-i.t-green{border-left-color:#16a34a}
.ipd-i span{font-size:12px;color:var(--mut)}.ipd-i b{font-size:24px;font-weight:600;letter-spacing:-.02em}.ipd-i small{font-size:11.5px;color:var(--mut)}
.ipd-i.t-red small{color:#a32a22}.ipd-i.t-amber small{color:#8a5a0b}
.ipd-note{font-size:12px;color:var(--mut);margin:0 0 16px}
@media print{.ipd-i{break-inside:avoid}.ipd-grid{display:block}.ipd-grid>section{break-inside:avoid;margin-bottom:12px}}
</style>
<div class="page-head">
  <div><p class="mono eyebrow"><?= e(strtoupper(HARI[(int)date('w')] . ', ' . date('d') . ' ' . BULAN_PANJANG[(int)date('n')] . ' ' . date('Y'))) ?></p>
    <h1>Dashboard Terpadu</h1>
    <p class="muted">Mutu · Lingkungan · K3 · Tata Kelola <?= e(brand_company()) ?> dalam satu layar. Merah = perlu tindakan, kuning = perhatian.</p></div>
  <div class="head-acts"><a class="btn" href="index.php"><?= icon('grid', 15) ?> Dashboard Operasional</a><?php if (menu_can('bukti_audit')): ?><a class="btn" href="bukti_audit.php"><?= icon('shieldcheck', 15) ?> Bukti Audit</a><?php endif ?><button class="btn" type="button" onclick="window.print()"><?= icon('printer', 15) ?> Cetak</button></div>
</div>

<div class="ipd-sum">
  <?php foreach ($P as $k => $p): [$tn, $lb, $r, $a] = ipd_status($p['items']); ?>
    <a href="#p-<?= e($k) ?>" class="s-<?= $tn ?>"><small><?= e($p['std']) ?></small><b><?= e($p['title']) ?></b>
      <span class="badge <?= $badgeCls[$tn] ?>"><?= e($lb) ?></span>
      <?php if ($r || $a): ?><span class="muted" style="font-size:12px;margin-left:6px"><?= $r ? $r . ' merah' : '' ?><?= ($r && $a) ? ' · ' : '' ?><?= $a ? $a . ' kuning' : '' ?></span><?php endif ?></a>
  <?php endforeach ?>
</div>

<div class="ipd-grid">
  <?php foreach ($P as $k => $p): [$tn, $lb] = ipd_status($p['items']); ?>
    <section class="card pad" id="p-<?= e($k) ?>">
      <div class="ipd-h"><div><p class="mono eyebrow"><?= e(strtoupper($p['std'])) ?></p><h3><?= e($p['title']) ?></h3></div><span class="badge <?= $badgeCls[$tn] ?>"><?= e($lb) ?></span></div>
      <?php if (!$p['items']): ?><p class="muted">Belum ada indikator yang dapat ditampilkan (modul belum aktif atau menunya belum diberikan ke akun Anda).</p>
      <?php else: ?><div class="ipd-i-wrap">
        <?php foreach ($p['items'] as $i): ?>
          <a class="ipd-i t-<?= e($i['tone']) ?>" href="<?= e($i['href']) ?>"><span><?= e($i['label']) ?></span><b><?= e($i['value']) ?></b><small><?= e($i['sub']) ?></small></a>
        <?php endforeach ?></div><?php endif ?>
    </section>
  <?php endforeach ?>
</div>
<p class="ipd-note">Ambang warna: merah bila ada item terlambat / kedaluwarsa / tidak layak; kuning bila ada item terbuka atau segera jatuh tempo; kepatuhan pelatihan merah &lt; 80% dan kuning &lt; 95%. Angka netral (abu-abu) hanya informasi. Hanya indikator dari menu yang boleh dibuka akun Anda yang tampil.</p>

<div class="g2">
  <section class="card pad"><div class="row-h"><div><p class="mono eyebrow">PRIORITAS</p><h3>Jatuh tempo &amp; perlu tindakan</h3></div><a class="lnk" href="index.php#pengingat">Semua <?= icon('arrow', 13) ?></a></div>
    <?php foreach ($rem as $r): ?>
      <a class="li" href="<?= e($r['href']) ?>"><i class="dot b-<?= e($r['lvl']) ?>"></i><div class="li-m"><b><?= e($r['title']) ?></b><small><?= e($r['sub']) ?></small></div><span class="mono dt"><?= $r['date'] ? e(fdate($r['date'])) : '' ?></span></a>
    <?php endforeach; if (!$rem) echo '<p class="muted">Tidak ada pengingat. Semua aman.</p>'; ?></section>
  <section class="card pad"><p class="mono eyebrow">KEPATUHAN TERUKUR</p><h3>Persentase memenuhi syarat</h3>
    <?= $bars ? chart_hbars($bars, '#0f766e', '%') : '<p class="muted">Belum ada data kepatuhan yang dapat dihitung.</p>' ?></section>
</div>

<div class="g3" style="margin-top:16px">
  <?php if (menu_can('incidents')): ?><section class="card pad"><p class="mono eyebrow">K3</p><h3>Insiden &amp; LTI, 6 bulan</h3>
    <div class="legend inline"><span><i style="background:#0f766e"></i>Total</span><span><i style="background:#dc2626"></i>LTI</span></div>
    <?= ipd_chart(chart_area($labels, ['Total' => $incT, 'LTI' => $ltiT], ['#0f766e', '#dc2626']), 1) ?></section><?php endif ?>
  <?php if ($mutuOk && (menu_can('ncr') || menu_can('complaints'))): ?><section class="card pad"><p class="mono eyebrow">MUTU</p><h3>NCR &amp; keluhan baru, 6 bulan</h3>
    <div class="legend inline"><span><i style="background:#1780a8"></i>NCR</span><span><i style="background:#c98324"></i>Keluhan</span></div>
    <?= ipd_chart(chart_area($labels, ['NCR' => $ncrT, 'Keluhan' => $cmpT], ['#1780a8', '#c98324']), 2) ?></section><?php endif ?>
  <?php if (menu_can('limbah')): ?><section class="card pad"><p class="mono eyebrow">LINGKUNGAN</p><h3>Limbah B3, 6 bulan (kg / liter)</h3>
    <?= ipd_chart(chart_area($labels, ['Limbah B3' => $b3T], ['#16a34a']), 3) ?></section><?php endif ?>
</div>
<?php layout_bottom();
