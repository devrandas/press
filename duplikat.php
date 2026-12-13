<?php
// Deteksi duplikat (NIK, No. Identitas, NPWP, email, nama) dan penggabungan data. Khusus admin.
// Logika di includes/kualitas.php. Penggabungan tidak menyentuh audit_log (rantai hash tetap utuh).
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/hooks.php';
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/kualitas.php';
require_login();
menu_require('duplikat');
if ((user()['role'] ?? '') !== 'admin') { http_response_code(403); exit('Akses ditolak: penggabungan data hanya untuk admin.'); }

$ent = (string)($_GET['e'] ?? $_POST['e'] ?? 'employees');
if (!isset(KQ_ENTITIES[$ent])) $ent = 'employees';
$E = KQ_ENTITIES[$ent];
$ids = fn($k) => array_map('intval', (array)($_POST[$k] ?? []));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $do = (string)($_POST['do'] ?? '');
    if ($do === 'dismiss') {
        kq_dismiss($ent, array_merge([(int)($_POST['keep'] ?? 0)], $ids('dup')));
        flash('Ditandai bukan duplikat. Kelompok ini tidak akan muncul lagi.');
        header('Location: duplikat.php?e=' . urlencode($ent)); exit;
    }
    if ($do === 'apply') {
        [$ok, $msg] = kq_merge_apply($ent, (int)($_POST['keep'] ?? 0), $ids('dup'), !empty($_POST['fill']));
        flash($msg, $ok ? 'ok' : 'red');
        header('Location: duplikat.php?e=' . urlencode($ent)); exit;
    }
}

$preview = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['do'] ?? '') === 'preview')
    $preview = kq_merge_preview($ent, (int)($_POST['keep'] ?? 0), $ids('dup'), !empty($_POST['fill']));
$groups = $preview ? [] : kq_groups($ent);

layout_top('Deteksi Duplikat', 'duplikat');
?>
<style>
.dq-tabs{display:flex;gap:8px;flex-wrap:wrap;margin:0 0 14px}
.dq-tabs a{padding:8px 14px;border:1px solid var(--line);border-radius:10px;background:var(--card);color:var(--ink);text-decoration:none;font-weight:600;font-size:13px}
.dq-tabs a.on{border-color:var(--teal-t);color:var(--teal-t)}
.dq-g{background:var(--card);border:1px solid var(--line);border-radius:10px;margin-bottom:14px;padding:12px 14px}
.dq-g table{width:100%;border-collapse:collapse;font-size:13px}
.dq-g td,.dq-g th{padding:7px 8px;border-bottom:1px solid var(--line);text-align:left;vertical-align:middle}
.dq-g th{font-size:11px;color:var(--mut);text-transform:uppercase;letter-spacing:.05em}
.dq-act{display:flex;gap:10px;align-items:center;flex-wrap:wrap;margin-top:10px}
.dq-hd{display:flex;gap:10px;align-items:center;flex-wrap:wrap;margin-bottom:8px}
</style>
<div class="page-head"><div><p class="mono eyebrow">KUALITAS DATA</p><h1>Deteksi Duplikat &amp; Penggabungan</h1>
<p class="muted">Pilih satu data utama, tandai duplikatnya, tinjau dampaknya, lalu gabungkan. Rujukan (pelatihan, sertifikat, izin, dst.) dipindah ke data utama; duplikat masuk Data Terhapus dan bisa dipulihkan.</p></div></div>
<div class="dq-tabs"><?php foreach (KQ_ENTITIES as $k => $x): ?><a class="<?= $k === $ent ? 'on' : '' ?>" href="duplikat.php?e=<?= e($k) ?>"><?= e($x['label']) ?></a><?php endforeach ?></div>

<?php if ($preview): ?>
<section class="card pad">
  <h3>Tinjau penggabungan: <?= e($E['label']) ?></h3>
  <?php foreach ($preview['errors'] as $er): ?><div class="alert"><?= e($er) ?></div><?php endforeach ?>
  <?php if ($preview['keep']): ?>
    <p><b>Data utama (dipertahankan):</b> <?= e(audit_record_label($E['table'], $preview['keep'])) ?> <span class="muted">#<?= (int)$preview['keep']['id'] ?></span></p>
    <p><b>Digabung &amp; dihapus lunak:</b> <?= e(implode('; ', array_map(fn($d) => audit_record_label($E['table'], $d) . ' #' . $d['id'], $preview['dups']))) ?></p>
    <h4>Rujukan yang dipindahkan ke data utama</h4>
    <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Tabel</th><th>Kolom</th><th>Ditemukan lewat</th><th class="r">Baris</th></tr></thead><tbody>
    <?php $tot = 0; foreach ($preview['moves'] as [$tn, $cn, $src, $n]): if ($n < 1) continue; $tot += $n; ?><tr><td><?= e($tn) ?></td><td><?= e($cn) ?></td><td><?= e($src) ?></td><td class="r"><?= $n ?></td></tr><?php endforeach ?>
    <?php if (!$tot): ?><tr><td colspan="4" class="muted">Tidak ada data lain yang merujuk ke duplikat ini.</td></tr><?php endif ?>
    </tbody></table></div>
    <?php if ($preview['fill']): ?><h4>Kolom kosong pada data utama yang akan diisi</h4><ul><?php foreach ($preview['fill'] as $f): ?><li><?= e($f['label']) ?>: <?= e((string)$f['value']) ?></li><?php endforeach ?></ul><?php endif ?>
    <p class="muted" style="font-size:12px">Riwayat Jejak Audit lama tidak diubah (rantai hash tetap utuh); catatan penggabungan baru ditambahkan. Foto / berkas yang melekat pada duplikat tidak dipindahkan otomatis.</p>
  <?php endif ?>
  <div class="dq-act">
    <?php if ($preview['ok']): ?>
    <form method="post" onsubmit="return confirm('Gabungkan data ini? Rujukan akan dipindahkan ke data utama.')">
      <input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="apply"><input type="hidden" name="e" value="<?= e($ent) ?>">
      <input type="hidden" name="keep" value="<?= (int)$_POST['keep'] ?>"><?php foreach ($ids('dup') as $d): ?><input type="hidden" name="dup[]" value="<?= $d ?>"><?php endforeach ?>
      <?php if (!empty($_POST['fill'])): ?><input type="hidden" name="fill" value="1"><?php endif ?>
      <button class="btn primary">Gabungkan sekarang</button></form>
    <?php endif ?>
    <a class="btn" href="duplikat.php?e=<?= e($ent) ?>">Kembali</a>
  </div>
</section>
<?php else: ?>
<?php if (!$groups): ?><section class="card pad"><p class="muted" style="margin:0">Tidak ditemukan dugaan duplikat untuk <?= e($E['label']) ?>.</p></section><?php endif ?>
<?php foreach ($groups as $g): $first = true; ?>
<form method="post" class="dq-g">
  <input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="e" value="<?= e($ent) ?>">
  <div class="dq-hd"><span class="badge b-<?= $g['conf'] === 'high' ? 'red' : 'amber' ?>"><?= $g['conf'] === 'high' ? 'Kuat' : 'Mungkin' ?></span><b><?= e($g['rule']) ?></b><span class="muted"><?= count($g['rows']) ?> data</span></div>
  <table><thead><tr><th>Utama</th><th>Gabung</th><?php foreach ($E['show'] as $l): ?><th><?= e($l) ?></th><?php endforeach ?></tr></thead><tbody>
  <?php foreach ($g['rows'] as $r): ?><tr>
    <td><input type="radio" name="keep" value="<?= (int)$r['id'] ?>" <?= $first ? 'checked' : '' ?>></td>
    <td><input type="checkbox" name="dup[]" value="<?= (int)$r['id'] ?>" <?= $first ? '' : 'checked' ?>></td>
    <?php foreach (array_keys($E['show']) as $c): ?><td><?= e((string)($r[$c] ?? '')) ?></td><?php endforeach ?>
  </tr><?php $first = false; endforeach ?></tbody></table>
  <div class="dq-act">
    <label><input type="checkbox" name="fill" value="1" checked> Isi kolom kosong data utama dari duplikat</label>
    <button class="btn primary" name="do" value="preview">Tinjau penggabungan</button>
    <button class="btn" name="do" value="dismiss" formnovalidate onclick="return confirm('Tandai kelompok ini sebagai BUKAN duplikat?')">Bukan duplikat</button>
  </div>
</form>
<?php endforeach ?>
<?php endif ?>
<?php layout_bottom();
