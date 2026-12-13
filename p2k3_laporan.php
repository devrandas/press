<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/hooks.php';
require_once __DIR__ . '/includes/layout.php';
require_login();
menu_require('p2k3');   // Akses Menu User
if (!p2k3_ready()) { http_response_code(500); exit('Tabel modul P2K3 belum ada. Jalankan migrate_p2k3.sql.'); }

$cid = (int)($_GET['c'] ?? 0);
$c = p2k3_committee($cid);
if (!$c) {   // tanpa parameter: pilih P2K3 terbaru
    $first = p2k3_q("SELECT id FROM p2k3_committees WHERE deleted_at IS NULL ORDER BY FIELD(status, 'Aktif', 'Draft', 'Berakhir'), period_end DESC LIMIT 1");
    if ($first) { header('Location: p2k3_laporan.php?c=' . (int)$first[0]['id']); exit; }
    http_response_code(404); exit('Belum ada data P2K3.');
}
$y = (int)($_GET['y'] ?? date('Y')); if ($y < 2000 || $y > 2100) $y = (int)date('Y');
$q = (int)($_GET['q'] ?? 0); if ($q < 0 || $q > 4) $q = 0;
$m1 = $q ? ($q - 1) * 3 + 1 : 1; $m2 = $q ? $q * 3 : 12;
$from = sprintf('%04d-%02d-01', $y, $m1); $to = date('Y-m-t', strtotime(sprintf('%04d-%02d-01', $y, $m2)));
$label = $q ? 'Triwulan ' . $q . ' ' . $y . ' (' . BULAN_PANJANG[$m1] . ' – ' . BULAN_PANJANG[$m2] . ')' : 'Tahun ' . $y;

$n = p2k3_counts($cid);
$members = p2k3_members($cid, true);
$meetings = p2k3_q("SELECT * FROM p2k3_meetings WHERE committee_id = ? AND deleted_at IS NULL AND meeting_date BETWEEN ? AND ? ORDER BY meeting_date, id", [$cid, $from, $to]);
$att = p2k3_att_summary(array_column($meetings, 'id'));
$acts = p2k3_q("SELECT a.*, m.code AS m_code, e.name AS pic_name, r.name AS raised_name FROM p2k3_actions a JOIN p2k3_meetings m ON m.id = a.meeting_id AND m.deleted_at IS NULL
    LEFT JOIN employees e ON e.id = a.pic_id LEFT JOIN employees r ON r.id = a.raised_by_id
    WHERE m.committee_id = ? AND a.deleted_at IS NULL AND m.meeting_date BETWEEN ? AND ? ORDER BY m.meeting_date, a.id", [$cid, $from, $to]);
$stat = p2k3_action_stats($cid, $from, $to);
$grid = p2k3_month_grid($c, substr($from, 0, 7), substr($to, 0, 7));
$held = count(array_filter($meetings, fn($x) => in_array($x['status'], ['Dilaksanakan', 'Disahkan'], true)));
$worker = array_values(array_filter($acts, fn($a) => $a['source'] === P2K3_WORKER_SOURCE));

layout_top('Laporan P2K3', 'p2k3');
?>
<div class="print-only print-head">
  <div class="ph-brand"><?= brand_logo_html('ph') ?><div><b><?= e(mb_strtoupper(brand_company())) ?></b><span><?= e(brand()['system']) ?></span></div></div>
  <div class="ph-title"><span>LAPORAN KEGIATAN P2K3</span><b><?= e($c['code']) ?></b></div>
</div>
<div class="page-head">
  <div><p class="mono eyebrow">P2K3 &amp; KONSULTASI PEKERJA</p><h1>Laporan Kegiatan P2K3</h1><p class="muted"><?= e($c['code'] . ' · ' . $c['title']) ?> · <?= e($label) ?></p></div>
  <div class="head-acts">
    <a class="btn" href="p2k3_view.php?id=<?= $cid ?>"><?= icon('back', 15) ?> P2K3</a>
    <button class="btn primary" type="button" onclick="window.print()"><?= icon('printer', 15) ?> Cetak / Simpan PDF</button>
  </div>
</div>
<form method="get" class="card pad no-print" style="margin-bottom:16px"><input type="hidden" name="c" value="<?= $cid ?>">
  <div class="appr-fields" style="margin:0"><label><span>Tahun</span><input type="number" name="y" min="2000" max="2100" value="<?= $y ?>"></label>
    <label><span>Periode</span><select name="q"><option value="0">Setahun penuh</option><?php for ($i = 1; $i <= 4; $i++): ?><option value="<?= $i ?>"<?= $q === $i ? ' selected' : '' ?>>Triwulan <?= $i ?></option><?php endfor ?></select></label>
    <button class="btn" style="align-self:flex-end">Tampilkan</button></div></form>

<section class="card pad"><h3 style="margin-top:0">Identitas P2K3 &mdash; <?= e($label) ?></h3>
  <dl class="dl">
    <div><dt>Tempat kerja</dt><dd><?= e($c['location'] ?: '—') ?><?= $c['worker_count'] !== null ? '<small>' . (int)$c['worker_count'] . ' pekerja</small>' : '' ?></dd></div>
    <div><dt>Masa bakti</dt><dd><?= e(fdate($c['period_start'])) ?> – <?= e(fdate($c['period_end'])) ?></dd></div>
    <div><dt>SK pengangkatan</dt><dd><?= e($c['decree_no'] ?: '—') ?><?= $c['decree_date'] ? '<small>' . e(fdate($c['decree_date'])) . '</small>' : '' ?></dd></div>
    <div><dt>Pengesahan</dt><dd><?= e($c['auth_no'] ?: '—') ?><small><?= e(trim(($c['auth_agency'] ?: '') . ($c['auth_date'] ? ' · ' . fdate($c['auth_date']) : ''))) ?></small></dd></div>
    <div><dt>Ketua</dt><dd><?= e($n['ketua_name'] ?: '—') ?></dd></div>
    <div><dt>Sekretaris</dt><dd><?= e($n['sek_name'] ?: '—') ?><small><?= e($n['sek_expertise']) ?></small></dd></div>
  </dl></section>

<section class="card pad" style="margin-top:16px"><h3 style="margin-top:0">Susunan pengurus (<?= $n['total'] ?> aktif: <?= $n['pengusaha'] ?> unsur pengusaha, <?= $n['pekerja'] ?> unsur pekerja)</h3>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Peran</th><th>Nama</th><th>Jabatan</th><th>Unsur</th></tr></thead><tbody>
  <?php foreach ($members as $mm): ?><tr><td><?= e($mm['role_in']) ?></td><td><?= e($mm['name']) ?></td><td><?= e($mm['position'] ?: '—') ?></td><td><?= e($mm['element']) ?></td></tr><?php endforeach ?></tbody></table></div></section>

<section class="card pad" style="margin-top:16px"><h3 style="margin-top:0">Rapat: <?= $held ?> terlaksana dari <?= count($meetings) ?> terjadwal</h3>
  <?= p2k3_grid_html($grid) ?>
  <div class="tbl-wrap" style="margin-top:12px"><table class="tbl"><thead><tr><th>Kode</th><th>Tanggal</th><th>Jenis</th><th>Judul</th><th>Hadir</th><th>Status</th></tr></thead><tbody>
  <?php if (!$meetings): ?><tr><td colspan="6" class="empty">Tidak ada rapat pada periode ini.</td></tr><?php endif ?>
  <?php foreach ($meetings as $mt): $s = $att[(int)$mt['id']] ?? null; ?><tr><td class="mono"><?= e($mt['code']) ?></td><td><?= e(fdate($mt['meeting_date'])) ?></td><td><?= e($mt['meeting_type']) ?></td><td><?= e($mt['title']) ?></td><td><?= $s ? $s['hadir'] . ' / ' . $s['dicatat'] : '—' ?></td><td><?= e($mt['status']) ?></td></tr><?php endforeach ?></tbody></table></div></section>

<section class="card pad" style="margin-top:16px"><h3 style="margin-top:0">Konsultasi &amp; partisipasi pekerja</h3>
  <p class="muted" style="margin-top:0"><?= count($worker) ?> usulan pekerja dibahas pada periode ini; <?= count(array_filter($worker, fn($a) => trim((string)$a['response']) !== '')) ?> sudah ditanggapi dan <?= count(array_filter($worker, fn($a) => $a['status'] === 'Selesai')) ?> selesai ditindaklanjuti.</p>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Rapat</th><th>Usulan</th><th>Pengusul</th><th>Status</th><th>Tanggapan</th></tr></thead><tbody>
  <?php if (!$worker): ?><tr><td colspan="5" class="empty">Tidak ada usulan pekerja tercatat.</td></tr><?php endif ?>
  <?php foreach ($worker as $a): ?><tr><td class="mono"><?= e($a['m_code']) ?></td><td><?= e($a['item']) ?></td><td><?= e($a['raised_name'] ?: '—') ?></td><td><?= e($a['status']) ?></td><td><?= e($a['response'] ?: '—') ?></td></tr><?php endforeach ?></tbody></table></div></section>

<section class="card pad" style="margin-top:16px"><h3 style="margin-top:0">Tindak lanjut: <?= $stat['total'] ?> keputusan, <?= $stat['done'] ?> selesai, <?= $stat['open'] ?> terbuka<?= $stat['late'] ? ', ' . $stat['late'] . ' terlambat' : '' ?></h3>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Kode</th><th>Rapat</th><th>Tindak lanjut</th><th>Sumber</th><th>PIC</th><th>Target</th><th>Status</th></tr></thead><tbody>
  <?php if (!$acts): ?><tr><td colspan="7" class="empty">Tidak ada tindak lanjut pada periode ini.</td></tr><?php endif ?>
  <?php foreach ($acts as $a): ?><tr><td class="mono"><?= e($a['code']) ?></td><td class="mono"><?= e($a['m_code']) ?></td><td><?= e($a['item']) ?></td><td><?= e($a['source']) ?></td><td><?= e($a['pic_name'] ?: '—') ?></td><td><?= e(fdate($a['due_date'])) ?></td><td><?= e($a['status']) ?></td></tr><?php endforeach ?></tbody></table></div></section>

<div class="p2-sign"><div><b><?= e($n['sek_name'] ?: 'Sekretaris P2K3') ?><br><small>Sekretaris P2K3</small></b></div><div><b><?= e($n['ketua_name'] ?: 'Ketua P2K3') ?><br><small>Ketua P2K3</small></b></div></div>
<?php layout_bottom();
