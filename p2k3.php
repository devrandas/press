<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/hooks.php';
require_once __DIR__ . '/includes/layout.php';
require_login();
menu_require('p2k3');   // Akses Menu User
if (!p2k3_ready()) { http_response_code(500); exit('Tabel modul P2K3 belum ada. Jalankan migrate_p2k3.sql.'); }

$canW = can_write();
$ov = p2k3_overview();
layout_top('Papan P2K3', 'p2k3');
$fl = flash();
if ($fl): ?><div class="alert <?= $fl[1] === 'ok' ? 'green' : 'red' ?>"><?= e($fl[0]) ?></div><?php endif ?>
<div class="page-head">
  <div><p class="mono eyebrow">P2K3 &amp; KONSULTASI PEKERJA</p><h1>Papan P2K3 / Komite K3</h1>
    <p class="muted">Susunan, rapat, notulen, dan tindak lanjut Komite K3 / Panitia Pembina K3 (Permenaker 13/2025 menggantikan Permenaker 04/1987; UU 27/2026 Pasal 131 dan 307 memakai istilah Komite K3). Menjadi bukti konsultasi dan partisipasi pekerja (ISO 45001 klausul 5.4). Aturan pengesahan dan rapat bulanan di modul ini masih mengikuti rancangan awal: periksa terhadap Permenaker 13/2025 dan <a class="lnk" href="regulasi_2026.php">peraturan pelaksana UU 27/2026</a>.</p></div>
  <div class="head-acts">
    <a class="btn" href="module.php?m=p2k3_meetings"><?= icon('calendar', 15) ?> Rapat &amp; Notulen</a>
    <a class="btn" href="module.php?m=p2k3_actions"><?= icon('check', 15) ?> Tindak Lanjut</a>
    <?php if ($canW): ?><a class="btn primary" href="module.php?m=p2k3_committees&amp;a=new"><?= icon('plus', 16) ?> Susunan P2K3 Baru</a><?php endif ?>
  </div>
</div>

<?php if (!$ov): ?>
<div class="card pad"><p class="mono eyebrow">BELUM ADA DATA</p><h3>P2K3 belum dibentuk</h3>
  <p class="muted">Tempat kerja yang memenuhi syarat wajib membentuk P2K3. Mulai dengan mencatat susunan (SK pengangkatan dan pengesahan Disnaker), tambahkan Ketua, Sekretaris (ahli K3), serta wakil pengusaha dan pekerja, lalu jadwalkan rapat rutin bulanan.</p>
  <?php if ($canW): ?><p><a class="btn primary" href="module.php?m=p2k3_committees&amp;a=new"><?= icon('plus', 16) ?> Buat Susunan P2K3</a></p><?php endif ?></div>
<?php endif ?>

<?php foreach ($ov as $o): $c = $o['c']; $n = $o['counts']; $a = $o['act']; $bad = array_values(array_filter($o['comp'], fn($x) => !$x[1])); ?>
<section class="card pad" style="margin-bottom:16px">
  <div style="display:flex;gap:12px;justify-content:space-between;flex-wrap:wrap;align-items:flex-start">
    <div><p class="mono eyebrow"><?= e($c['code']) ?> · MASA BAKTI <?= e(fdate($c['period_start'])) ?> – <?= e(fdate($c['period_end'])) ?></p>
      <h3 style="margin:2px 0"><a class="lnk" href="p2k3_view.php?id=<?= (int)$c['id'] ?>"><?= e($c['title']) ?></a> <?= badge($c['status']) ?></h3>
      <p class="muted" style="margin:0"><?= e($c['location'] ?: 'Seluruh tempat kerja') ?> · <?= $n['total'] ?> anggota aktif (<?= $n['pengusaha'] ?> pengusaha, <?= $n['pekerja'] ?> pekerja)</p></div>
    <div class="head-acts" style="justify-content:flex-start">
      <a class="btn" href="p2k3_view.php?id=<?= (int)$c['id'] ?>"><?= icon('file', 15) ?> Detail</a>
      <a class="btn" href="p2k3_laporan.php?c=<?= (int)$c['id'] ?>"><?= icon('printer', 15) ?> Laporan</a>
    </div>
  </div>
  <div class="g2 wide-left" style="margin:14px 0 0">
    <div>
      <p class="mono eyebrow">RAPAT BULANAN · 12 BULAN TERAKHIR</p>
      <?= p2k3_grid_html($o['grid']) ?>
      <dl class="dl" style="margin-top:12px">
        <div><dt>Ketua</dt><dd><?= e($n['ketua_name'] ?: '—') ?></dd></div>
        <div><dt>Sekretaris</dt><dd><?= e($n['sek_name'] ?: '—') ?><?php if ($n['sek_expertise']): ?><small><?= e($n['sek_expertise']) ?></small><?php endif ?></dd></div>
        <div><dt>Pengesahan</dt><dd><?= $c['auth_no'] ? e($c['auth_no']) . ($c['auth_date'] ? '<small>' . e(fdate($c['auth_date'])) . '</small>' : '') : '<span class="muted">Belum diisi</span>' ?></dd></div>
        <div><dt>Rapat berikutnya</dt><dd><?= $o['next'] ? e(fdate($o['next'])) : '<span class="muted">Belum dijadwalkan</span>' ?></dd></div>
        <div><dt>Tindak lanjut</dt><dd><?= $a['open'] ?> terbuka<?= $a['late'] ? ' · <span style="color:var(--red)">' . $a['late'] . ' terlambat</span>' : '' ?><small><?= $a['worker'] ?> usulan pekerja, <?= $a['worker_answered'] ?> sudah ditanggapi</small></dd></div>
      </dl>
    </div>
    <div>
      <p class="mono eyebrow">KEPATUHAN <span class="badge b-<?= $o['ok'] === count($o['comp']) ? 'green' : 'amber' ?>"><?= $o['ok'] ?>/<?= count($o['comp']) ?></span></p>
      <?php if (!$bad): ?><p class="muted">Semua butir terpenuhi.</p><?php else: ?>
      <ul class="rp-att"><?php foreach ($bad as $b): ?><li class="red"><b><?= e($b[0]) ?></b><br><?= e($b[2]) ?></li><?php endforeach ?></ul><?php endif ?>
    </div>
  </div>
</section>
<?php endforeach ?>
<?php layout_bottom();
