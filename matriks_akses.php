<?php
// Matriks hak akses peran x menu (dokumen audit: ISO 45001 / 9001 klausul 5.3). Dihitung langsung dari menu_role_defaults() dan modules.json,
// sehingga selalu sama dengan aturan yang berlaku. Admin dan HSE manager.
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';
require_login();
menu_require('matriks_akses');

$roles = ['admin' => 'Admin', 'hse_manager' => 'HSE manager', 'supervisor' => 'Supervisor', 'foreman' => 'Foreman', 'viewer' => 'Viewer'];
$sub = ['admin' => 'Penuh', 'hse_manager' => 'Hampir penuh', 'supervisor' => 'Operasional', 'foreman' => 'Lapangan', 'viewer' => 'Baca saja'];
$def = []; foreach ($roles as $r => $_) $def[$r] = array_flip(menu_role_defaults($r));
$cat = menu_catalog();

// tindakan: cermin can_write() / can_delete() di includes/bootstrap.php (ubah bersamaan bila aturan berubah)
$act = [['Lihat data pada menu yang boleh dibuka', ['admin', 'hse_manager', 'supervisor', 'foreman', 'viewer']],
        ['Tambah dan ubah data', ['admin', 'hse_manager', 'supervisor']],
        ['Hapus data, edit massal', ['admin', 'hse_manager']],
        ['Pengaturan sistem, pengguna, cadangan', ['admin']]];

// menu berbatas peran / khusus admin (tidak termasuk daftar bawaan)
$cfg = cfg(); $lim = [];
foreach ($cfg['menu'] as $g) foreach ($g['items'] as $it) {
    if ($it['type'] === 'module') { $m = $cfg['modules'][$it['key']] ?? null; if (!$m) continue; $adm = !empty($m['admin_only']); $rl = $it['roles'] ?? []; $lab = $m['title']; }
    else { $adm = !empty($it['admin_only']); $rl = $it['roles'] ?? []; $lab = $it['label']; }
    if ($adm || $rl) $lim[] = [$g['label'], $lab, array_values(array_unique(array_merge(['admin'], $rl)))];
}
// akun dengan menu tambahan manual
$manual = [];
try {
    $lab = []; foreach ($cat as $g) foreach ($g['items'] as $it) $lab[$it['key']] = $it['label'];
    foreach (db()->query("SELECT COALESCE(NULLIF(name,''), email) AS n, role, menu_extra FROM users WHERE menu_mode = 'manual' AND is_active = 'Aktif' AND deleted_at IS NULL ORDER BY n")->fetchAll() as $u) {
        $ex = menu_decode_extra($u['menu_extra']);
        if ($ex) $manual[] = [$u['n'], $u['role'], array_map(fn($k) => $lab[$k] ?? $k, $ex)];
    }
} catch (Throwable $e) { $manual = null; }

layout_top('Matriks Hak Akses', 'matriks_akses');
?>
<style>
.mx{width:100%;border-collapse:collapse;font-size:13px}
.mx th,.mx td{padding:6px 8px;border-bottom:1px solid var(--line);text-align:center}
.mx th:first-child,.mx td:first-child{text-align:left}
.mx thead th{vertical-align:bottom}.mx th small{display:block;font-weight:400;color:var(--mut);font-size:11px}
.mx tr.sec td{text-align:left;font-size:11px;letter-spacing:.06em;text-transform:uppercase;color:var(--mut);padding-top:16px;border-bottom:1px solid var(--line)}
.mx tr.grp{cursor:pointer}.mx tr.grp td:first-child{font-weight:600}
.mx tr.it td{font-size:12px;color:var(--mut)}.mx tr.it td:first-child{padding-left:26px}
.mx tbody.g tr.it{display:none}.mx tbody.g.open tr.it{display:table-row}
.mx .b{display:inline-block;min-width:44px;padding:2px 6px;border-radius:6px;font-size:12px}
.mx-meta{font-size:12px;color:var(--mut);margin:0 0 12px}
@media print{.mx tbody.g tr.it{display:table-row!important}.head-acts,.mx-tools{display:none!important}.mx tr.grp{cursor:default}}
</style>
<div class="page-head"><div><p class="mono eyebrow">PENGATURAN</p><h1>Matriks Hak Akses</h1>
<p class="muted">Peran pengguna terhadap grup dan menu. Dihitung otomatis dari aturan yang berlaku saat ini.</p></div>
<div class="head-acts"><button class="btn" type="button" onclick="window.print()"><?= icon('printer', 15) ?> Cetak</button></div></div>
<p class="mx-meta">Disusun otomatis <?= e(date('d-m-Y H:i')) ?> oleh <?= e(user()['name'] ?? '') ?>. Admin dapat menambah menu ke satu akun lewat Akses Menu User (daftar di bawah); penambahan tidak mencabut menu bawaan peran.</p>
<div class="mx-tools" style="margin-bottom:10px"><button class="btn" type="button" onclick="document.querySelectorAll('.mx tbody.g').forEach(function(t){t.classList.add('open')})">Buka semua rincian</button> <button class="btn" type="button" onclick="document.querySelectorAll('.mx tbody.g').forEach(function(t){t.classList.remove('open')})">Tutup</button></div>
<div class="card pad"><div class="tbl-wrap"><table class="mx">
<thead><tr><th></th><?php foreach ($roles as $r => $l): ?><th><?= e($l) ?><small><?= e($sub[$r]) ?></small></th><?php endforeach ?></tr></thead>
<tbody><tr class="sec"><td colspan="6">Tindakan</td></tr>
<?php foreach ($act as [$l, $rs]): ?><tr><td><?= e($l) ?></td><?php foreach ($roles as $r => $_): ?><td><?= in_array($r, $rs, true) ? '<span class="b badge b-green">Ya</span>' : '<span class="muted">—</span>' ?></td><?php endforeach ?></tr><?php endforeach ?>
</tbody>
<tr class="sec"><td colspan="6">Menu per grup (jumlah menu yang bisa dibuka; klik grup untuk rincian)</td></tr>
<?php foreach ($cat as $g): $t = count($g['items']); ?>
<tbody class="g"><tr class="grp" onclick="this.parentNode.classList.toggle('open')"><td><?= e($g['label']) ?> <span class="muted">(<?= $t ?>)</span></td>
<?php foreach ($roles as $r => $_): $n = count(array_filter($g['items'], fn($it) => isset($def[$r][$it['key']]))); ?>
<td><?= $n === 0 ? '<span class="muted">—</span>' : '<span class="b badge b-' . ($n === $t ? 'green' : 'amber') . '">' . $n . '/' . $t . '</span>' ?></td><?php endforeach ?></tr>
<?php foreach ($g['items'] as $it): ?><tr class="it"><td><?= e($it['label']) ?></td><?php foreach ($roles as $r => $_): ?><td><?= isset($def[$r][$it['key']]) ? 'Ya' : '—' ?></td><?php endforeach ?></tr><?php endforeach ?>
</tbody>
<?php endforeach ?>
</table></div></div>

<?php if ($lim): ?><section class="card pad" style="margin-top:14px"><h3>Menu berbatas peran atau khusus admin</h3>
<p class="muted" style="font-size:12px">Tidak termasuk daftar bawaan di atas dan tidak bisa diberikan lewat Akses Menu User.</p>
<div class="tbl-wrap"><table class="mx"><thead><tr><th>Menu</th><th>Grup</th><th>Peran yang boleh</th></tr></thead><tbody>
<?php foreach ($lim as [$gl, $l, $rs]): ?><tr><td><?= e($l) ?></td><td style="text-align:left"><?= e($gl) ?></td><td style="text-align:left"><?= e(implode(', ', array_map(fn($r) => $roles[$r] ?? $r, $rs))) ?></td></tr><?php endforeach ?>
</tbody></table></div></section><?php endif ?>

<section class="card pad" style="margin-top:14px"><h3>Akun dengan menu tambahan manual</h3>
<?php if ($manual === null): ?><p class="muted">Data akun tidak dapat dibaca.</p>
<?php elseif (!$manual): ?><p class="muted" style="margin:0">Tidak ada akun aktif dengan menu tambahan. Semua akun mengikuti menu bawaan perannya.</p>
<?php else: ?><div class="tbl-wrap"><table class="mx"><thead><tr><th>Akun</th><th>Peran</th><th>Menu tambahan</th></tr></thead><tbody>
<?php foreach ($manual as [$n, $r, $ms]): ?><tr><td><?= e($n) ?></td><td style="text-align:left"><?= e($roles[$r] ?? $r) ?></td><td style="text-align:left"><?= e(implode(', ', $ms)) ?></td></tr><?php endforeach ?>
</tbody></table></div><?php endif ?>
<p class="muted" style="font-size:12px;margin-top:10px">Persetujuan PTW tidak mengikuti peran: penyetuju ditentukan lewat jabatan karyawan. Pembatasan dicek di server pada tiap halaman, bukan hanya disembunyikan dari sidebar.</p></section>
<?php layout_bottom();
