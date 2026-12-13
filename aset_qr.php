<?php
// Label QR aset untuk ditempel pada APAR, hydrant, P3K, dst. QR berisi scan.php?t=TOKEN (token acak per aset).
//   aset_qr.php?id=5        satu aset          aset_qr.php?type=APAR   satu tipe          aset_qr.php?all=1   semua (maks. 300)
require_once __DIR__ . '/includes/bootstrap.php';
require_login();
if (!can_write()) { http_response_code(403); exit('Akses ditolak'); }
mobile_require_schema();

$id = (int)($_GET['id'] ?? 0); $type = trim((string)($_GET['type'] ?? '')); $all = isset($_GET['all']);
$where = 'deleted_at IS NULL'; $p = [];
if ($id) { $where .= ' AND id = ?'; $p[] = $id; }
elseif ($type !== '') { $where .= ' AND type = ?'; $p[] = $type; }
elseif (!$all) { $all = true; }
$s = db()->prepare("SELECT * FROM equipment WHERE $where ORDER BY code, id LIMIT 300"); $s->execute($p);
$rows = $s->fetchAll();
$types = db()->query("SELECT DISTINCT type FROM equipment WHERE deleted_at IS NULL AND type <> '' ORDER BY type")->fetchAll(PDO::FETCH_COLUMN);
$co = brand_company();
?><!doctype html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex"><title>Label QR Aset · <?= e(brand_title()) ?></title>
<style>
:root{--teal:#0f766e;--ink:#10302c;--mut:#6b7f7b;--line:#d5e0dd}
*{box-sizing:border-box}body{margin:0;font:13px/1.35 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;color:var(--ink);background:#f5f7f6}
.bar{display:flex;flex-wrap:wrap;gap:8px;align-items:center;padding:12px 16px;background:#fff;border-bottom:1px solid var(--line);position:sticky;top:0}
.bar b{margin-right:auto}.bar a,.bar button{padding:9px 14px;border-radius:8px;border:1px solid var(--line);background:#fff;color:var(--ink);font:600 13px inherit;text-decoration:none;cursor:pointer}
.bar .p{background:var(--teal);border-color:var(--teal);color:#fff}.bar a.on{border-color:var(--teal);color:var(--teal)}
.sheet{display:grid;grid-template-columns:repeat(auto-fill,64mm);gap:3mm;justify-content:center;padding:12px}
.lb{width:64mm;height:40mm;padding:3mm;background:#fff;border:.3mm solid var(--line);border-radius:2mm;display:grid;grid-template-columns:30mm 1fr;gap:3mm;align-items:center;break-inside:avoid;overflow:hidden}
.lb svg{width:30mm;height:30mm;display:block}
.lb .t{min-width:0}.lb .co{font:600 6.5pt/1.2 system-ui;letter-spacing:.08em;color:var(--teal);text-transform:uppercase;margin-bottom:1mm}
.lb .c{font:700 11pt/1.15 ui-monospace,Consolas,monospace;word-break:break-all}.lb .n{font-size:8pt;line-height:1.25;margin-top:.8mm}
.lb .l{font-size:7pt;color:var(--mut);margin-top:.8mm}.lb .h{font:600 6.5pt/1.25 system-ui;margin-top:1.6mm;color:var(--teal)}
.empty{padding:40px;text-align:center;color:var(--mut)}
@media print{@page{size:A4;margin:8mm}body{background:#fff}.bar{display:none}.sheet{padding:0;gap:2mm;grid-template-columns:repeat(3,64mm);justify-content:start}.lb{border:.2mm solid #999}}
</style></head><body>
<div class="bar"><b>Label QR Aset · <?= count($rows) ?> label</b>
  <a href="aset_qr.php?all=1" class="<?= $all && !$type ? 'on' : '' ?>">Semua</a>
  <?php foreach ($types as $tp): ?><a href="aset_qr.php?type=<?= e(urlencode($tp)) ?>" class="<?= $type === $tp ? 'on' : '' ?>"><?= e($tp) ?></a><?php endforeach ?>
  <a href="module.php?m=equipment">Kembali</a><button class="p" onclick="print()">Cetak</button></div>
<?php if (!$rows): ?><div class="empty">Tidak ada aset.</div><?php endif ?>
<div class="sheet">
<?php foreach ($rows as $r): $tok = asset_qr_token($r); ?>
  <div class="lb"><?= QrCode::svg(asset_qr_url($tok), 240) ?>
    <div class="t"><div class="co"><?= e($co) ?></div><div class="c"><?= e($r['code']) ?></div><div class="n"><?= e($r['name']) ?></div>
      <?php if ($r['location']): ?><div class="l"><?= e($r['location']) ?></div><?php endif ?><div class="h">Pindai untuk inspeksi / lapor masalah</div></div></div>
<?php endforeach ?>
</div>
<p class="empty" style="font-size:12px">Cetak pada skala 100%. Label hanya berisi tautan acak; data aset tetap perlu login. Kehilangan label? Cetak ulang dari halaman ini.</p>
</body></html>
