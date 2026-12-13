<?php
// Ringkasan satu kontraktor: status akses beserta ALASANNYA, dokumen wajib, riwayat prakualifikasi, dan pekerja.
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';
require_login();
menu_require('contractors');   // Akses Menu User
if (!kont_ensure_schema()) { http_response_code(500); exit('Database belum dimigrasi. Jalankan migrate_kontraktor.sql (lihat README).'); }

$id = (int)($_GET['id'] ?? 0);
$c = kont_sync_contractor_readonly($id);
if (!$c) { http_response_code(404); exit('Kontraktor tidak ditemukan.'); }
$pdo = db();
$docs = $pdo->prepare('SELECT * FROM contractor_docs WHERE contractor_id = ? AND deleted_at IS NULL ORDER BY doc_type, expiry_date DESC, id DESC'); $docs->execute([$id]); $docs = $docs->fetchAll();
$st = kont_contractor_state($c, $docs);
$an = $st['docs'];
$evs = $pdo->prepare('SELECT * FROM contractor_evaluations WHERE contractor_id = ? AND deleted_at IS NULL ORDER BY eval_date DESC, id DESC LIMIT 10'); $evs->execute([$id]); $evs = $evs->fetchAll();
$wk = $pdo->prepare('SELECT * FROM contractor_workers WHERE contractor_id = ? AND deleted_at IS NULL ORDER BY name'); $wk->execute([$id]); $wk = $wk->fetchAll();
$sp = $c['sponsor_id'] ? (string)$pdo->query('SELECT name FROM employees WHERE id = ' . (int)$c['sponsor_id'])->fetchColumn() : '';
$tone = ['Diizinkan' => 'green', 'Bersyarat' => 'amber', 'Ditangguhkan' => 'red', 'Belum Prakualifikasi' => 'amber', 'Blacklist' => 'red'][$st['access']] ?? 'gray';
$canW = can_write();

layout_top('Kontraktor', 'contractors');
?>
<div class="page-head">
  <div><p class="mono eyebrow">KONTRAKTOR &amp; TAMU · KONTRAKTOR</p><h1><?= e($c['name']) ?></h1><p class="muted"><?= e($c['code']) ?> · <?= e($c['business_field'] ?: '—') ?> · risiko <?= e(mb_strtolower((string)$c['risk_level'])) ?></p></div>
  <div class="head-acts"><a class="btn" href="module.php?m=contractors"><?= icon('back', 15) ?> Kembali</a>
    <?php if ($canW): ?><a class="btn" href="module.php?m=contractors&a=edit&id=<?= $id ?>"><?= icon('edit', 15) ?> Ubah</a>
    <a class="btn" href="module.php?m=contractor_evaluations&a=new"><?= icon('plus', 15) ?> Prakualifikasi</a>
    <a class="btn" href="module.php?m=contractor_docs&a=new"><?= icon('plus', 15) ?> Dokumen</a>
    <a class="btn primary" href="module.php?m=contractor_workers&a=new"><?= icon('plus', 15) ?> Pekerja</a><?php endif ?></div>
</div>
<div class="ptw-state <?= $tone ?>"><span class="dot-s"></span><b>Status akses: <?= e($st['access']) ?></b>
  <span><?= $st['reasons'] ? e(implode(' ', $st['reasons'])) : 'Semua syarat terpenuhi: pekerja yang induksi &amp; sertifikatnya berlaku boleh masuk.' ?></span></div>
<?php foreach ($st['warnings'] as $w): ?><div class="alert amber-note" style="margin-bottom:8px"><?= e($w) ?></div><?php endforeach ?>

<div class="g2 wide-left" style="margin-top:16px">
  <section class="card pad"><h3>Dokumen &amp; sertifikat perusahaan <?= badge($an['label']) ?></h3>
    <p class="muted" style="margin-top:0">Dokumen wajib dasar<?= $c['risk_level'] === 'Tinggi' ? ' (risiko Tinggi)' : '' ?>:
      <?php foreach ($an['baseline'] as $b): $bad = in_array($b, $an['missing'], true); ?>
        <span class="badge b-<?= $bad ? 'red' : 'green' ?>"><?= e($b) ?><?= $bad ? ' · belum ada' : '' ?></span>
      <?php endforeach ?></p>
    <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Jenis</th><th>No.</th><th>Berlaku sampai</th><th>Status</th><th>Berkas</th></tr></thead><tbody>
      <?php foreach ($docs as $d): $ds = kont_date_status($d['expiry_date'] ?: null); ?>
        <tr><td><?= e($d['doc_type']) ?><?= $d['is_required'] === 'Tidak' ? ' <small class="muted">(opsional)</small>' : '' ?></td><td><?= e($d['doc_no'] ?: '—') ?></td><td><?= e($d['expiry_date'] ? fdate($d['expiry_date']) : '—') ?></td><td><?= badge($ds) ?></td>
          <td><a href="kontraktor_berkas.php?e=doc&id=<?= (int)$d['id'] ?>"><?= icon('file', 16) ?><?= !empty($d['file_stored']) ? ' ada' : '' ?></a></td></tr>
      <?php endforeach; if (!$docs): ?><tr><td colspan="5" class="empty">Belum ada dokumen.</td></tr><?php endif ?>
    </tbody></table></div></section>
  <section class="card pad"><h3>Data kontraktor</h3>
    <dl class="dl">
      <div><dt>Kontrak</dt><dd><?= e($c['contract_no'] ?: '—') ?><small><?= e($c['contract_start'] ? fdate($c['contract_start']) : '—') ?> – <?= e($c['contract_end'] ? fdate($c['contract_end']) : '—') ?></small></dd></div>
      <div><dt>Ruang lingkup</dt><dd><?= e($c['scope'] ?: '—') ?></dd></div>
      <div><dt>PIC</dt><dd><?= e($c['pic_name'] ?: '—') ?><small><?= e($c['phone'] ?: '') ?> <?= e($c['email'] ?: '') ?></small></dd></div>
      <div><dt>Pemilik kontrak</dt><dd><?= e($sp ?: '—') ?></dd></div>
      <div><dt>Status kerja sama</dt><dd><?= badge($c['status']) ?></dd></div>
    </dl></section>
</div>

<section class="card pad"><h3>Riwayat prakualifikasi</h3>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Nomor</th><th>Tanggal</th><th>Skor</th><th>Grade</th><th>Hasil</th><th>Berlaku sampai</th><th>Fatal 3 th</th></tr></thead><tbody>
    <?php foreach ($evs as $ev): ?><tr><td class="mono"><?= e($ev['code']) ?></td><td><?= e(fdate($ev['eval_date'])) ?></td><td><?= e($ev['total_score']) ?></td><td><?= badge($ev['grade']) ?></td><td><?= badge($ev['result']) ?></td><td><?= e($ev['valid_until'] ? fdate($ev['valid_until']) : '—') ?></td><td><?= (int)$ev['fatalities_3y'] ?></td></tr>
    <?php endforeach; if (!$evs): ?><tr><td colspan="7" class="empty">Belum ada prakualifikasi.</td></tr><?php endif ?>
  </tbody></table></div></section>

<section class="card pad"><div class="row-h"><h3>Pekerja (<?= count($wk) ?>)</h3><?php if ($canW && $wk): ?><a class="btn sm" href="kartu_pekerja.php?contractor=<?= $id ?>" target="_blank" rel="noopener"><?= icon('qr', 14) ?> Cetak semua kartu</a><?php endif ?></div>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Kode</th><th>Nama</th><th>Jabatan</th><th>Foto</th><th>Induksi</th><th>Sertifikat</th><th>Status masuk</th></tr></thead><tbody>
    <?php foreach ($wk as $w): ?><tr><td class="mono"><?= e($w['code']) ?></td><td><?= e($w['name']) ?></td><td><?= e($w['position'] ?: '—') ?></td><td><?= kfoto_has($w) ? '<span class="badge b-green">Ada</span>' : '<span class="badge b-red">Belum</span>' ?><?= $canW ? ' <a href="pekerja_foto.php?id=' . (int)$w['id'] . '">' . (kfoto_has($w) ? 'ganti' : 'unggah') . '</a>' : '' ?></td><td><?= badge($w['induction_status']) ?></td><td><?= badge($w['cert_status']) ?></td><td><?= badge($w['pass_status']) ?></td></tr>
    <?php endforeach; if (!$wk): ?><tr><td colspan="7" class="empty">Belum ada pekerja terdaftar.</td></tr><?php endif ?>
  </tbody></table></div></section>
<?php layout_bottom();
