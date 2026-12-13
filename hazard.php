<?php
// Hazard Observation (5W) untuk pengguna internal. HSE Officer membuat temuan; hanya Safety kontraktor (portal) yang dapat menutupnya.
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';
require_login();
menu_require('hazard');   // Akses Menu User
$ready = hazard_ready();
$u = user();
$canCreate = $ready && hazard_can_create_internal($u);
$a = (string)($_GET['a'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (!$ready) { flash('Tabel Hazard Observation belum ada. Jalankan migrate_hazard.sql.', 'red'); header('Location: hazard.php'); exit; }
    [$ok, $m, $id] = hazard_create_internal($u, $_POST, hazard_file('photo_before'));
    if ($ok) { flash($m); header('Location: hazard.php?a=view&id=' . $id); exit; }
    flash($m, 'red'); $a = 'new';   // tampilkan ulang form dengan isian tadi
}

$fl = flash();
layout_top('Hazard Observation', 'hazard');
if ($fl): ?><div class="alert <?= $fl[1] === 'ok' ? 'green' : 'red' ?>"><?= e($fl[0]) ?></div><?php endif ?>
<div class="page-head">
  <div><p class="mono eyebrow">INSPEKSI &amp; KEPATUHAN · TEMUAN BAHAYA</p><h1>Hazard Observation</h1>
    <p class="muted">Temuan bahaya dengan metode 5W (What, Who, Where, When, Why) disertai foto Before dan After. HSE Officer membuat temuan; yang menutup (Close) adalah Pekerja Kontraktor berjabatan Safety lewat portal kontraktor.</p></div>
  <div class="head-acts">
    <?php if ($a !== '' ): ?><a class="btn" href="hazard.php"><?= icon('back', 15) ?> Daftar temuan</a><?php endif ?>
    <?php if ($canCreate && $a !== 'new'): ?><a class="btn primary" href="hazard.php?a=new">+ Buat temuan</a><?php endif ?>
  </div>
</div>
<?php if (!$ready): ?><div class="alert red">Tabel Hazard Observation belum bisa dibuat otomatis (user MySQL tanpa hak CREATE, atau modul Kontraktor belum siap). Jalankan <code>migrate_hazard.sql</code> di phpMyAdmin, lalu muat ulang.</div>

<?php elseif ($a === 'new'): ?>
  <?php if (!$canCreate): ?><div class="alert red">Hanya HSE Officer, HSE Manager, atau Admin yang dapat membuat temuan.</div>
  <?php else: $cons = hazard_contractors(); $sites = hse_sites(true); ?>
  <section class="card pad"><p class="mono eyebrow">TEMUAN BARU</p>
    <form method="post" action="hazard.php" enctype="multipart/form-data" class="appr-form"><input type="hidden" name="_csrf" value="<?= csrf() ?>">
      <div class="appr-fields">
        <label class="grow"><span>Kontraktor yang menutup temuan (wajib)</span><select name="contractor_id" required><option value="">— pilih —</option><?php foreach ($cons as $c): ?><option value="<?= (int)$c['id'] ?>"<?= (int)($_POST['contractor_id'] ?? 0) === (int)$c['id'] ? ' selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach ?></select></label>
        <label class="grow"><span>Site (opsional)</span><select name="site_id"><option value="">— tidak dipilih —</option><?php foreach ($sites as $s): ?><option value="<?= (int)$s['id'] ?>"<?= (int)($_POST['site_id'] ?? 0) === (int)$s['id'] ? ' selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach ?></select></label>
      </div>
      <div class="appr-fields">
        <label class="grow"><span>WHAT · Apa temuannya (bahaya yang diamati)</span><textarea name="w_what" rows="3" required><?= e((string)($_POST['w_what'] ?? '')) ?></textarea></label>
        <label class="grow"><span>WHY · Mengapa berbahaya / penyebabnya</span><textarea name="w_why" rows="3" required><?= e((string)($_POST['w_why'] ?? '')) ?></textarea></label>
      </div>
      <div class="appr-fields">
        <label class="grow"><span>WHO · Siapa yang terlibat / terpapar</span><input type="text" name="w_who" maxlength="255" value="<?= e((string)($_POST['w_who'] ?? '')) ?>" required></label>
        <label class="grow"><span>WHERE · Lokasi (kapal, dock, blok, ruang)</span><input type="text" name="w_where" maxlength="255" value="<?= e((string)($_POST['w_where'] ?? '')) ?>" required></label>
        <label class="grow"><span>WHEN · Tanggal &amp; jam temuan</span><input type="datetime-local" name="w_when" max="<?= date('Y-m-d\TH:i') ?>" value="<?= e((string)($_POST['w_when'] ?? date('Y-m-d\TH:i'))) ?>" required></label>
      </div>
      <div class="appr-fields">
        <label class="grow"><span>Foto BEFORE (ambil langsung dengan kamera HP)</span><input type="file" name="photo_before" accept="image/*" capture="environment" required></label>
      </div>
      <p class="muted" style="margin:0 0 10px">Status awal <b>Open</b>. Foto After dan penutupan dilakukan oleh Safety kontraktor melalui portal.</p>
      <button class="btn primary" type="submit">Simpan temuan</button>
    </form>
  </section>
  <?php endif ?>

<?php elseif ($a === 'view'):
  $h = hazard_get((int)($_GET['id'] ?? 0)); ?>
  <?php if (!$h): ?><div class="alert red">Temuan tidak ditemukan.</div>
  <?php else: ?>
  <section class="card pad" style="max-width:760px"><?php hazard_detail_html($h, fn(string $k) => 'hazard_foto.php?id=' . (int)$h['id'] . '&k=' . $k); ?>
    <?php if ($h['status'] === 'Open'): ?><div class="alert amber-note">Menunggu Safety kontraktor <b><?= e((string)$h['contractor_name']) ?></b> menutup temuan ini lewat portal (foto After + tindakan perbaikan).</div><?php endif ?>
  </section>
  <?php endif ?>

<?php else:
  $fs = (string)($_GET['s'] ?? ''); if (!in_array($fs, HAZARD_STATUSES, true)) $fs = '';
  $q = trim((string)($_GET['q'] ?? ''));
  $cnt = ['Open' => 0, 'Close' => 0];
  foreach (hazard_q('SELECT status, COUNT(*) n FROM hazard_obs GROUP BY status') as $r) $cnt[$r['status']] = (int)$r['n'];
  $w = []; $args = [];
  if ($fs !== '') { $w[] = 'h.status = ?'; $args[] = $fs; }
  if ($q !== '') { $w[] = '(h.code LIKE ? OR h.w_what LIKE ? OR h.w_where LIKE ? OR h.w_who LIKE ? OR c.name LIKE ?)'; $like = '%' . $q . '%'; array_push($args, $like, $like, $like, $like, $like); }
  $rows = hazard_q('SELECT h.*, c.name AS contractor_name FROM hazard_obs h LEFT JOIN contractors c ON c.id = h.contractor_id'
      . ($w ? ' WHERE ' . implode(' AND ', $w) : '') . " ORDER BY (h.status = 'Open') DESC, h.id DESC LIMIT 300", $args); ?>
<div class="kpis">
  <div class="kpi"><p>OPEN</p><div><b><?= $cnt['Open'] ?></b><small>menunggu Close oleh Safety kontraktor</small></div></div>
  <div class="kpi"><p>CLOSE</p><div><b><?= $cnt['Close'] ?></b><small>sudah ditutup dengan foto After</small></div></div>
</div>
<div class="card" style="margin-top:16px">
  <form method="get" class="toolbar" style="gap:10px;flex-wrap:wrap">
    <div class="search"><?= icon('search', 16) ?><input type="text" name="q" value="<?= e($q) ?>" placeholder="Cari nomor, temuan, lokasi, kontraktor"></div>
    <select name="s" onchange="this.form.submit()"><option value="">Semua status</option><?php foreach (HAZARD_STATUSES as $s): ?><option<?= $fs === $s ? ' selected' : '' ?>><?= e($s) ?></option><?php endforeach ?></select>
    <button class="btn sm" type="submit">Cari</button><span class="muted" style="margin-left:auto"><?= count($rows) ?> temuan</span>
  </form>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Nomor</th><th>Temuan (What)</th><th>Lokasi (Where)</th><th>Waktu (When)</th><th>Kontraktor</th><th>Dibuat oleh</th><th>Status</th><th></th></tr></thead><tbody>
  <?php foreach ($rows as $r): ?><tr>
    <td class="mono"><a class="lnk" href="hazard.php?a=view&id=<?= (int)$r['id'] ?>"><?= e($r['code']) ?></a></td>
    <td><?= e(mb_strimwidth((string)$r['w_what'], 0, 90, '…')) ?></td><td><?= e($r['w_where']) ?></td><td><?= e(hazard_dt($r['w_when'])) ?></td>
    <td><?= e((string)$r['contractor_name']) ?></td><td><?= e($r['creator_name']) ?><br><small class="muted"><?= $r['source'] === 'hse' ? 'HSE' : 'Safety kontraktor' ?></small></td>
    <td><?= hazard_badge((string)$r['status']) ?></td><td><a href="hazard.php?a=view&id=<?= (int)$r['id'] ?>" title="Lihat"><?= icon('file', 16) ?></a></td></tr><?php endforeach ?>
  <?php if (!$rows): ?><tr><td class="empty" colspan="8">Belum ada temuan hazard.</td></tr><?php endif ?></tbody></table></div>
</div>
<?php endif ?>
<?php layout_bottom();
