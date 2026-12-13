<?php
// Konsol Gerbang untuk petugas keamanan / HSE: pindai QR, cari manual, check-in / check-out, dan Daftar Hadir Darurat (muster list).
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';
require_login();
menu_require('gate');   // Akses Menu User
if (!kont_gate_can_operate()) { http_response_code(403); exit('Akses ditolak'); }
if (!kont_ready()) { http_response_code(500); exit('Database belum dimigrasi untuk modul Kontraktor & Tamu. Jalankan migrate_kontraktor.sql di phpMyAdmin (lihat README).'); }

// ---------- POST: check-out dari daftar (satu orang, atau semua yang lupa check-out)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $do = (string)($_POST['do'] ?? '');
    if ($do === 'out') {
        [$ok, $m] = kont_gate_action((string)($_POST['type'] ?? ''), (int)($_POST['id'] ?? 0), 'out');
        flash($m, $ok ? 'ok' : 'red');
    } elseif ($do === 'out_stale') {
        $n = 0;
        foreach (kont_onsite() as $p) if (substr((string)$p['last_in_at'], 0, 10) < date('Y-m-d') && kont_gate_action($p['type'], (int)$p['id'], 'out', 'Check-out massal: lupa check-out')[0]) $n++;
        flash($n . ' orang di-check-out (lupa check-out hari sebelumnya).');
    }
    header('Location: gate.php'); exit;
}

$q = trim((string)($_GET['q'] ?? ''));
$found = [];
if ($q !== '') {
    $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $q) . '%';
    $s = db()->prepare("SELECT id, code, visitor_name AS name, company, visit_date, token, status, 'visit' AS type FROM visits WHERE deleted_at IS NULL AND (code LIKE ? OR visitor_name LIKE ? OR company LIKE ?) ORDER BY visit_date DESC, id DESC LIMIT 8");
    $s->execute([$like, $like, $like]); $found = $s->fetchAll();
    $s = db()->prepare("SELECT w.id, w.code, w.name, c.name AS company, NULL AS visit_date, w.token, w.pass_status AS status, 'worker' AS type FROM contractor_workers w LEFT JOIN contractors c ON c.id = w.contractor_id
        WHERE w.deleted_at IS NULL AND (w.code LIKE ? OR w.name LIKE ? OR c.name LIKE ?) ORDER BY w.name LIMIT 8");
    $s->execute([$like, $like, $like]); $found = array_merge($found, $s->fetchAll());
}
$on = kont_onsite();
$nV = count(array_filter($on, fn($p) => $p['type'] === 'visit')); $nW = count($on) - $nV;
$stale = count(array_filter($on, fn($p) => substr((string)$p['last_in_at'], 0, 10) < date('Y-m-d')));
$byCo = []; foreach ($on as $p) { $k = (string)($p['company'] ?: '—'); $byCo[$k] = ($byCo[$k] ?? 0) + 1; } arsort($byCo);
$log = db()->query('SELECT * FROM site_access_log WHERE created_at >= CURDATE() ORDER BY id DESC LIMIT 40')->fetchAll();

layout_top('Gerbang & Daftar Hadir', 'gate');
$fl = flash();
if ($fl): ?><div class="alert <?= $fl[1] === 'ok' ? 'green' : 'red' ?>"><?= e($fl[0]) ?></div><?php endif ?>
<div class="page-head">
  <div><p class="mono eyebrow">KONTRAKTOR &amp; TAMU</p><h1>Gerbang &amp; Daftar Hadir</h1>
    <p class="muted">Pindai QR pass tamu atau kartu pekerja: check-in / check-out tercatat otomatis. Daftar di bawah dipakai sebagai daftar hadir saat evakuasi.</p></div>
  <div class="head-acts"><a class="btn" href="gate_hp.php"><?= icon('qr', 15) ?> Mode HP (offline)</a><a class="btn" href="module.php?m=visits&a=new"><?= icon('plus', 15) ?> Pra-registrasi Tamu</a><button class="btn primary" type="button" onclick="window.print()"><?= icon('printer', 15) ?> Cetak Daftar Hadir</button></div>
</div>

<div class="g2 no-print">
  <section class="card pad">
    <h3>Pindai QR</h3>
    <?php $nFlag = gate_flag_open_count(); if ($nFlag > 0): ?><p class="alert red no-print" style="margin:0 0 8px"><b><?= $nFlag ?> QR ber-flag</b> (terindikasi ganda) menunggu keputusan admin<?= (ptw_hse_can_manage() || (user()['role'] ?? '') === 'admin') ? ' — <a href="qr_flag.php">tinjau</a>' : '' ?>. Pemegang QR tsb wajib diverifikasi ulang saat dipindai.</p><?php endif ?>
    <label class="no-print" style="display:flex;gap:8px;align-items:center;margin:0 0 8px"><input type="checkbox" id="scan-auto" checked> <span><b>Otomatis</b>: QR dipindai = langsung check-in / check-out</span></label>
    <div id="scan-result" aria-live="polite" hidden></div>
    <div class="m-scan" id="scan-box" data-csrf="<?= e(csrf()) ?>" data-auto="<?= gate_auto_enabled() ? '1' : '0' ?>" hidden><video id="scan-video" playsinline muted></video><div class="m-scan-msg" id="scan-msg">Arahkan kamera ke QR pass / kartu pekerja</div></div>
    <p><button type="button" class="btn primary" id="scan-start"><?= icon('camera', 16) ?> Buka kamera pemindai</button></p>
    <p class="muted" id="scan-fallback" hidden>Browser ini belum bisa memindai di dalam aplikasi. Pakai aplikasi Kamera bawaan HP lalu ketuk tautan yang muncul, atau cari manual di samping.</p>
  </section>
  <section class="card pad">
    <h3>Cari manual</h3>
    <form method="get" class="url-box"><input type="search" name="q" value="<?= e($q) ?>" placeholder="Nama, kode (TMU-… / PKJ-…), atau perusahaan" autocomplete="off"><button class="btn primary"><?= icon('search', 15) ?> Cari</button></form>
    <?php if ($q !== ''): ?>
      <?php foreach ($found as $f): $tok = kont_ensure_token($f['type'] === 'visit' ? 'visits' : 'contractor_workers', $f); ?>
        <a class="li" href="verify_akses.php?t=<?= e($tok) ?>&amp;manual=1"><i class="dot b-<?= $f['type'] === 'visit' ? 'blue' : 'amber' ?>"></i>
          <div class="li-m"><b><?= e($f['name']) ?> · <?= e($f['code']) ?></b><small><?= $f['type'] === 'visit' ? 'Tamu' : 'Pekerja' ?> · <?= e($f['company'] ?: '—') ?><?= $f['visit_date'] ? ' · ' . e(fdate($f['visit_date'])) : '' ?></small></div><?= badge($f['status']) ?></a>
      <?php endforeach; if (!$found) echo '<p class="muted">Tidak ada yang cocok.</p>'; ?>
    <?php else: ?><p class="muted">Dipakai bila QR tidak terbaca atau ponsel tamu mati. Hasil membuka halaman verifikasi dengan tombol check-in.</p><?php endif ?>
  </section>
</div>

<section class="card pad" id="muster">
  <div class="row-h"><div><p class="mono eyebrow">DAFTAR HADIR DARURAT · <?= e(fdate(date('Y-m-d'))) ?>, <?= e(date('H.i')) ?> WIB</p><h3>Sedang di lokasi: <?= count($on) ?> orang</h3>
    <p class="muted"><?= $nV ?> tamu · <?= $nW ?> pekerja kontraktor<?php foreach (array_slice($byCo, 0, 6, true) as $co => $n): ?> · <?= e($co) ?> (<?= $n ?>)<?php endforeach ?></p></div>
    <?php if ($stale): ?><form method="post" class="no-print" onsubmit="return confirm('Check-out semua yang tercatat masuk sebelum hari ini?')"><input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="out_stale"><button class="btn danger-o"><?= $stale ?> lupa check-out · tutup semua</button></form><?php endif ?></div>
  <div class="tbl-wrap"><table class="tbl">
    <thead><tr><th>#</th><th>Nama</th><th>Instansi / Kontraktor</th><th>Jenis</th><th>Tuan rumah / Jabatan</th><th>No. HP</th><th>Masuk</th><th>Durasi di site</th><th class="r no-print">Aksi</th></tr></thead>
    <tbody>
    <?php if (!$on): ?><tr><td colspan="9" class="empty">Tidak ada orang yang tercatat berada di lokasi.</td></tr><?php endif ?>
    <?php $ovs = []; foreach (overstay_rows() as $o) $ovs[(int)$o['id']] = $o;
    $i = 0; foreach ($on as $p): $i++; $ov = $p['type'] === 'worker' ? ($ovs[(int)$p['id']] ?? null) : null; $old = substr((string)$p['last_in_at'], 0, 10) < date('Y-m-d'); ?>
      <tr><td class="muted"><?= $i ?></td><td><b><?= e($p['name']) ?></b><br><small class="mono"><?= e($p['code']) ?></small></td><td><?= e($p['company'] ?: '—') ?></td>
        <td><?= $p['type'] === 'visit' ? 'Tamu' : 'Pekerja' ?><?= $p['area_risk'] && $p['area_risk'] !== 'Area Umum (Kantor)' ? '<br><small class="muted">' . e($p['area_risk']) . '</small>' : '' ?></td>
        <td><?= e($p['detail'] ?: '—') ?></td><td><?= e($p['phone'] ?: '—') ?></td>
        <td><?= $old ? '<span class="badge b-red">' . e(fdate($p['last_in_at'])) . '</span>' : e(date('H.i', strtotime((string)$p['last_in_at']))) ?></td>
        <td><?php $secs = overstay_elapsed((string)$p['last_in_at']); ?><b><?= e(overstay_fmt($secs)) ?></b>
          <?php if ($ov): ?><br><span class="badge <?= $ov['critical'] ? 'b-red' : 'b-amber' ?>"><?= $ov['critical'] ? '> ' . overstay_critical_hours() . ' jam' : '> ' . overstay_hours() . ' jam' ?></span>
            <br><small><?= $ov['has_overtime'] === null ? '<b class="txt-amber">Overtime: belum diisi</b>' : 'Overtime: <b>' . e($ov['has_overtime']) . '</b>' . ($ov['ot_note'] ? ' — ' . e($ov['ot_note']) : '') ?></small><?php endif ?></td>
        <td class="r acts no-print"><form method="post"><input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="out"><input type="hidden" name="type" value="<?= e($p['type']) ?>"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><button class="btn sm" title="Check-out"><?= icon('logout', 14) ?> Keluar</button></form></td></tr>
    <?php endforeach ?>
    </tbody></table></div>
</section>

<section class="card pad no-print" id="riwayat">
  <h3>Riwayat hari ini</h3>
  <?php foreach ($log as $l): ?>
    <div class="li"><i class="dot b-<?= $l['action'] === 'in' ? 'green' : 'gray' ?>"></i><div class="li-m"><b><?= e($l['subject_name']) ?> · <?= $l['action'] === 'in' ? 'masuk' : 'keluar' ?></b>
      <small><?= e($l['company'] ?: '—') ?> · oleh <?= e($l['user_name'] ?: '—') ?><?= $l['note'] ? ' · ' . e($l['note']) : '' ?></small></div><span class="mono dt"><?= e(date('H.i', strtotime((string)$l['created_at']))) ?></span></div>
  <?php endforeach; if (!$log) echo '<p class="muted">Belum ada aktivitas hari ini.</p>'; ?>
</section>
<script src="assets/gate.js" defer></script>
<?php layout_bottom();
