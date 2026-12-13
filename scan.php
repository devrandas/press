<?php
// Titik masuk QR aset: ?t=TOKEN  -> penginspeksi (peran tulis) langsung dibuka form inspeksi; peran lain melihat info aset + tombol lapor.
// Tanpa t: pemindai kamera di dalam aplikasi (assets/scan.js). ?kode=KODE-ASET: cari manual.
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/inspeksi.php';

$t = strtolower(trim((string)($_GET['t'] ?? '')));
$kode = trim((string)($_GET['kode'] ?? ''));

// Tanpa login (FIELD_PUBLIC): hanya pemindai dan info ringkas aset lewat token QR. Cari lewat kode aset (bisa ditebak) tetap wajib login.
$anon = !user();
if ($anon && (!field_public() || $kode !== '')) {
    $back = asset_qr_valid($t) ? 'scan.php?t=' . $t : 'scan.php';
    header('Location: login.php?next=' . urlencode($back)); exit;
}
if (!$anon) require_login();
mobile_require_schema();

$asset = null; $notFound = false;
if ($t !== '') { $asset = asset_by_token($t); $notFound = !$asset; }
elseif ($kode !== '') {
    $s = db()->prepare('SELECT * FROM equipment WHERE UPPER(code) = UPPER(?) AND deleted_at IS NULL LIMIT 2'); $s->execute([$kode]);
    $m = $s->fetchAll(); if (count($m) === 1) $asset = $m[0]; else $notFound = true;
}

if ($asset) {
    $err = null;
    // Memulai inspeksi mengubah data, jadi tolak pemanggilan lintas situs yang bukan navigasi halaman (mis. <img src=...>)
    $dest = $_SERVER['HTTP_SEC_FETCH_DEST'] ?? 'document';
    $auto = !$anon && can_write() && !isset($_GET['info']) && $dest === 'document' && ($_SERVER['HTTP_SEC_FETCH_MODE'] ?? 'navigate') === 'navigate';
    if ($auto && insp_ready()) {
        [$iid, $err, $reused] = insp_create((int)$asset['id'], null, date('Y-m-d'), null);
        if ($iid) {
            flash(($reused ? 'Melanjutkan draf inspeksi ' : 'Inspeksi dimulai untuk ') . $asset['code'] . ' · ' . $asset['name'] . '.');
            header('Location: asset_inspect.php?id=' . $iid); exit;
        }
    } elseif ($auto) { $err = 'Modul Inspeksi Aset belum dimigrasi (migrate_inspeksi.sql).'; }
}

mobile_top($asset ? 'Aset' : 'Scan QR Aset', 'scan', ['back' => 'm.php']);
if ($asset): ?>
  <?php if (!empty($err)): ?><div class="alert red"><?= e($err) ?></div><?php endif ?>
  <div class="m-assetcard">
    <p class="mono eyebrow"><?= e(mb_strtoupper((string)$asset['type'])) ?></p>
    <h2><?= e($asset['code']) ?> · <?= e($asset['name']) ?></h2>
    <dl>
      <dt>Lokasi</dt><dd><?= e($asset['location'] ?: '—') ?></dd>
      <?php if (!$anon): ?><dt>Kondisi</dt><dd><?= e($asset['condition'] ?: '—') ?></dd>
      <dt>Inspeksi terakhir</dt><dd><?= e($asset['last_inspection'] ? fdate($asset['last_inspection']) : 'Belum pernah') ?></dd>
      <dt>Berikutnya</dt><dd><?= e($asset['next_inspection'] ? fdate($asset['next_inspection']) : '—') ?></dd><?php endif ?>
    </dl>
  </div>
  <div class="m-stack">
    <?php if (can_write() && insp_ready()): ?><a class="btn primary wide" href="scan.php?t=<?= e(asset_qr_token($asset)) ?>"><?= icon('clipboard', 18) ?> Mulai / lanjutkan inspeksi</a><?php endif ?>
    <?php if ($anon): ?><a class="btn wide" href="login.php?next=<?= e(urlencode('scan.php?t=' . asset_qr_token($asset))) ?>"><?= icon('login', 18) ?> Masuk untuk inspeksi</a><?php endif ?>
    <a class="btn wide<?= !$anon && can_write() ? '' : ' primary' ?>" href="lapor.php?<?= $anon ? 't=' . e(asset_qr_token($asset)) : 'aset=' . (int)$asset['id'] ?>"><?= icon('siren', 18) ?> Laporkan masalah di aset ini</a>
    <a class="btn wide" href="scan.php"><?= icon('qr', 18) ?> Pindai aset lain</a>
  </div>
<?php else: ?>
  <?php if ($notFound): ?><div class="alert red">QR atau kode aset tidak dikenal. Pastikan label masih berlaku dan aset belum dihapus.</div><?php endif ?>
  <div class="m-scan" id="scan-box" hidden><video id="scan-video" playsinline muted></video><div class="m-scan-msg" id="scan-msg">Arahkan kamera ke QR pada aset</div></div>
  <div class="m-stack">
    <button type="button" class="btn primary wide" id="scan-start"><?= icon('camera', 18) ?> Buka kamera pemindai</button>
    <p class="m-note" id="scan-fallback" hidden>Browser ini belum bisa memindai di dalam aplikasi. Gunakan <b>aplikasi Kamera bawaan HP</b>: arahkan ke QR lalu ketuk tautan yang muncul.</p>
  </div>
  <h3 class="m-sec">Atau ketik kode aset</h3>
  <form method="get" action="scan.php" class="m-form">
    <div class="m-field"><input type="text" name="kode" placeholder="Mis. APAR-001" autocapitalize="characters" autocomplete="off" required></div>
    <button class="btn wide" type="submit">Cari aset</button>
  </form>
  <script src="assets/scan.js" defer></script>
<?php endif;
mobile_bottom('scan');
