<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';
require_login();
menu_require('limbah_logbook');   // Akses Menu User
if (!lb3_ready()) { http_response_code(500); exit('Tabel modul Limbah B3 belum ada. Jalankan migrate_limbah.sql.'); }

[$from, $to] = lb3_get_range(); $cid = (int)($_GET['c'] ?? 0);
$book = lb3_logbook($from, $to, $cid);

if (isset($_GET['csv'])) {   // format kolom mengikuti pencatatan Lampiran IX Permen LHK 6/2021: masuk, keluar, sisa
    $rows = [];
    foreach ($book as $b) {
        $c = $b['code'];
        if (abs($b['open']) >= 0.005) $rows[] = [$c['code'], $c['name'], '', 'Saldo awal', '', '', '', '', '', '', '', '', '', '', lb3_csv_n($b['open'])];
        foreach ($b['ev'] as $x) {
            $r = $x['r'];
            if ($x['k'] === 0) $rows[] = [$c['code'], $c['name'], $r['characteristics'], 'Masuk', $r['waste_date'], $r['tps_in_date'], trim(($r['dept_name'] ? $r['dept_name'] . ' · ' : '') . $r['source_desc'], ' ·'), lb3_csv_n($r['weight_kg']), $r['max_store_date'], '', '', '', '', '', lb3_csv_n($x['bal'])];
            else $rows[] = [$c['code'], $c['name'], '', 'Keluar', '', '', '', '', '', $r['ship_date'], lb3_csv_n($r['weight_kg']), $r['dest_type'] . ($r['recv_name'] ? ' · ' . $r['recv_name'] : ''), $r['trans_name'], $r['manifest_no'], lb3_csv_n($x['bal'])];
        }
    }
    lb3_csv('logbook_limbah_b3_' . $from . '_' . $to . '.csv',
        ['Kode LB3', 'Jenis Limbah B3', 'Karakteristik', 'Jenis Catatan', 'Tanggal Dihasilkan', 'Tanggal Masuk TPS', 'Sumber', 'Jumlah Masuk (kg)', 'Maksimal Simpan s/d', 'Tanggal Keluar', 'Jumlah Keluar (kg)', 'Tujuan Penyerahan', 'Pengangkut', 'Bukti Nomor Dokumen', 'Sisa di TPS (kg)'], $rows);
}

layout_top('Logbook Limbah B3', 'limbah_logbook');
$q = $_GET; unset($q['csv']); $csvUrl = 'limbah_logbook.php?' . http_build_query($q + ['from' => $from, 'to' => $to]) . '&csv=1';
lb3_print_head('LOGBOOK PENGELOLAAN LIMBAH B3', $from, $to);
?>
<style>@media print{@page{size:A4 landscape;margin:10mm}.reg td,.reg th{font-size:8pt}}</style>
<div class="page-head no-print">
  <div><p class="mono eyebrow">LIMBAH B3</p><h1>Logbook Limbah B3</h1>
    <p class="muted">Pencatatan limbah masuk TPS, keluar (penyerahan), dan sisa per kode limbah, dengan batas simpan dan nomor manifes. Susunan kolom mengikuti format pencatatan di lampiran Permen LHK 6/2021. Cetak atau simpan PDF dari dialog cetak browser (lanskap).</p></div>
  <div class="head-acts">
    <a class="btn" href="limbah.php"><?= icon('back', 15) ?> Papan Limbah B3</a>
    <a class="btn" href="<?= e($csvUrl) ?>"><?= icon('download', 15) ?> CSV</a>
    <button type="button" class="btn primary" onclick="window.print()"><?= icon('printer', 15) ?> Cetak / PDF</button>
  </div>
</div>
<?php
$opts = '<label>Kode limbah<select name="c"><option value="0">Semua</option>';
foreach (lb3_q('SELECT id, code, name FROM lb3_codes WHERE deleted_at IS NULL ORDER BY code') as $c) $opts .= '<option value="' . (int)$c['id'] . '"' . ($cid === (int)$c['id'] ? ' selected' : '') . '>' . e($c['code'] . ' · ' . mb_strimwidth($c['name'], 0, 45, '…')) . '</option>';
lb3_range_form($from, $to, [$opts . '</select></label>']);
?>
<?php if (!$book): ?><section class="card pad"><p class="empty">Tidak ada catatan limbah B3 pada rentang ini.</p></section><?php endif ?>
<?php foreach ($book as $b): $c = $b['code']; ?>
<section class="card" style="margin-bottom:16px">
  <div class="pad" style="padding-bottom:0"><h3 style="margin:0"><span class="mono"><?= e($c['code']) ?></span> · <?= e($c['name']) ?></h3>
    <p class="muted" style="margin:4px 0 8px"><?= e($c['hazard_cat']) ?> · <?= e($c['char_text'] ?: '—') ?></p></div>
  <div class="tbl-wrap"><table class="tbl reg"><thead><tr>
    <th colspan="5" style="text-align:center">MASUKNYA LIMBAH B3</th><th colspan="4" style="text-align:center">KELUARNYA LIMBAH B3</th><th>SISA</th></tr><tr>
    <th>Tgl dihasilkan / masuk TPS</th><th>Sumber</th><th>Jumlah (kg)</th><th>Maks. simpan s/d</th><th>Status</th><th>Tgl keluar</th><th>Jumlah (kg)</th><th>Tujuan penyerahan</th><th>Bukti no. dokumen</th><th>Sisa di TPS (kg)</th></tr></thead><tbody>
  <?php if (abs($b['open']) >= 0.005): ?><tr><td colspan="9"><i>Saldo awal sebelum <?= e(fdate($from)) ?></i></td><td><b><?= e(lb3_qty($b['open'])) ?></b></td></tr><?php endif ?>
  <?php foreach ($b['ev'] as $x): $r = $x['r']; ?>
    <?php if ($x['k'] === 0): ?>
    <tr><td><?= e(fdate($r['waste_date'])) ?><small class="muted">masuk TPS <?= e(fdate($r['tps_in_date'])) ?> · <?= e($r['code']) ?></small></td>
      <td><?= e(trim(($r['dept_name'] ? $r['dept_name'] . ' · ' : '') . $r['source_desc'], ' ·') ?: '—') ?></td>
      <td><?= e(lb3_qty($r['weight_kg'])) ?><?= $r['unit'] !== 'kg' ? '<small class="muted">' . e(lb3_qty($r['quantity'])) . ' ' . e($r['unit']) . '</small>' : '' ?></td>
      <td><?= e(fdate($r['max_store_date'])) ?><small class="muted"><?= (int)$r['max_days'] ?> hari</small></td><td><?= badge($r['status']) ?></td><td colspan="4"></td><td><?= e(lb3_qty($x['bal'])) ?></td></tr>
    <?php else: ?>
    <tr><td colspan="5"></td><td><?= e(fdate($r['ship_date'])) ?><small class="muted"><?= e($r['code']) ?></small></td><td><?= e(lb3_qty($r['weight_kg'])) ?></td>
      <td><?= e($r['dest_type']) ?><?= $r['recv_name'] ? '<small class="muted">' . e($r['recv_name']) . '</small>' : '' ?><?= $r['trans_name'] ? '<small class="muted">angkut: ' . e($r['trans_name']) . '</small>' : '' ?></td>
      <td><?= e($r['manifest_no']) ?><small class="muted"><?= e($r['manifest_type']) ?></small></td><td><?= e(lb3_qty($x['bal'])) ?></td></tr>
    <?php endif ?>
  <?php endforeach ?>
  <tr><td colspan="9" style="text-align:right"><b>Sisa akhir <?= e(fdate($to)) ?></b></td><td><b><?= e(lb3_qty($b['close'])) ?></b></td></tr>
  </tbody></table></div>
</section>
<?php endforeach ?>
<p class="muted">Dicetak <?= e(fdate(date('Y-m-d'))) ?> <?= e(date('H:i')) ?> WIB oleh <?= e(user()['name']) ?>. Sisa dihitung dari total masuk dikurangi total keluar per kode; "Sisa di TPS" per entri (FIFO) ada di menu Logbook Limbah B3 · Masuk TPS.</p>
<?php layout_bottom();
