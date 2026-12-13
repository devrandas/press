<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/hooks.php';
require_once __DIR__ . '/includes/layout.php';
require_login();
menu_require('audits');   // Akses Menu User
if (!smk3_ready()) { http_response_code(500); exit('Tabel Audit SMK3 belum ada. Jalankan migrate_smk3.sql.'); }

$id = (int)($_GET['id'] ?? 0);
$audit = smk3_audit($id);
if (!$audit || !smk3_is_smk3_audit($audit)) { http_response_code(404); exit('Audit SMK3 tidak ditemukan.'); }
$sess = smk3_session($id, false) ?? ['level' => 'lanjutan', 'status' => 'Draft', 'finalized_at' => null, 'finalized_by' => null];
$level = (string)$sess['level']; $final = $sess['status'] === 'Final';
$items = smk3_items($id);
$score = smk3_score($level, $items); $T = $score['total']; $V = smk3_verdict($T);
$scope = smk3_scope($level);
$findings = smk3_findings_of($items);
$elData = smk3_data();
$na = []; $nc = [];
foreach ($scope as $no => $c) {
    $r = (string)($items[$no]['result'] ?? '');
    if ($r === 'Tidak Berlaku') $na[$no] = $c;
    elseif (in_array($r, SMK3_NC, true)) $nc[$no] = $c;
}
$mark = fn($r, $want) => $r === $want ? '√' : '';

layout_top('Laporan Audit SMK3', 'audits');
?>
<div class="print-only print-head">
  <div class="ph-brand"><?= brand_logo_html('ph') ?><div><b><?= e(mb_strtoupper(brand_company())) ?></b><span><?= e(brand()['system']) ?></span></div></div>
  <div class="ph-title"><span>LAPORAN AUDIT SMK3 · PP 50/2012</span><b><?= e($audit['code']) ?></b></div>
</div>
<div class="page-head">
  <div><p class="mono eyebrow">AUDIT SMK3 · FORMAT LAMPIRAN III PP 50/2012</p><h1>Laporan Audit SMK3</h1><p class="muted"><?= e($audit['code'] . ' · ' . $audit['title']) ?></p></div>
  <div class="head-acts">
    <a class="btn" href="audit_smk3.php?id=<?= $id ?>"><?= icon('back', 15) ?> Checklist</a>
    <button class="btn primary" type="button" onclick="window.print()"><?= icon('printer', 15) ?> Cetak / Simpan PDF</button>
  </div>
</div>
<?php if (!$final): ?><div class="alert amber-note no-print" style="margin-bottom:16px">Hasil masih <b>Draft</b>: angka dapat berubah. Finalkan di halaman checklist sebelum laporan diserahkan.</div><?php endif ?>

<section class="card pad"><h3 style="margin-top:0">1–5. Identitas audit</h3>
  <dl class="dl">
    <div><dt>Perusahaan</dt><dd><?= e(brand_company()) ?></dd></div>
    <div><dt>Judul / nomor</dt><dd><?= e($audit['title']) ?><small><?= e($audit['code']) ?></small></dd></div>
    <div><dt>Tingkat audit</dt><dd><?= e(SMK3_LEVELS[$level]['label']) ?><small><?= (int)SMK3_LEVELS[$level]['total'] ?> kriteria · <?= e($audit['audit_type'] ?: '—') ?></small></dd></div>
    <div><dt>Lingkup audit</dt><dd style="white-space:pre-wrap"><?= e($audit['scope'] ?: '—') ?></dd></div>
    <div><dt>Pelaksanaan</dt><dd><?= e(fdate($audit['audit_date'])) ?></dd></div>
    <div><dt>Tim auditor</dt><dd><?= e($audit['auditor'] ?: '—') ?></dd></div>
    <div><dt>Status hasil</dt><dd><?= $final ? 'Final' . ($sess['finalized_at'] ? '<small>' . e(fdate($sess['finalized_at'])) . ' · ' . e(smk3_user_name((int)$sess['finalized_by'])) . '</small>' : '') : 'Draft' ?></dd></div>
  </dl></section>

<section class="card pad" style="margin-top:16px"><h3 style="margin-top:0">6. Daftar kriteria audit dan pemenuhannya</h3>
  <div class="tbl-wrap"><table class="tbl sc-tbl"><thead><tr><th>No.</th><th>Kriteria</th><th>Tidak Berlaku</th><th>Sesuai</th><th>Minor</th><th>Mayor</th><th>Kritikal</th></tr></thead><tbody>
  <?php $n = 0; $cur = 0; foreach ($scope as $no => $c): $n++; $r = (string)($items[$no]['result'] ?? '');
      if ($c['el'] !== $cur): $cur = $c['el']; ?><tr class="sc-cat"><td colspan="7">Elemen <?= (int)$cur ?> · <?= e($elData[$cur]['name']) ?></td></tr><?php endif ?>
    <tr><td class="muted"><?= $n ?></td><td><span class="mono"><?= e($no) ?></span> <?= e($c['text']) ?><?= $r === '' ? ' <small class="muted">(belum dinilai)</small>' : '' ?></td>
      <td><?= $mark($r, 'Tidak Berlaku') ?></td><td><?= $mark($r, 'Sesuai') ?></td><td><?= $mark($r, 'Minor') ?></td><td><?= $mark($r, 'Mayor') ?></td><td><?= $mark($r, 'Kritikal') ?></td></tr>
  <?php endforeach ?></tbody></table></div></section>

<section class="card pad" style="margin-top:16px"><h3 style="margin-top:0">7. Penjelasan kriteria tidak berlaku</h3>
  <?php if (!$na): ?><p class="muted" style="margin:0">Tidak ada kriteria yang dinyatakan tidak berlaku.</p><?php else: ?>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Kriteria</th><th>Alasan</th></tr></thead><tbody>
  <?php foreach ($na as $no => $c): ?><tr><td class="mono"><?= e($no) ?></td><td style="white-space:pre-wrap"><?= e($items[$no]['evidence'] ?? '') ?></td></tr><?php endforeach ?></tbody></table></div><?php endif ?></section>

<section class="card pad" style="margin-top:16px"><h3 style="margin-top:0">8. Uraian temuan ketidaksesuaian</h3>
  <?php if (!$nc): ?><p class="muted" style="margin:0">Tidak ada ketidaksesuaian.</p><?php else: ?>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Kriteria</th><th>Kategori</th><th>Uraian temuan</th></tr></thead><tbody>
  <?php foreach ($nc as $no => $c): ?><tr><td class="mono"><?= e($no) ?></td><td><?= smk3_result_badge($items[$no]['result']) ?></td><td style="white-space:pre-wrap"><?= e($items[$no]['evidence'] ?? '') ?></td></tr><?php endforeach ?></tbody></table></div><?php endif ?></section>

<section class="card pad" style="margin-top:16px"><h3 style="margin-top:0">9. Tindak lanjut</h3>
  <?php $fu = array_filter($nc, fn($c) => !empty($items[$c['no']]['finding_id']) && isset($findings[(int)$items[$c['no']]['finding_id']])); ?>
  <?php if (!$fu): ?><p class="muted" style="margin:0">Belum ada temuan yang dibuat di modul Temuan Audit untuk ketidaksesuaian di atas.</p><?php else: ?>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Kriteria</th><th>Temuan</th><th>Klasifikasi</th><th>Target</th><th>Status</th></tr></thead><tbody>
  <?php foreach ($fu as $no => $c): $f = $findings[(int)$items[$no]['finding_id']]; ?><tr><td class="mono"><?= e($no) ?></td><td class="mono"><?= e($f['code']) ?></td><td><?= e($f['grade']) ?></td><td><?= e(fdate($f['due_date'])) ?></td><td><?= e($f['status']) ?></td></tr><?php endforeach ?></tbody></table></div><?php endif ?></section>

<section class="card pad" style="margin-top:16px"><h3 style="margin-top:0">10. Hasil audit</h3>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Elemen</th><th class="r">Kriteria</th><th class="r">Sesuai</th><th class="r">Tidak berlaku</th><th class="r">Minor</th><th class="r">Mayor</th><th class="r">Kritikal</th><th class="r">Pencapaian</th></tr></thead><tbody>
  <?php foreach ($score['el'] as $en => $b): if ($b['total'] === 0) continue; ?>
    <tr><td><?= (int)$en ?>. <?= e($elData[$en]['name']) ?></td><td class="r"><?= (int)$b['total'] ?></td><td class="r"><?= (int)$b['sesuai'] ?></td><td class="r"><?= (int)$b['na'] ?></td><td class="r"><?= (int)$b['minor'] ?></td><td class="r"><?= (int)$b['mayor'] ?></td><td class="r"><?= (int)$b['kritikal'] ?></td><td class="r"><?= e(smk3_pct_fmt($b['pct10'])) ?></td></tr>
  <?php endforeach ?>
    <tr><td><b>Total</b></td><td class="r"><b><?= (int)$T['total'] ?></b></td><td class="r"><b><?= (int)$T['sesuai'] ?></b></td><td class="r"><b><?= (int)$T['na'] ?></b></td><td class="r"><b><?= (int)$T['minor'] ?></b></td><td class="r"><b><?= (int)$T['mayor'] ?></b></td><td class="r"><b><?= (int)$T['kritikal'] ?></b></td><td class="r"><b><?= e(smk3_pct_fmt($T['pct10'])) ?></b></td></tr>
  </tbody></table></div>
  <p style="margin:14px 0 0"><b>Tingkat pencapaian: <?= e(smk3_pct_fmt($T['pct10'])) ?></b> (<?= (int)$T['sesuai'] ?> sesuai dari <?= (int)$T['applicable'] ?> kriteria berlaku) · <?= e($V['label']) ?><?= $V['provisional'] ? ' · <i>sementara, ' . (int)$T['pending'] . ' kriteria belum dinilai</i>' : '' ?>.</p>
  <p class="muted" style="margin:6px 0 0;font-size:12.5px"><?= e($V['note']) ?> Pita Tabel 2: 0–59% Kurang, 60–84% Baik, 85–100% Memuaskan.</p>
</section>

<div class="print-sign"><div><b>AUDITOR</b><span><?= e($audit['auditor'] ?: '') ?></span><i></i><em>&nbsp;</em></div><div><b>MENGETAHUI</b><span>Pengusaha / Pengurus</span><i></i><em>&nbsp;</em></div><div><b>TANGGAL</b><span><?= e(fdate($sess['finalized_at'] ?: date('Y-m-d'))) ?></span><i></i><em>&nbsp;</em></div></div>
<?php layout_bottom();
