<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';
require_login();
menu_require('dokumen_daftar');   // Akses Menu User

// Daftar Induk Dokumen: semua dokumen terkendali beserta revisi, persetujuan, dan jadwal tinjau ulang. Cetak A4 atau ekspor CSV.
$canW = doc_can_write();
$type = (string)($_GET['type'] ?? ''); $std = (string)($_GET['std'] ?? ''); $dept = (int)($_GET['dept'] ?? 0); $stat = (string)($_GET['status'] ?? '');
$q = trim((string)($_GET['q'] ?? ''));

$w = ['d.deleted_at IS NULL']; $p = [];
if (!$canW) $w[] = "d.status = 'Berlaku'";                  // pengguna lain hanya melihat dokumen yang boleh dipakai
if ($type !== '' && in_array($type, DOC_TYPES, true)) { $w[] = 'd.doc_type = ?'; $p[] = $type; }
if ($std !== '' && in_array($std, DOC_STANDARDS, true)) { $w[] = 'd.standard = ?'; $p[] = $std; }
if ($dept > 0) { $w[] = 'd.department_id = ?'; $p[] = $dept; }
if ($q !== '') { $w[] = '(d.doc_no LIKE ? OR d.title LIKE ?)'; $p[] = "%$q%"; $p[] = "%$q%"; }
if ($stat === 'Perlu Ditinjau') $w[] = "d.status = 'Berlaku' AND d.review_date < CURDATE()";
elseif ($stat === 'Berlaku') $w[] = "d.status = 'Berlaku' AND (d.review_date IS NULL OR d.review_date >= CURDATE())";
elseif (in_array($stat, ['Draft', 'Dalam Review', 'Usang'], true)) { $w[] = 'd.status = ?'; $p[] = $stat; }
elseif ($stat === '' && $canW) $w[] = "d.status <> 'Usang'";   // bawaan: dokumen usang disembunyikan
$s = db()->prepare("SELECT d.*, dp.name AS dept_name, e.name AS owner_name FROM documents d
    LEFT JOIN departments dp ON dp.id = d.department_id AND dp.deleted_at IS NULL LEFT JOIN employees e ON e.id = d.owner_id AND e.deleted_at IS NULL
    WHERE " . implode(' AND ', $w) . " ORDER BY FIELD(d.doc_type,'" . implode("','", DOC_TYPES) . "'), d.doc_no");
$s->execute($p);
$rows = $s->fetchAll();

if (isset($_GET['csv'])) {
    audit_log('export', 'documents', null, null, 'Ekspor CSV Daftar Induk Dokumen (' . count($rows) . ' dokumen)');
    $cell = fn($v) => (is_string($v) && preg_match('/^[=+\-@\t\r]/', $v)) ? "'" . $v : $v;   // cegah injeksi rumus di Excel
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="daftar-induk-dokumen-' . date('Ymd') . '.csv"');
    $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF");
    fputcsv($o, ['No', 'Nomor Dokumen', 'Judul', 'Jenis', 'Standar', 'Departemen', 'Pemilik', 'Revisi', 'Berlaku Sejak', 'Disetujui Oleh', 'Tgl Persetujuan', 'Tinjau Ulang', 'Status']);
    foreach ($rows as $i => $r)
        fputcsv($o, array_map($cell, [$i + 1, $r['doc_no'], $r['title'], $r['doc_type'], $r['standard'], $r['dept_name'], $r['owner_name'], $r['rev_no'] === null ? '' : doc_rev_label($r['rev_no']),
            $r['effective_date'], $r['approved_by'], $r['approved_date'], $r['review_date'], doc_status($r)]));
    fclose($o); exit;
}

$depts = db()->query('SELECT id, name FROM departments WHERE deleted_at IS NULL ORDER BY name')->fetchAll();
$qs = fn(array $x = []) => http_build_query(array_filter(['type' => $type, 'std' => $std, 'dept' => $dept ?: '', 'status' => $stat, 'q' => $q] + $x, fn($v) => $v !== '' && $v !== null));
layout_top('Daftar Induk Dokumen', 'dokumen_daftar');
?>
<style>@media print{@page{size:A4 landscape;margin:10mm}.dd-filter{display:none!important}.dd-tbl{font-size:9px}}</style>
<div class="print-only print-head">
  <div class="ph-brand"><?= brand_logo_html('ph') ?><div><b><?= e(mb_strtoupper(brand_company())) ?></b><span><?= e(brand()['system']) ?></span></div></div>
  <div class="ph-title"><span>DAFTAR INDUK DOKUMEN</span><b>Per <?= e(fdate(date('Y-m-d'))) ?></b></div>
</div>
<div class="page-head">
  <div><p class="mono eyebrow">PENGENDALIAN DOKUMEN</p><h1>Daftar Induk Dokumen</h1><p class="muted"><?= count($rows) ?> dokumen<?= $canW ? '' : ' berlaku' ?> · SOP, instruksi kerja, dan form beserta revisi, persetujuan, dan jadwal tinjau ulang.</p></div>
  <div class="head-acts">
    <a class="btn" href="module.php?m=documents"><?= icon('back', 15) ?> Pengendalian Dokumen</a>
    <a class="btn" href="dokumen_daftar.php?<?= e($qs(['csv' => 1])) ?>"><?= icon('download', 15) ?> Ekspor CSV</a>
    <button type="button" class="btn primary" onclick="window.print()"><?= icon('printer', 15) ?> Cetak</button>
  </div>
</div>
<div class="card dd-filter">
  <form class="toolbar" method="get" style="flex-wrap:wrap;gap:10px">
    <div class="search"><?= icon('search', 16) ?><input type="search" name="q" value="<?= e($q) ?>" placeholder="Cari nomor atau judul…"></div>
    <select name="type"><option value="">Semua jenis</option><?php foreach (DOC_TYPES as $t): ?><option<?= $type === $t ? ' selected' : '' ?>><?= e($t) ?></option><?php endforeach ?></select>
    <select name="std"><option value="">Semua standar</option><?php foreach (DOC_STANDARDS as $t): ?><option<?= $std === $t ? ' selected' : '' ?>><?= e($t) ?></option><?php endforeach ?></select>
    <select name="dept"><option value="">Semua departemen</option><?php foreach ($depts as $dp): ?><option value="<?= (int)$dp['id'] ?>"<?= $dept === (int)$dp['id'] ? ' selected' : '' ?>><?= e($dp['name']) ?></option><?php endforeach ?></select>
    <?php if ($canW): ?><select name="status"><option value="">Semua kecuali Usang</option><?php foreach (['Berlaku', 'Perlu Ditinjau', 'Dalam Review', 'Draft', 'Usang'] as $t): ?><option<?= $stat === $t ? ' selected' : '' ?>><?= e($t) ?></option><?php endforeach ?></select><?php endif ?>
    <button class="btn">Terapkan</button>
  </form>
</div>
<div class="card">
  <div class="tbl-wrap"><table class="tbl dd-tbl"><thead><tr><th>No</th><th>Nomor</th><th>Judul</th><th>Jenis</th><th>Departemen</th><th>Rev.</th><th>Berlaku sejak</th><th>Disetujui oleh</th><th>Tinjau ulang</th><th>Status</th></tr></thead><tbody>
  <?php if (!$rows): ?><tr><td colspan="10" class="empty">Belum ada dokumen yang cocok.</td></tr><?php endif ?>
  <?php foreach ($rows as $i => $r): $st = doc_status($r); ?>
    <tr><td class="muted"><?= $i + 1 ?></td>
      <td><a class="lnk mono" href="dokumen_view.php?id=<?= (int)$r['id'] ?>"><?= e($r['doc_no']) ?></a></td>
      <td><?= e($r['title']) ?></td><td><?= e($r['doc_type'] ?: '—') ?></td><td><?= e($r['dept_name'] ?: '—') ?></td>
      <td><b><?= e(doc_rev_label($r['rev_no'])) ?></b></td><td><?= e(fdate($r['effective_date'])) ?></td>
      <td><?= $r['approved_by'] ? e($r['approved_by']) . '<br><small class="muted">' . e(fdate($r['approved_date'])) . '</small>' : '—' ?></td>
      <td><?= e(fdate($r['review_date'])) ?></td><td><?= badge($st) ?></td></tr>
  <?php endforeach ?></tbody></table></div>
</div>
<?php layout_bottom();
