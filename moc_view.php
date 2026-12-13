<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/hooks.php';
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/approval_ui.php';
require_login();
menu_require('moc');   // Akses Menu User
moc_require_ready();

$id = (int)($_GET['id'] ?? 0);
$r = moc_fetch($id);
if (!$r) { http_response_code(404); exit('MOC tidak ditemukan.'); }
$canW = can_write();
$st = moc_state($r);
$tasks = moc_tasks_of($id);
$open = moc_open_tasks($id);
$ap = approval_enabled() ? approval_state_for('moc', $id, $r, false) : null;
$approved = $ap ? $ap['status'] === 'approved' : null;

$person = function (?string $nik, ?string $name, ?string $sub = null): string {
    if (!$name) return '—';
    return e(($nik ? $nik . ' - ' : '') . $name) . ($sub ? '<small>' . e($sub) . '</small>' : '');
};
$impact = function (?string $v): string {
    if ($v === null || $v === '') return '<span class="muted">—</span>';
    return '<span class="badge b-' . ($v === 'Tinggi' ? 'red' : ($v === 'Sedang' ? 'amber' : ($v === 'Rendah' ? 'green' : 'gray'))) . '">' . e($v) . '</span>';
};
$prose = function (?string $t): string {
    return trim((string)$t) === '' ? '<span class="muted">—</span>' : nl2br(e((string)$t));
};

// Syarat berikutnya (cermin aturan di moc_validate)
$lateTasks = 0; foreach ($tasks as $t) if ($t['status'] !== 'Selesai' && !empty($t['due_date']) && $t['due_date'] < date('Y-m-d')) $lateTasks++;
$emergency = ($r['change_nature'] ?? '') === 'Darurat';
$checks = [
    [moc_submit_problem($r) === null, 'Permohonan & penilaian risiko lengkap', moc_submit_problem($r) ?: 'Semua isian wajib sudah terisi.'],
    [$approved, 'Persetujuan 4 tahap (tanda tangan digital)', $approved === null ? 'Alur persetujuan digital belum aktif.' : ($approved ? 'Disetujui lengkap.' : ($emergency ? 'MOC Darurat: boleh berjalan lebih dulu, persetujuan susulan wajib lengkap sebelum ditutup.' : 'Belum disetujui lengkap.'))],
    [empty($open['Sebelum Implementasi']), 'Tindak lanjut fase Sebelum Implementasi selesai', empty($open['Sebelum Implementasi']) ? 'Tidak ada yang tertunda.' : (int)$open['Sebelum Implementasi'] . ' belum selesai.'],
    [!empty($r['implemented_date']), 'Tanggal implementasi tercatat', !empty($r['implemented_date']) ? fdate($r['implemented_date']) : 'Isi lewat menu Ubah saat perubahan dilaksanakan.'],
    [in_array((string)$r['pssr_done'], ['Sudah', 'Tidak Diperlukan'], true), 'PSSR (tinjauan keselamatan pra-operasi)', $r['pssr_done'] ?: 'Belum diisi.'],
    [trim((string)$r['effectiveness']) !== '' && trim((string)$r['unintended']) !== '', 'Tinjauan efektivitas & dampak tak terduga terisi', 'Wajib sebelum penutupan (ISO 45001 8.1.3).'],
    [!$open, 'Seluruh tindak lanjut selesai', $open ? array_sum($open) . ' belum selesai.' : 'Tidak ada yang tertunda.'],
];

layout_top('Management of Change (MOC)', 'moc');
$fl = flash();
?>
<?php if ($fl): ?><div class="alert <?= $fl[1] === 'ok' ? 'green' : 'red' ?>"><?= e($fl[0]) ?></div><?php endif ?>

<div class="print-only print-head">
  <div class="ph-brand"><?= brand_logo_html('ph') ?><div><b><?= e(mb_strtoupper(brand_company())) ?></b><span><?= e(brand()['system']) ?></span></div></div>
  <div class="ph-title"><span>PERMOHONAN PERUBAHAN (MANAGEMENT OF CHANGE)</span><b><?= e($r['code']) ?></b></div>
</div>

<div class="page-head">
  <div><p class="mono eyebrow">MANAJEMEN RISIKO · MOC · ISO 45001 8.1.3 / ISO 14001 8.1</p>
    <h1><?= e($r['code']) ?></h1>
    <p class="muted"><?= e(mb_strimwidth((string)$r['title'], 0, 120, '…')) ?></p></div>
  <div class="head-acts">
    <a class="btn" href="module.php?m=moc"><?= icon('back', 15) ?> Kembali</a>
    <?php if ($canW): ?><a class="btn" href="module.php?m=moc&a=edit&id=<?= $id ?>"><?= icon('edit', 15) ?> Ubah</a><?php endif ?>
    <button type="button" class="btn" onclick="window.print()"><?= icon('printer', 15) ?> Cetak</button>
    <a class="btn primary" href="moc_pdf.php?id=<?= $id ?>"><?= icon('download', 15) ?> Unduh PDF</a>
  </div>
</div>

<div class="ptw-state <?= e($st['tone']) ?>"><span class="dot-s"></span><b><?= e($st['label']) ?></b><span><?= e($st['note']) ?></span></div>

<section class="card pad">
  <h3>Informasi perubahan</h3>
  <dl class="dl">
    <div><dt>Nomor</dt><dd><span class="mono code"><?= e($r['code']) ?></span></dd></div>
    <div><dt>Judul</dt><dd><?= e($r['title']) ?></dd></div>
    <div><dt>Jenis</dt><dd><?= e($r['change_type'] ?: '—') ?></dd></div>
    <div><dt>Sifat</dt><dd><?= badge($r['change_nature']) ?><?php if (($r['change_nature'] ?? '') === 'Sementara' && $r['temp_end_date']): ?> <small>berakhir <?= e(fdate($r['temp_end_date'])) ?></small><?php endif ?></dd></div>
    <div><dt>Departemen / lokasi</dt><dd><?= e(trim(($r['dept_name'] ?: '—') . ' · ' . ($r['location'] ?: '—'), ' ·')) ?></dd></div>
    <div><dt>Pemohon</dt><dd><?= $person($r['req_nik'] ?? null, $r['req_name'] ?? null, $r['req_pos'] ?? null) ?></dd></div>
    <div><dt>PIC pelaksana</dt><dd><?= $person($r['pic_nik'] ?? null, $r['pic_name'] ?? null) ?></dd></div>
    <div><dt>Tanggal permohonan</dt><dd><?= e(fdate($r['request_date'])) ?></dd></div>
    <div><dt>Rencana pelaksanaan</dt><dd><?= e(fdate($r['planned_start'])) ?> s.d. <?= e(fdate($r['planned_end'])) ?></dd></div>
    <div><dt>Status</dt><dd><?= badge($r['status']) ?></dd></div>
  </dl>
  <h3 class="sub">Uraian perubahan</h3><p class="prose"><?= $prose($r['description']) ?></p>
  <h3 class="sub">Alasan / tujuan</h3><p class="prose"><?= $prose($r['reason']) ?></p>
</section>

<section class="card pad">
  <h3>Penilaian dampak &amp; risiko</h3>
  <dl class="dl">
    <div><dt>Dampak K3</dt><dd><?= $impact($r['impact_ohs']) ?></dd></div>
    <div><dt>Dampak lingkungan</dt><dd><?= $impact($r['impact_env']) ?></dd></div>
    <div><dt>Dampak mutu</dt><dd><?= $impact($r['impact_quality']) ?></dd></div>
    <div><dt>Persyaratan hukum / izin</dt><dd><?= $r['legal_impact'] === 'Ya' ? '<span class="badge b-amber">Terdampak</span><small>Periksa kepatuhan, izin, dan pelaporan ke instansi.</small>' : e($r['legal_impact'] ?: '—') ?></dd></div>
    <div><dt>Tingkat risiko</dt><dd><?= badge($r['risk_level']) ?><small>Otomatis: dampak tertinggi; dampak hukum minimal Sedang.</small></dd></div>
    <div><dt>HIRA terkait</dt><dd><?php if ($r['hira_code']): ?><a class="lnk" href="module.php?m=hira"><?= e($r['hira_code']) ?></a><small><?= e($r['hira_activity'] ?? '') ?></small><?php else: ?>—<?php endif ?></dd></div>
  </dl>
  <h3 class="sub">Hasil penilaian risiko</h3><p class="prose"><?= $prose($r['risk_assessment']) ?></p>
  <h3 class="sub">Tindakan pengendalian</h3><p class="prose"><?= $prose($r['controls']) ?></p>
  <h3 class="sub">Konsultasi, komunikasi &amp; dukungan</h3>
  <dl class="dl">
    <div><dt>Konsultasi pekerja / P2K3</dt><dd><?= e($r['consultation'] ?: '—') ?></dd></div>
    <div><dt>Perlu pelatihan</dt><dd><?= e($r['training_required'] ?: '—') ?></dd></div>
    <div><dt>Kontraktor terdampak</dt><dd><?= e($r['contractor_affected'] ?: '—') ?></dd></div>
    <div><dt>Dokumen terdampak</dt><dd><?= $prose($r['docs_affected']) ?></dd></div>
    <div><dt>Rencana komunikasi</dt><dd><?= $prose($r['communication']) ?></dd></div>
  </dl>
</section>

<?php approval_panel('moc', $r); ?>

<section class="card pad">
  <h3>Tindak lanjut <span class="muted pcount-h"><?= count($tasks) ?><?= $lateTasks ? ' · ' . $lateTasks . ' terlambat' : '' ?></span></h3>
  <?php if ($canW && !in_array($r['status'], ['Ditutup', 'Ditolak', 'Dibatalkan'], true)): ?>
    <p class="no-print"><a class="btn" href="module.php?m=moc_tasks&a=new&moc_id=<?= $id ?>"><?= icon('plus', 15) ?> Tambah tindak lanjut</a></p>
  <?php endif ?>
  <?php if (!$tasks): ?>
    <div class="alert amber-note">Belum ada tindak lanjut. Perubahan biasanya memerlukan pelatihan / induksi, revisi SOP-JSA-HIRA, pemasangan pengendalian, dan komunikasi ke pihak terdampak.</div>
  <?php else: ?>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Kode</th><th>Fase</th><th>Tindakan</th><th>PIC</th><th>Target</th><th>Status</th><th class="r no-print">Aksi</th></tr></thead><tbody>
  <?php foreach ($tasks as $t): ?>
    <tr><td><span class="mono code"><?= e($t['code']) ?></span></td><td><?= e($t['phase']) ?></td><td><?= e(mb_strimwidth((string)$t['action'], 0, 110, '…')) ?></td>
      <td><?= e($t['pic_name'] ?: '—') ?></td><td><?= e(fdate($t['due_date'])) ?></td><td><?= badge($t['status']) ?></td>
      <td class="r acts no-print"><?php if ($canW): ?><a href="module.php?m=moc_tasks&a=edit&id=<?= (int)$t['id'] ?>" title="Ubah / tandai selesai"><?= icon('edit', 16) ?></a><?php endif ?></td></tr>
  <?php endforeach ?></tbody></table></div>
  <?php endif ?>
</section>

<section class="card pad">
  <h3>Implementasi, PSSR &amp; tinjauan efektivitas</h3>
  <dl class="dl">
    <div><dt>Tanggal implementasi</dt><dd><?= e(fdate($r['implemented_date'])) ?></dd></div>
    <div><dt>PSSR</dt><dd><?= badge($r['pssr_done']) ?></dd></div>
    <div><dt>Catatan PSSR</dt><dd><?= $prose($r['pssr_notes']) ?></dd></div>
    <div><dt>Dampak tak terduga</dt><dd><?= $prose($r['unintended']) ?></dd></div>
    <div><dt>Tinjauan efektivitas</dt><dd><?= $prose($r['effectiveness']) ?></dd></div>
    <div><dt>Tanggal ditutup</dt><dd><?= e(fdate($r['closed_date'])) ?></dd></div>
  </dl>
</section>

<section class="card pad no-print">
  <h3>Syarat sebelum MOC dapat ditutup</h3>
  <ul style="list-style:none;margin:0;padding:0">
  <?php foreach ($checks as [$ok, $label, $note]): ?>
    <li style="display:flex;gap:10px;align-items:baseline;padding:8px 0;border-top:1px solid var(--line)">
      <span class="badge b-<?= $ok === null ? 'gray' : ($ok ? 'green' : 'amber') ?>" style="min-width:56px;text-align:center"><?= $ok === null ? 'n/a' : ($ok ? 'Siap' : 'Belum') ?></span>
      <span><b><?= e($label) ?></b> <span class="muted"><?= e((string)$note) ?></span></span>
    </li>
  <?php endforeach ?>
  </ul>
</section>

<?php approval_print_sign('moc', $r, [1 => (string)$r['req_name']]); ?>
<p class="print-only print-foot">Dicetak oleh <?= e(user()['name']) ?> · <?= e(fdate(date('Y-m-d')) . ' ' . date('H.i')) ?> · <?= e(brand_company()) ?> · QHSES ERP</p>
<?php layout_bottom();
