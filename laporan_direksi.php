<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/hooks.php';
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/laporan.php';
require_login();
menu_require('laporan_direksi');   // Akses Menu User
if (!sasaran_ready()) { http_response_code(500); exit('Tabel modul Sasaran belum ada. Jalankan migrate_sasaran.sql.'); }

// Laporan Direksi: dari satu tinjauan manajemen (?review=ID, snapshot beku bila sudah dilaksanakan) atau pratinjau satu tahun (?y=2026, data langsung)
$rid = (int)($_GET['review'] ?? 0); $rev = null; $actions = []; $integrity = null;
if ($rid) {
    $s = db()->prepare('SELECT m.*, e.name AS chair_name FROM management_reviews m LEFT JOIN employees e ON e.id = m.chair_id AND e.deleted_at IS NULL WHERE m.id = ? AND m.deleted_at IS NULL');
    $s->execute([$rid]); $rev = $s->fetch();
    if (!$rev) { http_response_code(404); exit('Tinjauan tidak ditemukan.'); }
    $actions = tm_actions($rid);
    $pkg = tm_package_for($rev);
    $integrity = tm_integrity($rev);
    $yr = (int)$rev['review_year'];
} else {
    $yr = (int)($_GET['y'] ?? date('Y'));
    if ($yr < 2000 || $yr > 2100) $yr = (int)date('Y');
    $pkg = tm_package($yr, $yr . '-01-01', $yr . '-12-31', null);
}
$reviews = db()->query("SELECT id, code, title, status FROM management_reviews WHERE deleted_at IS NULL ORDER BY COALESCE(review_date, period_end) DESC, id DESC LIMIT 30")->fetchAll();
$pdfUrl = $rev ? 'laporan_direksi_pdf.php?review=' . (int)$rev['id'] : 'laporan_direksi_pdf.php?y=' . $yr;

layout_top('Laporan Direksi', 'laporan_direksi');
?>
<div class="print-only print-head">
  <div class="ph-brand"><?= brand_logo_html('ph') ?><div><b><?= e(mb_strtoupper(brand_company())) ?></b><span><?= e(brand()['system']) ?></span></div></div>
  <div class="ph-title"><span>LAPORAN DIREKSI · HSE &amp; TINJAUAN MANAJEMEN</span><b><?= $rev ? e($rev['code']) : $yr ?></b></div>
</div>
<div class="page-head no-print">
  <div><p class="mono eyebrow">SASARAN &amp; TINJAUAN MANAJEMEN</p><h1>Laporan Direksi</h1>
    <p class="muted">Data yang sudah terkumpul di seluruh modul, dirangkum untuk dipresentasikan. <?= $rev && !empty($pkg['frozen']) ? 'Menampilkan data yang dibekukan saat tinjauan dilaksanakan.' : 'Pratinjau memakai data terkini.' ?></p></div>
  <div class="head-acts">
    <form method="get" class="month-form"><select name="review" class="sel" onchange="this.form.submit()"><option value="">Pratinjau tahun…</option><?php foreach ($reviews as $r): ?><option value="<?= (int)$r['id'] ?>"<?= $rev && (int)$rev['id'] === (int)$r['id'] ? ' selected' : '' ?>><?= e($r['code'] . ' · ' . mb_strimwidth($r['title'], 0, 34, '…') . ' (' . $r['status'] . ')') ?></option><?php endforeach ?></select></form>
    <?php if (!$rev): ?><form method="get"><select name="y" class="sel" onchange="this.form.submit()"><?php for ($y = (int)date('Y') + 1; $y >= (int)date('Y') - 5; $y--): ?><option <?= $y === $yr ? 'selected' : '' ?>><?= $y ?></option><?php endfor ?></select></form><?php endif ?>
    <?php if ($rev): ?><a class="btn" href="tinjauan_view.php?id=<?= (int)$rev['id'] ?>"><?= icon('back', 15) ?> Detail</a><?php endif ?>
    <button type="button" class="btn" id="pres-start"><?= icon('chart', 15) ?> Mode Presentasi</button>
    <button type="button" class="btn" onclick="window.print()"><?= icon('printer', 15) ?> Cetak</button>
    <a class="btn primary" href="<?= e($pdfUrl) ?>"><?= icon('download', 15) ?> Unduh PDF</a>
  </div>
</div>
<?php lap_render($pkg, $rev, $actions, $integrity); ?>
<div class="pres-bar no-print" id="pres-bar" hidden><button type="button" class="btn" id="pres-prev">‹</button><span id="pres-pos"></span><button type="button" class="btn" id="pres-next">›</button><button type="button" class="btn" id="pres-exit">Keluar (Esc)</button></div>
<p class="print-only print-foot">Dicetak oleh <?= e(user()['name']) ?> · <?= e(fdate(date('Y-m-d')) . ' ' . date('H.i')) ?> · <?= e(brand_company()) ?> · QHSES ERP</p>
<script src="assets/present.js"></script>
<?php layout_bottom();
