<?php
// Bukti Audit per Klausul ISO (9001 / 14001 / 45001): menautkan dokumen terkendali, rekaman modul, dan temuan audit ke tiap klausul.
// Tidak ada tabel baru. Pemetaan klausul ke modul ada di includes/bukti_audit.php (ba_catalog). Hanya bukti dari menu yang
// boleh dibuka akun ini yang ditampilkan.
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/bukti_audit.php';
require_login();
menu_require('bukti_audit');   // Akses Menu User

$std = (string)($_GET['std'] ?? '9001');
if (!isset(BA_STD[$std])) $std = '9001';
$year = isset($_GET['y']) && $_GET['y'] !== '' ? (int)$_GET['y'] : 0;   // 0 = semua tahun
if ($year !== 0 && ($year < 2000 || $year > 2100)) $year = 0;
$V = ba_build($std, $year);
$meta = $V['meta']; $sum = $V['summary'];
$stLbl = ['full' => ['Bukti lengkap', 'green'], 'part' => ['Sebagian', 'amber'], 'none' => ['Belum ada bukti', 'red']];

// ---------- ekspor indeks bukti (CSV)
if (($_GET['export'] ?? '') === 'csv') {
    while (ob_get_level()) ob_end_clean();
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="Bukti_Audit_' . $std . ($year ? '_' . $year : '') . '.csv"');
    header('Cache-Control: private, no-store');
    $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF");
    fputcsv($o, ['Standar', 'Klausul', 'Judul klausul', 'Status bukti', 'Jenis bukti', 'Sumber', 'Kode / No.', 'Uraian', 'Tanggal', 'Keterangan']);
    foreach ($V['clauses'] as $c) {
        $base = [$meta['name'], $c['no'], $c['title'], $stLbl[$c['status']][0]];
        foreach ($c['docs'] as $d) fputcsv($o, array_map('ba_csv_cell', array_merge($base, ['Dokumen', 'Pengendalian Dokumen', $d['doc_no'], $d['title'], (string)$d['effective_date'], $d['doc_type'] . ' · Rev ' . (int)$d['rev_no'] . ' · ' . $d['status']])));
        foreach ($c['recs'] as $k => $r) {
            $lbl = ba_sources()[$k]['label'];
            if ($r['count'] === 0) continue;
            foreach ($r['items'] as $it) fputcsv($o, array_map('ba_csv_cell', array_merge($base, ['Rekaman', $lbl, $it['c'], $it['t'], (string)$it['d'], 'total ' . $r['count'] . ' rekaman (3 terbaru)'])));
        }
        foreach ($c['finds'] as $f) fputcsv($o, array_map('ba_csv_cell', array_merge($base, ['Temuan', 'Temuan Audit ' . $f['audit_code'], $f['code'], $f['description'], (string)$f['due_date'], $f['grade'] . ' · ' . $f['status']])));
    }
    fclose($o); exit;
}

$qs = function (array $o) use ($std, $year): string { return 'bukti_audit.php?' . http_build_query(array_filter(array_merge(['std' => $std, 'y' => $year ?: null], $o), fn($v) => $v !== null && $v !== '')); };
$yNow = (int)date('Y');

layout_top('Bukti Audit per Klausul ISO', 'bukti_audit');
?>
<style>
.ba-tabs{display:flex;gap:8px;flex-wrap:wrap;margin:0 0 14px}
.ba-tabs a{padding:8px 14px;border:1px solid var(--line);border-radius:10px;background:var(--card);color:var(--ink);text-decoration:none;font-weight:600;font-size:13px}
.ba-tabs a.on{border-color:var(--teal-t);color:var(--teal-t)}
.ba-tools{display:flex;gap:10px;align-items:center;flex-wrap:wrap;margin:0 0 16px}
.ba-tools select{width:auto}
.ba-sum{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:12px;margin-bottom:16px}
.ba-sum div{background:var(--card);border:1px solid var(--line);border-radius:10px;padding:12px 14px}
.ba-sum b{display:block;font-size:24px;font-weight:600;line-height:1.2}
.ba-sum span{font-size:12px;color:var(--mut)}
.ba-grp{font:500 11px var(--m,monospace);letter-spacing:.14em;text-transform:uppercase;color:var(--mut);margin:22px 0 8px}
details.ba-c{background:var(--card);border:1px solid var(--line);border-left:4px solid var(--line);border-radius:10px;margin-bottom:10px}
details.ba-c.s-full{border-left-color:var(--green)}details.ba-c.s-part{border-left-color:var(--amber)}details.ba-c.s-none{border-left-color:var(--red)}
details.ba-c>summary{cursor:pointer;list-style:none;padding:12px 14px;display:flex;gap:10px;align-items:center;flex-wrap:wrap}
details.ba-c>summary::-webkit-details-marker{display:none}
.ba-no{font:600 13px var(--m,monospace);min-width:44px;color:var(--teal-t)}
.ba-t{flex:1;min-width:200px;font-weight:600}
.ba-t small{display:block;font-weight:400;color:var(--mut);font-size:12px}
.ba-b{padding:0 14px 14px;display:grid;gap:14px}
.ba-b h4{margin:0 0 6px;font-size:12px;letter-spacing:.06em;text-transform:uppercase;color:var(--mut)}
.ba-b ul{list-style:none;margin:0;padding:0;display:grid;gap:6px}
.ba-b li{background:var(--raised);border-radius:8px;padding:8px 10px;font-size:13px}
.ba-b li a{color:var(--teal-t);text-decoration:none;font-weight:600}
.ba-b li small{color:var(--mut)}
.ba-src{font-weight:600}
.ba-none{color:var(--mut);font-size:13px;margin:0}
@media print{.ba-tools,.ba-tabs a:not(.on){display:none!important}details.ba-c{break-inside:avoid}}
</style>
<div class="page-head">
  <div><p class="mono eyebrow">BUKTI AUDIT · <?= e(strtoupper($meta['name'])) ?></p>
    <h1>Bukti Audit per Klausul</h1>
    <p class="muted"><?= e($meta['title']) ?>: dokumen, rekaman, dan temuan audit yang tertaut ke tiap klausul. Pemetaan klausul ke modul mengikuti katalog sistem; klausul tanpa bukti tampil merah.</p></div>
  <div class="head-acts"><a class="btn" href="<?= e($qs(['export' => 'csv'])) ?>"><?= icon('download', 15) ?> Indeks CSV</a><button class="btn" type="button" onclick="window.print()"><?= icon('printer', 15) ?> Cetak</button></div>
</div>

<div class="ba-tabs"><?php foreach (BA_STD as $k => $m): ?><a class="<?= $k === $std ? 'on' : '' ?>" href="<?= e('bukti_audit.php?' . http_build_query(array_filter(['std' => $k, 'y' => $year ?: null]))) ?>"><?= e($m['short']) ?></a><?php endforeach ?></div>
<form class="ba-tools" method="get"><input type="hidden" name="std" value="<?= e($std) ?>">
  <label>Periode rekaman &amp; audit <select name="y" onchange="this.form.submit()"><option value="">Semua tahun</option><?php for ($i = $yNow; $i >= $yNow - 5; $i--): ?><option value="<?= $i ?>"<?= $year === $i ? ' selected' : '' ?>><?= $i ?></option><?php endfor ?></select></label>
  <button type="button" class="btn" onclick="document.querySelectorAll('details.ba-c').forEach(function(d){d.open=true})">Buka semua</button>
  <button type="button" class="btn" onclick="document.querySelectorAll('details.ba-c').forEach(function(d){d.open=false})">Tutup semua</button>
</form>

<?php if ($V['errors']): ?><div class="alert amber-note">Sebagian sumber tidak dapat dibaca dan tidak dihitung: <?= e(implode(', ', $V['errors'])) ?>. Periksa log server bila berlanjut.</div><?php endif ?>
<?php if ($V['hidden']): ?><p class="muted" style="font-size:12px;margin:0 0 12px">Sebagian sumber bukti tidak ditampilkan karena menunya belum diberikan ke akun Anda; status klausul dihitung dari bukti yang dapat Anda lihat.</p><?php endif ?>

<div class="ba-sum">
  <div><b><?= (int)$sum['total'] ?></b><span>Klausul dipetakan</span></div>
  <div><b><?= (int)$sum['full'] ?></b><span>Bukti lengkap</span></div>
  <div><b><?= (int)$sum['part'] ?></b><span>Sebagian</span></div>
  <div><b><?= (int)$sum['none'] ?></b><span>Belum ada bukti</span></div>
  <div><b><?= (int)$sum['open_find'] ?></b><span>Temuan belum selesai</span></div>
</div>

<?php $lastMain = null; foreach ($V['clauses'] as $c):
    $main = explode('.', $c['no'])[0];
    if ($main !== $lastMain): $lastMain = $main; ?><p class="ba-grp">Klausul <?= e($main) ?> · <?= e(BA_MAIN[$main] ?? '') ?></p><?php endif;
    [$sl, $sc] = $stLbl[$c['status']]; ?>
<details class="ba-c s-<?= e($c['status']) ?>" id="c-<?= e($c['no']) ?>"<?= ($c['status'] === 'none' || $c['open_find']) ? ' open' : '' ?>>
  <summary><span class="ba-no"><?= e($c['no']) ?></span>
    <span class="ba-t"><?= e($c['title']) ?><small><?= e($c['desc']) ?></small></span>
    <span class="badge b-<?= $sc ?>"><?= e($sl) ?></span>
    <span class="badge b-gray"><?= count($c['docs']) ?> dokumen</span>
    <span class="badge b-gray"><?= array_sum(array_column($c['recs'], 'count')) ?> rekaman</span>
    <?php if ($c['finds']): ?><span class="badge b-<?= $c['open_find'] ? 'red' : 'gray' ?>"><?= count($c['finds']) ?> temuan<?= $c['open_find'] ? ' · ' . $c['open_find'] . ' terbuka' : '' ?></span><?php endif ?>
  </summary>
  <div class="ba-b">
    <section><h4>Dokumen terkendali</h4>
      <?php if (!$c['docs']): ?><p class="ba-none">Belum ada dokumen yang cocok. Dokumen dicocokkan dari jenis dokumen dan kata kunci pada judul / catatan; pastikan judul atau catatan dokumen menyebut topik klausul ini.</p>
      <?php else: ?><ul><?php foreach (array_slice($c['docs'], 0, 8) as $d): $late = $d['review_date'] && $d['review_date'] < date('Y-m-d'); ?>
        <li><a href="module.php?m=documents&amp;a=edit&amp;id=<?= (int)$d['id'] ?>"><?= e($d['doc_no']) ?></a> · <?= e($d['title']) ?> <small>(<?= e($d['doc_type']) ?>, Rev <?= (int)$d['rev_no'] ?>, <?= e($d['status']) ?><?= $late ? ', lewat jadwal tinjau ' . e(fdate($d['review_date'])) : '' ?>)</small></li>
      <?php endforeach ?></ul>
      <?php if (count($c['docs']) > 8): ?><p class="ba-none" style="margin-top:6px">+ <?= count($c['docs']) - 8 ?> dokumen lain · <a class="lnk" href="dokumen_daftar.php">Buka daftar dokumen</a></p><?php endif ?><?php endif ?></section>

    <section><h4>Rekaman terkait</h4>
      <?php if (!$c['src']): ?><p class="ba-none">Klausul ini dibuktikan dengan dokumen; tidak ada modul rekaman yang dipetakan.</p>
      <?php elseif (!$c['recs']): ?><p class="ba-none">Belum ada sumber rekaman yang dapat ditampilkan.</p>
      <?php else: ?><ul><?php foreach ($c['recs'] as $k => $r): $def = ba_sources()[$k]; ?>
        <li><span class="ba-src"><a href="module.php?m=<?= e($def['menu']) ?>"><?= e($def['label']) ?></a></span> · <?= $r['count'] ?> rekaman<?= $r['last'] ? ', terakhir ' . e(fdate($r['last'])) : '' ?>
          <?php if ($r['count'] === 0): ?><small>— belum ada data<?= $year ? ' pada ' . $year : '' ?></small><?php endif ?>
          <?php foreach ($r['items'] as $it): ?><br><small><a href="module.php?m=<?= e($def['menu']) ?>&amp;a=edit&amp;id=<?= (int)$it['id'] ?>"><?= e($it['c']) ?></a> · <?= e(mb_strimwidth((string)$it['t'], 0, 90, '…')) ?> · <?= e(fdate($it['d'])) ?></small><?php endforeach ?></li>
      <?php endforeach ?></ul><?php endif ?></section>

    <section><h4>Temuan audit pada klausul ini</h4>
      <?php if (!$c['finds']): ?><p class="ba-none">Tidak ada temuan<?= $year ? ' pada ' . $year : '' ?> yang menyebut klausul ini.</p>
      <?php else: ?><ul><?php foreach ($c['finds'] as $f): ?>
        <li><a href="module.php?m=findings&amp;a=edit&amp;id=<?= (int)$f['id'] ?>"><?= e($f['code']) ?></a> · <span class="badge b-<?= $f['status'] === 'Selesai' ? 'green' : ($f['grade'] === 'Major NC' ? 'red' : 'amber') ?>"><?= e($f['grade']) ?> · <?= e($f['status']) ?></span>
          <?= e(mb_strimwidth((string)$f['description'], 0, 140, '…')) ?> <small>(audit <?= e($f['audit_code']) ?>, klausul diketik “<?= e($f['clause']) ?>”<?= $f['match'] === 'parent' ? ', klausul induk' : '' ?>)</small></li>
      <?php endforeach ?></ul><?php endif ?></section>
  </div>
</details>
<?php endforeach ?>

<?php if ($V['unmapped']): ?>
<p class="ba-grp">Temuan yang belum terpetakan ke klausul</p>
<div class="card pad"><p class="muted" style="margin-top:0">Nomor klausul pada temuan ini tidak cocok dengan klausul di atas (kosong, terlalu umum, atau bukan nomor <?= e($meta['short']) ?>). Perbaiki isian Klausul pada temuan agar muncul di klausulnya.</p>
  <ul class="ba-list" style="list-style:none;margin:0;padding:0;display:grid;gap:6px"><?php foreach ($V['unmapped'] as $f): ?>
    <li><a class="lnk" href="module.php?m=findings&amp;a=edit&amp;id=<?= (int)$f['id'] ?>"><?= e($f['code']) ?></a> · <?= e($f['grade']) ?> · <?= e($f['status']) ?> · klausul “<?= e($f['clause'] ?: '—') ?>” · <?= e(mb_strimwidth((string)$f['description'], 0, 120, '…')) ?></li>
  <?php endforeach ?></ul></div>
<?php endif ?>

<p class="muted" style="font-size:12px;margin-top:18px">Catatan: halaman ini adalah indeks bukti, bukan pengganti penilaian auditor. Status “Bukti lengkap” berarti ada dokumen dan rekaman yang tertaut pada klausul, bukan berarti isinya sudah memenuhi persyaratan.</p>
<script>window.addEventListener('beforeprint',function(){document.querySelectorAll('details.ba-c').forEach(function(d){d.open=true})});</script>
<?php layout_bottom();
