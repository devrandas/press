<?php
// Gerbang HP: pindai QR pass tamu / kartu pekerja kontraktor dari ponsel satpam, check-in / check-out, tetap jalan tanpa sinyal.
// Halaman ini TIDAK memuat data orang (hanya kerangka); semua data datang dari gate_api.php dan disimpan di HP (lihat includes/gate_offline.php).
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/gate_offline.php';
require_login();
menu_require('gate');
if (!kont_gate_can_operate()) { http_response_code(403); exit('Akun ini tidak punya akses Gerbang.'); }
if (!kont_ready() || !gate_ensure_schema()) { http_response_code(500); exit('Database belum siap. Jalankan migrate_kontraktor.sql dan migrate_gerbang_offline.sql.'); }
$u = user();
mobile_top('Gerbang', '');
?>
<link rel="stylesheet" href="assets/gate_hp.css">
<div id="gh" data-crit-hours="<?= overstay_critical_hours() ?>" data-uid="<?= (int)$u['id'] ?>" data-offline="<?= gate_offline_enabled() ? '1' : '0' ?>" data-auto="<?= gate_auto_enabled() ? '1' : '0' ?>">
  <div class="gh-roster">
    <div><b id="gh-roster">Daftar offline: belum diunduh</b><small id="gh-roster-sub">Hubungkan sinyal lalu tekan Perbarui.</small></div>
    <button type="button" class="gh-mini" id="gh-refresh">Perbarui</button>
  </div>
  <div class="gh-banner" id="gh-banner" hidden role="status"></div>
  <nav class="gh-tabs" aria-label="Tampilan">
    <button type="button" data-tab="scan" class="on">Pindai</button>
    <button type="button" data-tab="muster">Di lokasi <i id="gh-n-on">0</i></button>
    <button type="button" data-tab="queue">Antrean <i id="gh-n-q">0</i></button>
  </nav>

  <section id="tab-scan">
    <div class="gh-cam" id="gh-cam" hidden><video id="gh-video" playsinline muted></video><div class="gh-frame"></div></div>
    <label class="gh-auto"><input type="checkbox" id="gh-auto" checked> <span><b>Otomatis</b>: QR dipindai = langsung check-in / check-out</span></label>
    <button type="button" class="gh-big" id="gh-start"><?= icon('qr', 20) ?> Pindai QR</button>
    <button type="button" class="gh-link" id="gh-stop" hidden>Tutup kamera</button>
    <p class="gh-hint" id="gh-nocam" hidden>Pemindai bawaan hanya ada di Chrome / Edge / Samsung Internet (Android). Di browser lain, cari manual di bawah.</p>
    <label class="gh-search">Cari manual (nama / kode)<input type="search" id="gh-q" autocomplete="off" placeholder="mis. Budi atau TMU-"></label>
    <ul class="gh-results" id="gh-results"></ul>
    <div id="gh-card" hidden></div>
  </section>

  <section id="tab-muster" hidden>
    <div class="gh-sum" id="gh-sum"></div>
    <div id="gh-muster"></div>
    <button type="button" class="gh-link" id="gh-print">Cetak daftar hadir darurat</button>
  </section>

  <section id="tab-queue" hidden>
    <div class="gh-sum" id="gh-qsum"></div>
    <button type="button" class="gh-big sm" id="gh-sync">Kirim sekarang</button>
    <ul class="gh-queue" id="gh-queue"></ul>
    <p class="gh-hint">Catatan tersimpan di HP ini dan dikirim otomatis saat sinyal kembali (selama aplikasi terbuka). Jangan keluar akun sebelum antrean kosong.</p>
  </section>
</div>
<script src="assets/gate_core.js" defer></script>
<script src="assets/gate_hp.js" defer></script>
<?php mobile_bottom('');
