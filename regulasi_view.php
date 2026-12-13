<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';
require_login();
menu_require('regulations');   // Akses Menu User
if (!rg_ready()) { http_response_code(500); exit('Tabel modul Kepatuhan Hukum belum ada. Jalankan migrate_regulasi.sql.'); }

$id = (int)($_GET['id'] ?? 0);
$r = rg_regulation_fetch($id);
if (!$r) { http_response_code(404); exit('Peraturan tidak ditemukan atau sudah dihapus.'); }
$canW = can_write();
$obl = rg_obligation_list($id);
$url = rg_safe_url($r['source_url']);
$comp = (string)$r['compliance'];
$tone = ['Patuh' => 'green', 'Sebagian' => 'amber', 'Tidak Patuh' => 'red', 'Belum Dievaluasi' => 'amber'][$comp] ?? 'gray';
$today = date('Y-m-d');

layout_top('Rincian Regulasi', 'regulations');
$fl = flash();
?>
<?php if ($fl): ?><div class="alert <?= $fl[1] === 'ok' ? 'green' : 'red' ?>"><?= e($fl[0]) ?></div><?php endif ?>
<div class="page-head">
  <div><p class="mono eyebrow">REGISTER REGULASI · <?= e(strtoupper((string)$r['category'])) ?></p>
    <h1><?= e($r['title']) ?></h1>
    <p class="muted"><span class="mono code"><?= e($r['number'] ?: '—') ?></span><?= $r['reg_type'] ? ' · ' . e($r['reg_type']) : '' ?></p></div>
  <div class="head-acts">
    <a class="btn" href="module.php?m=regulations"><?= icon('back', 15) ?> Kembali</a>
    <?php if ($canW): ?><a class="btn" href="module.php?m=regulations&amp;a=edit&amp;id=<?= $id ?>"><?= icon('edit', 15) ?> Ubah data</a><?php endif ?>
    <a class="btn" href="regulasi.php"><?= icon('shieldcheck', 15) ?> Papan</a>
  </div>
</div>

<div class="ptw-state <?= e($tone) ?>"><span class="dot-s"></span><b><?= e($comp ?: '—') ?></b>
  <span><?php
    if (!$obl) echo 'Belum ada kewajiban yang diuraikan, jadi status ini diisi manual dan belum dapat dievaluasi. Uraikan kewajiban per pasal di bawah.';
    elseif ($comp === 'Tidak Berlaku') echo 'Peraturan atau seluruh kewajibannya dinyatakan tidak berlaku bagi organisasi.';
    else echo 'Dihitung otomatis dari kewajiban berlaku: yang terburuk menentukan (Tidak Patuh, Sebagian, Belum Dievaluasi, Patuh).';
  ?></span></div>
<?php if ($r['law_status'] !== 'Berlaku'): ?><div class="alert red">Status peraturan: <b><?= e($r['law_status']) ?></b><?= $r['amended_by'] ? ' oleh ' . e($r['amended_by']) : '' ?>. Pastikan kewajiban mengikuti ketentuan terbaru.</div><?php endif ?>
<?php if ($r['applicability'] === 'Dalam Kajian'): ?><div class="alert amber-note">Keberlakuan bagi organisasi masih <b>Dalam Kajian</b>. Tetapkan Berlaku / Tidak Berlaku beserta alasannya (ISO 45001 6.1.3).</div><?php endif ?>

<section class="card pad">
  <h3>Informasi peraturan</h3>
  <dl class="dl">
    <div><dt>Penerbit</dt><dd><?= e($r['issuer'] ?: '—') ?><?= $r['effective_date'] ? '<small>Berlaku sejak ' . e(fdate($r['effective_date'])) . '</small>' : '' ?></dd></div>
    <div><dt>Status peraturan</dt><dd><?= badge($r['law_status']) ?><?= $r['amended_by'] ? '<small>' . e($r['amended_by']) . '</small>' : '' ?></dd></div>
    <div><dt>Keberlakuan bagi organisasi</dt><dd><?= badge($r['applicability']) ?><?= $r['applicability_note'] ? '<small>' . nl2br(e($r['applicability_note'])) . '</small>' : '' ?></dd></div>
    <div><dt>Penanggung jawab</dt><dd><?= $r['owner_name'] ? e($r['owner_name']) : '<span class="muted">Belum ditetapkan</span>' ?></dd></div>
    <div><dt>Sumber</dt><dd><?= $url ? '<a class="lnk" href="' . e($url) . '" target="_blank" rel="noopener noreferrer">' . e(mb_strimwidth($url, 0, 70, '…')) . '</a>' : '—' ?></dd></div>
    <div><dt>Pembaruan</dt><dd>Terakhir dicek: <?= $r['checked_date'] ? e(fdate($r['checked_date'])) : '<span class="muted">belum pernah</span>' ?><small>Cek berikutnya: <?= $r['review_date'] ? e(fdate($r['review_date'])) . ($r['review_date'] < $today ? ' · TERLEWAT' : '') : '—' ?></small></dd></div>
    <?php if ($r['notes']): ?><div><dt>Catatan</dt><dd><?= nl2br(e($r['notes'])) ?></dd></div><?php endif ?>
  </dl>
</section>

<section class="card pad" id="kewajiban" style="margin-top:16px">
  <p class="mono eyebrow">KEWAJIBAN HUKUM</p>
  <h3>Kewajiban per pasal <span class="badge b-gray"><?= count($obl) ?></span></h3>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Kode</th><th>Pasal</th><th>Kewajiban</th><th>Penanggung jawab</th><th>Kepatuhan</th><th>Evaluasi berikutnya</th><th class="r">Evaluasi</th></tr></thead><tbody>
  <?php if (!$obl): ?><tr><td colspan="7" class="empty">Belum ada kewajiban.</td></tr><?php endif ?>
  <?php foreach ($obl as $o): ?>
    <tr><td class="mono"><?= e($o['code']) ?></td><td><?= e($o['clause'] ?: '—') ?></td><td><?= e(mb_strimwidth((string)$o['obligation'], 0, 110, '…')) ?></td>
      <td><?= $o['owner_name'] ? e($o['owner_name']) : '<span class="muted">—</span>' ?></td><td><?= badge($o['compliance']) ?></td>
      <td><?= $o['next_eval_date'] ? e(fdate($o['next_eval_date'])) : '—' ?> <?= $o['eval_status'] === 'Terlambat' ? badge('Terlambat') : '' ?></td>
      <td class="r acts"><a href="regulasi_eval.php?id=<?= (int)$o['id'] ?>" title="Evaluasi kepatuhan &amp; bukti"><?= icon('clipboard', 16) ?></a></td></tr>
  <?php endforeach ?></tbody></table></div>
  <?php if ($canW): ?><p style="margin:14px 0 0"><a class="btn primary" href="module.php?m=reg_obligations&amp;a=new&amp;regulation_id=<?= $id ?>"><?= icon('plus', 15) ?> Tambah kewajiban</a></p><?php endif ?>
</section>
<?php layout_bottom();
