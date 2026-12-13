<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';
require_login();
menu_require('limbah_neraca');   // Akses Menu User
if (!lb3_ready()) { http_response_code(500); exit('Tabel modul Limbah B3 belum ada. Jalankan migrate_limbah.sql.'); }

[$from, $to] = lb3_get_range();
$ton = ($_GET['satuan'] ?? 'kg') === 'ton'; $div = $ton ? 1000.0 : 1.0; $dec = $ton ? 3 : 2;
$nr = lb3_neraca($from, $to);
$fmt = fn($v) => lb3_num((float)$v / $div, $dec);

if (isset($_GET['csv'])) {
    $rows = [];
    foreach ($nr['rows'] as $r) {
        $line = [$r['code']['code'], $r['code']['name'], $r['code']['hazard_cat'], lb3_csv_n($r['open'] / $div, $dec), lb3_csv_n($r['gen'] / $div, $dec)];
        foreach (LB3_DEST as $k) $line[] = lb3_csv_n($r['out'][$k] / $div, $dec);
        $rows[] = array_merge($line, [lb3_csv_n($r['close'] / $div, $dec), lb3_csv_n($r['unmanaged'] / $div, $dec)]);
    }
    $t = $nr['tot']; $line = ['TOTAL', '', '', lb3_csv_n($t['open'] / $div, $dec), lb3_csv_n($t['gen'] / $div, $dec)];
    foreach (LB3_DEST as $k) $line[] = lb3_csv_n($t['out'][$k] / $div, $dec);
    $rows[] = array_merge($line, [lb3_csv_n($t['close'] / $div, $dec), lb3_csv_n($t['unmanaged'] / $div, $dec)]);
    lb3_csv('neraca_limbah_b3_' . $from . '_' . $to . '.csv',
        array_merge(['Kode LB3', 'Jenis Limbah B3', 'Kategori Bahaya', 'Saldo Awal (' . ($ton ? 'ton' : 'kg') . ')', 'Dihasilkan (' . ($ton ? 'ton' : 'kg') . ')'],
            array_map(fn($k) => 'Diserahkan: ' . $k, LB3_DEST), ['Sisa Akhir di TPS', 'Belum Terkelola (melebihi batas simpan)']), $rows);
}

layout_top('Neraca Limbah B3', 'limbah_neraca');
$q = $_GET; unset($q['csv']); $csvUrl = 'limbah_neraca.php?' . http_build_query($q + ['from' => $from, 'to' => $to]) . '&csv=1';
lb3_print_head('NERACA LIMBAH B3', $from, $to);
?>
<style>@media print{@page{size:A4 landscape;margin:10mm}.reg td,.reg th{font-size:8.5pt}}</style>
<div class="page-head no-print">
  <div><p class="mono eyebrow">LIMBAH B3</p><h1>Neraca Limbah B3</h1>
    <p class="muted">Kinerja pengelolaan per kode limbah dalam satu periode: saldo awal + dihasilkan − diserahkan = sisa akhir di TPS, termasuk jumlah yang belum terkelola (disimpan melebihi batas waktu). Dihitung otomatis dari logbook Masuk TPS dan Penyerahan.</p></div>
  <div class="head-acts">
    <a class="btn" href="limbah_simpel.php?from=<?= e($from) ?>&amp;to=<?= e($to) ?>"><?= icon('clipboard', 15) ?> Paket SIMPEL</a>
    <a class="btn" href="<?= e($csvUrl) ?>"><?= icon('download', 15) ?> CSV</a>
    <button type="button" class="btn primary" onclick="window.print()"><?= icon('printer', 15) ?> Cetak / PDF</button>
  </div>
</div>
<?php lb3_range_form($from, $to, ['<label>Satuan<select name="satuan"><option value="kg"' . (!$ton ? ' selected' : '') . '>kg</option><option value="ton"' . ($ton ? ' selected' : '') . '>ton</option></select></label>']); ?>
<section class="card">
  <div class="tbl-wrap"><table class="tbl reg"><thead><tr>
    <th>No</th><th>Kode</th><th>Jenis limbah B3</th><th>Kategori</th><th>Saldo awal</th><th>Dihasilkan</th>
    <?php foreach (LB3_DEST as $k): ?><th>Diserahkan: <?= e($k) ?></th><?php endforeach ?>
    <th>Sisa akhir di TPS</th><th>Belum terkelola</th></tr></thead><tbody>
  <?php if (!$nr['rows']): ?><tr><td colspan="<?= 8 + count(LB3_DEST) ?>" class="empty">Tidak ada catatan limbah B3 pada periode ini.</td></tr><?php endif ?>
  <?php foreach ($nr['rows'] as $i => $r): ?>
    <tr><td><?= $i + 1 ?></td><td class="mono"><?= e($r['code']['code']) ?></td><td><?= e($r['code']['name']) ?></td><td><?= e($r['code']['hazard_cat']) ?></td>
      <td><?= e($fmt($r['open'])) ?></td><td><?= e($fmt($r['gen'])) ?></td>
      <?php foreach (LB3_DEST as $k): ?><td><?= e($fmt($r['out'][$k])) ?></td><?php endforeach ?>
      <td><b><?= e($fmt($r['close'])) ?></b><?= $r['short'] > 0.005 ? '<small class="red">penyerahan melebihi stok</small>' : '' ?></td>
      <td class="<?= $r['unmanaged'] > 0.005 ? 'red' : '' ?>"><?= e($fmt($r['unmanaged'])) ?></td></tr>
  <?php endforeach ?>
  <?php if ($nr['rows']): $t = $nr['tot']; ?>
    <tr><td colspan="4" style="text-align:right"><b>Total</b></td><td><b><?= e($fmt($t['open'])) ?></b></td><td><b><?= e($fmt($t['gen'])) ?></b></td>
      <?php foreach (LB3_DEST as $k): ?><td><b><?= e($fmt($t['out'][$k])) ?></b></td><?php endforeach ?>
      <td><b><?= e($fmt($t['close'])) ?></b></td><td><b><?= e($fmt($t['unmanaged'])) ?></b></td></tr>
  <?php endif ?></tbody></table></div>
</section>
<p class="muted" style="margin-top:10px">Satuan <?= $ton ? 'ton' : 'kg' ?> · dicetak <?= e(fdate(date('Y-m-d'))) ?> <?= e(date('H:i')) ?> WIB oleh <?= e(user()['name']) ?>. "Belum terkelola" = sisa limbah yang batas simpannya sudah lewat pada tanggal akhir periode. Residu hasil pengolahan internal tidak dihitung terpisah di sistem ini.</p>
<div class="print-only" style="margin-top:36px;display:flex;justify-content:space-between"><div>Disusun oleh,<br><br><br><br>(_____________________)<br>Petugas Pengelola Limbah B3</div><div>Disetujui oleh,<br><br><br><br>(_____________________)<br>Manajer HSE / Penanggung Jawab</div></div>
<?php layout_bottom();
