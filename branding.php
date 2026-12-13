<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';
require_login();
if (user()['role'] !== 'admin') { http_response_code(403); exit('Akses ditolak'); }

$ready = brand_ensure_table();
$err = [];
$clean = fn($v, int $n): string => mb_substr(trim((string)preg_replace('/\s+/u', ' ', (string)preg_replace('/[\p{C}]+/u', ' ', (string)$v))), 0, $n);

if ($ready && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (($_POST['action'] ?? '') === 'reset') {
        brand_reset();
        flash('Branding dikembalikan ke pengaturan awal.');
        header('Location: branding.php'); exit;
    }
    $cur = brand(true);
    $name = $clean($_POST['brand_name'] ?? '', 30);
    $system = $clean($_POST['brand_system'] ?? '', 40);
    $company = $clean($_POST['brand_company'] ?? '', 60);
    if ($name === '') $err[] = 'Nama tidak boleh kosong.';
    if ($system === '') $err[] = 'Nama sistem tidak boleh kosong.';
    $mode = $_POST['logo_mode'] ?? 'initials'; if (!in_array($mode, BRAND_MODES, true)) $mode = 'initials';
    $ini = mb_strtoupper($clean($_POST['logo_initials'] ?? '', 3)); if ($ini === '') $ini = mb_strtoupper(mb_substr($name, 0, 2));
    $icon = in_array($_POST['logo_icon'] ?? '', BRAND_ICONS, true) ? $_POST['logo_icon'] : 'shield';
    $color = preg_match('/^#[0-9a-fA-F]{6}$/', $_POST['brand_color'] ?? '') ? strtolower($_POST['brand_color']) : '';

    // gambar logo: unggahan baru, hapus, atau pertahankan yang lama
    $newPng = $newJpg = null; $f = $_FILES['logo_file'] ?? null;
    if ($f && (int)($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        if ((int)$f['error'] !== UPLOAD_ERR_OK) $err[] = 'Gambar logo: ' . brand_upload_error((int)$f['error']);
        elseif (!is_uploaded_file($f['tmp_name'])) $err[] = 'Gambar logo: bukan file unggahan yang sah.';
        else { [$newPng, $newJpg, $pe] = brand_process_logo($f['tmp_name']); if ($pe) $err[] = 'Gambar logo: ' . $pe; }
    }
    $keep = $newPng ? '' : (!empty($_POST['remove_image']) ? '' : $cur['image']);
    if ($mode === 'image' && !$newPng && $keep === '') $err[] = 'Jenis logo Gambar dipilih, tetapi belum ada gambar. Unggah gambar atau pilih jenis logo lain.';

    if (!$err) {
        $token = $keep;
        if ($newPng) {
            $token = bin2hex(random_bytes(16));
            if (!is_dir(brand_dir())) @mkdir(brand_dir(), 0755, true);
            if (@file_put_contents(brand_path($token, 'png'), $newPng) === false || @file_put_contents(brand_path($token, 'jpg'), $newJpg) === false) {
                brand_unlink_image($token); $err[] = 'Gagal menulis file logo. Pastikan folder uploads/brand dapat ditulis oleh web server.';
            }
        }
        if (!$err) {
            brand_save(['name' => $name, 'system' => $system, 'company' => $company, 'mode' => $mode,
                        'initials' => $ini, 'icon' => $icon, 'image' => $token, 'color' => $color]);
            if ($token !== $cur['image']) brand_unlink_image($cur['image']);
            flash('Branding berhasil disimpan. Perubahan langsung berlaku di seluruh aplikasi.');
            header('Location: branding.php'); exit;
        }
    }
    // gagal: tampilkan kembali isian pengguna
    $v = ['name' => $name, 'system' => $system, 'company' => $company, 'mode' => $mode, 'initials' => $ini,
          'icon' => $icon, 'image' => $cur['image'], 'color' => $color];
} else {
    $v = brand(true);
}
$fl = flash();
$colorVal = $v['color'] !== '' ? $v['color'] : '#0f766e';
$imgUrl = $v['image'] !== '' ? 'brand_logo.php?v=' . $v['image'] : '';
$swatches = ['#0f766e' => 'Teal (bawaan)', '#1d4ed8' => 'Biru', '#4f46e5' => 'Indigo', '#b91c1c' => 'Merah', '#c2410c' => 'Oranye', '#334155' => 'Abu gelap'];
$modeOpts = [
    'initials' => ['Inisial', 'Teks 1–3 huruf, mis. QH', 'Aa'],
    'icon'     => ['Ikon', 'Pilih dari 20 ikon', null],
    'image'    => ['Gambar', 'Unggah logo perusahaan', null],
];

layout_top('Branding & Logo', 'branding');
?>
<div class="page-head">
  <div><p class="mono eyebrow">PENGATURAN · ADMIN</p><h1>Branding &amp; Logo</h1>
    <p class="muted">Ubah nama sistem dan logo (ikon atau gambar). Berlaku di sidebar, halaman login, halaman verifikasi QR, kop dokumen cetak, PDF, dan Kartu ID.</p></div>
</div>

<?php if ($fl): ?><div class="alert <?= $fl[1] === 'ok' ? 'green' : 'red' ?>"><?= e($fl[0]) ?></div><?php endif ?>
<?php if (!$ready): ?>
  <div class="alert red">Tabel pengaturan belum ada dan tidak dapat dibuat otomatis (user database tidak punya hak CREATE). Jalankan <code>migrate_branding.sql</code> di phpMyAdmin, lalu muat ulang halaman ini.</div>
<?php endif ?>
<?php foreach ($err as $m): ?><div class="alert red"><?= e($m) ?></div><?php endforeach ?>

<div class="brand-grid">
  <form method="post" enctype="multipart/form-data" id="bf" class="card form brand-form" autocomplete="off">
    <input type="hidden" name="_csrf" value="<?= csrf() ?>">
    <input type="hidden" name="action" value="save">

    <h3>Nama</h3>
    <div class="fgrid">
      <label>Nama brand <em>*</em>
        <input type="text" name="brand_name" id="f-name" maxlength="30" required value="<?= e($v['name']) ?>" placeholder="PADLI">
        <span class="hint">Teks tebal di sidebar dan halaman login.</span></label>
      <label>Nama sistem <em>*</em>
        <input type="text" name="brand_system" id="f-system" maxlength="40" required value="<?= e($v['system']) ?>" placeholder="QHSES ERP SYSTEM">
        <span class="hint">Subjudul di bawah nama brand.</span></label>
      <label class="full">Nama perusahaan di dokumen &amp; Kartu ID
        <input type="text" name="brand_company" id="f-company" maxlength="60" value="<?= e($v['company']) ?>" placeholder="<?= e(brand_company()) ?>">
        <span class="hint">Tercetak di kop laporan, PDF, dan Kartu ID karyawan. Kosongkan untuk memakai bawaan (<?= e(brand_company()) ?>).</span></label>
    </div>

    <h3 class="sec">Logo</h3>
    <div class="mode-row">
      <?php foreach ($modeOpts as $k => [$lbl, $sub, $glyph]): ?>
        <label class="mode-opt"><input type="radio" name="logo_mode" value="<?= $k ?>" <?= $v['mode'] === $k ? 'checked' : '' ?>>
          <span class="mo-ico"><?= $glyph ?: icon($k === 'icon' ? 'shield' : 'image', 22) ?></span>
          <b><?= e($lbl) ?></b><small><?= e($sub) ?></small></label>
      <?php endforeach ?>
    </div>

    <div class="mode-panel" data-panel="initials">
      <label class="narrow">Inisial logo
        <input type="text" name="logo_initials" id="f-ini" maxlength="3" value="<?= e($v['initials']) ?>" placeholder="QH" style="text-transform:uppercase">
        <span class="hint">Maksimal 3 karakter. Juga dipakai sebagai logo di PDF bila memakai jenis Ikon.</span></label>
    </div>

    <div class="mode-panel" data-panel="icon">
      <p class="lbl">Pilih ikon</p>
      <div class="ico-grid">
        <?php foreach (BRAND_ICONS as $ic): ?>
          <label class="ico-opt" title="<?= e($ic) ?>"><input type="radio" name="logo_icon" value="<?= $ic ?>" <?= $v['icon'] === $ic ? 'checked' : '' ?>><span><?= icon($ic, 22) ?></span></label>
        <?php endforeach ?>
      </div>
      <p class="hint">Catatan: file PDF menampilkan inisial (bukan ikon) karena PDF tidak memuat ikon SVG. Untuk logo yang sama persis di PDF, gunakan jenis Gambar.</p>
    </div>

    <div class="mode-panel" data-panel="image">
      <div class="img-row">
        <div class="img-cur" id="img-cur"><?php if ($imgUrl): ?><img src="<?= e($imgUrl) ?>" alt="Logo saat ini"><?php else: ?><span class="muted">Belum ada gambar</span><?php endif ?></div>
        <div class="img-ctl">
          <label>Unggah gambar logo
            <input type="file" name="logo_file" id="f-file" accept="image/png,image/jpeg,image/webp,image/gif"></label>
          <span class="hint">PNG / JPG / WebP / GIF, maks. 5 MB. Disarankan bentuk persegi atau mendatar dengan latar transparan (PNG). Diperkecil otomatis ke 512 px.</span>
          <?php if ($v['image'] !== ''): ?>
            <label class="chk"><input type="checkbox" name="remove_image" id="f-rm" value="1"> Hapus gambar yang tersimpan</label>
          <?php endif ?>
          <span class="err" id="f-file-err" hidden></span>
        </div>
      </div>
    </div>

    <h3 class="sec">Warna logo</h3>
    <div class="color-row">
      <input type="color" name="brand_color" id="f-color" value="<?= e($colorVal) ?>" aria-label="Warna logo">
      <?php foreach ($swatches as $hex => $nm): ?>
        <button type="button" class="sw" data-c="<?= $hex ?>" style="background:<?= $hex ?>" title="<?= e($nm) ?>" aria-label="<?= e($nm) ?>"></button>
      <?php endforeach ?>
      <span class="hint">Berlaku untuk logo Inisial dan Ikon. Logo Gambar tampil apa adanya.</span>
    </div>

    <div class="form-foot">
      <button type="submit" form="rf" class="btn" onclick="return confirm('Kembalikan nama dan logo ke pengaturan awal? Gambar logo yang tersimpan akan dihapus.')">Kembalikan ke awal</button>
      <button type="submit" class="btn primary" <?= $ready ? '' : 'disabled' ?>>Simpan perubahan</button>
    </div>
  </form>
  <form method="post" id="rf"><input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="action" value="reset"></form>

  <aside class="brand-pv">
    <section class="card pad">
      <h3>Pratinjau</h3>
      <p class="lbl">Sidebar</p>
      <div class="pv-side"><div class="brand"><span data-pv-logo></span><div><b data-pv="name"></b><small data-pv="system"></small></div></div></div>

      <p class="lbl">Halaman login</p>
      <div class="pv-login"><span data-pv-logo data-cls="big"></span><p class="mono eyebrow"><span data-pv="company"></span> · <span data-pv="system"></span></p><h4>One safe system<br><span>for every site.</span></h4></div>

      <p class="lbl">Kop dokumen cetak</p>
      <div class="pv-doc"><div class="ph-brand"><span data-pv-logo data-cls="ph"></span><div><b data-pv="company"></b><span data-pv="system"></span></div></div><div class="ph-title"><span>LAPORAN</span><b>INC-0001</b></div></div>
    </section>
  </aside>
</div>

<script>
(() => {
  const f = document.getElementById('bf'), $ = id => document.getElementById(id);
  const appCompany = <?= json_encode(brand_company(), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
  const icons = {}; f.querySelectorAll('.ico-opt').forEach(l => icons[l.querySelector('input').value] = l.querySelector('span').innerHTML);
  let imgURL = <?= json_encode($imgUrl) ?>, removed = false;
  const mode = () => f.querySelector('input[name=logo_mode]:checked').value;

  function render() {
    const m = mode(), col = $('f-color').value;
    f.querySelectorAll('.mode-panel').forEach(p => p.hidden = p.dataset.panel !== m);
    f.querySelectorAll('.mode-opt').forEach(l => l.classList.toggle('on', l.querySelector('input').checked));
    document.querySelectorAll('[data-pv-logo]').forEach(el => {
      el.className = ('logo ' + (el.dataset.cls || '')).trim(); el.style.setProperty('--bc', col); el.innerHTML = '';
      const img = removed ? '' : imgURL;
      if (m === 'image' && img) { el.classList.add('has-img'); const i = new Image(); i.src = img; i.alt = ''; el.appendChild(i); }
      else if (m === 'icon') { el.classList.add('is-icon'); el.innerHTML = icons[f.querySelector('input[name=logo_icon]:checked').value] || ''; }
      else el.textContent = ($('f-ini').value.trim() || 'QH').toUpperCase().slice(0, 3);
    });
    const company = $('f-company').value.trim() || appCompany;
    document.querySelectorAll('[data-pv]').forEach(el => {
      const k = el.dataset.pv;
      el.textContent = k === 'name' ? ($('f-name').value || '—') : k === 'system' ? ($('f-system').value || '—') : company.toUpperCase();
    });
  }
  f.addEventListener('input', render); f.addEventListener('change', render);
  document.querySelectorAll('.sw').forEach(b => b.onclick = () => { $('f-color').value = b.dataset.c; render(); });

  $('f-file').addEventListener('change', e => {
    const file = e.target.files[0], er = $('f-file-err'); er.hidden = true; removed = false;
    if ($('f-rm')) $('f-rm').checked = false;
    if (!file) return;
    if (!/^image\/(png|jpe?g|webp|gif)$/.test(file.type)) { er.textContent = 'Format harus PNG, JPG, WebP, atau GIF.'; er.hidden = false; e.target.value = ''; return; }
    if (file.size > 5 * 1048576) { er.textContent = 'Ukuran file melebihi 5 MB.'; er.hidden = false; e.target.value = ''; return; }
    imgURL = URL.createObjectURL(file);
    $('img-cur').innerHTML = ''; const i = new Image(); i.src = imgURL; $('img-cur').appendChild(i);
    f.querySelector('input[name=logo_mode][value=image]').checked = true; render();
  });
  if ($('f-rm')) $('f-rm').addEventListener('change', e => { removed = e.target.checked; render(); });
  render();
})();
</script>
<?php layout_bottom();
