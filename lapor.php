<?php
// Form lapor near miss untuk HP: foto dari kamera, isi singkat, bisa dibuat saat offline (antrean di HP).
// Near miss dapat dilaporkan tanpa login (isi nama pelapor) atau dengan login. Pengiriman diproses lapor_submit.php (lihat assets/lapor.js).
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/mobile_report.php';
if (!field_public()) require_login();
$anon = !user();
mobile_ensure_schema();

$deps = db()->query('SELECT id, name FROM departments WHERE deleted_at IS NULL ORDER BY name')->fetchAll();
$locs = db()->query("SELECT DISTINCT location AS l FROM (
        SELECT location FROM equipment WHERE deleted_at IS NULL AND location <> ''
        UNION SELECT location FROM departments WHERE deleted_at IS NULL AND location <> ''
        " . ($anon ? '' : "UNION SELECT location FROM incidents WHERE deleted_at IS NULL AND location <> ''") . ") t ORDER BY l LIMIT 80")->fetchAll(PDO::FETCH_COLUMN);

// datang dari scan QR aset: lokasi & aset terisi
$asset = null;
if (!$anon && (int)($_GET['aset'] ?? 0) > 0) { $s = db()->prepare('SELECT * FROM equipment WHERE id = ? AND deleted_at IS NULL'); $s->execute([(int)$_GET['aset']]); $asset = $s->fetch() ?: null; }
elseif (asset_qr_valid(strtolower((string)($_GET['t'] ?? '')))) $asset = asset_by_token(strtolower((string)$_GET['t']));   // tanpa login: aset hanya lewat token QR (bukan ID yang bisa ditebak)

mobile_top('Lapor Near Miss', 'lapor', ['back' => 'm.php']);
?>
<noscript><div class="alert red">Halaman ini butuh JavaScript untuk mengambil dan mengirim foto.</div></noscript>

<section id="done" class="m-done" hidden>
  <div class="m-done-ic" id="done-ic"></div>
  <h2 id="done-h"></h2><p id="done-p" class="muted"></p>
  <a class="btn primary wide" href="lapor.php">Buat laporan lain</a>
  <a class="btn wide" href="m.php">Ke beranda</a>
</section>

<form id="f" class="m-form" novalidate autocomplete="off" data-gmaps-key="<?= e(defined('GMAPS_API_KEY') ? GMAPS_API_KEY : '') ?>" data-defaults='<?= e(json_encode(['equipment_id' => $asset['id'] ?? '', 'location' => $asset['location'] ?? ''], JSON_UNESCAPED_UNICODE)) ?>'>
  <p class="m-lead">Laporkan kejadian <b>nyaris celaka</b>. Cukup foto dan beberapa kalimat; kurang dari 1 menit.</p>
  <?php if ($asset): ?><div class="m-asset"><?= icon('tool', 18) ?><div><b><?= e($asset['code']) ?> · <?= e($asset['name']) ?></b><small>Terkait aset ini</small></div></div>
    <input type="hidden" name="equipment_id" value="<?= (int)$asset['id'] ?>"><?php endif ?>

  <?php if ($anon): ?>
  <div class="m-field" id="g-reporter_name"><label for="reporter_name">Nama Anda <em>wajib</em></label><input id="reporter_name" name="reporter_name" type="text" maxlength="100" autocomplete="name" placeholder="Nama lengkap pelapor"><small class="m-err" id="e-reporter_name"></small></div>
  <div class="m-field"><label for="reporter_phone">No. HP <small>(opsional, bila perlu dihubungi)</small></label><input id="reporter_phone" name="reporter_phone" type="tel" maxlength="20" autocomplete="tel" inputmode="tel"></div>
  <div aria-hidden="true" style="position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden"><label>Jangan diisi <input name="website" type="text" tabindex="-1" autocomplete="off"></label></div>
  <?php endif ?>
  <div class="m-field" id="g-photos">
    <label>Foto <em>wajib</em></label>
    <div class="m-photo-acts">
      <label class="m-btn-cam"><?= icon('camera', 22) ?><span>Ambil foto</span><input type="file" id="cam" accept="image/*" capture="environment" hidden></label>
      <label class="m-btn-gal"><?= icon('image', 22) ?><span>Dari galeri</span><input type="file" id="gal" accept="image/*" multiple hidden></label>
    </div>
    <div class="m-thumbs" id="thumbs"></div>
    <small class="m-err" id="e-photos"></small>
  </div>

  <div class="m-field" id="g-description">
    <label for="description">Apa yang hampir terjadi? <em>wajib</em></label>
    <textarea id="description" name="description" rows="4" maxlength="4000" placeholder="Contoh: palet di rak atas hampir jatuh saat forklift lewat"></textarea>
    <small class="m-err" id="e-description"></small>
  </div>

  <div class="m-field" id="g-location">
    <label for="location">Lokasi <em>wajib</em></label>
    <input id="location" name="location" type="text" list="locs" maxlength="190" value="<?= e($asset['location'] ?? '') ?>" placeholder="Mis. Gudang 1, Lantai produksi" enterkeyhint="next">
    <datalist id="locs"><?php foreach ($locs as $l): ?><option value="<?= e($l) ?>"><?php endforeach ?></datalist>
    <small class="m-err" id="e-location"></small>
  </div>

  <div class="m-field m-geo" id="g-geo">
    <label>Titik lokasi di peta <small>(GPS, tersimpan otomatis)</small></label>
    <div class="m-geo-status" id="geo-status" data-state="wait" role="status"><span class="m-geo-dot"></span><span id="geo-text">Mengambil lokasi GPS…</span></div>
    <div class="m-geo-map" id="geo-map" hidden></div>
    <div class="m-geo-acts">
      <button type="button" class="btn" id="geo-retry"><?= icon('target', 18) ?> Ambil ulang lokasi</button>
      <a class="btn" id="geo-open" href="#" target="_blank" rel="noopener" hidden><?= icon('globe', 18) ?> Buka di Google Maps</a>
    </div>
    <small class="m-hint" id="geo-hint"></small>
    <input type="hidden" id="lat" name="lat"><input type="hidden" id="lng" name="lng"><input type="hidden" id="acc" name="acc"><input type="hidden" id="geo_src" name="geo_src">
  </div>

  <div class="m-field">
    <label>Seandainya terjadi, seberapa parah?</label>
    <div class="m-seg" role="radiogroup">
      <?php foreach (LAPOR_SEVERITY as $i => $sv): ?><label><input type="radio" name="severity" value="<?= e($sv) ?>"<?= $i === 0 ? ' checked' : '' ?>><span><?= e($sv) ?></span></label><?php endforeach ?>
    </div>
  </div>

  <div class="m-row2">
    <div class="m-field"><label for="date">Tanggal</label><input id="date" name="date" type="date"></div>
    <div class="m-field"><label for="time">Jam</label><input id="time" name="time" type="time"></div>
  </div>

  <div class="m-field">
    <label for="department_id">Departemen</label>
    <select id="department_id" name="department_id"><option value="">— tidak tahu / lainnya —</option>
      <?php foreach ($deps as $d): ?><option value="<?= (int)$d['id'] ?>"><?= e($d['name']) ?></option><?php endforeach ?></select>
  </div>

  <div class="m-field">
    <label for="immediate_action">Tindakan yang sudah dilakukan <small>(opsional)</small></label>
    <textarea id="immediate_action" name="immediate_action" rows="2" maxlength="2000" placeholder="Mis. area dibatasi, atasan diberi tahu"></textarea>
  </div>

  <input type="hidden" id="csrf" value="<?= e(csrf()) ?>">
  <small class="m-err" id="e-form" role="alert"></small>
  <div class="m-sticky"><button type="submit" class="btn primary wide m-submit" id="send"><?= icon('arrow', 18) ?> Kirim laporan</button></div>
  <p class="m-note">Tanpa sinyal? Laporan disimpan di HP dan terkirim otomatis saat sinyal kembali. Jangan hapus data situs atau keluar akun sebelum terkirim.</p>
</form>
<script src="assets/lapor.js" defer></script>
<?php mobile_bottom('lapor');
