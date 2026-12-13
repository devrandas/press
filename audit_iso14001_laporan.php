<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/hooks.php';
require_once __DIR__ . '/includes/layout.php';
require_login();
menu_require('audits');   // Akses Menu User
if (!iso14_ready()) { http_response_code(500); exit('Tabel Audit ISO 14001 belum ada. Jalankan migrate_iso14001_2026.sql atau migrate_iso14001.sql.'); }

$id = (int)($_GET['id'] ?? 0);
$audit = iso14_audit($id);
if (!$audit || !iso14_is_audit($audit)) { http_response_code(404); exit('Audit ISO 14001 tidak ditemukan.'); }
$sess = iso14_session($id, false) ?? ['kind' => 'internal', 'cert_body' => null, 'cert_no' => null, 'cert_scope' => null, 'status' => 'Draft', 'finalized_at' => null, 'finalized_by' => null];
$kind = (string)$sess['kind']; $final = $sess['status'] === 'Final';
$items = iso14_items($id);
$score = iso14_score($items); $T = $score['total']; $V = iso14_verdict($T, $kind);
$crit = iso14_criteria();
$findings = iso14_findings_of($items);
$secData = iso14_data();
$na = []; $skip = []; $nc = []; $ofi = [];
foreach ($crit as $no => $c) {
    $r = (string)($items[$no]['result'] ?? '');
    if ($r === 'Tidak Berlaku') $na[$no] = $c;
    elseif ($r === 'Tidak Diaudit') $skip[$no] = $c;
    elseif (in_array($r, ISO14_NC, true)) $nc[$no] = $c;
    elseif ($r === 'OFI') $ofi[$no] = $c;
}
$mark = fn($r, $want) => $r === $want ? '√' : '';

layout_top('Laporan Audit ISO 14001', 'audits');
?>
<div class="print-only print-head">
  <div class="ph-brand"><?= brand_logo_html('ph') ?><div><b><?= e(mb_strtoupper(brand_company())) ?></b><span><?= e(brand()['system']) ?></span></div></div>
  <div class="ph-title"><span>LAPORAN AUDIT <?= e(mb_strtoupper(ISO14_KINDS[$kind])) ?> · ISO 14001:2026</span><b><?= e($audit['code']) ?></b></div>
</div>
<div class="page-head">
  <div><p class="mono eyebrow">AUDIT ISO 14001:2026 · SISTEM MANAJEMEN LINGKUNGAN</p><h1>Laporan Audit <?= e(ISO14_KINDS[$kind]) ?></h1><p class="muted"><?= e($audit['code'] . ' · ' . $audit['title']) ?></p></div>
  <div class="head-acts">
    <a class="btn" href="audit_iso14001.php?id=<?= $id ?>"><?= icon('back', 15) ?> Checklist</a>
    <button class="btn primary" type="button" onclick="window.print()"><?= icon('printer', 15) ?> Cetak / Simpan PDF</button>
  </div>
</div>
<?php if (!$final): ?><div class="alert amber-note no-print" style="margin-bottom:16px">Hasil masih <b>Draft</b>: angka dapat berubah. Finalkan di halaman checklist sebelum laporan diserahkan.</div><?php endif ?>

<section class="card pad"><h3 style="margin-top:0">1. Identitas audit</h3>
  <dl class="dl">
    <div><dt>Perusahaan</dt><dd><?= e(brand_company()) ?></dd></div>
    <div><dt>Judul / nomor</dt><dd><?= e($audit['title']) ?><small><?= e($audit['code']) ?></small></dd></div>
    <div><dt>Jenis audit</dt><dd><?= e(ISO14_KINDS[$kind]) ?><small><?= (int)$T['total'] ?> butir · <?= e($audit['audit_type'] ?: '—') ?></small></dd></div>
    <div><dt>Lembaga sertifikasi</dt><dd><?= e($sess['cert_body'] ?: '—') ?><small>Sertifikat: <?= e($sess['cert_no'] ?: '—') ?></small></dd></div>
    <div><dt>Lingkup sertifikasi</dt><dd style="white-space:pre-wrap"><?= e($sess['cert_scope'] ?: '—') ?></dd></div>
    <div><dt>Lingkup audit</dt><dd style="white-space:pre-wrap"><?= e($audit['scope'] ?: '—') ?></dd></div>
    <div><dt>Pelaksanaan</dt><dd><?= e(fdate($audit['audit_date'])) ?></dd></div>
    <div><dt>Tim auditor</dt><dd><?= e($audit['auditor'] ?: '—') ?></dd></div>
    <div><dt>Status hasil</dt><dd><?= $final ? 'Final' . ($sess['finalized_at'] ? '<small>' . e(fdate($sess['finalized_at'])) . ' · ' . e(iso14_user_name((int)$sess['finalized_by'])) . '</small>' : '') : 'Draft' ?></dd></div>
  </dl></section>

<section class="card pad" style="margin-top:16px"><h3 style="margin-top:0">2. Ringkasan hasil</h3>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Bagian</th><th class="r">Butir</th><th class="r">Sesuai</th><th class="r">OFI</th><th class="r">Minor NC</th><th class="r">Mayor NC</th><th class="r">Tidak berlaku</th><th class="r">Tidak diaudit</th><th class="r">Kesesuaian</th></tr></thead><tbody>
  <?php foreach ($score['sec'] as $sk => $b): ?>
    <tr><td><?= e($secData[$sk]['name']) ?></td><td class="r"><?= (int)$b['total'] ?></td><td class="r"><?= (int)$b['sesuai'] ?></td><td class="r"><?= (int)$b['ofi'] ?></td><td class="r"><?= (int)$b['minor'] ?></td><td class="r"><?= (int)$b['mayor'] ?></td><td class="r"><?= (int)$b['na'] ?></td><td class="r"><?= (int)$b['skip'] ?></td><td class="r"><?= e(iso14_pct_fmt($b['pct10'])) ?></td></tr>
  <?php endforeach ?>
    <tr><td><b>Total</b></td><td class="r"><b><?= (int)$T['total'] ?></b></td><td class="r"><b><?= (int)$T['sesuai'] ?></b></td><td class="r"><b><?= (int)$T['ofi'] ?></b></td><td class="r"><b><?= (int)$T['minor'] ?></b></td><td class="r"><b><?= (int)$T['mayor'] ?></b></td><td class="r"><b><?= (int)$T['na'] ?></b></td><td class="r"><b><?= (int)$T['skip'] ?></b></td><td class="r"><b><?= e(iso14_pct_fmt($T['pct10'])) ?></b></td></tr>
  </tbody></table></div>
  <p style="margin:14px 0 0"><b><?= e($V['label']) ?></b><?= $V['provisional'] ? ' · <i>sementara, ' . (int)$T['pending'] . ' butir belum dinilai</i>' : '' ?>.</p>
  <p class="muted" style="margin:6px 0 0;font-size:12.5px"><?= e($V['note']) ?> Tingkat kesesuaian = butir Sesuai ÷ (butir − Tidak Berlaku − Tidak Diaudit); angka informatif, bukan nilai sertifikasi. Keputusan sertifikasi ada pada lembaga sertifikasi.</p>
</section>

<section class="card pad" style="margin-top:16px"><h3 style="margin-top:0">3. Daftar butir dan hasilnya</h3>
  <div class="tbl-wrap"><table class="tbl sc-tbl"><thead><tr><th>No.</th><th>Butir</th><th>Sesuai</th><th>OFI</th><th>Minor</th><th>Mayor</th><th>T. Berlaku</th><th>T. Diaudit</th></tr></thead><tbody>
  <?php $cur = ''; foreach ($crit as $no => $c): $r = (string)($items[$no]['result'] ?? '');
      if ($c['sec'] !== $cur): $cur = $c['sec']; ?><tr class="sc-cat"><td colspan="8"><?= e($secData[$cur]['name']) ?></td></tr><?php endif ?>
    <tr><td class="mono"><?= e($no) ?></td><td><?= e($c['text']) ?><?= $c['new'] ? ' <small class="muted">[baru / berubah 2026]</small>' : '' ?><?= $r === '' ? ' <small class="muted">(belum dinilai)</small>' : '' ?></td>
      <td><?= $mark($r, 'Sesuai') ?></td><td><?= $mark($r, 'OFI') ?></td><td><?= $mark($r, 'Minor NC') ?></td><td><?= $mark($r, 'Mayor NC') ?></td><td><?= $mark($r, 'Tidak Berlaku') ?></td><td><?= $mark($r, 'Tidak Diaudit') ?></td></tr>
  <?php endforeach ?></tbody></table></div></section>

<section class="card pad" style="margin-top:16px"><h3 style="margin-top:0">4. Uraian ketidaksesuaian (NC)</h3>
  <?php if (!$nc): ?><p class="muted" style="margin:0">Tidak ada ketidaksesuaian.</p><?php else: ?>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Butir</th><th>Kategori</th><th>Persyaratan</th><th>Uraian temuan</th></tr></thead><tbody>
  <?php foreach ($nc as $no => $c): ?><tr><td class="mono"><?= e($no) ?></td><td><?= iso14_result_badge($items[$no]['result']) ?></td><td><?= e($c['text']) ?></td><td style="white-space:pre-wrap"><?= e($items[$no]['evidence'] ?? '') ?></td></tr><?php endforeach ?></tbody></table></div><?php endif ?></section>

<section class="card pad" style="margin-top:16px"><h3 style="margin-top:0">5. Peluang perbaikan (OFI)</h3>
  <?php if (!$ofi): ?><p class="muted" style="margin:0">Tidak ada peluang perbaikan yang dicatat.</p><?php else: ?>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Butir</th><th>Uraian</th></tr></thead><tbody>
  <?php foreach ($ofi as $no => $c): ?><tr><td class="mono"><?= e($no) ?></td><td style="white-space:pre-wrap"><?= e($items[$no]['evidence'] ?? '') ?></td></tr><?php endforeach ?></tbody></table></div><?php endif ?></section>

<section class="card pad" style="margin-top:16px"><h3 style="margin-top:0">6. Butir tidak berlaku dan tidak diaudit</h3>
  <?php if (!$na && !$skip): ?><p class="muted" style="margin:0">Semua butir berlaku dan diaudit.</p><?php else: ?>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Butir</th><th>Status</th><th>Alasan / rencana audit berikutnya</th></tr></thead><tbody>
  <?php foreach ($na + $skip as $no => $c): ?><tr><td class="mono"><?= e($no) ?></td><td><?= iso14_result_badge($items[$no]['result']) ?></td><td style="white-space:pre-wrap"><?= e($items[$no]['evidence'] ?? '') ?></td></tr><?php endforeach ?></tbody></table></div><?php endif ?></section>

<section class="card pad" style="margin-top:16px"><h3 style="margin-top:0">7. Tindak lanjut</h3>
  <?php $fu = array_filter($nc + $ofi, fn($c) => !empty($items[$c['no']]['finding_id']) && isset($findings[(int)$items[$c['no']]['finding_id']])); ?>
  <?php if (!$fu): ?><p class="muted" style="margin:0">Belum ada temuan yang dibuat di modul Temuan Audit untuk hasil di atas.</p><?php else: ?>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Butir</th><th>Temuan</th><th>Klasifikasi</th><th>Target</th><th>Status</th></tr></thead><tbody>
  <?php foreach ($fu as $no => $c): $f = $findings[(int)$items[$no]['finding_id']]; ?><tr><td class="mono"><?= e($no) ?></td><td class="mono"><?= e($f['code']) ?></td><td><?= e($f['grade']) ?></td><td><?= e(fdate($f['due_date'])) ?></td><td><?= e($f['status']) ?></td></tr><?php endforeach ?></tbody></table></div><?php endif ?></section>

<div class="print-sign"><div><b>AUDITOR</b><span><?= e($audit['auditor'] ?: '') ?></span><i></i><em>&nbsp;</em></div><div><b>MENGETAHUI</b><span>Manajemen Puncak / Wakil Manajemen</span><i></i><em>&nbsp;</em></div><div><b>TANGGAL</b><span><?= e(fdate($sess['finalized_at'] ?: date('Y-m-d'))) ?></span><i></i><em>&nbsp;</em></div></div>
<?php layout_bottom();
