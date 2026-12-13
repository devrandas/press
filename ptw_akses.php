<?php
// Admin: centang karyawan yang boleh mengajukan PTW (employees.ptw_submit). Dicek di server oleh ptw_submit_allowed().
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';
require_login();
if ((user()['role'] ?? '') !== 'admin') { http_response_code(403); exit('Akses ditolak'); }
$pdo = db();

$dept = (int)($_REQUEST['dept'] ?? 0);
$q = trim((string)($_REQUEST['q'] ?? ''));
$back = 'ptw_akses.php' . ($dept || $q !== '' ? '?' . http_build_query(array_filter(['dept' => $dept ?: null, 'q' => $q !== '' ? $q : null])) : '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    [$give, $revoke] = ptw_access_save((array)($_POST['shown'] ?? []), (array)($_POST['allow'] ?? []));
    flash($give || $revoke
        ? 'Akses pengajuan PTW disimpan: ' . $give . ' diberikan, ' . $revoke . ' dicabut.'
        : 'Tidak ada perubahan.');
    header('Location: ' . $back); exit;
}

$depts = $pdo->query('SELECT id, name FROM departments WHERE deleted_at IS NULL ORDER BY name')->fetchAll();
$rows = ptw_access_list($dept, $q);
$allowedTotal = (int)$pdo->query("SELECT COUNT(*) FROM employees WHERE deleted_at IS NULL AND COALESCE(status,'') <> 'Nonaktif' AND ptw_submit = 1")->fetchColumn();
$fl = flash();
layout_top('Akses Pengajuan PTW', 'ptw_akses');
?>
<div class="page-head"><div><p class="mono eyebrow">PENGATURAN · ADMIN</p><h1>Akses Pengajuan PTW</h1>
  <p class="muted">Centang karyawan yang boleh membuat dan mengajukan Izin Kerja (PTW). Karyawan tanpa centang tidak dapat mengajukan PTW, apa pun hak akses akunnya. Pengajuan juga tetap mensyaratkan JSA yang lengkap. Setiap perubahan tercatat di Jejak Audit.</p></div></div>
<?php if ($fl): ?><div class="alert <?= $fl[1] === 'ok' ? 'green' : 'red' ?>"><?= e($fl[0]) ?></div><?php endif ?>

<div class="card">
  <form method="get" class="toolbar" style="gap:10px;flex-wrap:wrap">
    <div class="search"><?= icon('search', 16) ?><input type="text" name="q" value="<?= e($q) ?>" placeholder="Cari nama, NIK, jabatan, atau email"></div>
    <select name="dept" onchange="this.form.submit()" style="max-width:240px">
      <option value="0">Semua departemen</option>
      <?php foreach ($depts as $d): ?><option value="<?= (int)$d['id'] ?>"<?= $dept === (int)$d['id'] ? ' selected' : '' ?>><?= e($d['name']) ?></option><?php endforeach ?>
    </select>
    <button class="btn sm" type="submit">Terapkan</button>
    <span class="muted" style="margin-left:auto"><?= $allowedTotal ?> karyawan aktif dicentang · <?= count($rows) ?> ditampilkan</span>
  </form>

  <form method="post">
    <input type="hidden" name="_csrf" value="<?= csrf() ?>">
    <input type="hidden" name="dept" value="<?= (int)$dept ?>"><input type="hidden" name="q" value="<?= e($q) ?>">
    <div class="tbl-wrap"><table class="tbl">
      <thead><tr>
        <th style="width:90px"><label style="display:flex;gap:6px;align-items:center;cursor:pointer"><input type="checkbox" id="chk-all" style="width:auto"> Boleh</label></th>
        <th>NIK</th><th>Nama</th><th>Jabatan</th><th>Departemen</th><th>Akun</th>
      </tr></thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td><input type="hidden" name="shown[]" value="<?= (int)$r['id'] ?>">
            <input type="checkbox" class="chk-row" name="allow[]" value="<?= (int)$r['id'] ?>" style="width:auto"<?= (int)$r['ptw_submit'] === 1 ? ' checked' : '' ?> aria-label="Boleh mengajukan PTW: <?= e($r['name']) ?>"></td>
          <td class="mono"><?= e((string)$r['nik']) ?></td>
          <td><b><?= e($r['name']) ?></b></td>
          <td><?= e((string)$r['position']) ?: '<span class="muted">—</span>' ?></td>
          <td><?php if ($r['dept_name']): echo e($r['dept_name']); else: ?><span class="badge b-amber">Departemen kosong</span><?php endif ?></td>
          <td><?php if ($r['user_id']): ?><?= e((string)$r['email']) ?> <?= badge($r['role']) ?><?= ($r['is_active'] ?? '') === 'Nonaktif' ? ' <span class="badge b-gray">Akun nonaktif</span>' : '' ?>
              <?php else: ?><span class="badge b-gray">Belum punya akun</span><?php endif ?></td>
        </tr>
      <?php endforeach ?>
      <?php if (!$rows): ?><tr><td class="empty" colspan="6">Tidak ada karyawan aktif yang cocok.</td></tr><?php endif ?>
      </tbody>
    </table></div>
    <?php if ($rows): ?>
    <div class="toolbar" style="border-top:1px solid var(--line);border-bottom:0">
      <small class="muted">Hanya karyawan yang sedang ditampilkan yang disimpan. Karyawan yang belum punya akun atau departemen belum dapat mengajukan PTW sampai datanya dilengkapi di Master.</small>
      <button class="btn primary" type="submit">Simpan perubahan</button>
    </div>
    <?php endif ?>
  </form>
</div>
<script>
(function () {
  var all = document.getElementById('chk-all'), rows = [].slice.call(document.querySelectorAll('.chk-row'));
  if (!all) return;
  function sync() { all.checked = rows.length > 0 && rows.every(function (c) { return c.checked; }); }
  all.addEventListener('change', function () { rows.forEach(function (c) { c.checked = all.checked; }); });
  rows.forEach(function (c) { c.addEventListener('change', sync); });
  sync();
})();
</script>
<?php layout_bottom();
