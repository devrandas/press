<?php
// Edit massal (mis. ubah status banyak pekerja sekaligus). Lewat alur simpan yang sama dengan form biasa: hook turunan + Jejak Audit per data.
// Daftar modul / kolom yang boleh diedit massal dibatasi di KQ_BULK (includes/kualitas.php). Admin & HSE manager.
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/hooks.php';
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/kualitas.php';
require_login();
menu_require('massal');
if (!can_delete()) { http_response_code(403); exit('Akses ditolak: edit massal hanya untuk admin dan HSE manager.'); }

$T = kq_bulk_targets();
if (!$T) { layout_top('Edit Massal', 'massal'); echo '<div class="alert">Belum ada modul yang dapat diedit massal untuk akun Anda.</div>'; layout_bottom(); exit; }
$key = (string)($_GET['m'] ?? $_POST['m'] ?? array_key_first($T));
if (!isset($T[$key])) $key = array_key_first($T);
$B = $T[$key]; $M = $B['M'];
$ids = array_map('intval', (array)($_POST['ids'] ?? []));
$field = (string)($_POST['field'] ?? array_key_first($B['fields']));
$raw = (string)($_POST['value'] ?? '');
$reason = trim((string)($_POST['reason'] ?? ''));

$step = 'list'; $errs = []; $val = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $do = (string)($_POST['do'] ?? '');
    if ($do === 'preview' || $do === 'apply') {
        [$val, $e1] = kq_bulk_check($B, $field, $raw);
        if ($e1) $errs[] = $e1;
        if (!$ids) $errs[] = 'Pilih minimal satu data.';
        if (count($ids) > 500) $errs[] = 'Maksimal 500 data per proses.';
        if (mb_strlen($reason) < 5) $errs[] = 'Alasan perubahan wajib diisi (min. 5 karakter); dicatat di Jejak Audit.';
        if (!$errs && $do === 'preview') $step = 'confirm';
        if (!$errs && $do === 'apply') {
            [$n, $er] = kq_bulk_apply($key, $ids, $field, $val, $reason);
            if ($er) { flash($er, 'red'); } else { flash($n . ' data diperbarui' . ($n < count($ids) ? ' (' . (count($ids) - $n) . ' tidak berubah karena nilainya sudah sama)' : '') . '.'); }
            header('Location: massal.php?m=' . urlencode($key)); exit;
        }
    }
}
$flt = ['status' => (string)($_GET['status'] ?? ''), 'q' => trim((string)($_GET['q'] ?? '')), 'department_id' => (int)($_GET['department_id'] ?? 0), 'contractor_id' => (int)($_GET['contractor_id'] ?? 0)];
$fDef = $B['fields'][$field] ?? reset($B['fields']);
$opts = kq_field_options($fDef);
$statusF = array_values(array_filter($M['fields'], fn($f) => $f['name'] === 'status'))[0] ?? null;
layout_top('Edit Massal', 'massal');
?>
<style>
.mb-tabs{display:flex;gap:8px;flex-wrap:wrap;margin:0 0 14px}
.mb-tabs a{padding:8px 14px;border:1px solid var(--line);border-radius:10px;background:var(--card);color:var(--ink);text-decoration:none;font-weight:600;font-size:13px}
.mb-tabs a.on{border-color:var(--teal-t);color:var(--teal-t)}
.mb-bar{display:flex;gap:10px;flex-wrap:wrap;align-items:end;margin-bottom:12px}
.mb-set{background:var(--card);border:1px solid var(--line);border-radius:10px;padding:12px 14px;margin-bottom:12px;display:flex;gap:12px;flex-wrap:wrap;align-items:end}
</style>
<div class="page-head"><div><p class="mono eyebrow">KUALITAS DATA</p><h1>Edit Massal</h1>
<p class="muted">Ubah satu kolom untuk banyak data sekaligus. Tiap data dicatat di Jejak Audit dengan nilai lama, nilai baru, dan alasan Anda. Semua atau tidak sama sekali (satu transaksi).</p></div></div>
<div class="mb-tabs"><?php foreach ($T as $k => $x): ?><a class="<?= $k === $key ? 'on' : '' ?>" href="massal.php?m=<?= e($k) ?>"><?= e($x['label']) ?></a><?php endforeach ?></div>
<?php foreach ($errs as $er): ?><div class="alert"><?= e($er) ?></div><?php endforeach ?>

<?php if ($step === 'confirm'):
    $lab = $fDef['label'] ?? $field; $show = $opts[$raw] ?? $raw;
    $in = implode(',', array_fill(0, count($ids), '?')); $s = db()->prepare("SELECT * FROM `{$M['table']}` WHERE deleted_at IS NULL AND id IN ($in) ORDER BY name"); $s->execute($ids); $rows = $s->fetchAll(); ?>
<section class="card pad">
  <h3>Konfirmasi: <?= e($lab) ?> → <?= e((string)$show) ?> untuk <?= count($rows) ?> data</h3>
  <p class="muted">Alasan: <?= e($reason) ?></p>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Data</th><th>Nilai sekarang</th><th>Menjadi</th></tr></thead><tbody>
  <?php foreach (array_slice($rows, 0, 100) as $r): $cur = $opts[$r[$field]] ?? $r[$field]; ?><tr><td><?= e(audit_record_label($M['table'], $r)) ?></td><td><?= e((string)$cur) ?></td><td><?= e((string)$show) ?></td></tr><?php endforeach ?>
  <?php if (count($rows) > 100): ?><tr><td colspan="3" class="muted">… dan <?= count($rows) - 100 ?> data lain.</td></tr><?php endif ?>
  </tbody></table></div>
  <div class="dq-act" style="display:flex;gap:10px;margin-top:12px">
    <form method="post" onsubmit="return confirm('Terapkan perubahan ke <?= count($rows) ?> data?')">
      <input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="apply"><input type="hidden" name="m" value="<?= e($key) ?>">
      <input type="hidden" name="field" value="<?= e($field) ?>"><input type="hidden" name="value" value="<?= e($raw) ?>"><input type="hidden" name="reason" value="<?= e($reason) ?>">
      <?php foreach ($ids as $i): ?><input type="hidden" name="ids[]" value="<?= $i ?>"><?php endforeach ?>
      <button class="btn primary">Terapkan</button></form>
    <a class="btn" href="massal.php?m=<?= e($key) ?>">Batal</a>
  </div>
</section>
<?php else:
    $rows = kq_bulk_rows($key, $B, $flt); $over = count($rows) > 500; if ($over) array_pop($rows); ?>
<form method="get" class="mb-bar"><input type="hidden" name="m" value="<?= e($key) ?>">
  <label>Cari <input name="q" value="<?= e($flt['q']) ?>" placeholder="nama / nomor"></label>
  <?php if ($statusF): ?><label>Status <select name="status"><option value="">Semua</option><?php foreach ($statusF['opts'] as $o): ?><option<?= $flt['status'] === $o ? ' selected' : '' ?>><?= e($o) ?></option><?php endforeach ?></select></label><?php endif ?>
  <?php if (isset($B['fields']['department_id'])): ?><label>Departemen <select name="department_id"><option value="0">Semua</option><?php foreach (kq_field_options($B['fields']['department_id']) as $i => $l): ?><option value="<?= (int)$i ?>"<?= $flt['department_id'] === (int)$i ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach ?></select></label><?php endif ?>
  <button class="btn">Terapkan filter</button></form>
<form method="post">
  <input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="m" value="<?= e($key) ?>">
  <div class="mb-set">
    <label>Kolom <select name="field" onchange="this.form.submit()" formnovalidate><?php foreach ($B['fields'] as $n => $f): ?><option value="<?= e($n) ?>"<?= $n === $field ? ' selected' : '' ?>><?= e($f['label'] ?? $n) ?></option><?php endforeach ?></select></label>
    <label>Nilai baru <select name="value" required><option value="">— pilih —</option><?php foreach ($opts as $i => $l): ?><option value="<?= e((string)$i) ?>"<?= (string)$i === $raw ? ' selected' : '' ?>><?= e((string)$l) ?></option><?php endforeach ?></select></label>
    <label style="flex:1;min-width:220px">Alasan (wajib) <input name="reason" value="<?= e($reason) ?>" placeholder="mis. kontrak berakhir 30 Sep 2026" style="width:100%"></label>
    <button class="btn primary" name="do" value="preview"><span id="mb-n">0</span> dipilih · Tinjau</button>
  </div>
  <?php if ($over): ?><p class="muted">Menampilkan 500 data pertama. Persempit dengan filter.</p><?php endif ?>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th><input type="checkbox" id="mb-all" title="Pilih semua"></th><th>Data</th><?php foreach ($M['fields'] as $f) if (!empty($f['list']) && empty($f['computed'])) echo '<th>' . e($f['label']) . '</th>'; ?></tr></thead><tbody>
  <?php foreach ($rows as $r): ?><tr><td><input type="checkbox" class="mb-c" name="ids[]" value="<?= (int)$r['id'] ?>"<?= in_array((int)$r['id'], $ids, true) ? ' checked' : '' ?>></td><td><?= e(audit_record_label($M['table'], $r)) ?></td>
    <?php foreach ($M['fields'] as $f) if (!empty($f['list']) && empty($f['computed'])) { $v = $r[$f['name']] ?? ''; echo '<td>' . e((string)(($f['type'] ?? '') === 'ref' ? ($v === null ? '' : '#' . $v) : $v)) . '</td>'; } ?></tr>
  <?php endforeach ?><?php if (!$rows): ?><tr><td colspan="9" class="muted">Tidak ada data.</td></tr><?php endif ?></tbody></table></div>
</form>
<script>(function(){var a=document.getElementById('mb-all'),n=document.getElementById('mb-n');function c(){n.textContent=document.querySelectorAll('.mb-c:checked').length}
a.addEventListener('change',function(){document.querySelectorAll('.mb-c').forEach(function(x){x.checked=a.checked});c()});
document.querySelectorAll('.mb-c').forEach(function(x){x.addEventListener('change',c)});c()})();</script>
<?php endif ?>
<?php layout_bottom();
