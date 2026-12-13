<?php
// Detail kunjungan tamu (staf): tautan induksi + QR untuk dikirim ke tamu, hasil induksi, status pass, dan riwayat keluar-masuk.
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';
require_login();
menu_require('visits');   // Akses Menu User
if (!kont_ready()) { http_response_code(500); exit('Database belum dimigrasi. Jalankan migrate_kontraktor.sql (lihat README).'); }

$id = (int)($_GET['id'] ?? 0);
$self = 'tamu_view.php?id=' . $id;
$s = db()->prepare('SELECT * FROM visits WHERE id = ? AND deleted_at IS NULL'); $s->execute([$id]);
$v = $s->fetch();
if (!$v) { http_response_code(404); exit('Kunjungan tidak ditemukan.'); }
$tok = kont_ensure_token('visits', $v); $v['token'] = $tok;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check(); if (!can_write()) { http_response_code(403); exit('Akses ditolak'); }
    $do = (string)($_POST['do'] ?? ''); $label = (string)$v['code'];
    if ($do === 'induct') {
        $score = trim((string)($_POST['score'] ?? ''));
        db()->prepare("UPDATE visits SET induction_status='Lulus', induction_score=?, induction_method='Tatap Muka', induction_at=? WHERE id=?")
            ->execute([$score !== '' && is_numeric($score) ? max(0, min(100, (int)$score)) : null, date('Y-m-d H:i:s'), $id]);
        kont_sync_visit($id);
        audit_log('induction', 'visits', $id, $label, 'Induksi tatap muka dicatat oleh petugas untuk ' . $v['visitor_name']);
        flash('Induksi tatap muka dicatat. Pass tamu kini aktif pada masa kunjungannya.');
    } elseif ($do === 'cancel') {
        if ((int)$v['on_site'] === 1) flash('Tamu masih di lokasi: check-out dulu di menu Gerbang.', 'red');
        else { db()->prepare("UPDATE visits SET status='Dibatalkan' WHERE id=?")->execute([$id]); audit_log('status', 'visits', $id, $label, 'Status: ' . $v['status'] . ' → Dibatalkan'); flash('Kunjungan dibatalkan; QR tidak berlaku lagi.'); }
    } elseif ($do === 'regen') {
        db()->prepare('UPDATE visits SET token = ? WHERE id = ?')->execute([bin2hex(random_bytes(16)), $id]);
        audit_log('qr_reissue', 'visits', $id, $label, 'Kode QR / tautan tamu diterbitkan ulang; yang lama tidak berlaku');
        flash('Kode baru diterbitkan. Tautan dan QR lama sudah tidak berlaku; kirim ulang ke tamu.');
    }
    header('Location: ' . $self); exit;
}

$dec = kont_visit_decision($v);
$url = kont_induct_url($tok, in_array($v['lang'], ['id', 'en'], true) ? (string)$v['lang'] : 'id');
$localhost = (bool)preg_match('#^https?://(localhost|127\.|\[::1\])#i', $url);
$num = preg_replace('/\D+/', '', (string)$v['phone']);
if ($num !== '' && $num[0] === '0') $num = '62' . substr($num, 1);
$wa = $num !== '' ? 'https://wa.me/' . $num . '?text=' . rawurlencode('Yth. ' . $v['visitor_name'] . ', sebelum berkunjung ke ' . brand_company() . ' mohon selesaikan induksi keselamatan melalui tautan berikut, lalu tunjukkan QR pass ke petugas keamanan: ' . $url) : '';
$log = db()->prepare("SELECT * FROM site_access_log WHERE subject_type = 'visit' AND subject_id = ? ORDER BY id DESC LIMIT 30"); $log->execute([$id]); $log = $log->fetchAll();

layout_top('Kunjungan Tamu', 'visits');
$fl = flash();
if ($fl): ?><div class="alert <?= $fl[1] === 'ok' ? 'green' : 'red' ?>"><?= e($fl[0]) ?></div><?php endif ?>
<div class="page-head">
  <div><p class="mono eyebrow">KONTRAKTOR &amp; TAMU · KUNJUNGAN</p><h1><?= e($v['visitor_name']) ?></h1><p class="muted"><?= e($v['code']) ?> · <?= e($v['company'] ?: '—') ?></p></div>
  <div class="head-acts"><a class="btn" href="module.php?m=visits"><?= icon('back', 15) ?> Kembali</a>
    <?php if (can_write()): ?><a class="btn" href="module.php?m=visits&a=edit&id=<?= $id ?>"><?= icon('edit', 15) ?> Ubah</a><?php endif ?></div>
</div>
<div class="ptw-state <?= e($dec['tone']) ?>"><span class="dot-s"></span><b><?= e($dec['label']) ?></b><span><?= e($dec['reasons'] ? implode(' ', $dec['reasons']) : 'Pass berlaku hari ini.') ?></span></div>
<?php if ($localhost): ?><div class="alert red">Alamat tautan memakai <b>localhost</b> sehingga tidak terbuka dari ponsel tamu. Isi <code>APP_URL</code> di <code>.env</code> dengan alamat publik aplikasi.</div><?php endif ?>

<div class="ptw-grid">
  <div>
    <section class="card pad"><h3>Data kunjungan</h3>
      <dl class="dl">
        <div><dt>Tanggal</dt><dd><?= e(fdate($v['visit_date'])) ?><?php $to = (string)(($v['valid_until'] ?? '') ?: $v['visit_date']); if ($to !== (string)$v['visit_date']) echo ' – ' . e(fdate($to)); ?></dd></div>
        <div><dt>Keperluan</dt><dd><?= e($v['purpose'] ?: '—') ?></dd></div>
        <div><dt>Tuan rumah</dt><dd><?= e($v['host_name'] ?: '—') ?></dd></div>
        <div><dt>Area</dt><dd><?= e($v['area_risk'] ?: '—') ?><small><?= e(kont_ppe_text((string)($v['area_risk'] ?: 'Area Umum (Kantor)'), 'id')) ?></small></dd></div>
        <div><dt>Kontak</dt><dd><?= e($v['phone'] ?: '—') ?> · ID ****<?= e($v['id_last4'] ?: '—') ?> · <?= e($v['vehicle_no'] ?: 'tanpa kendaraan') ?></dd></div>
        <div><dt>Sumber</dt><dd><?= e($v['source']) ?><?= $v['consent_at'] ? '<small>Persetujuan data: ' . e(fdate($v['consent_at'])) . '</small>' : '' ?></dd></div>
        <div><dt>Status</dt><dd><?= badge($v['status']) ?></dd></div>
        <div><dt>Induksi</dt><dd><?= badge($v['induction_status']) ?><?php if ($v['induction_status'] === 'Lulus'): ?> <?= e((string)$v['induction_method']) ?> · nilai <?= $v['induction_score'] !== null ? (int)$v['induction_score'] . '%' : '—' ?> · <?= e(fdate($v['induction_at'])) ?><?php endif ?></dd></div>
      </dl></section>
    <section class="card pad"><h3>Riwayat keluar-masuk</h3>
      <?php foreach ($log as $l): ?><div class="li"><i class="dot b-<?= $l['action'] === 'in' ? 'green' : 'gray' ?>"></i><div class="li-m"><b><?= $l['action'] === 'in' ? 'Masuk' : 'Keluar' ?></b><small>oleh <?= e($l['user_name'] ?: '—') ?><?= $l['note'] ? ' · ' . e($l['note']) : '' ?></small></div><span class="mono dt"><?= e(fdate($l['created_at'])) ?> <?= e(date('H.i', strtotime((string)$l['created_at']))) ?></span></div>
      <?php endforeach; if (!$log) echo '<p class="muted">Belum ada riwayat.</p>'; ?></section>
  </div>
  <aside>
    <section class="card pad qr-card"><h3>Induksi lewat HP tamu</h3>
      <div class="qr-box"><?= QrCode::svg($url, 200) ?></div>
      <p class="qr-help muted">Tamu memindai QR ini (atau membuka tautan) untuk membaca materi dan mengerjakan kuis. Setelah lulus, QR pass muncul di HP tamu.</p>
      <div class="url-box"><input type="text" id="lnk" value="<?= e($url) ?>" readonly onclick="this.select()"><button class="btn" type="button" onclick="navigator.clipboard&&navigator.clipboard.writeText(document.getElementById('lnk').value)"><?= icon('copy', 14) ?></button></div>
      <div class="qr-acts">
        <?php if ($wa): ?><a class="btn primary" href="<?= e($wa) ?>" target="_blank" rel="noopener"><?= icon('phone', 15) ?> Kirim via WhatsApp</a><?php endif ?>
        <a class="btn" href="<?= e($url) ?>" target="_blank" rel="noopener"><?= icon('external', 15) ?> Buka halaman induksi</a>
      </div>
      <?php if (can_write()): ?>
      <hr style="border:0;border-top:1px solid var(--line);margin:16px 0">
      <?php if ($v['induction_status'] !== 'Lulus' && $v['status'] !== 'Dibatalkan'): ?>
        <form method="post" class="url-box"><input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="induct">
          <input type="number" name="score" min="0" max="100" placeholder="Nilai (opsional)"><button class="btn" onclick="return confirm('Catat induksi tatap muka sebagai LULUS untuk tamu ini?')">Induksi tatap muka: lulus</button></form>
      <?php endif ?>
      <div class="qr-acts">
        <form method="post"><input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="regen"><button class="btn wide" onclick="return confirm('Terbitkan kode baru? Tautan dan QR lama langsung tidak berlaku.')">Terbitkan ulang kode</button></form>
        <?php if ($v['status'] !== 'Dibatalkan'): ?><form method="post"><input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="cancel"><button class="btn wide danger-o" onclick="return confirm('Batalkan kunjungan ini?')">Batalkan kunjungan</button></form><?php endif ?>
      </div>
      <?php endif ?>
    </section>
  </aside>
</div>
<?php layout_bottom();
