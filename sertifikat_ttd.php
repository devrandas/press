<?php
// Admin / HSE Manager: pilih HSE Manager yang namanya tercetak pada kolom "Disahkan oleh" di sertifikat pelatihan.
// Disimpan di database (app_settings), bukan di .env; perubahan berlaku langsung pada PDF berikutnya dan tercatat di Jejak Audit.
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/pelatihan.php';
require_login();
if (!ptw_hse_can_manage()) { http_response_code(403); exit('Akses ditolak. Hanya admin dan HSE Manager.'); }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    [$ok, $m] = trn_signer_save((int)($_POST['signer'] ?? 0));
    flash($m, $ok ? 'ok' : 'red');
    header('Location: sertifikat_ttd.php'); exit;
}

$cands = trn_signer_candidates();
$pick = trn_signer_setting();
$valid = false; foreach ($cands as $c) if ((int)$c['id'] === $pick) $valid = true;
if (!$valid) $pick = 0;
$now = trn_signer_name();
$fl = flash();
layout_top('Penandatangan Sertifikat', 'sertifikat_ttd');
?>
<div class="page-head"><div><p class="mono eyebrow">PENGATURAN · ADMIN &amp; HSE MANAGER</p><h1>Penandatangan Sertifikat Pelatihan</h1>
  <p class="muted">Pilih HSE Manager yang namanya tercetak pada kolom <b>Disahkan oleh</b> di sertifikat. Pilihan disimpan di aplikasi (tidak lagi dari berkas <code>.env</code>) dan berlaku untuk semua sertifikat yang diunduh setelahnya. Bila akun terpilih dinonaktifkan atau tidak lagi berperan HSE Manager, sistem otomatis memakai HSE Manager aktif dengan ID terkecil. Setiap perubahan tercatat di Jejak Audit.</p></div></div>
<?php if ($fl): ?><div class="alert <?= $fl[1] === 'ok' ? 'green' : 'red' ?>"><?= e($fl[0]) ?></div><?php endif ?>
<?php if (!$cands): ?><div class="alert red">Belum ada akun berperan HSE Manager yang aktif. Atur di Master &gt; Pengguna &amp; Akses; sampai itu sertifikat dicetak tanpa nama pengesah.</div><?php endif ?>

<div class="card pad">
  <form method="post">
    <input type="hidden" name="_csrf" value="<?= csrf() ?>">
    <div class="tbl-wrap"><table class="tbl">
      <thead><tr><th style="width:70px">Pilih</th><th>Nama</th><th>Jabatan</th><th>Akun</th></tr></thead>
      <tbody>
        <tr><td><input type="radio" name="signer" value="0" style="width:auto"<?= $pick === 0 ? ' checked' : '' ?> aria-label="Otomatis"></td>
          <td><b>Otomatis</b></td><td colspan="2" class="muted">HSE Manager aktif dengan ID terkecil</td></tr>
      <?php foreach ($cands as $c): ?>
        <tr><td><input type="radio" name="signer" value="<?= (int)$c['id'] ?>" style="width:auto"<?= $pick === (int)$c['id'] ? ' checked' : '' ?> aria-label="Pilih <?= e($c['name']) ?>"></td>
          <td><b><?= e($c['name']) ?></b></td><td><?= e((string)($c['position'] ?? '')) ?: '—' ?></td><td><?= e((string)$c['email']) ?></td></tr>
      <?php endforeach ?>
      </tbody>
    </table></div>
    <div class="toolbar" style="border-top:1px solid var(--line);border-bottom:0">
      <small class="muted">Saat ini tercetak: <b><?= $now !== '' ? e($now) : '(tanpa nama)' ?></b>, HSE Manager</small>
      <button class="btn primary" type="submit">Simpan</button>
    </div>
  </form>
</div>
<?php layout_bottom();
