<?php
/**
 * Laporan Direksi: tampilan layar / cetak / mode presentasi (HTML) dan PDF, dari paket data tm_package().
 * Sumber data sama untuk keduanya (lap_kpis, lap_blocks), jadi angka di layar dan PDF selalu identik.
 */
require_once __DIR__ . '/charts.php';

const LAP_TONE_CLASS = ['Tercapai' => 'green', 'Dalam Jalur' => 'blue', 'Perlu Perhatian' => 'amber', 'Tidak Tercapai' => 'red', 'Belum Ada Data' => 'gray'];

function lap_n($v): string { return $v === null ? '—' : number_format((float)$v, 0, ',', '.'); }
function lap_pc($v): string { return $v === null ? '—' : sasaran_fmt((float)$v, '%'); }
/** Teks target: "<= 1" / ">= 90%" */
function lap_target(array $r): string
{
    $u = (string)$r['unit'];
    return ($r['dir'] === 'low' ? '≤ ' : '≥ ') . sasaran_fmt($r['target'], $u) . ($u !== '' && $u !== '%' ? ' ' . $u : '');
}
function lap_value(?float $v, array $r): string
{
    $u = (string)$r['unit'];
    return $v === null ? '—' : sasaran_fmt($v, $u) . ($u !== '' && $u !== '%' ? ' ' . $u : '');
}

/** Kartu angka utama: [label, nilai, keterangan, nada] */
function lap_kpis(array $p): array
{
    $k = []; $s = $p['safety'] ?? null; $sc = $p['scorecard']['summary'] ?? null; $c = $p['capa'] ?? null; $q = $p['quality'] ?? null; $t = $p['contractors'] ?? null;
    $k[] = ['LTIFR', $s && $s['ltifr'] !== null ? sasaran_fmt($s['ltifr']) : '—', $s ? $s['lti'] . ' LTI · per 1 juta jam kerja' : '', !$s || $s['ltifr'] === null ? 'gray' : ($s['lti'] > 0 ? 'red' : 'green')];
    $k[] = ['TRIR', $s && $s['trir'] !== null ? sasaran_fmt($s['trir']) : '—', $s ? $s['recordable'] . ' recordable · per 1 juta jam kerja' : '', 'blue'];
    $k[] = ['Hari tanpa LTI', $s && $s['safe_days'] !== null ? lap_n($s['safe_days']) : '—', $s ? ($s['last_lti'] ? 'sejak ' . fdate($s['last_lti']) : 'tidak ada LTI tercatat') : '', 'green'];
    $k[] = ['Skor Pencapaian Sasaran', $sc && $sc['score'] !== null ? $sc['score'] . '%' : '—', $sc ? ($sc['tercapai'] + $sc['jalur']) . ' dari ' . ($sc['total'] - $sc['nodata']) . ' sasaran tercapai / dalam jalur' : '',
        !$sc || $sc['score'] === null ? 'gray' : ($sc['score'] >= 80 ? 'green' : ($sc['score'] >= 60 ? 'amber' : 'red'))];
    $k[] = ['Laporan Near Miss', $s ? lap_n($s['near_miss']) : '—', 'budaya pelaporan', 'blue'];
    $k[] = ['CAPA Melewati Target', $c ? lap_n($c['late_open']) : '—', $c ? 'dari ' . $c['open_all'] . ' CAPA terbuka' : '', !$c ? 'gray' : ($c['late_open'] > 0 ? 'red' : 'green')];
    $k[] = ['NCR Terbuka', $q ? lap_n($q['ncr']['open_all']) : '—', $q ? $q['ncr']['late'] . ' melewati target' : 'modul Mutu belum aktif', !$q ? 'gray' : ($q['ncr']['late'] > 0 ? 'red' : 'green')];
    $k[] = ['Kontraktor Boleh Bekerja', $t ? $t['allowed'] . '/' . $t['active'] : '—', $t ? $t['blocked'] . ' ditangguhkan / belum prakualifikasi' : 'modul Kontraktor belum aktif', !$t ? 'gray' : ($t['blocked'] > 0 ? 'amber' : 'green')];
    return $k;
}

/** Bagian ringkasan data non-sasaran: [id, judul, [[judul blok, [[label, nilai]]]]] */
function lap_blocks(array $p): array
{
    $out = [];
    $c = $p['capa'] ?? null; $r = $p['risk'] ?? null; $k = $p['compliance'] ?? null;
    $b = [];
    if ($c) $b[] = ['Tindakan Korektif (CAPA)', [['Jatuh tempo pada periode', lap_n($c['due'])], ['Selesai', lap_n($c['done']) . ' (' . lap_pc($c['closure_pct']) . ')'], ['Selesai tepat waktu', lap_pc($c['ontime_pct'])], ['Terbuka saat ini', lap_n($c['open_all'])], ['Melewati target', lap_n($c['late_open'])]]];
    if ($r) $b[] = ['Risiko aktif (HIRA)', [['Rendah', lap_n($r['levels']['Rendah'])], ['Sedang', lap_n($r['levels']['Sedang'])], ['Tinggi', lap_n($r['levels']['Tinggi'])], ['Ekstrem', lap_n($r['levels']['Ekstrem'])]]];
    if ($k) {
        $f = $k['findings'];
        $b[] = ['Audit & kepatuhan regulasi', [['Audit pada periode (selesai)', lap_n($k['audits']) . ' (' . lap_n($k['audits_done']) . ')'],
            ['Temuan Major NC terbuka', lap_n($f['Major NC']['open'] ?? 0)], ['Temuan Minor NC terbuka', lap_n($f['Minor NC']['open'] ?? 0)], ['Temuan terbuka melewati target', lap_n($k['findings_late'])],
            ['Regulasi Patuh / Sebagian / Tidak', lap_n($k['regulations']['Patuh']) . ' / ' . lap_n($k['regulations']['Sebagian']) . ' / ' . lap_n($k['regulations']['Tidak Patuh'])]]];
    }
    if ($b) $out[] = ['risk', 'Risiko, CAPA & Kepatuhan', $b];

    $b = []; $pe = $p['people'] ?? null;
    if ($k) $b[] = ['Kesehatan kerja & lingkungan', [['MCU hasil Fit', lap_pc($k['mcu']['pct']) . ' (' . lap_n($k['mcu']['n']) . ' pemeriksaan)'], ['Paparan kerja memenuhi NAB', lap_pc($k['exposure']['pct']) . ' (' . lap_n($k['exposure']['n']) . ' pengukuran)'],
        ['Monitoring lingkungan memenuhi', lap_pc($k['env']['pct']) . ' (' . lap_n($k['env']['n']) . ' sampel)']]];
    if ($pe) {
        $b[] = ['Pelatihan & kompetensi', [['Catatan pelatihan pada periode', lap_n($pe['training_records'])], ['Tingkat kelulusan', lap_pc($pe['training_pass_pct'])], ['Sertifikasi masih berlaku (saat ini)', lap_pc($pe['cert_valid_pct'])]]];
        $dr = []; foreach ($pe['drill_results'] as $kk => $vv) $dr[] = $kk . ' ' . $vv;
        $b[] = ['Inspeksi & tanggap darurat', [['Inspeksi K3', lap_n($pe['inspections'])], ['Rata-rata skor inspeksi', $pe['inspection_avg'] === null ? '—' : sasaran_fmt($pe['inspection_avg'])], ['Simulasi darurat', lap_n($pe['drills']) . ($dr ? ' (' . implode(', ', $dr) . ')' : '')]]];
    }
    if ($b) $out[] = ['health', 'Kesehatan, Lingkungan, Pelatihan & Tanggap Darurat', $b];

    $b = []; $q = $p['quality'] ?? null; $t = $p['contractors'] ?? null; $d = $p['documents'] ?? null;
    if ($q) {
        $sv = []; foreach ($q['ncr']['by_severity'] as $kk => $vv) $sv[] = $kk . ' ' . $vv;
        $st = []; foreach ($q['complaints']['satisfaction'] as $kk => $vv) $st[] = $kk . ' ' . $vv;
        $cal = $q['calibration'];
        $b[] = ['Ketidaksesuaian (NCR)', [['NCR baru pada periode', lap_n($q['ncr']['opened']) . ($sv ? ' (' . implode(', ', $sv) . ')' : '')], ['Ditutup (dari yang baru)', lap_n($q['ncr']['closed'])], ['Terbuka saat ini', lap_n($q['ncr']['open_all'])], ['Melewati target', lap_n($q['ncr']['late'])]]];
        $b[] = ['Keluhan pelanggan', [['Diterima pada periode', lap_n($q['complaints']['received'])], ['Ditutup', lap_n($q['complaints']['closed'])], ['Terbuka / belum ditanggapi melewati target', lap_n($q['complaints']['open_all']) . ' / ' . lap_n($q['complaints']['late'])], ['Kepuasan', $st ? implode(', ', $st) : '—']]];
        $b[] = ['Alat ukur & pemasok', [['Alat ukur terkalibrasi', lap_n(($cal['Terkalibrasi'] ?? 0) + ($cal['Segera Jatuh Tempo'] ?? 0)) . ' dari ' . lap_n(array_sum($cal) - ($cal['Dipensiunkan'] ?? 0))],
            ['Kedaluwarsa / tidak laik pakai', lap_n(($cal['Kedaluwarsa'] ?? 0) + ($cal['Tidak Layak Pakai'] ?? 0))], ['Skor rata-rata pemasok', $q['suppliers']['avg'] === null ? '—' : sasaran_fmt($q['suppliers']['avg'])], ['Pemasok bersyarat / tidak lulus', lap_n($q['suppliers']['conditional'])]]];
    }
    if ($t) $b[] = ['Kontraktor & tamu', [['Kontraktor aktif boleh bekerja', $t['allowed'] . ' dari ' . $t['active']], ['Ditangguhkan / belum prakualifikasi', lap_n($t['blocked'])], ['Kontraktor dengan dokumen kedaluwarsa', lap_n($t['docs_bad'])], ['Pekerja dengan sertifikat kedaluwarsa', lap_n($t['cert_bad'])], ['Pekerja kontraktor aktif', lap_n($t['workers'])], ['Kunjungan tamu pada periode', lap_n($t['visits'])]]];
    if ($d) $b[] = ['Pengendalian dokumen', [['Dokumen berlaku', lap_n($d['active'])], ['Tinjau ulang ≤ 30 hari', lap_n($d['due'])], ['Lewat jadwal tinjau', lap_n($d['overdue'])], ['Revisi menunggu persetujuan', lap_n($d['pending'])]]];
    if ($b) $out[] = ['quality', 'Mutu, Kontraktor & Dokumen', $b];
    return $out;
}

/** Bagian naratif tinjauan (masukan & keluaran) */
function lap_narratives(): array
{
    return [
        'in' => ['Masukan Tinjauan' => [['in_context', 'Perubahan isu eksternal & internal, kewajiban kepatuhan'], ['in_consultation', 'Konsultasi & partisipasi pekerja'], ['in_resources', 'Kecukupan sumber daya'], ['in_customer', 'Umpan balik pelanggan / pihak berkepentingan'], ['in_opportunities', 'Peluang perbaikan berkelanjutan']]],
        'out' => ['Keluaran Tinjauan' => [['out_conclusion', 'Kesimpulan kesesuaian, kecukupan, dan efektivitas sistem manajemen'], ['out_improvement', 'Peluang peningkatan & keputusan'], ['out_changes', 'Perubahan sistem manajemen yang dibutuhkan'], ['out_resources', 'Kebutuhan sumber daya']]],
    ];
}

// ---------------------------------------------------------------- HTML

function lap_render(array $p, ?array $rev, array $actions, ?string $integrity = null): void
{
    $sc = $p['scorecard'] ?? null; $s = $p['safety'] ?? null; $n = 0;
    $sec = function (string $title) use (&$n) { $n++; echo '<section class="rp-sec" data-title="' . e($title) . '"><h2><span class="mono">' . sprintf('%02d', $n) . '</span> ' . e($title) . '</h2>'; };
    $narr = lap_narratives();
    $att = $p['attention'] ?? [];
    ?>
<div class="rp" id="rp">
<section class="rp-sec rp-first" data-title="Ringkasan Eksekutif">
  <div class="rp-hero">
    <div><p class="mono eyebrow">LAPORAN DIREKSI · KINERJA HSE &amp; TINJAUAN MANAJEMEN</p>
      <h1><?= $rev ? e($rev['title']) : 'Kinerja HSE ' . (int)$p['year'] ?></h1>
      <p class="rp-meta"><?= e($p['company']) ?> · Periode <?= e(fdate($p['start'])) ?> – <?= e(fdate($p['end'])) ?> · data s.d. <?= e(fdate($p['as_of'])) ?></p></div>
    <div class="rp-hero-r">
      <?php if ($rev): ?><span class="mono"><?= e($rev['code']) ?></span><?= badge($rev['status']) ?><small><?= $rev['review_date'] ? 'Tinjauan ' . e(fdate($rev['review_date'])) : 'Tanggal tinjauan belum ditetapkan' ?></small>
      <?php else: ?><span class="mono">PRATINJAU</span><small>Dihitung langsung dari data terkini</small><?php endif ?>
    </div>
  </div>
  <?php if ($integrity): ?><div class="alert red"><?= e($integrity) ?></div><?php endif ?>
  <?php if (!empty($p['errors'])): ?><div class="alert amber-note">Sebagian bahan tidak dapat dihitung (<?= e(implode(', ', $p['errors'])) ?>): periksa tabel modul terkait.</div><?php endif ?>
  <h2><span class="mono">01</span> Ringkasan Eksekutif</h2><?php $n = 1; ?>
  <div class="rp-kpis"><?php foreach (lap_kpis($p) as [$l, $v, $sub, $tone]): ?>
    <div class="rp-kpi t-<?= e($tone) ?>"><p><?= e($l) ?></p><b><?= e($v) ?></b><small><?= e($sub) ?></small></div><?php endforeach ?></div>
  <div class="g2 rp-two">
    <div><h3 class="sub">Pesan kunci</h3><ul class="rp-msgs"><?php foreach (tm_messages($p) as $m): ?><li><?= e($m) ?></li><?php endforeach ?></ul></div>
    <div><h3 class="sub">Perlu perhatian direksi</h3>
      <?php if (!$att): ?><p class="muted">Tidak ada hal mendesak yang terdeteksi dari data.</p><?php endif ?>
      <ul class="rp-att"><?php foreach (array_slice($att, 0, 9) as $a): ?><li class="<?= e($a['lvl']) ?>"><?= e($a['text']) ?></li><?php endforeach ?></ul></div>
  </div>
</section>

<?php $sec('Pencapaian Sasaran HSE ' . (int)$p['year']); ?>
  <?php if (!$sc || !$sc['rows']): ?><p class="muted">Belum ada sasaran untuk tahun ini.</p>
  <?php else: ?>
  <p class="muted rp-note">Dievaluasi kumulatif 1 Januari s.d. <?= e(fdate($p['as_of'])) ?>. <b>Dalam Jalur</b> = memenuhi target tetapi tahun belum berakhir, atau jumlah kumulatif sesuai prorata waktu.</p>
  <div class="tbl-wrap"><table class="tbl sc-tbl"><thead><tr><th>Sasaran</th><th class="r">Target</th><th class="r">Capaian</th><th class="r">Tahun lalu</th><th>Status</th><th style="width:130px">Progres</th></tr></thead><tbody>
  <?php $cat = null; foreach ($sc['rows'] as $r): if ($r['category'] !== $cat) { $cat = $r['category']; echo '<tr class="sc-cat"><td colspan="6">' . e($cat) . '</td></tr>'; } $tone = LAP_TONE_CLASS[$r['status']] ?? 'gray'; ?>
    <tr><td><a class="lnk" href="sasaran_view.php?id=<?= (int)$r['id'] ?>"><?= e($r['title']) ?></a><small class="muted"><?= e($r['code']) ?><?= $r['owner'] ? ' · ' . e($r['owner']) : '' ?></small></td>
      <td class="r"><?= e(lap_target($r)) ?></td><td class="r"><b><?= e(lap_value($r['actual'], $r)) ?></b></td><td class="r muted"><?= e(lap_value($r['prior'], $r)) ?></td>
      <td><?= badge($r['status']) ?></td><td><div class="sc-bar"><u class="t-<?= e($tone) ?>" style="width:<?= (int)($r['pct'] ?? 0) ?>%"></u></div></td></tr>
  <?php endforeach ?></tbody></table></div>
  <?php endif ?>
</section>

<?php if ($s): $sec('Kinerja Keselamatan'); ?>
  <div class="rp-nums">
    <?php foreach ([['Jam kerja', lap_n($s['manhours'])], ['Total insiden', lap_n($s['incidents'])], ['Near miss', lap_n($s['near_miss'])], ['LTI', lap_n($s['lti'])], ['Recordable', lap_n($s['recordable'])], ['Hari hilang', lap_n($s['lost_days'])], ['LTIFR', $s['ltifr'] === null ? '—' : sasaran_fmt($s['ltifr'])], ['TRIR', $s['trir'] === null ? '—' : sasaran_fmt($s['trir'])], ['Dangerous occurrence', lap_n($s['dangerous'] ?? 0)], ['Severity rate', $s['severity'] === null ? '—' : sasaran_fmt($s['severity'])]] as [$l, $v]): ?>
      <div><span><?= e($l) ?></span><b><?= e($v) ?></b></div><?php endforeach ?>
  </div>
  <div class="rp-defs"><h3 class="sub">Definisi indikator (basis <?= number_format(K3_RATE_BASE, 0, ',', '.') ?> jam kerja)</h3><dl class="dl"><?php foreach (k3_definitions() as [$dt, $dd]): ?><div><dt><?= e($dt) ?></dt><dd><?= e($dd) ?></dd></div><?php endforeach ?></dl></div>
  <div class="g2 wide-left">
    <div><h3 class="sub">Tren insiden bulanan</h3><?php if ($s['labels']): ?><div class="legend inline"><span><i style="background:#0f766e"></i>Total</span><span><i style="background:#dc2626"></i>LTI</span></div><?= chart_area($s['labels'], ['Total' => $s['monthly_total'], 'LTI' => $s['monthly_lti']], ['#0f766e', '#dc2626']) ?><?php else: ?><p class="muted">Belum ada data.</p><?php endif ?></div>
    <div><h3 class="sub">Per kategori</h3><?= chart_hbars($s['by_category'], '#c98324') ?><h3 class="sub">Per departemen</h3><?= chart_hbars($s['by_dept'], '#1780a8') ?></div>
  </div>
</section>
<?php endif ?>

<?php foreach (lap_blocks($p) as [$id, $title, $blocks]): $sec($title); ?>
  <div class="rp-blocks"><?php foreach ($blocks as [$bt, $rows]): ?>
    <div class="rp-block"><h3 class="sub"><?= e($bt) ?></h3><dl class="dl"><?php foreach ($rows as [$l, $v]): ?><div><dt><?= e($l) ?></dt><dd><?= e($v) ?></dd></div><?php endforeach ?></dl></div>
  <?php endforeach ?></div>
  <?php if ($id === 'risk' && !empty($p['risk']['top'])): ?>
    <h3 class="sub">Risiko tertinggi yang masih aktif</h3>
    <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Kode</th><th>Aktivitas</th><th>Bahaya</th><th>Tingkat</th><th class="r">Skor</th></tr></thead><tbody>
    <?php foreach ($p['risk']['top'] as $r): ?><tr><td class="mono"><?= e($r['code']) ?></td><td><?= e($r['activity']) ?></td><td><?= e(mb_strimwidth((string)$r['hazard'], 0, 80, '…')) ?></td><td><?= badge($r['risk_level']) ?></td><td class="r"><?= (int)$r['risk_score'] ?></td></tr><?php endforeach ?></tbody></table></div>
  <?php endif ?>
</section>
<?php endforeach ?>

<?php if (!empty($p['previous'])): $v = $p['previous']; $sec('Tindak Lanjut Tinjauan Sebelumnya'); ?>
  <p class="muted rp-note"><?= e($v['code']) ?> · <?= e($v['title']) ?> (<?= e(fdate($v['date'])) ?>): <b><?= (int)$v['done'] ?></b> dari <?= (int)$v['total'] ?> selesai, <?= (int)$v['late'] ?> terlambat.</p>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Kode</th><th>Keputusan</th><th>PIC</th><th>Target</th><th>Status</th></tr></thead><tbody>
  <?php foreach ($v['rows'] as $r): ?><tr><td class="mono"><?= e($r['code']) ?></td><td><?= e($r['decision']) ?></td><td><?= e($r['pic'] ?: '—') ?></td><td><?= e(fdate($r['due'])) ?></td><td><?= badge($r['status']) ?></td></tr><?php endforeach ?></tbody></table></div>
</section>
<?php endif ?>

<?php if ($rev):
  foreach ($narr as $grp): foreach ($grp as $gt => $fields):
    $any = false; foreach ($fields as [$f]) if (trim((string)$rev[$f]) !== '') $any = true;
    $sec($gt); ?>
    <?php if (!$any): ?><p class="muted">Belum diisi.</p><?php endif ?>
    <div class="rp-narr"><?php foreach ($fields as [$f, $lbl]): if (trim((string)$rev[$f]) === '') continue; ?><h4><?= e($lbl) ?></h4><p><?= e($rev[$f]) ?></p><?php endforeach ?></div>
    <?php if ($gt === 'Keluaran Tinjauan'): ?>
      <h3 class="sub">Keputusan &amp; tindak lanjut</h3>
      <div class="tbl-wrap"><table class="tbl"><thead><tr><th>#</th><th>Keputusan</th><th>Kategori</th><th>PIC</th><th>Target</th><th>Status</th></tr></thead><tbody>
      <?php if (!$actions): ?><tr><td colspan="6" class="empty">Belum ada keputusan.</td></tr><?php endif ?>
      <?php foreach ($actions as $i => $a): ?><tr><td class="muted"><?= $i + 1 ?></td><td><?= e($a['decision']) ?><small class="muted"><?= e($a['code']) ?><?= !empty($a['capa_code']) ? ' · CAPA ' . e($a['capa_code']) : '' ?></small></td><td><?= e($a['category']) ?></td><td><?= e($a['pic_name'] ?: '—') ?></td><td><?= e(fdate($a['due_date'])) ?></td><td><?= badge($a['status']) ?></td></tr><?php endforeach ?></tbody></table></div>
    <?php endif ?>
  </section>
  <?php endforeach; endforeach;
  $sec('Peserta & Pengesahan'); ?>
  <dl class="dl"><div><dt>Pimpinan rapat</dt><dd><?= e($rev['chair_name'] ?? '—') ?></dd></div><div><dt>Lokasi</dt><dd><?= e($rev['location'] ?: '—') ?></dd></div><div><dt>Standar / lingkup</dt><dd><?= e($rev['standards'] ?: '—') ?></dd></div><div><dt>Peserta</dt><dd style="white-space:pre-wrap"><?= e($rev['attendees'] ?: '—') ?></dd></div></dl>
  <?php if ($rev['status'] === 'Disahkan'): ?>
    <div class="rp-stamp"><b>DISAHKAN SECARA DIGITAL</b><span><?= e($rev['approved_by']) ?> · <?= e(fdate(substr((string)$rev['approved_at'], 0, 10)) . ' ' . substr((string)$rev['approved_at'], 11, 5)) ?> WIB</span>
      <span class="mono">Kode verifikasi <?= e(tm_verify_code($rev['content_hash'])) ?></span><?php if ($rev['approval_note']): ?><span><?= e($rev['approval_note']) ?></span><?php endif ?></div>
  <?php else: ?>
    <div class="print-sign" style="display:grid;grid-template-columns:repeat(3,1fr);gap:12px;margin-top:14px"><?php foreach (['Disusun oleh|Petugas HSE', 'Diperiksa|HSE Manager', 'Disahkan|Direksi / Manajemen Puncak'] as $b): [$bt, $bs] = explode('|', $b); ?>
      <div class="rp-signbox"><b><?= e(mb_strtoupper($bt)) ?></b><span><?= e($bs) ?></span><i></i><em>(................................)</em></div><?php endforeach ?></div>
  <?php endif ?>
</section>
<?php endif ?>
</div>
<?php
}

// ---------------------------------------------------------------- PDF

final class LapPdf
{
    public SimplePdf $p;
    public float $y = 0;
    public const L = 40, R = 555, W = 515, BOTTOM = 790;
    private string $running;

    public function __construct(string $running) { $this->p = new SimplePdf(); $this->running = self::clean($running); }
    public static function clean(string $t): string { return strtr($t, ['≤' => '<=', '≥' => '>=', '→' => '->', '≈' => '~', '−' => '-', '✓' => 'v', "\u{00A0}" => ' ']); }

    public function nextPage(): void
    {
        $this->p->addPage();
        $this->p->rect(0, 0, SimplePdf::W, 6, '#0f766e');
        $this->p->text(self::L, 30, $this->running, 7.5, true, '#6b7f7b', .8);
        $this->p->line(self::L, 38, self::R, 38, '#e3eae8');
        $this->y = 58;
    }
    public function need(float $h): void { if ($this->y + $h > self::BOTTOM) $this->nextPage(); }
    public function gap(float $h): void { $this->y += $h; }

    public function h2(string $num, string $t): void
    {
        $this->need(48); $this->y += 8;
        $this->p->text(self::L, $this->y + 10, $num, 9, true, '#0f766e', 1);
        $this->p->text(self::L + 24, $this->y + 10, self::clean(mb_strtoupper($t)), 10.5, true, '#10302c', .6);
        $this->p->line(self::L, $this->y + 17, self::R, $this->y + 17, '#cfd9d6');
        $this->y += 30;
    }
    public function h3(string $t): void { $this->need(26); $this->p->text(self::L, $this->y + 8, self::clean($t), 9, true, '#0f766e'); $this->y += 17; }

    public function para(string $t, float $size = 9.5, bool $bold = false, string $color = '#10302c', float $x = self::L, float $w = self::W): void
    {
        $lh = $size * 1.4;
        foreach ($this->p->wrap(self::clean($t), $w, $size, $bold) as $ln) { $this->need($lh); $this->p->text($x, $this->y + $size, $ln, $size, $bold, $color); $this->y += $lh; }
    }
    public function bullets(array $items, array $colors = []): void
    {
        foreach ($items as $i => $t) {
            $lines = $this->p->wrap(self::clean($t), self::W - 14, 9.5); $this->need(count($lines) * 13.5 + 2);
            $this->p->rect(self::L + 1, $this->y + 3.5, 4.5, 4.5, $colors[$i] ?? '#0f766e');
            foreach ($lines as $ln) { $this->p->text(self::L + 13, $this->y + 9.5, $ln, 9.5); $this->y += 13.5; }
            $this->y += 2;
        }
    }
    /** Kartu angka: $tiles = [[label, nilai, keterangan, warna]] */
    public function tiles(array $tiles, int $cols = 4, float $h = 58): void
    {
        $gap = 8; $w = (self::W - $gap * ($cols - 1)) / $cols;
        foreach (array_chunk($tiles, $cols) as $row) {
            $this->need($h + 8);
            foreach ($row as $i => [$l, $v, $sub, $col]) {
                $x = self::L + $i * ($w + $gap);
                $this->p->rect($x, $this->y, $w, $h, '#ffffff', '#e3eae8'); $this->p->rect($x, $this->y, 3, $h, $col);
                $this->p->text($x + 11, $this->y + 14, self::clean(mb_strtoupper($l)), 6.5, true, '#6b7f7b', .5);
                $this->p->text($x + 11, $this->y + 37, self::clean($v), 19, true, '#10302c');
                $ln = $this->p->wrap(self::clean($sub), $w - 16, 6.8); if (isset($ln[0]) && $ln[0] !== '') $this->p->text($x + 11, $this->y + 49, $ln[0], 6.8, false, '#6b7f7b');
            }
            $this->y += $h + 8;
        }
    }
    /** Tabel dengan baris yang dapat melipat. $cols = [[judul, lebar, rata]]; sel: string atau ['t'=>, 'c'=>warna, 'b'=>tebal] atau ['bar'=>persen, 'c'=>warna] */
    public function table(array $cols, array $rows, float $size = 8.2): void
    {
        $hdr = function () use ($cols, $size) {
            $this->need(24);
            $this->p->rect(self::L, $this->y, self::W, 18, '#eef3f2'); $x = self::L;
            foreach ($cols as [$t, $w, $al]) { $this->p->text($al === 'r' ? $x + $w - 5 : $x + 5, $this->y + 12.5, self::clean(mb_strtoupper($t)), 6.6, true, '#53665f', .4, $al === 'r' ? 'r' : 'l'); $x += $w; }
            $this->y += 18;
        };
        $hdr();
        foreach ($rows as $row) {
            if (isset($row['cat'])) { $this->need(24); $this->p->rect(self::L, $this->y, self::W, 15, '#f6faf9'); $this->p->text(self::L + 5, $this->y + 10.5, self::clean(mb_strtoupper($row['cat'])), 6.8, true, '#0f766e', .6); $this->y += 15; continue; }
            $lh = $size * 1.35; $maxL = 1; $cells = [];
            foreach ($cols as $i => [$t, $w, $al]) {
                $c = $row[$i] ?? ''; if (!is_array($c)) $c = ['t' => (string)$c];
                $c['lines'] = isset($c['bar']) ? [''] : $this->p->wrap(self::clean((string)($c['t'] ?? '')), $w - 10, $size, !empty($c['b']));
                $maxL = max($maxL, count($c['lines'])); $cells[$i] = $c;
            }
            $h = max(18, $maxL * $lh + 8);
            if ($this->y + $h > self::BOTTOM) { $this->nextPage(); $hdr(); }
            $x = self::L;
            foreach ($cols as $i => [$t, $w, $al]) {
                $c = $cells[$i];
                if (isset($c['bar'])) {
                    $this->p->rect($x + 5, $this->y + $h / 2 - 2.5, $w - 12, 5, '#eef3f2'); $bw = max(0, min(100, (int)$c['bar'])) * ($w - 12) / 100;
                    if ($bw > 0) $this->p->rect($x + 5, $this->y + $h / 2 - 2.5, $bw, 5, $c['c'] ?? '#0f766e');
                } else foreach ($c['lines'] as $k => $ln) $this->p->text($al === 'r' ? $x + $w - 5 : $x + 5, $this->y + 4 + $size + $k * $lh, $ln, $size, !empty($c['b']), $c['c'] ?? '#10302c', 0, $al === 'r' ? 'r' : 'l');
                $x += $w;
            }
            $this->y += $h; $this->p->line(self::L, $this->y, self::R, $this->y, '#eef3f2');
        }
        $this->y += 6;
    }
    /** Grafik batang bulanan sederhana (total & LTI) */
    public function monthBars(array $labels, array $tot, array $lti): void
    {
        $n = count($labels); if (!$n) return; $h = 80; $this->need($h + 30);
        $max = max(1, max($tot ?: [0])); $bw = min(26, (self::W - 20) / $n - 6); $step = (self::W - 20) / $n; $base = $this->y + $h;
        $this->p->line(self::L, $base, self::R, $base, '#cfd9d6');
        foreach ($labels as $i => $lb) {
            $x = self::L + 10 + $i * $step + ($step - $bw) / 2; $bh = $tot[$i] * ($h - 14) / $max;
            if ($bh > 0) $this->p->rect($x, $base - $bh, $bw, $bh, '#0f766e');
            if (($lti[$i] ?? 0) > 0) { $lh = $lti[$i] * ($h - 14) / $max; $this->p->rect($x + $bw * .28, $base - $lh, $bw * .44, $lh, '#dc2626'); }
            $this->p->text($x + $bw / 2, $base + 10, $lb, 6.8, false, '#6b7f7b', 0, 'c');
            if ($tot[$i] > 0) $this->p->text($x + $bw / 2, $base - $bh - 3, (string)$tot[$i], 6.8, true, '#10302c', 0, 'c');
        }
        $this->p->rect(self::L, $base + 17, 6, 6, '#0f766e'); $this->p->text(self::L + 10, $base + 23, 'Total insiden', 6.8, false, '#6b7f7b');
        $this->p->rect(self::L + 80, $base + 17, 6, 6, '#dc2626'); $this->p->text(self::L + 90, $base + 23, 'LTI', 6.8, false, '#6b7f7b');
        $this->y = $base + 32;
    }
}

function lap_build_pdf(array $p, ?array $rev, array $actions, string $printedBy, ?string $integrity = null): string
{
    $TONE = ['green' => '#16a34a', 'blue' => '#1780a8', 'amber' => '#c98324', 'red' => '#dc2626', 'gray' => '#8a9b97'];
    $title = $rev ? (string)$rev['title'] : 'Kinerja HSE ' . $p['year'];
    $w = new LapPdf($p['company'] . ' · Laporan Direksi · ' . $title);
    $pdf = $w->p;

    // sampul / kepala halaman 1
    $pdf->rect(0, 0, SimplePdf::W, 128, '#0f766e');
    brand_pdf_mark($pdf, 40, 28, 34, '#0f766e');
    $pdf->text(86, 42, LapPdf::clean(mb_strtoupper($p['company'])), 11, true, '#ffffff', 1.6);
    $pdf->text(86, 55, 'LAPORAN DIREKSI  ·  KINERJA HSE & TINJAUAN MANAJEMEN', 7, false, '#a7ddd5', 1.2);
    if ($rev) { $pdf->text(555, 40, 'NOMOR TINJAUAN', 7, true, '#a7ddd5', 1.4, 'r'); $pdf->text(555, 58, (string)$rev['code'], 14, true, '#ffffff', 0, 'r'); }
    foreach ($pdf->wrap(LapPdf::clean($title), 515, 21, true) as $i => $ln) if ($i < 2) $pdf->text(40, 92 + $i * 24, $ln, 21, true, '#ffffff');
    $pdf->text(40, 120, LapPdf::clean('Periode ' . fdate($p['start']) . ' - ' . fdate($p['end']) . '  ·  data s.d. ' . fdate($p['as_of']) . ($rev ? '  ·  Status: ' . $rev['status'] : '  ·  Pratinjau (data langsung)')), 8, false, '#a7ddd5');
    $w->y = 148;
    if ($integrity) { $w->para('PERINGATAN: ' . $integrity, 8.5, true, '#dc2626'); $w->gap(6); }

    $w->h2('01', 'Ringkasan Eksekutif');
    $tiles = []; foreach (lap_kpis($p) as [$l, $v, $sub, $tone]) $tiles[] = [$l, $v, $sub, $TONE[$tone] ?? '#8a9b97'];
    $w->tiles($tiles);
    $w->h3('Pesan kunci'); $w->bullets(tm_messages($p)); $w->gap(6);
    $att = $p['attention'] ?? [];
    $w->h3('Perlu perhatian direksi');
    if (!$att) $w->para('Tidak ada hal mendesak yang terdeteksi dari data.', 9, false, '#6b7f7b');
    else $w->bullets(array_map(fn($a) => $a['text'], array_slice($att, 0, 9)), array_map(fn($a) => $a['lvl'] === 'red' ? '#dc2626' : '#c98324', array_slice($att, 0, 9)));

    $num = 2;
    $w->h2(sprintf('%02d', $num++), 'Pencapaian Sasaran HSE ' . $p['year']);
    $sc = $p['scorecard'] ?? null;
    if (!$sc || empty($sc['rows'])) $w->para('Belum ada sasaran untuk tahun ini.', 9, false, '#6b7f7b');
    else {
        $w->para('Dievaluasi kumulatif 1 Januari s.d. ' . fdate($p['as_of']) . '. Dalam Jalur = memenuhi target tetapi tahun belum berakhir, atau jumlah kumulatif sesuai prorata waktu.', 7.8, false, '#6b7f7b'); $w->gap(4);
        $rows = []; $cat = null;
        foreach ($sc['rows'] as $r) {
            if ($r['category'] !== $cat) { $cat = $r['category']; $rows[] = ['cat' => $cat]; }
            $col = $TONE[LAP_TONE_CLASS[$r['status']] ?? 'gray'];
            $rows[] = [['t' => $r['title'] . ($r['owner'] ? ' (' . $r['owner'] . ')' : '')], lap_target($r), ['t' => lap_value($r['actual'], $r), 'b' => 1], ['t' => lap_value($r['prior'], $r), 'c' => '#6b7f7b'], ['t' => $r['status'], 'c' => $col, 'b' => 1], ['bar' => $r['pct'] ?? 0, 'c' => $col]];
        }
        $w->table([['Sasaran', 175, 'l'], ['Target', 62, 'r'], ['Capaian', 66, 'r'], ['Thn lalu', 58, 'r'], ['Status', 76, 'l'], ['Progres', 78, 'l']], $rows);
    }

    if ($s = $p['safety'] ?? null) {
        $w->h2(sprintf('%02d', $num++), 'Kinerja Keselamatan');
        $w->tiles([['Jam kerja', lap_n($s['manhours']), '', '#1780a8'], ['Total insiden', lap_n($s['incidents']), lap_n($s['near_miss']) . ' near miss', '#0f766e'], ['LTI / Recordable', $s['lti'] . ' / ' . $s['recordable'], lap_n($s['lost_days']) . ' hari hilang', '#dc2626'],
            ['LTIFR · TRIR', ($s['ltifr'] === null ? '—' : sasaran_fmt($s['ltifr'])) . ' · ' . ($s['trir'] === null ? '—' : sasaran_fmt($s['trir'])), 'severity ' . ($s['severity'] === null ? '—' : sasaran_fmt($s['severity'])), '#c98324']], 4, 54);
        $w->h3('Definisi indikator (basis 1.000.000 jam kerja)');
        foreach (k3_definitions() as [$dt, $dd]) $w->para($dt . ': ' . $dd, 8);
        $w->h3('Tren insiden bulanan'); $w->monthBars($s['labels'], $s['monthly_total'], $s['monthly_lti']);
        $cat = []; foreach ($s['by_category'] as $k => $v) $cat[] = [$k, ['t' => (string)$v, 'b' => 1]];
        $dep = []; foreach ($s['by_dept'] as $k => $v) $dep[] = [$k, ['t' => (string)$v, 'b' => 1]];
        if ($cat) { $w->h3('Insiden per kategori'); $w->table([['Kategori', 415, 'l'], ['Jumlah', 100, 'r']], array_map(fn($r) => [$r[0], $r[1]], $cat)); }
        if ($dep) { $w->h3('Insiden per departemen (teratas)'); $w->table([['Departemen', 415, 'l'], ['Jumlah', 100, 'r']], array_map(fn($r) => [$r[0], $r[1]], $dep)); }
    }

    foreach (lap_blocks($p) as [$id, $t, $blocks]) {
        $w->h2(sprintf('%02d', $num++), $t);
        foreach ($blocks as [$bt, $items]) {
            $w->h3($bt);
            $w->table([['Uraian', 335, 'l'], ['Nilai', 180, 'r']], array_map(fn($it) => [$it[0], ['t' => $it[1], 'b' => 1]], $items));
        }
        if ($id === 'risk' && !empty($p['risk']['top'])) {
            $w->h3('Risiko tertinggi yang masih aktif');
            $w->table([['Kode', 62, 'l'], ['Aktivitas', 150, 'l'], ['Bahaya', 205, 'l'], ['Tingkat', 56, 'l'], ['Skor', 42, 'r']],
                array_map(fn($r) => [$r['code'], $r['activity'], mb_strimwidth((string)$r['hazard'], 0, 90, '…'), ['t' => $r['risk_level'], 'b' => 1, 'c' => in_array($r['risk_level'], ['Ekstrem', 'Tinggi'], true) ? '#dc2626' : '#c98324'], (string)$r['risk_score']], $p['risk']['top']));
        }
    }

    if (!empty($p['previous'])) {
        $v = $p['previous'];
        $w->h2(sprintf('%02d', $num++), 'Tindak Lanjut Tinjauan Sebelumnya');
        $w->para($v['code'] . ' · ' . $v['title'] . ' (' . fdate($v['date']) . '): ' . $v['done'] . ' dari ' . $v['total'] . ' selesai, ' . $v['late'] . ' terlambat.', 8.5, false, '#6b7f7b'); $w->gap(4);
        $w->table([['Kode', 62, 'l'], ['Keputusan', 235, 'l'], ['PIC', 90, 'l'], ['Target', 62, 'l'], ['Status', 66, 'l']],
            array_map(fn($r) => [$r['code'], $r['decision'], (string)($r['pic'] ?: '—'), fdate($r['due']), ['t' => $r['status'], 'b' => 1, 'c' => $r['status'] === 'Terlambat' ? '#dc2626' : ($r['status'] === 'Selesai' ? '#16a34a' : '#10302c')]], $v['rows']));
    }

    if ($rev) {
        foreach (lap_narratives() as $grp) foreach ($grp as $gt => $fields) {
            $w->h2(sprintf('%02d', $num++), $gt);
            $any = false;
            foreach ($fields as [$f, $lbl]) { if (trim((string)$rev[$f]) === '') continue; $any = true; $w->h3($lbl); $w->para((string)$rev[$f]); $w->gap(4); }
            if (!$any) $w->para('Belum diisi.', 9, false, '#6b7f7b');
            if ($gt === 'Keluaran Tinjauan') {
                $w->h3('Keputusan & tindak lanjut');
                $rows = []; foreach ($actions as $i => $a) $rows[] = [(string)($i + 1), $a['decision'] . "\n" . $a['code'], $a['category'], (string)($a['pic_name'] ?: '—'), fdate($a['due_date']), ['t' => $a['status'], 'b' => 1]];
                if (!$rows) $w->para('Belum ada keputusan.', 9, false, '#6b7f7b');
                else $w->table([['#', 22, 'l'], ['Keputusan', 220, 'l'], ['Kategori', 80, 'l'], ['PIC', 85, 'l'], ['Target', 56, 'l'], ['Status', 52, 'l']], $rows);
            }
        }
        $w->h2(sprintf('%02d', $num++), 'Peserta & Pengesahan');
        $w->table([['Uraian', 130, 'l'], ['Keterangan', 385, 'l']], [['Pimpinan rapat', (string)($rev['chair_name'] ?? '—')], ['Lokasi', (string)($rev['location'] ?: '—')], ['Standar / lingkup', (string)($rev['standards'] ?: '—')], ['Peserta', (string)($rev['attendees'] ?: '—')]]);
        $w->need(110); $y = $w->y + 6;
        if ($rev['status'] === 'Disahkan') {
            $pdf->rect(LapPdf::L, $y, LapPdf::W, 70, '#f3fbf9', '#0f766e', .8);
            $pdf->text(LapPdf::L + 14, $y + 20, 'DISAHKAN SECARA DIGITAL', 9, true, '#0f766e', 1.2);
            $pdf->text(LapPdf::L + 14, $y + 38, LapPdf::clean((string)$rev['approved_by'] . '  ·  ' . fdate(substr((string)$rev['approved_at'], 0, 10)) . ' ' . substr((string)$rev['approved_at'], 11, 5) . ' WIB'), 10, true);
            $pdf->text(LapPdf::L + 14, $y + 54, 'Kode verifikasi ' . tm_verify_code($rev['content_hash']) . ($rev['approval_note'] ? '  ·  ' . LapPdf::clean(mb_strimwidth((string)$rev['approval_note'], 0, 70, '…')) : ''), 8, false, '#6b7f7b');
            $w->y = $y + 80;
        } else {
            $bw = (LapPdf::W - 24) / 3;
            foreach ([['Disusun oleh', 'Petugas HSE'], ['Diperiksa', 'HSE Manager'], ['Disahkan', 'Direksi / Manajemen Puncak']] as $i => [$a, $b]) {
                $x = LapPdf::L + $i * ($bw + 12);
                $pdf->rect($x, $y, $bw, 92, null, '#cfd9d6'); $pdf->text($x + 8, $y + 14, mb_strtoupper($a), 7.5, true, '#0f766e', 1); $pdf->text($x + 8, $y + 26, $b, 7.5, false, '#6b7f7b');
                $pdf->line($x + 8, $y + 72, $x + $bw - 8, $y + 72, '#8da09c'); $pdf->text($x + 8, $y + 84, '(................................)', 8);
            }
            $w->y = $y + 100;
        }
    }

    // nomor halaman & keterangan cetak
    $np = $pdf->pageCount();
    for ($i = 0; $i < $np; $i++) {
        $pdf->setPage($i);
        $pdf->line(LapPdf::L, 812, LapPdf::R, 812, '#e3eae8');
        $pdf->text(LapPdf::L, 824, LapPdf::clean('Dicetak oleh ' . $printedBy . ' · ' . fdate(date('Y-m-d')) . ' ' . date('H.i') . ' · QHSES ERP'), 7, false, '#6b7f7b');
        $pdf->text(LapPdf::R, 824, 'Halaman ' . ($i + 1) . ' dari ' . $np, 7, false, '#6b7f7b', 0, 'r');
    }
    return $pdf->output('Laporan Direksi - ' . $title);
}
