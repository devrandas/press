<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/hooks.php';
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/laporan.php';
require_login();
menu_require('sasaran_capaian');   // Akses Menu User
if (!sasaran_ready()) {
    http_response_code(500);
    exit('<h3>Pembaruan database diperlukan</h3><p>Modul Sasaran &amp; Tinjauan Manajemen membutuhkan tabel baru. Aplikasi tidak dapat membuatnya otomatis (user MySQL tanpa hak CREATE). Jalankan <code>migrate_sasaran.sql</code> di phpMyAdmin, lalu muat ulang halaman ini.</p>');
}

$yr = (int)($_GET['y'] ?? date('Y'));
if ($yr < 2000 || $yr > 2100) $yr = (int)date('Y');
$canW = can_write();

// ---------- POST: paket sasaran awal / salin dari tahun sebelumnya
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (!$canW) { http_response_code(403); exit('Akses ditolak'); }
    $do = (string)($_POST['do'] ?? '');
    try {
        if ($do === 'seed') {
            $n = sasaran_seed($yr);
            flash($n ? $n . ' sasaran contoh dibuat untuk ' . $yr . '. Sesuaikan target dengan kebijakan perusahaan, lalu isi penanggung jawab dan program.' : 'Semua sasaran dalam paket awal sudah ada untuk tahun ini.', $n ? 'ok' : 'red');
        } elseif ($do === 'copy') {
            $n = sasaran_copy_year($yr - 1, $yr);
            flash($n ? $n . ' sasaran disalin dari tahun ' . ($yr - 1) . '. Tinjau ulang targetnya.' : 'Tidak ada sasaran baru untuk disalin (sudah ada, atau tahun ' . ($yr - 1) . ' kosong).', $n ? 'ok' : 'red');
        }
        unset($_SESSION['_sasaran_dash']);
    } catch (Throwable $e) {
        error_log('QHSES sasaran_capaian: ' . $e->getMessage());
        flash('Gagal menyimpan: ' . (APP_DEBUG ? $e->getMessage() : 'terjadi kesalahan database.'), 'red');
    }
    header('Location: sasaran_capaian.php?y=' . $yr); exit;
}

$sc = sasaran_scorecard($yr);
$sum = $sc['summary'];

// ---------- ekspor CSV
if (isset($_GET['csv'])) {
    audit_log('export', 'objectives', null, null, 'Ekspor CSV capaian sasaran ' . $yr . ' (' . count($sc['rows']) . ' sasaran)');
    $cell = fn($v) => (is_string($v) && preg_match('/^[=+\-@\t\r]/', $v)) ? "'" . $v : $v;
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="capaian-sasaran-' . $yr . '.csv"');
    $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF");
    fputcsv($o, ['Kode', 'Kategori', 'Sasaran', 'Standar', 'Penanggung Jawab', 'Arah', 'Target', 'Capaian', 'Tahun Lalu', 'Satuan', 'Status', 'Progres (%)', 'Sumber', 'Data s.d.']);
    foreach ($sc['rows'] as $r)
        fputcsv($o, array_map($cell, [$r['code'], $r['category'], $r['title'], $r['standard'], $r['owner'], $r['dir'] === 'low' ? 'Lebih rendah lebih baik' : 'Lebih tinggi lebih baik',
            $r['target'], $r['actual'], $r['prior'], $r['unit'], $r['status'], $r['pct'], $r['source'], $sc['asOf']]));
    fclose($o); exit;
}

$hasPrev = false;
if ($canW && !$sc['rows']) { $s = db()->prepare("SELECT COUNT(*) FROM objectives WHERE deleted_at IS NULL AND obj_year = ?"); $s->execute([$yr - 1]); $hasPrev = (int)$s->fetchColumn() > 0; }
$fl = null;
layout_top('Papan Capaian Sasaran', 'sasaran_capaian');
$fl = flash();
if ($fl): ?><div class="alert <?= $fl[1] === 'ok' ? 'green' : 'red' ?>"><?= e($fl[0]) ?></div><?php endif ?>
<div class="print-only print-head">
  <div class="ph-brand"><?= brand_logo_html('ph') ?><div><b><?= e(mb_strtoupper(brand_company())) ?></b><span><?= e(brand()['system']) ?></span></div></div>
  <div class="ph-title"><span>PAPAN CAPAIAN SASARAN HSE</span><b><?= $yr ?> · data s.d. <?= e(fdate($sc['asOf'])) ?></b></div>
</div>
<div class="page-head">
  <div><p class="mono eyebrow">SASARAN &amp; TINJAUAN MANAJEMEN</p><h1>Papan Capaian Sasaran <?= $yr ?></h1>
    <p class="muted">Target tahunan HSE dibandingkan dengan capaian yang dihitung otomatis dari data modul lain (insiden, CAPA, audit, mutu, kontraktor, dll.) atau dari capaian manual.</p></div>
  <div class="head-acts">
    <form method="get"><select name="y" onchange="this.form.submit()" class="sel"><?php for ($y = (int)date('Y') + 1; $y >= (int)date('Y') - 5; $y--): ?><option <?= $y === $yr ? 'selected' : '' ?>><?= $y ?></option><?php endfor ?></select></form>
    <?php if ($canW): ?><a class="btn" href="module.php?m=objectives&a=new"><?= icon('plus', 15) ?> Tambah Sasaran</a><?php endif ?>
    <a class="btn" href="sasaran_capaian.php?y=<?= $yr ?>&csv=1"><?= icon('download', 15) ?> CSV</a>
    <button type="button" class="btn" onclick="window.print()"><?= icon('printer', 15) ?> Cetak</button>
    <a class="btn primary" href="laporan_direksi.php?y=<?= $yr ?>"><?= icon('file', 15) ?> Laporan Direksi</a>
  </div>
</div>

<?php if (!$sc['rows']): ?>
<div class="card pad rp-empty">
  <h3>Belum ada sasaran untuk <?= $yr ?></h3>
  <p class="muted">Sasaran HSE ditetapkan tiap tahun (ISO 45001 / 14001 / 9001 klausul 6.2). Anda dapat memulai dari paket sasaran lazim yang capaiannya langsung terhitung dari data yang sudah terkumpul, lalu menyesuaikan targetnya.</p>
  <?php if ($canW): ?>
  <div class="head-acts" style="justify-content:flex-start">
    <form method="post"><input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="seed"><button class="btn primary"><?= icon('target', 15) ?> Buat paket sasaran awal <?= $yr ?></button></form>
    <?php if ($hasPrev): ?><form method="post"><input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="copy"><button class="btn"><?= icon('copy', 15) ?> Salin dari <?= $yr - 1 ?></button></form><?php endif ?>
    <a class="btn" href="module.php?m=objectives&a=new">Tambah sasaran sendiri</a>
  </div>
  <p class="muted" style="margin-top:10px;font-size:12px">Target pada paket awal hanyalah contoh. Wajib disesuaikan dengan kebijakan dan sasaran perusahaan Anda.</p>
  <?php else: ?><p class="muted">Minta Admin / HSE Manager / Supervisor untuk menetapkan sasaran.</p><?php endif ?>
</div>
<?php else: ?>
<div class="kpis">
  <div class="kpi"><span class="ki teal"><?= icon('target', 20) ?></span><p>Skor Pencapaian</p><div><b><?= $sum['score'] === null ? '—' : $sum['score'] . '%' ?></b><small><?= $sum['tercapai'] + $sum['jalur'] ?> dari <?= $sum['total'] - $sum['nodata'] ?> tercapai / dalam jalur</small></div></div>
  <div class="kpi"><span class="ki blue"><?= icon('check', 20) ?></span><p>Tercapai · Dalam Jalur</p><div><b><?= $sum['tercapai'] ?> · <?= $sum['jalur'] ?></b><small>sasaran</small></div></div>
  <div class="kpi"><span class="ki amber"><?= icon('alert', 20) ?></span><p>Perlu Perhatian</p><div><b><?= $sum['perhatian'] ?></b><small>mendekati batas target</small></div></div>
  <div class="kpi"><span class="ki red"><?= icon('shieldx', 20) ?></span><p>Tidak Tercapai</p><div><b><?= $sum['gagal'] ?></b><small class="<?= $sum['gagal'] ? 'red' : '' ?>"><?= $sum['nodata'] ?> belum ada data</small></div></div>
</div>
<p class="muted rp-note">Dievaluasi kumulatif 1 Januari s.d. <?= e(fdate($sc['asOf'])) ?>. <b>Dalam Jalur</b> = memenuhi target tetapi tahun belum berakhir (belum final), atau jumlah kumulatif sesuai prorata waktu. Indikator "kondisi saat ini" hanya terhitung untuk tahun berjalan.</p>
<div class="card">
  <div class="tbl-wrap"><table class="tbl sc-tbl"><thead><tr><th>Sasaran</th><th>PJ</th><th class="r">Target</th><th class="r">Capaian</th><th class="r">Tahun lalu</th><th>Status</th><th style="width:130px">Progres</th><th>Sumber</th></tr></thead><tbody>
  <?php $cat = null; foreach ($sc['rows'] as $r): if ($r['category'] !== $cat) { $cat = $r['category']; echo '<tr class="sc-cat"><td colspan="8">' . e($cat) . '</td></tr>'; } $tone = LAP_TONE_CLASS[$r['status']] ?? 'gray'; ?>
    <tr><td><a class="lnk" href="sasaran_view.php?id=<?= (int)$r['id'] ?>"><?= e($r['title']) ?></a><small class="muted"><span class="mono"><?= e($r['code']) ?></span> · <?= e($r['standard'] ?: '—') ?></small></td>
      <td><?= e($r['owner'] ?: '—') ?></td><td class="r"><?= e(lap_target($r)) ?></td><td class="r"><b><?= e(lap_value($r['actual'], $r)) ?></b></td><td class="r muted"><?= e(lap_value($r['prior'], $r)) ?></td>
      <td><?= badge($r['status']) ?></td><td><div class="sc-bar"><u class="t-<?= e($tone) ?>" style="width:<?= (int)($r['pct'] ?? 0) ?>%"></u></div></td>
      <td class="muted"><?= e($r['source']) ?><?= $r['period'] ? '<small>per ' . e(substr($r['period'], 5, 2) . '/' . substr($r['period'], 0, 4)) . '</small>' : '' ?></td></tr>
  <?php endforeach ?></tbody></table></div>
</div>
<?php if ($canW): ?>
<form method="post" class="no-print" style="margin-top:12px;display:flex;gap:10px;flex-wrap:wrap"><input type="hidden" name="_csrf" value="<?= csrf() ?>">
  <button class="btn" name="do" value="seed" title="Menambahkan sasaran lazim yang belum ada"><?= icon('plus', 15) ?> Lengkapi dari paket sasaran awal</button>
  <button class="btn" name="do" value="copy" title="Menyalin sasaran tahun sebelumnya yang belum ada di tahun ini"><?= icon('copy', 15) ?> Salin dari <?= $yr - 1 ?></button>
</form>
<?php endif ?>
<?php endif ?>
<?php layout_bottom();
