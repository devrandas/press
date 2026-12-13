<?php
// Kotak masuk persetujuan: dokumen yang menunggu tanda tangan pengguna ini + ringkasan dokumen yang sedang berjalan.
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/approval_ui.php';
require_login();

layout_top('Persetujuan', 'persetujuan');
$fl = flash();
if ($fl): ?><div class="alert <?= $fl[1] === 'ok' ? 'green' : 'red' ?>"><?= e($fl[0]) ?></div><?php endif;

$why = approval_reason();
?>
<div class="page-head">
  <div><p class="mono eyebrow">PERSETUJUAN BERTINGKAT</p><h1>Persetujuan</h1>
    <p class="muted">Alur: Pengaju → Supervisor → HSE → Penyetuju. Tiap tahap ditandatangani digital oleh pengguna berbeda.</p></div>
  <div class="head-acts"><a class="btn" href="verify_sign.php" target="_blank" rel="noopener"><?= icon('shieldcheck', 15) ?> Verifikasi kode</a></div>
</div>
<?php if ($why): ?>
<div class="alert amber-note">Alur persetujuan digital belum aktif: <?= e($why) ?></div>
<?php else:
    $inbox = approval_inbox();
    // dokumen yang sedang berjalan (belum 4/4), semua pengguna
    $pend = [];
    try {
        $q = db()->query("SELECT a.entity, a.record_id, a.step, a.user_name, a.signed_at FROM approval_signatures a
            JOIN (SELECT entity, record_id, MAX(id) AS mid FROM approval_signatures GROUP BY entity, record_id) m ON m.mid = a.id
            WHERE a.action = 'sign' AND a.step < " . APPROVAL_TOTAL . ' ORDER BY a.id DESC LIMIT 100');
        foreach ($q->fetchAll() as $r) {
            $doc = approval_doc((string)$r['entity'], (int)$r['record_id']);
            if ($doc) $pend[] = ['r' => $r, 'doc' => $doc];
        }
    } catch (Throwable $e) {}
?>
<section class="card pad">
  <h3>Menunggu tanda tangan Anda <span class="muted pcount-h"><?= count($inbox) ?></span></h3>
  <?php if (!$inbox): ?><p class="muted">Tidak ada dokumen yang menunggu tanda tangan Anda saat ini.</p>
  <?php else: ?>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Dokumen</th><th>Nomor</th><th>Tahap Anda</th><th>Terakhir ditandatangani</th><th class="r">Aksi</th></tr></thead><tbody>
  <?php foreach ($inbox as $it): [$d, $t] = approval_fmt_dt($it['since']); ?>
    <tr><td><?= e($it['entity_label']) ?></td><td><span class="mono code"><?= e($it['code']) ?></span></td>
      <td><span class="badge b-amber"><?= (int)$it['step'] ?> · <?= e($it['step_label']) ?></span></td>
      <td><?= e($it['by']) ?> <span class="muted"><?= e($d . ' ' . $t) ?></span></td>
      <td class="r"><a class="btn primary" href="<?= e($it['href']) ?>">Buka &amp; tanda tangani</a></td></tr>
  <?php endforeach ?></tbody></table></div>
  <?php endif ?>
</section>

<section class="card pad">
  <h3>Sedang diproses <span class="muted pcount-h"><?= count($pend) ?></span></h3>
  <?php if (!$pend): ?><p class="muted">Tidak ada dokumen yang sedang menunggu persetujuan.</p>
  <?php else: ?>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Dokumen</th><th>Nomor</th><th>Posisi</th><th>Terakhir</th><th class="r">Aksi</th></tr></thead><tbody>
  <?php foreach ($pend as $x): $r = $x['r']; $doc = $x['doc']; $def = approval_entities()[$r['entity']]; [$d, $t] = approval_fmt_dt((string)$r['signed_at']); ?>
    <tr><td><?= e($def['label']) ?></td><td><span class="mono code"><?= e($doc['code']) ?></span></td>
      <td><span class="badge b-amber">Menunggu <?= e(approval_step((int)$r['step'] + 1)['label']) ?> (<?= (int)$r['step'] ?>/<?= APPROVAL_TOTAL ?>)</span></td>
      <td><?= e($r['user_name']) ?> <span class="muted"><?= e($d . ' ' . $t) ?></span></td>
      <td class="r acts"><a href="<?= e(approval_view_url((string)$r['entity'], (int)$doc['id'])) ?>" title="Buka"><?= icon('file', 16) ?></a></td></tr>
  <?php endforeach ?></tbody></table></div>
  <?php endif ?>
</section>
<?php endif ?>
<?php layout_bottom();
