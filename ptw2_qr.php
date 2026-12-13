<?php
// Cetak QR akses portal Pekerja Kontraktor: PTW Kontraktor (pemohon) dan Hazard Observation (Safety).
// ?id=5 satu pekerja, ?contractor=3 satu kontraktor, ?all=1 semua yang berhak (maks. 200). Admin dan HSE Manager.
// QR hanya berisi tautan pribadi (token). PIN TIDAK ada di QR dan tidak dicetak: serahkan PIN lewat saluran terpisah.
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';
require_login();
$role = (string)(user()['role'] ?? '');
if (!in_array($role, ['admin', 'hse_manager'], true)) { http_response_code(403); exit('Akses ditolak. Hanya admin dan HSE Manager.'); }
if (!ptw2_ready()) { http_response_code(500); exit('Tabel PTW Kontraktor belum ada. Jalankan migrate_ptw2.sql (lihat README).'); }

$id = (int)($_GET['id'] ?? 0); $cid = (int)($_GET['contractor'] ?? 0);
$where = "w.deleted_at IS NULL AND w.status = 'Aktif'"; $p = [];
if ($id) { $where .= ' AND w.id = ?'; $p[] = $id; } elseif ($cid) { $where .= ' AND w.contractor_id = ?'; $p[] = $cid; }
$all = ptw2_q("SELECT w.*, c.name AS contractor_name FROM contractor_workers w JOIN contractors c ON c.id = w.contractor_id AND c.deleted_at IS NULL WHERE $where ORDER BY c.name, w.name LIMIT 1500", $p);
$rows = []; $skipped = 0; $why = [];
foreach ($all as $w) {
    $r = ptw2_worker_roles($w);
    if (!$r['requester'] && !$r['safety']) { $skipped++; $why[] = [$w['name'], $w['contractor_name'], 'Jabatan "' . ($w['position'] ?: 'kosong') . '" bukan pemohon/Safety.']; continue; }
    if ($b = ptw2_worker_block($w)) { $skipped++; $why[] = [$w['name'], $w['contractor_name'], $b]; continue; }
    $w['_roles'] = $r; $rows[] = $w;
    if (count($rows) >= 200) break;
}
$co = brand_company();
$first = $rows ? ptw2_portal_url(kont_ensure_token('contractor_workers', $rows[0])) : '';
$localhost = (bool)preg_match('#^https?://(localhost|127\.|\[::1\])#i', $first ?: ptw_base_url());
?><!doctype html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">
<title>QR Portal Kontraktor · <?= e(brand_title()) ?></title>
<style>
:root{--teal:#0f766e;--ink:#10302c;--mut:#6b7f7b;--line:#d5e0dd}*{box-sizing:border-box}
body{margin:0;font:13px/1.4 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;color:var(--ink);background:#f5f7f6}
.bar{display:flex;gap:8px;align-items:center;padding:12px 16px;background:#fff;border-bottom:1px solid var(--line);position:sticky;top:0}.bar b{margin-right:auto}
.bar a,.bar button{padding:9px 14px;border-radius:8px;border:1px solid var(--line);background:#fff;color:var(--ink);font:600 13px inherit;text-decoration:none;cursor:pointer}.bar .p{background:var(--teal);border-color:var(--teal);color:#fff}
.warn{margin:12px;padding:10px 14px;background:#fde8e6;color:#a32a22;border-radius:8px}.note{margin:12px;padding:10px 14px;background:#e7f3f1;border-radius:8px}.empty{padding:40px;text-align:center;color:var(--mut)}
.sheet{display:grid;grid-template-columns:repeat(auto-fill,95mm);gap:5mm;justify-content:center;padding:12px}
.card{width:95mm;padding:5mm;background:#fff;border:.3mm solid var(--line);border-radius:3mm;break-inside:avoid;position:relative;overflow:hidden}
.card:before{content:"";position:absolute;left:0;top:0;bottom:0;width:2.2mm;background:var(--teal)}
.co{font:700 7pt/1.2 system-ui;letter-spacing:.12em;color:var(--teal);text-transform:uppercase;padding-left:2mm}.tt{font:600 7pt/1.2 system-ui;color:var(--mut);letter-spacing:.08em;padding-left:2mm}
.n{font:700 13pt/1.15 system-ui;margin-top:2mm;padding-left:2mm}.k{font-size:9pt;padding-left:2mm}.pos{font-size:8.5pt;color:var(--mut);padding-left:2mm}
.qs{display:flex;gap:6mm;justify-content:center;margin:4mm 0 2mm}.q{text-align:center}.q svg{width:36mm;height:36mm}.q small{display:block;font:700 7pt/1.25 system-ui;margin-top:1mm}
.ft{font:600 6.5pt/1.3 system-ui;color:var(--mut);text-align:center;border-top:.2mm dashed var(--line);padding-top:2mm}
@media print{@page{size:A4;margin:8mm}body{background:#fff}.bar,.warn,.note{display:none}.sheet{padding:0;gap:4mm;grid-template-columns:repeat(2,95mm);justify-content:start}.card{border:.2mm solid #999}}
</style></head><body>
<div class="bar"><b>QR Portal Kontraktor · <?= count($rows) ?> kartu</b><a href="ptw2_admin.php?tab=portal">Kembali</a><button class="p" onclick="print()">Cetak (skala 100%)</button></div>
<?php if ($localhost): ?><div class="warn">QR saat ini berisi <b>localhost</b> dan tidak terbuka dari ponsel lain. Isi <code>APP_URL</code> di <code>.env</code> dengan alamat publik aplikasi sebelum mencetak.</div><?php endif ?>
<?php if ($skipped): ?><div class="note"><b><?= (int)$skipped ?> pekerja tidak dibuatkan QR:</b><ul style="margin:6px 0 0;padding-left:18px"><?php foreach ($why as $x): ?><li><b><?= e($x[0]) ?></b> (<?= e($x[1]) ?>): <?= e($x[2]) ?></li><?php endforeach ?></ul></div><?php endif ?>
<?php if (!$rows): ?><div class="empty">Tidak ada pekerja yang memenuhi syarat.</div><?php endif ?>
<div class="sheet">
<?php foreach ($rows as $w): $tok = kont_ensure_token('contractor_workers', $w); $r = $w['_roles']; ?>
  <div class="card">
    <div class="co"><?= e($co) ?></div><div class="tt">AKSES PORTAL KONTRAKTOR</div>
    <div class="n"><?= e($w['name']) ?></div><div class="k"><?= e($w['contractor_name']) ?></div><div class="pos"><?= e((string)$w['position']) ?></div>
    <div class="qs">
      <div class="q"><?= QrCode::svg(ptw2_portal_url($tok), 240) ?><small>PTW Kontraktor<?= $r['safety'] ? '<br>(inspeksi area)' : '<br>(pemohon)' ?></small></div>
      <?php if ($r['safety']): ?><div class="q"><?= QrCode::svg(ptw_base_url() . '/hazard_kontraktor.php?t=' . $tok, 240) ?><small>Hazard Observation<br>(Safety)</small></div><?php endif ?>
    </div>
    <div class="ft">Pindai QR lalu masukkan PIN 6 digit. Kartu ini bersifat pribadi: jangan dibagikan. PIN diberikan terpisah oleh HSE.</div>
  </div>
<?php endforeach ?>
</div></body></html>
