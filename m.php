<?php
// Beranda lapangan (start_url PWA): aksi cepat, antrean laporan di HP, draf inspeksi, persetujuan menunggu.
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/inspeksi.php';
if (!field_public()) require_login();   // FIELD_PUBLIC=0 mengembalikan wajib login

$u = user(); $canW = $u && can_write();
$drafts = [];
if ($canW && insp_ready()) {
    $drafts = db()->query("SELECT i.id, i.code, i.inspect_date, e.code AS ecode, e.name AS ename
        FROM asset_inspections i JOIN equipment e ON e.id = i.equipment_id
        WHERE i.status = 'Draft' AND i.deleted_at IS NULL AND e.deleted_at IS NULL ORDER BY i.id DESC LIMIT 6")->fetchAll();
}
$inbox = $u ? approval_inbox() : [];   // semua peran: penyetuju PTW ditentukan jabatan, bukan hak akses
$first = $u ? explode(' ', trim((string)$u['name']))[0] : '';
$isForeman = $u && is_foreman(); $myPtw = [];
if ($isForeman && ($emp = user_employee())) {   // foreman: 5 PTW terakhir miliknya
    $s = db()->prepare('SELECT id, code, work_type, status FROM permits WHERE requester_id = ? AND deleted_at IS NULL ORDER BY id DESC LIMIT 5');
    $s->execute([(int)$emp['id']]); $myPtw = $s->fetchAll();
}

mobile_top(brand()['name'] ?: 'QHSES', 'home');
?>
<div class="m-hello"><h2><?= $u ? 'Halo, ' . e($first) : 'Selamat datang' ?></h2><p>Apa yang ingin dilakukan di lapangan?</p></div>

<div class="m-tiles">
  <a class="m-tile primary" href="lapor.php"><?= icon('siren', 26) ?><span>Lapor Near Miss<small>Foto + cerita singkat</small></span></a>
  <?php if ($canW): ?>
    <a class="m-tile" href="scan.php"><?= icon('qr', 26) ?><span>Scan QR Aset<small>Langsung inspeksi</small></span></a>
  <?php else: ?>
    <a class="m-tile" href="scan.php"><?= icon('qr', 26) ?><span>Scan QR Aset<small>Lapor masalah aset</small></span></a>
  <?php endif ?>
  <?php if ($isForeman): ?>
    <a class="m-tile" href="module.php?m=jsa&a=new"><?= icon('clipboard', 26) ?><span>Buat JSA<small>Syarat ajukan PTW</small></span></a>
    <?php if (ptw_submit_allowed()): ?><a class="m-tile" href="module.php?m=permits&a=new"><?= icon('shield', 26) ?><span>Ajukan PTW<small>Pilih JSA Anda</small></span></a><?php endif ?>
  <?php endif ?>
  <?php if ($u && kont_gate_can_operate()): ?><a class="m-tile" href="gate_hp.php"><?= icon('login', 26) ?><span>Gerbang &amp; Tamu<small>Scan pass, check-in / out, bisa offline</small></span></a><?php endif ?>
  <?php if ($inbox): ?><a class="m-tile wide" href="persetujuan.php"><?= icon('shieldcheck', 24) ?><span>Menunggu tanda tangan Anda<small><?= count($inbox) ?> dokumen</small></span></a><?php endif ?>
</div>

<?php if ($isForeman): ?>
<h3 class="m-sec">PTW saya</h3>
<div class="m-list">
  <?php foreach ($myPtw as $p): ?>
    <a class="m-item" href="ptw_view.php?id=<?= (int)$p['id'] ?>"><div><b><?= e($p['code']) ?></b><small><?= e($p['work_type']) ?></small></div><?= badge($p['status']) ?></a>
  <?php endforeach ?>
  <?php if (!$myPtw): ?><div class="m-empty">Belum ada PTW. Buat JSA lebih dulu, lalu ajukan PTW.</div><?php endif ?>
</div>
<?php endif ?>
<?php if (!$u): ?><div class="m-tiles"><a class="m-tile wide" href="login.php?next=m.php"><?= icon('login', 24) ?><span>Masuk<small>Untuk inspeksi, PTW, persetujuan, dan menu lengkap</small></span></a></div><?php else: ?>
<p class="m-note"><a href="index.php?desktop=1">Buka menu lengkap</a></p><?php endif ?>
<h3 class="m-sec" id="antrean">Laporan di HP ini</h3>
<div class="m-list" id="queue"><div class="m-empty" id="queue-empty">Tidak ada laporan yang menunggu terkirim.</div></div>

<?php if ($canW): ?>
<h3 class="m-sec">Draf inspeksi</h3>
<div class="m-list">
  <?php foreach ($drafts as $d): ?>
    <a class="m-item" href="asset_inspect.php?id=<?= (int)$d['id'] ?>"><div><b><?= e($d['ecode']) ?> · <?= e($d['ename']) ?></b><small><?= e($d['code']) ?> · <?= e(fdate($d['inspect_date'])) ?></small></div><span class="badge b-amber">Draf</span></a>
  <?php endforeach ?>
  <?php if (!$drafts): ?><div class="m-empty">Belum ada draf. Pindai QR pada aset untuk memulai inspeksi.</div><?php endif ?>
</div>
<?php endif ?>

<script>
// Daftar antrean dibaca dari IndexedDB di HP (assets/pwa.js)
(function () {
  var box = document.getElementById('queue');
  function row(r) {
    var d = document.createElement('div'); d.className = 'm-item' + (r.error ? ' bad' : '');
    var t = document.createElement('div'), b = document.createElement('b'), s = document.createElement('small');
    b.textContent = (r.fields.location || 'Near miss') + ' · ' + (r.photos ? r.photos.length : 0) + ' foto';
    s.textContent = r.error ? r.error : ((r.fields.description || '').slice(0, 80) + ' · menunggu sinyal');
    t.appendChild(b); t.appendChild(s); d.appendChild(t);
    var x = document.createElement('button'); x.type = 'button'; x.className = 'm-mini';
    x.textContent = r.error ? 'Hapus' : 'Kirim';
    x.onclick = function () { r.error ? (confirm('Hapus laporan ini dari HP? Laporan tidak akan terkirim.') && QField.remove(r.uuid)) : QField.flush(); };
    d.appendChild(x); return d;
  }
  function draw(items) {
    box.innerHTML = '';
    if (!items.length) { var e = document.createElement('div'); e.className = 'm-empty'; e.textContent = 'Tidak ada laporan yang menunggu terkirim.'; box.appendChild(e); return; }
    items.sort(function (a, b) { return b.created - a.created; }).forEach(function (r) { box.appendChild(row(r)); });
  }
  document.addEventListener('qfield:change', function (e) { draw(e.detail.items); });
})();
</script>
<?php mobile_bottom('home');
