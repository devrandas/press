<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';
require_login();
menu_require('limbah_simpel');   // Akses Menu User
if (!lb3_ready()) { http_response_code(500); exit('Tabel modul Limbah B3 belum ada. Jalankan migrate_limbah.sql.'); }

// Periode: dari catatan laporan (?r=id), atau pilihan jenis periode + tahun (?pt=&py=), atau rentang bebas (?from=&to=)
$rep = null;
if (!empty($_GET['r'])) $rep = lb3_q('SELECT * FROM lb3_reports WHERE id = ? AND deleted_at IS NULL', [(int)$_GET['r']])[0] ?? null;
if ($rep && $rep['period_start'] && $rep['period_end']) { $from = $rep['period_start']; $to = $rep['period_end']; }
elseif (!empty($_GET['pt']) && in_array($_GET['pt'], LB3_PERIODS, true) && $_GET['pt'] !== 'Khusus') { [$from, $to] = lb3_period_range($_GET['pt'], (int)($_GET['py'] ?? date('Y'))); }
elseif (isset($_GET['from']) || isset($_GET['to'])) [$from, $to] = lb3_get_range();
else { [$pt, $py] = lb3_last_period(); [$from, $to] = lb3_period_range($pt, $py); $_GET['pt'] = $pt; $_GET['py'] = $py; }
if (!$rep) $rep = lb3_q("SELECT * FROM lb3_reports WHERE deleted_at IS NULL AND period_start = ? AND period_end = ? LIMIT 1", [$from, $to])[0] ?? null;

$issues = lb3_readiness($from, $to);
$red = count(array_filter($issues, fn($x) => $x['lvl'] === 'red'));
$nr = lb3_neraca($from, $to);
$cnt = fn(string $sql): int => (int)lb3_v($sql, [$from, $to]);
$nEnt = $cnt('SELECT COUNT(*) FROM lb3_entries WHERE deleted_at IS NULL AND waste_date BETWEEN ? AND ?');
$nShp = $cnt('SELECT COUNT(*) FROM lb3_shipments WHERE deleted_at IS NULL AND ship_date BETWEEN ? AND ?');
$man = lb3_q("SELECT s.manifest_no, s.manifest_type, s.ship_date, s.dest_type, SUM(s.weight_kg) AS kg, t.name AS tn, r.name AS rn FROM lb3_shipments s
    LEFT JOIN lb3_partners t ON t.id = s.transporter_id LEFT JOIN lb3_partners r ON r.id = s.receiver_id
    WHERE s.deleted_at IS NULL AND s.ship_date BETWEEN ? AND ? GROUP BY s.manifest_no, s.manifest_type, s.ship_date, s.dest_type, t.name, r.name ORDER BY s.ship_date, s.manifest_no", [$from, $to]);
$qs = 'from=' . e($from) . '&amp;to=' . e($to);

layout_top('Paket Pelaporan SIMPEL', 'limbah_simpel');
$fl = flash();
if ($fl): ?><div class="alert <?= $fl[1] === 'ok' ? 'green' : 'red' ?>"><?= e($fl[0]) ?></div><?php endif ?>
<div class="page-head">
  <div><p class="mono eyebrow">LIMBAH B3 · SIMPEL</p><h1>Paket Pelaporan SIMPEL</h1>
    <p class="muted">Menyiapkan data logbook, neraca, dan manifes untuk dilaporkan di SIMPEL (Sistem Informasi Pelaporan Elektronik Lingkungan Hidup). Sistem ini <b>tidak mengirim otomatis</b> ke SIMPEL: unduh data di bawah, input / unggah di SIMPEL, lalu catat nomor tanda terimanya di menu Laporan SIMPEL. Periode dan kewajiban laporan mengikuti ketentuan DLH / KLH untuk usaha Anda; verifikasi tampilan dan isian SIMPEL terbaru.</p></div>
  <div class="head-acts"><a class="btn" href="limbah.php"><?= icon('back', 15) ?> Papan Limbah B3</a><a class="btn" href="module.php?m=lb3_reports"><?= icon('clipboard', 15) ?> Catatan Laporan</a></div>
</div>

<form method="get" class="card pad" style="margin-bottom:16px;display:flex;gap:14px;flex-wrap:wrap;align-items:end">
  <label>Periode<select name="pt"><?php foreach (LB3_PERIODS as $p) if ($p !== 'Khusus'): ?><option<?= ($_GET['pt'] ?? '') === $p ? ' selected' : '' ?>><?= e($p) ?></option><?php endif ?></select></label>
  <label>Tahun<input type="number" name="py" min="2020" max="2100" value="<?= (int)($_GET['py'] ?? date('Y')) ?>" style="width:100px"></label>
  <button class="btn sm">Tampilkan</button>
  <span class="muted">atau rentang bebas: <a class="lnk" href="limbah_neraca.php">pilih tanggal di Neraca</a></span>
</form>

<section class="card pad">
  <p class="mono eyebrow">PERIODE</p><h3><?= e(fdate($from)) ?> – <?= e(fdate($to)) ?>
    <?php if ($rep): ?><?= badge($rep['status']) ?> <span class="muted mono"><?= e($rep['code']) ?></span><?php else: ?><span class="badge b-gray">Belum ada catatan laporan</span><?php endif ?></h3>
  <p class="muted"><?= $nEnt ?> entri masuk TPS · <?= $nShp ?> penyerahan · <?= count($nr['rows']) ?> kode limbah aktif pada periode ini.
    <?php if ($rep && $rep['receipt_no']): ?> Tanda terima: <b><?= e($rep['receipt_no']) ?></b> (<?= e(fdate($rep['submit_date'])) ?>).<?php endif ?></p>
  <?php if ($rep): ?><a class="btn" href="module.php?m=lb3_reports&amp;a=edit&amp;id=<?= (int)$rep['id'] ?>"><?= icon('edit', 15) ?> Ubah status / isi tanda terima</a>
  <?php elseif (can_write()): ?><a class="btn primary" href="module.php?m=lb3_reports&amp;a=new"><?= icon('plus', 15) ?> Buat catatan laporan periode ini</a><?php endif ?>
</section>

<section class="card pad" style="margin-top:16px">
  <p class="mono eyebrow">KESIAPAN DATA</p><h3>Pemeriksaan sebelum melapor <span class="badge <?= $red ? 'b-red' : 'b-green' ?>"><?= $red ? $red . ' harus diperbaiki' : 'siap' ?></span></h3>
  <?php if (!$issues): ?><p class="muted">Tidak ada temuan. Data periode ini lengkap menurut pemeriksaan sistem.</p><?php endif ?>
  <ul class="rp-att">
  <?php foreach ($issues as $x): ?><li class="<?= $x['lvl'] === 'red' ? 'red' : '' ?>"><b><?= $x['lvl'] === 'red' ? 'Perbaiki' : 'Perhatian' ?>:</b> <?= e($x['msg']) ?><?php if ($x['href']): ?> <a class="lnk" href="<?= e($x['href']) ?>">Buka</a><?php endif ?></li><?php endforeach ?>
  </ul>
  <p class="muted" style="margin:8px 0 0">Laporan baru dapat ditandai Terkirim bila tidak ada temuan "Perbaiki". Setelah Terkirim, entri dan penyerahan pada periode itu terkunci.</p>
</section>

<section class="card pad" style="margin-top:16px">
  <p class="mono eyebrow">DATA UNTUK DIUNGGAH / DIINPUT</p><h3>Unduhan</h3>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Dokumen</th><th>Isi</th><th class="r">Aksi</th></tr></thead><tbody>
    <tr><td><b>Logbook</b></td><td>Masuk TPS, keluar, dan sisa per kode limbah (format pencatatan Permen LHK 6/2021)</td>
      <td class="r"><a class="btn sm" href="limbah_logbook.php?<?= $qs ?>"><?= icon('book', 14) ?> Lihat / cetak</a> <a class="btn sm" href="limbah_logbook.php?<?= $qs ?>&amp;csv=1"><?= icon('download', 14) ?> CSV</a></td></tr>
    <tr><td><b>Neraca limbah B3</b></td><td>Saldo awal, dihasilkan, diserahkan per tujuan, sisa akhir, belum terkelola</td>
      <td class="r"><a class="btn sm" href="limbah_neraca.php?<?= $qs ?>"><?= icon('chart', 14) ?> Lihat / cetak</a> <a class="btn sm" href="limbah_neraca.php?<?= $qs ?>&amp;csv=1"><?= icon('download', 14) ?> CSV (kg)</a> <a class="btn sm" href="limbah_neraca.php?<?= $qs ?>&amp;satuan=ton&amp;csv=1">CSV (ton)</a></td></tr>
  </tbody></table></div>
</section>

<section class="card pad" style="margin-top:16px">
  <p class="mono eyebrow">MANIFES</p><h3>Dokumen manifes pada periode <span class="badge b-gray"><?= count($man) ?></span></h3>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Tanggal</th><th>No. dokumen</th><th>Jenis</th><th>Tujuan</th><th>Pengangkut</th><th>Penerima</th><th>Berat (kg)</th></tr></thead><tbody>
  <?php if (!$man): ?><tr><td colspan="7" class="empty">Tidak ada penyerahan pada periode ini.</td></tr><?php endif ?>
  <?php foreach ($man as $m): ?><tr><td><?= e(fdate($m['ship_date'])) ?></td><td class="mono"><?= e($m['manifest_no']) ?></td><td><?= e($m['manifest_type']) ?></td><td><?= e($m['dest_type']) ?></td><td><?= e($m['tn'] ?: '—') ?></td><td><?= e($m['rn'] ?: '—') ?></td><td><?= e(lb3_qty($m['kg'])) ?></td></tr><?php endforeach ?>
  </tbody></table></div>
</section>

<section class="card pad" style="margin-top:16px">
  <details><summary style="cursor:pointer;font-weight:600">Pemetaan data sistem ke SIMPEL</summary>
    <p class="muted">Panduan umum; nama menu dan isian SIMPEL dapat berubah, jadi cocokkan dengan tampilan SIMPEL terbaru atau petunjuk DLH.</p>
    <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Kebutuhan pelaporan</th><th>Sumber di sistem ini</th></tr></thead><tbody>
      <tr><td>Jenis dan kode limbah B3 yang dikelola</td><td>Kode &amp; Karakteristik Limbah B3 (kode, jenis, kategori bahaya, karakteristik)</td></tr>
      <tr><td>Logbook penyimpanan (masuk, keluar, sisa, batas simpan)</td><td>Logbook Limbah B3 · Masuk TPS dan Penyerahan &amp; Manifes; cetak / CSV logbook</td></tr>
      <tr><td>Neraca limbah B3</td><td>Neraca Limbah B3 (kg atau ton)</td></tr>
      <tr><td>Nomor manifes / dokumen penyerahan (termasuk manifes elektronik)</td><td>Nomor Dokumen pada Penyerahan &amp; Manifes; tabel Manifes di atas</td></tr>
      <tr><td>Izin pengangkut, pengumpul, pemanfaat, pengolah; dokumen TPS sendiri</td><td>Izin Pengangkut / Pengolah / Pemanfaat (nomor, masa berlaku, kode tercakup, berkas scan)</td></tr>
      <tr><td>Bukti pelaporan</td><td>Laporan SIMPEL: nomor tanda terima dan tanggal kirim</td></tr>
    </tbody></table></div>
  </details>
</section>
<?php layout_bottom();
