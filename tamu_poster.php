<?php
// Poster A4 berisi QR pendaftaran tamu untuk dipasang di pos keamanan / resepsionis.
require_once __DIR__ . '/includes/bootstrap.php';
require_login();
if (!can_write()) { http_response_code(403); exit('Akses ditolak'); }
$url = kont_register_url();
$localhost = (bool)preg_match('#^https?://(localhost|127\.|\[::1\])#i', $url);
$co = brand_company();
?><!doctype html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">
<title>Poster QR Tamu · <?= e(brand_title()) ?></title>
<style>
:root{--teal:#0f766e;--ink:#10302c;--mut:#5b706c;--line:#d5e0dd}*{box-sizing:border-box}
body{margin:0;font:16px/1.5 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;color:var(--ink);background:#f5f7f6}
.bar{display:flex;gap:8px;align-items:center;padding:12px 16px;background:#fff;border-bottom:1px solid var(--line)}.bar b{margin-right:auto}
.bar a,.bar button{padding:9px 14px;border-radius:8px;border:1px solid var(--line);background:#fff;color:var(--ink);font:600 13px inherit;text-decoration:none;cursor:pointer}.bar .p{background:var(--teal);border-color:var(--teal);color:#fff}
.warn{margin:12px auto;max-width:210mm;padding:10px 14px;background:#fde8e6;color:#a32a22;border-radius:8px;font-size:13px}
.sheet{width:210mm;min-height:297mm;margin:16px auto;background:#fff;padding:18mm 16mm;text-align:center;border:1px solid var(--line)}
.co{font:600 13pt/1 system-ui;letter-spacing:.2em;color:var(--teal);text-transform:uppercase}
h1{font-size:34pt;line-height:1.1;margin:10mm 0 2mm;letter-spacing:-.02em}h2{font-size:20pt;font-weight:500;color:var(--mut);margin:0 0 10mm}
.qr{display:inline-block;padding:6mm;border:1.2mm solid var(--teal);border-radius:6mm;line-height:0}.qr svg{width:100mm;height:100mm}
.steps{display:grid;grid-template-columns:repeat(3,1fr);gap:6mm;margin:12mm 0 6mm;text-align:left}
.steps div{border:.3mm solid var(--line);border-radius:3mm;padding:4mm}.steps b{display:block;font-size:13pt;color:var(--teal)}.steps span{font-size:11pt;color:var(--mut)}
.foot{font-size:11pt;color:var(--mut)}
@media print{@page{size:A4;margin:0}body{background:#fff}.bar,.warn{display:none}.sheet{margin:0;border:0;width:auto;min-height:0;height:297mm}}
</style></head><body>
<div class="bar"><b>Poster QR Pendaftaran Tamu</b><a href="module.php?m=visits">Kembali</a><button class="p" onclick="print()">Cetak</button></div>
<?php if ($localhost): ?><div class="warn">QR saat ini berisi <b>localhost</b> dan tidak terbuka dari ponsel tamu. Isi <code>APP_URL</code> di <code>.env</code> dengan alamat publik aplikasi sebelum mencetak.</div><?php endif ?>
<div class="sheet">
  <div class="co"><?= e($co) ?></div>
  <h1>Selamat datang, Tamu<br><span style="color:var(--teal)">Welcome, Visitor</span></h1>
  <h2>Pindai untuk mendaftar &amp; induksi keselamatan<br>Scan to register &amp; take the safety induction</h2>
  <div class="qr"><?= QrCode::svg($url, 420) ?></div>
  <div class="steps">
    <div><b>1</b><span>Daftar dengan data singkat<br>Register your details</span></div>
    <div><b>2</b><span>Baca aturan &amp; jawab kuis<br>Read the rules &amp; take the quiz</span></div>
    <div><b>3</b><span>Tunjukkan QR pass ke petugas<br>Show your QR pass to security</span></div>
  </div>
  <p class="foot">Wajib lapor di pos keamanan dan memakai APD sesuai area. / Report to the security post and wear the required PPE.</p>
</div></body></html>
