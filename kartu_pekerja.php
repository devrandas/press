<?php
// Cetak kartu pekerja kontraktor ber-QR (ukuran CR80, 85,6 x 54 mm). ?id=5 satu pekerja, ?contractor=3 satu kontraktor, ?all=1 semua (maks. 200).
// QR berisi verify_akses.php?t=TOKEN (token acak per pekerja). Kartu bukan izin masuk: izin ditentukan status saat QR dipindai.
require_once __DIR__ . '/includes/bootstrap.php';
require_login();
if (!can_write()) { http_response_code(403); exit('Akses ditolak'); }
if (!kont_ready()) { http_response_code(500); exit('Database belum dimigrasi. Jalankan migrate_kontraktor.sql (lihat README).'); }

$id = (int)($_GET['id'] ?? 0); $cid = (int)($_GET['contractor'] ?? 0);
$where = "w.deleted_at IS NULL AND w.status = 'Aktif'"; $p = [];
if ($id) { $where .= ' AND w.id = ?'; $p[] = $id; } elseif ($cid) { $where .= ' AND w.contractor_id = ?'; $p[] = $cid; }
$s = db()->prepare("SELECT w.*, c.name AS contractor_name FROM contractor_workers w LEFT JOIN contractors c ON c.id = w.contractor_id WHERE $where ORDER BY c.name, w.name LIMIT 200");
$s->execute($p); $rows = $s->fetchAll();
$co = brand_company();
$need = kfoto_required();
$noPhoto = array_values(array_filter($rows, fn($r) => !kfoto_has($r)));
$first = $rows ? kont_pass_url(kont_ensure_token('contractor_workers', $rows[0])) : '';
$localhost = (bool)preg_match('#^https?://(localhost|127\.|\[::1\])#i', $first);
?><!doctype html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">
<title>Kartu Pekerja · <?= e(brand_title()) ?></title>
<style>
:root{--teal:#0f766e;--ink:#10302c;--mut:#6b7f7b;--line:#d5e0dd}*{box-sizing:border-box}
body{margin:0;font:13px/1.35 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;color:var(--ink);background:#f5f7f6}
.bar{display:flex;gap:8px;align-items:center;padding:12px 16px;background:#fff;border-bottom:1px solid var(--line);position:sticky;top:0}.bar b{margin-right:auto}
.bar a,.bar button{padding:9px 14px;border-radius:8px;border:1px solid var(--line);background:#fff;color:var(--ink);font:600 13px inherit;text-decoration:none;cursor:pointer}.bar .p{background:var(--teal);border-color:var(--teal);color:#fff}
.warn{margin:12px;padding:10px 14px;background:#fde8e6;color:#a32a22;border-radius:8px}.empty{padding:40px;text-align:center;color:var(--mut)}
.sheet{display:grid;grid-template-columns:repeat(auto-fill,85.6mm);gap:4mm;justify-content:center;padding:12px}
.card{width:85.6mm;height:54mm;padding:3.5mm;background:#fff;border:.3mm solid var(--line);border-radius:3mm;display:grid;grid-template-columns:20mm 1fr 25mm;gap:2mm;break-inside:avoid;overflow:hidden;position:relative}
.card:before{content:"";position:absolute;left:0;top:0;bottom:0;width:2.2mm;background:var(--teal)}
.l{padding-left:2mm;min-width:0;display:flex;flex-direction:column}.co{font:700 6pt/1.2 system-ui;letter-spacing:.12em;color:var(--teal);text-transform:uppercase}
.tt{font:600 6pt/1.2 system-ui;color:var(--mut);margin:.5mm 0 2.5mm;letter-spacing:.08em}.n{font:700 9pt/1.15 system-ui;word-break:break-word}
.k{font-size:8pt;margin-top:1mm;color:var(--ink)}.pos{font-size:7.5pt;color:var(--mut)}.c{font:700 8pt ui-monospace,Consolas,monospace;margin-top:auto}
.q{display:flex;flex-direction:column;align-items:center;justify-content:center;gap:1mm}.q svg{width:24mm;height:24mm}.ph{width:20mm;height:26mm;margin:3mm 0 0 2mm;border:.3mm solid var(--line);border-radius:1.5mm;overflow:hidden;background:#eef2f1}.ph img{width:100%;height:100%;object-fit:cover;display:block}.ph.no{display:flex;align-items:center;justify-content:center;text-align:center;font:700 6pt/1.2 system-ui;color:#a32a22;background:#fde8e6;padding:1mm}.q small{font:600 5.5pt/1.2 system-ui;color:var(--mut);text-align:center}
@media print{@page{size:A4;margin:8mm}body{background:#fff}.bar,.warn{display:none}.card.blocked{display:none}.sheet{padding:0;gap:3mm;grid-template-columns:repeat(2,85.6mm);justify-content:start}.card{border:.2mm solid #999}}
</style></head><body>
<div class="bar"><b>Kartu Pekerja Kontraktor · <?= count($rows) ?> kartu</b><a href="module.php?m=contractor_workers">Kembali</a><button class="p" onclick="print()">Cetak (skala 100%)</button></div>
<?php if ($localhost): ?><div class="warn">QR saat ini berisi <b>localhost</b> dan tidak terbuka dari ponsel lain. Isi <code>APP_URL</code> di <code>.env</code> dengan alamat publik aplikasi sebelum mencetak kartu.</div><?php endif ?>
<?php if ($need && $noPhoto): ?><div class="warn"><b><?= count($noPhoto) ?> pekerja belum punya foto</b> (<?= e(implode(', ', array_map(fn($r) => $r['name'], array_slice($noPhoto, 0, 8)))) ?><?= count($noPhoto) > 8 ? ', …' : '' ?>). Kartu mereka <b>tidak ikut tercetak</b> sampai foto diunggah di menu Pekerja Kontraktor (ikon kamera) atau <a href="pekerja_foto.php?id=<?= (int)$noPhoto[0]['id'] ?>">di sini</a>.</div><?php endif ?>
<?php if (!$rows): ?><div class="empty">Tidak ada pekerja aktif.</div><?php endif ?>
<div class="sheet">
<?php foreach ($rows as $r): $tok = kont_ensure_token('contractor_workers', $r); ?>
  <?php $hasPh = kfoto_has($r); ?>
  <div class="card<?= $need && !$hasPh ? ' blocked' : '' ?>">
    <div class="ph<?= $hasPh ? '' : ' no' ?>"><?php if ($hasPh): ?><img src="<?= e(kfoto_url($r)) ?>" alt=""><?php else: ?>FOTO BELUM ADA<?php endif ?></div>
    <div class="l"><div class="co"><?= e($co) ?></div><div class="tt">KARTU PEKERJA KONTRAKTOR</div>
      <div class="n"><?= e($r['name']) ?></div><div class="k"><?= e($r['contractor_name'] ?: '—') ?></div><div class="pos"><?= e($r['position'] ?: '') ?></div><div class="c"><?= e($r['code']) ?></div></div>
    <div class="q"><?= QrCode::svg(kont_pass_url($tok), 240) ?><small>Pindai untuk verifikasi</small></div>
  </div>
<?php endforeach ?>
</div></body></html>
