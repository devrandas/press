<?php
// Admin / HSE Manager: beri atau cabut hak tanda tangan PTW tahap HSE (Verifikator HSE) kepada HSE Officer (employees.ptw_hse_sign).
// Hak dicek langsung di database setiap kali tanda tangan (ptw_hse_delegated di includes/access.php), jadi pencabutan langsung berlaku.
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';
require_login();
if (!ptw_hse_can_manage()) { http_response_code(403); exit('Akses ditolak. Hanya admin dan HSE Manager.'); }
$schemaOk = ptw_hse_ensure_schema();

$q = trim((string)($_REQUEST['q'] ?? ''));
$back = 'ptw_hse_akses.php' . ($q !== '' ? '?' . http_build_query(['q' => $q]) : '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (!$schemaOk) { flash('Kolom delegasi belum ada. Jalankan migrate_ptw_hse_sign.sql.', 'red'); header('Location: ' . $back); exit; }
    [$give, $revoke, $deny] = ptw_hse_access_save((array)($_POST['shown'] ?? []), (array)($_POST['allow'] ?? []));
    $m = $give || $revoke ? 'Akses tanda tangan HSE disimpan: ' . $give . ' diberikan, ' . $revoke . ' dicabut.' : 'Tidak ada perubahan.';
    if ($deny) $m .= ' ' . $deny . ' ditolak karena bukan HSE Officer aktif di departemen HSE & Kualitas.';
    flash($m, $deny && !$give && !$revoke ? 'red' : 'ok');
    header('Location: ' . $back); exit;
}

$rows = $schemaOk ? ptw_hse_access_list($q) : [];
$granted = 0; foreach ($rows as $r) if ((int)$r['ptw_hse_sign'] === 1 && $r['eligible']) $granted++;
$fl = flash();
layout_top('Akses TTD PTW HSE Officer', 'ptw_hse_akses');
?>
<div class="page-head"><div><p class="mono eyebrow">PENGATURAN · ADMIN &amp; HSE MANAGER</p><h1>Akses Tanda Tangan PTW untuk HSE Officer</h1>
  <p class="muted">Centang HSE Officer yang boleh menandatangani <b>tahap HSE (Verifikator HSE)</b> pada Izin Kerja (PTW), selain HSE Manager dan admin. Hanya karyawan aktif berjabatan HSE Officer di departemen HSE &amp; Kualitas yang bisa dicentang. Tanda tangan tetap memakai konfirmasi password (dan 2FA), pemisahan tugas (tidak boleh sudah menandatangani tahap lain pada PTW yang sama), dan syarat Gas Testing untuk Ruang Terbatas. Pencabutan langsung berlaku. Setiap perubahan dan setiap tanda tangan hasil delegasi tercatat di Jejak Audit.</p></div></div>
<?php if ($fl): ?><div class="alert <?= $fl[1] === 'ok' ? 'green' : 'red' ?>"><?= e($fl[0]) ?></div><?php endif ?>
<?php if (!$schemaOk): ?><div class="alert red">Kolom delegasi belum bisa dibuat otomatis (user MySQL tanpa hak ALTER). Jalankan <code>migrate_ptw_hse_sign.sql</code> di phpMyAdmin, lalu muat ulang.</div><?php endif ?>

<div class="card">
  <form method="get" class="toolbar" style="gap:10px;flex-wrap:wrap">
    <div class="search"><?= icon('search', 16) ?><input type="text" name="q" value="<?= e($q) ?>" placeholder="Cari nama, NIK, jabatan, atau email"></div>
    <button class="btn sm" type="submit">Cari</button>
    <span class="muted" style="margin-left:auto"><?= $granted ?> HSE Officer berhak menandatangani · <?= count($rows) ?> ditampilkan</span>
  </form>

  <form method="post">
    <input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="q" value="<?= e($q) ?>">
    <div class="tbl-wrap"><table class="tbl">
      <thead><tr><th style="width:90px">Boleh TTD</th><th>NIK</th><th>Nama</th><th>Jabatan</th><th>Akun</th><th>Diberikan</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r): $on = (int)$r['ptw_hse_sign'] === 1; ?>
        <tr>
          <td><input type="hidden" name="shown[]" value="<?= (int)$r['id'] ?>">
            <input type="checkbox" name="allow[]" value="<?= (int)$r['id'] ?>" style="width:auto"<?= $on ? ' checked' : '' ?><?= !$r['eligible'] && !$on ? ' disabled' : '' ?> aria-label="Boleh menandatangani tahap HSE: <?= e($r['name']) ?>"></td>
          <td class="mono"><?= e((string)$r['nik']) ?></td>
          <td><b><?= e($r['name']) ?></b></td>
          <td><?= e((string)$r['position']) ?><?= !$r['eligible'] ? '<br><span class="badge b-amber">Tidak memenuhi syarat lagi: delegasi tidak berlaku. Hapus centang.</span>' : '' ?></td>
          <td><?php if ($r['user_id']): ?><?= e((string)$r['email']) ?> <?= badge($r['role']) ?>
              <?php if (($r['is_active'] ?? '') === 'Nonaktif'): ?><br><span class="badge b-gray">Akun nonaktif</span><?php endif ?>
              <?php if ($r['role'] === 'foreman'): ?><br><span class="badge b-amber">Peran Foreman hanya melihat PTW miliknya. Ubah hak akses akun ke Viewer / Supervisor.</span><?php endif ?>
            <?php else: ?><span class="badge b-gray">Belum punya akun</span><br><small class="muted">Tautkan akun di Master &gt; Pengguna &amp; Akses.</small><?php endif ?></td>
          <td><?php if ($on && $r['granter']): ?><?= e($r['granter']) ?><br><small class="muted"><?= e(fdate((string)$r['ptw_hse_at'])) ?></small><?php else: ?><span class="muted">—</span><?php endif ?></td>
        </tr>
      <?php endforeach ?>
      <?php if (!$rows): ?><tr><td class="empty" colspan="6">Tidak ada HSE Officer aktif yang cocok. Pastikan jabatan karyawan tertulis "HSE Officer" dan departemennya HSE &amp; Kualitas (Master &gt; Karyawan).</td></tr><?php endif ?>
      </tbody>
    </table></div>
    <?php if ($rows): ?>
    <div class="toolbar" style="border-top:1px solid var(--line);border-bottom:0">
      <small class="muted">Hanya karyawan yang sedang ditampilkan yang disimpan. Jabatan yang diterima dapat diubah lewat <code>PTW_HSE_DELEGATE_POSITIONS</code> di .env.</small>
      <button class="btn primary" type="submit">Simpan perubahan</button>
    </div>
    <?php endif ?>
  </form>
</div>
<?php layout_bottom();
