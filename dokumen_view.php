<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';
require_login();
menu_require('documents');   // Akses Menu User

$id = (int)($_GET['id'] ?? 0);
$doc = doc_fetch($id);
if (!$doc) { http_response_code(404); exit('Dokumen tidak ditemukan atau sudah dihapus.'); }
$self = 'dokumen_view.php?id=' . $id;
$canW = doc_can_write(); $canA = doc_can_approve(); $uid = (int)user()['id'];

// ---------------------------------------------------------------- POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$_POST && !$_FILES && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        flash('Ukuran berkas melebihi batas server (' . ini_get('post_max_size') . '). Perkecil berkas atau naikkan post_max_size / upload_max_filesize di php.ini.', 'red');
        header('Location: ' . $self); exit;
    }
    csrf_check();
    $do = (string)($_POST['do'] ?? '');
    $revId = (int)($_POST['rev_id'] ?? 0);
    $rev = $revId ? doc_rev_fetch($revId, $id) : null;
    $back = function (string $msg, string $type = 'ok') use ($self) { flash($msg, $type); header('Location: ' . $self . '#revisi'); exit; };
    $now = date('Y-m-d H:i:s'); $name = mb_substr((string)user()['name'], 0, 150);
    $pdo = db();

    if (in_array($do, ['new_rev', 'edit_rev', 'submit', 'delete_rev', 'review'], true) && !$canW) { http_response_code(403); exit('Akses ditolak'); }

    switch ($do) {
        case 'new_rev':
        case 'edit_rev': {
            if ($do === 'new_rev') {
                if (doc_open_revision(doc_revisions($id))) $back('Masih ada revisi yang belum selesai (Draft / Diajukan / Ditolak). Selesaikan atau hapus dulu.', 'red');
            } else {
                if (!$rev || !in_array($rev['status'], ['Draft', 'Ditolak'], true)) $back('Hanya revisi berstatus Draft atau Ditolak yang dapat diubah.', 'red');
            }
            $rd = trim((string)($_POST['rev_date'] ?? '')) ?: date('Y-m-d');
            $sum = trim((string)($_POST['change_summary'] ?? ''));
            $loc = mb_substr(trim((string)($_POST['location'] ?? '')), 0, 255);
            if (!doc_valid_date($rd)) $back('Tanggal revisi tidak valid.', 'red');
            if ($sum === '') $back('Ringkasan perubahan wajib diisi (untuk revisi pertama tulis mis. "Penerbitan awal").', 'red');
            $fd = null;
            if ($f = doc_upload_field('doc_file')) {
                [$fd, $err] = doc_store_file($f);
                if (!$fd) $back($err, 'red');
            }
            if ($do === 'new_rev') {
                try {
                    $n = doc_next_rev($id);
                    $cols = ['document_id' => $id, 'rev_no' => $n, 'rev_date' => $rd, 'change_summary' => $sum, 'location' => $loc ?: null,
                             'status' => 'Draft', 'prepared_by_id' => $uid, 'prepared_by' => $name] + ($fd ?: []);
                    $pdo->prepare('INSERT INTO document_revisions (' . implode(',', array_keys($cols)) . ') VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')')->execute(array_values($cols));
                } catch (PDOException $e) {
                    $back($e->getCode() === '23000' ? 'Revisi baru saja dibuat pengguna lain. Muat ulang halaman.' : 'Revisi gagal disimpan.' . (APP_DEBUG ? ' ' . $e->getMessage() : ''), 'red');
                }
                doc_sync($id);
                audit_log('create', 'documents', $id, $doc['doc_no'], 'Revisi ' . doc_rev_label($n) . ' dibuat (Draft)' . ($fd ? ', berkas ' . $fd['file_orig'] . ' (SHA-256 ' . substr($fd['file_sha256'], 0, 12) . '…)' : ''));
                $back('Revisi ' . doc_rev_label($n) . ' dibuat sebagai Draft. Lengkapi lalu klik Ajukan untuk persetujuan.');
            }
            $set = ['rev_date' => $rd, 'change_summary' => $sum, 'location' => $loc ?: null, 'status' => 'Draft',
                    'submitted_at' => null, 'submitted_by_id' => null, 'submitted_by' => null, 'decided_at' => null, 'decided_by_id' => null, 'decided_by' => null, 'decision_note' => null] + ($fd ?: []);
            $pdo->prepare('UPDATE document_revisions SET ' . implode(',', array_map(fn($c) => "`$c`=?", array_keys($set))) . ' WHERE id=?')->execute(array_merge(array_values($set), [$revId]));
            doc_sync($id);
            audit_log('update', 'documents', $id, $doc['doc_no'], 'Revisi ' . doc_rev_label($rev['rev_no']) . ' diubah' . ($fd ? ', berkas diganti: ' . $fd['file_orig'] . ' (SHA-256 ' . substr($fd['file_sha256'], 0, 12) . '…)' : ''));
            $back('Revisi ' . doc_rev_label($rev['rev_no']) . ' disimpan.' . ($rev['status'] === 'Ditolak' ? ' Statusnya kembali Draft; ajukan ulang bila sudah siap.' : ''));
        }
        case 'submit': {
            if (!$rev || $rev['status'] !== 'Draft') $back('Hanya revisi Draft yang dapat diajukan.', 'red');
            if ($p = doc_submit_problems($rev)) $back('Belum dapat diajukan: ' . implode(' ', $p), 'red');
            $pdo->prepare("UPDATE document_revisions SET status='Diajukan', submitted_at=?, submitted_by_id=?, submitted_by=? WHERE id=? AND status='Draft'")->execute([$now, $uid, $name, $revId]);
            doc_sync($id);
            audit_log('status', 'documents', $id, $doc['doc_no'], 'Revisi ' . doc_rev_label($rev['rev_no']) . ' diajukan untuk persetujuan');
            $back('Revisi ' . doc_rev_label($rev['rev_no']) . ' diajukan. Menunggu persetujuan HSE Manager / Admin.');
        }
        case 'withdraw': {
            if (!$rev || $rev['status'] !== 'Diajukan') $back('Revisi ini tidak sedang diajukan.', 'red');
            if (!($canA || (int)$rev['submitted_by_id'] === $uid)) { http_response_code(403); exit('Akses ditolak'); }
            $pdo->prepare("UPDATE document_revisions SET status='Draft', submitted_at=NULL, submitted_by_id=NULL, submitted_by=NULL WHERE id=? AND status='Diajukan'")->execute([$revId]);
            doc_sync($id);
            audit_log('withdraw', 'documents', $id, $doc['doc_no'], 'Pengajuan revisi ' . doc_rev_label($rev['rev_no']) . ' ditarik kembali ke Draft');
            $back('Pengajuan ditarik. Revisi kembali menjadi Draft.');
        }
        case 'approve': {
            [$ok, $msg] = doc_approve($id, $revId, ['password' => (string)($_POST['sign_password'] ?? ''), 'totp' => (string)($_POST['sign_totp'] ?? ''),
                'note' => (string)($_POST['note'] ?? ''), 'effective_date' => (string)($_POST['effective_date'] ?? ''), 'review_date' => (string)($_POST['review_date'] ?? '')]);
            $back($msg, $ok ? 'ok' : 'red');
        }
        case 'reject': {
            if (!$rev || $rev['status'] !== 'Diajukan') $back('Revisi ini tidak sedang diajukan.', 'red');
            [$okRole, $why] = doc_can_approve_rev($rev);
            if (!$okRole) $back($why, 'red');
            $note = trim((string)($_POST['note'] ?? ''));
            if (mb_strlen($note) < 5) $back('Alasan penolakan wajib diisi pada kolom Catatan (minimal 5 karakter).', 'red');
            $pdo->prepare("UPDATE document_revisions SET status='Ditolak', decided_at=?, decided_by_id=?, decided_by=?, decision_note=? WHERE id=? AND status='Diajukan'")
                ->execute([$now, $uid, $name, mb_substr($note, 0, 500), $revId]);
            doc_sync($id);
            audit_log('reject', 'documents', $id, $doc['doc_no'], 'Revisi ' . doc_rev_label($rev['rev_no']) . ' ditolak: ' . mb_strimwidth($note, 0, 200, '…'));
            $back('Revisi ' . doc_rev_label($rev['rev_no']) . ' ditolak. Penyusun dapat memperbaiki dan mengajukan ulang.');
        }
        case 'delete_rev': {
            if (!$rev || !in_array($rev['status'], ['Draft', 'Ditolak'], true)) $back('Hanya revisi Draft atau Ditolak yang dapat dihapus.', 'red');
            [$da, $db_] = audit_del_params();
            $pdo->prepare('UPDATE document_revisions SET deleted_at=?, deleted_by=? WHERE id=? AND deleted_at IS NULL')->execute([$da, $db_, $revId]);
            doc_sync($id);
            audit_log('delete', 'document_revisions', $revId, $doc['doc_no'] . ' · ' . doc_rev_label($rev['rev_no']), 'Revisi dihapus (tersimpan, dapat dipulihkan dari menu Data Terhapus)');
            $back('Revisi dihapus.');
        }
        case 'review': {
            if (!in_array($doc['status'], ['Berlaku'], true)) $back('Tinjauan berkala hanya untuk dokumen yang berstatus Berlaku.', 'red');
            $today = date('Y-m-d');
            $nr = trim((string)($_POST['new_review_date'] ?? ''));
            if ($nr === '') $nr = doc_add_months($today, (int)($doc['review_cycle'] ?: 12));
            if (!doc_valid_date($nr) || $nr <= $today) $back('Tanggal tinjau ulang berikutnya harus setelah hari ini.', 'red');
            $pdo->prepare('INSERT INTO document_reviews (document_id, reviewed_at, reviewer_id, reviewer, outcome, note, prev_review_date, new_review_date) VALUES (?,?,?,?,?,?,?,?)')
                ->execute([$id, $today, $uid, $name, 'Tetap berlaku', mb_substr(trim((string)($_POST['note'] ?? '')), 0, 500) ?: null, $doc['review_date'], $nr]);
            doc_sync($id);
            audit_log('update', 'documents', $id, $doc['doc_no'], 'Tinjauan berkala: dokumen tetap berlaku tanpa perubahan', ['review_date' => ['label' => 'Tinjau ulang', 'old' => $doc['review_date'], 'new' => $nr]]);
            $back('Tinjauan dicatat. Tinjau ulang berikutnya ' . fdate($nr) . '.');
        }
        case 'obsolete': {
            if (!$canA) { http_response_code(403); exit('Akses ditolak'); }
            $note = trim((string)($_POST['note'] ?? ''));
            if ($doc['status'] !== 'Berlaku') $back('Hanya dokumen berstatus Berlaku yang dapat ditandai Usang.', 'red');
            if (mb_strlen($note) < 5) $back('Alasan wajib diisi (minimal 5 karakter).', 'red');
            $q = $pdo->prepare("SELECT COUNT(*) FROM document_revisions WHERE document_id=? AND status='Diajukan' AND deleted_at IS NULL"); $q->execute([$id]);
            if ((int)$q->fetchColumn() > 0) $back('Ada revisi yang menunggu persetujuan. Setujui atau tolak dulu sebelum menandai Usang.', 'red');
            doc_sync($id, 'Usang');
            audit_log('status', 'documents', $id, $doc['doc_no'], 'Status: Berlaku → Usang. Alasan: ' . mb_strimwidth($note, 0, 200, '…'), ['status' => ['label' => 'Status', 'old' => 'Berlaku', 'new' => 'Usang']]);
            $back('Dokumen ditandai Usang dan ditarik dari peredaran.');
        }
    }
    header('Location: ' . $self); exit;
}

// ---------------------------------------------------------------- tampilan
$doc = doc_fetch($id);
$revs = doc_revisions($id);
$open = doc_open_revision($revs);
$visible = $canW ? $revs : array_values(array_filter($revs, fn($r) => in_array($r['status'], ['Disetujui', 'Usang'], true)));
$current = null; foreach ($revs as $r) if ($r['status'] === 'Disetujui') { $current = $r; break; }
$st = doc_status($doc);
$tone = ['Berlaku' => 'green', 'Perlu Ditinjau' => 'red', 'Dalam Review' => 'amber', 'Draft' => 'gray', 'Usang' => 'gray'][$st] ?? 'gray';
[$rtone, $rnote] = doc_review_note($doc);
$reviews = doc_reviews($id);
$tot = !empty($_SESSION['sec']['totp']);
$revTone = ['Draft' => 'gray', 'Diajukan' => 'amber', 'Disetujui' => 'green', 'Ditolak' => 'red', 'Usang' => 'gray'];

layout_top('Pengendalian Dokumen', 'documents');
$fl = flash();
?>
<?php if ($fl): ?><div class="alert <?= $fl[1] === 'ok' ? 'green' : 'red' ?>"><?= e($fl[0]) ?></div><?php endif ?>

<div class="print-only print-head">
  <div class="ph-brand"><?= brand_logo_html('ph') ?><div><b><?= e(mb_strtoupper(brand_company())) ?></b><span><?= e(brand()['system']) ?></span></div></div>
  <div class="ph-title"><span>KARTU PENGENDALIAN DOKUMEN</span><b><?= e($doc['doc_no']) ?></b></div>
</div>

<div class="page-head">
  <div><p class="mono eyebrow">PENGENDALIAN DOKUMEN · <?= e(strtoupper($doc['doc_type'] ?: 'DOKUMEN')) ?></p>
    <h1><?= e($doc['doc_no']) ?></h1>
    <p class="muted"><?= e($doc['title']) ?></p></div>
  <div class="head-acts">
    <a class="btn" href="module.php?m=documents"><?= icon('back', 15) ?> Kembali</a>
    <?php if ($canW): ?><a class="btn" href="module.php?m=documents&a=edit&id=<?= $id ?>"><?= icon('edit', 15) ?> Ubah data</a><?php endif ?>
    <a class="btn" href="dokumen_daftar.php"><?= icon('clipboard', 15) ?> Daftar Induk</a>
    <button type="button" class="btn" onclick="window.print()"><?= icon('printer', 15) ?> Cetak</button>
  </div>
</div>

<div class="ptw-state <?= e($tone) ?>"><span class="dot-s"></span><b><?= e($st) ?></b>
  <span><?php
    if ($st === 'Draft') echo 'Belum ada revisi yang disetujui. Dokumen belum boleh dipakai.';
    elseif ($st === 'Dalam Review') echo 'Revisi pertama menunggu persetujuan. Dokumen belum boleh dipakai.';
    elseif ($st === 'Usang') echo 'Dokumen ditarik dari peredaran. Jangan dipakai.';
    else echo e(doc_rev_label($doc['rev_no'])) . ' berlaku sejak ' . e(fdate($doc['effective_date'])) . ($rnote ? ' · ' . e($rnote) : '') . '.';
  ?></span></div>

<section class="card pad">
  <h3>Informasi dokumen</h3>
  <dl class="dl">
    <div><dt>Nomor dokumen</dt><dd><span class="mono code"><?= e($doc['doc_no']) ?></span></dd></div>
    <div><dt>Judul</dt><dd><?= e($doc['title']) ?></dd></div>
    <div><dt>Jenis</dt><dd><?= e($doc['doc_type'] ?: '—') ?></dd></div>
    <div><dt>Standar</dt><dd><?= e($doc['standard'] ?: '—') ?></dd></div>
    <div><dt>Departemen</dt><dd><?= e($doc['dept_name'] ?: '—') ?></dd></div>
    <div><dt>Pemilik dokumen</dt><dd><?= $doc['owner_name'] ? e(($doc['owner_nik'] ? $doc['owner_nik'] . ' - ' : '') . $doc['owner_name']) . '<small>' . e($doc['owner_pos']) . '</small>' : '—' ?></dd></div>
    <div><dt>Revisi berlaku</dt><dd><b><?= e(doc_rev_label($doc['rev_no'])) ?></b></dd></div>
    <div><dt>Berlaku sejak</dt><dd><?= e(fdate($doc['effective_date'])) ?></dd></div>
    <div><dt>Disetujui oleh</dt><dd><?= $doc['approved_by'] ? e($doc['approved_by']) . '<small>' . e(fdate($doc['approved_date'])) . '</small>' : '—' ?></dd></div>
    <div><dt>Tinjau ulang</dt><dd><?= e(fdate($doc['review_date'])) ?><?php if ($rnote): ?><small class="<?= $rtone === 'red' ? 'err' : '' ?>"><?= e($rnote) ?></small><?php endif ?><small>Siklus tinjau: setiap <?= (int)$doc['review_cycle'] ?> bulan</small></dd></div>
    <div><dt>Status</dt><dd><?= badge($st) ?></dd></div>
    <?php if ($doc['notes']): ?><div><dt>Catatan</dt><dd><?= nl2br(e($doc['notes'])) ?></dd></div><?php endif ?>
  </dl>
  <?php if ($current && doc_file_visible($doc, $current, $canW)): ?>
    <p style="margin:16px 0 0" class="no-print"><a class="btn primary" href="dokumen_file.php?id=<?= (int)$current['id'] ?>"><?= icon('download', 15) ?> Unduh dokumen berlaku (<?= e(doc_rev_label($current['rev_no'])) ?>)</a></p>
  <?php elseif ($current && !empty($current['location']) && $st !== 'Usang'): ?>
    <p class="muted" style="margin:16px 0 0">Lokasi dokumen berlaku: <?= e($current['location']) ?></p>
  <?php endif ?>
</section>

<section class="card pad" id="revisi">
  <h3>Riwayat revisi <span class="muted pcount-h"><?= count($visible) ?> revisi</span></h3>
  <?php if (!$visible): ?><div class="alert amber-note">Belum ada revisi.<?= $canW ? ' Buat revisi pertama di bawah, ajukan, lalu setujui agar dokumen berstatus Berlaku.' : '' ?></div><?php endif ?>

  <?php foreach ($visible as $r):
      $canFile = doc_file_visible($doc, $r, $canW);
      $isOpen = in_array($r['status'], ['Draft', 'Ditolak'], true);
      [$okAp, $whyAp] = $r['status'] === 'Diajukan' ? doc_can_approve_rev($r) : [false, '']; ?>
  <div class="rev-card" style="border:1px solid var(--line);border-radius:10px;padding:16px;margin-top:14px">
    <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap">
      <b style="font-size:15px"><?= e(doc_rev_label($r['rev_no'])) ?></b>
      <?= badge($r['status']) ?>
      <?php if ($current && (int)$current['id'] === (int)$r['id'] && $doc['status'] !== 'Usang'): ?><span class="badge b-green">Revisi berlaku</span><?php endif ?>
      <span class="muted" style="margin-left:auto">Tanggal revisi <?= e(fdate($r['rev_date'])) ?></span>
    </div>
    <dl class="dl" style="margin-top:8px">
      <div><dt>Perubahan</dt><dd><?= nl2br(e($r['change_summary'])) ?></dd></div>
      <div><dt>Disusun oleh</dt><dd><?= e($r['prepared_by'] ?: '—') ?></dd></div>
      <?php if ($r['submitted_at']): ?><div><dt>Diajukan</dt><dd><?= e(fdate(substr($r['submitted_at'], 0, 10))) ?> <span class="muted"><?= e(substr($r['submitted_at'], 11, 5)) ?></span><small><?= e($r['submitted_by']) ?></small></dd></div><?php endif ?>
      <?php if ($r['decided_at']): ?><div><dt><?= $r['status'] === 'Ditolak' ? 'Ditolak oleh' : 'Disetujui oleh' ?></dt><dd><?= e($r['decided_by']) ?> <span class="muted"><?= e(fdate(substr($r['decided_at'], 0, 10))) ?> <?= e(substr($r['decided_at'], 11, 5)) ?></span><?php if ($r['decision_note']): ?><small><?= e($r['decision_note']) ?></small><?php endif ?></dd></div><?php endif ?>
      <?php if ($r['effective_date']): ?><div><dt>Berlaku sejak</dt><dd><?= e(fdate($r['effective_date'])) ?><small>Tinjau ulang <?= e(fdate($r['review_date'])) ?></small></dd></div><?php endif ?>
      <div><dt>Berkas</dt><dd>
        <?php if (!empty($r['file_stored'])): ?>
          <?php if ($canFile): ?><a class="lnk" href="dokumen_file.php?id=<?= (int)$r['id'] ?>"><?= e($r['file_orig']) ?></a><?php else: ?><?= e($r['file_orig']) ?> <span class="muted">(tidak dapat diunduh)</span><?php endif ?>
          <small><?= e(doc_size_text((int)$r['file_size'])) ?> · SHA-256 <span class="mono"><?= e(substr((string)$r['file_sha256'], 0, 16)) ?>…</span></small>
        <?php else: ?>—<?php endif ?>
        <?php if (!empty($r['location'])): ?><small>Lokasi: <?= e($r['location']) ?></small><?php endif ?></dd></div>
    </dl>

    <?php if ($canW && $isOpen): ?>
    <div class="no-print" style="display:flex;gap:8px;flex-wrap:wrap;margin-top:6px">
      <?php if ($r['status'] === 'Draft'): ?>
      <form method="post"><input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="submit"><input type="hidden" name="rev_id" value="<?= (int)$r['id'] ?>">
        <button class="btn primary sm"><?= icon('shieldcheck', 14) ?> Ajukan untuk persetujuan</button></form>
      <?php endif ?>
      <form method="post" onsubmit="return confirm('Hapus revisi ini? Data tetap tersimpan dan dapat dipulihkan dari menu Data Terhapus.')"><input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="delete_rev"><input type="hidden" name="rev_id" value="<?= (int)$r['id'] ?>">
        <button class="btn sm"><?= icon('trash', 14) ?> Hapus</button></form>
    </div>
    <details class="no-print" style="margin-top:10px"><summary style="cursor:pointer;font-weight:600"><?= $r['status'] === 'Ditolak' ? 'Perbaiki revisi' : 'Ubah revisi' ?></summary>
      <form method="post" enctype="multipart/form-data" class="fgrid" style="margin-top:12px">
        <input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="edit_rev"><input type="hidden" name="rev_id" value="<?= (int)$r['id'] ?>">
        <label><span>Tanggal revisi</span><input type="date" name="rev_date" value="<?= e($r['rev_date']) ?>" required></label>
        <label><span>Lokasi / tautan dokumen (opsional bila ada berkas)</span><input type="text" name="location" maxlength="255" value="<?= e($r['location']) ?>"></label>
        <label class="full"><span>Ringkasan perubahan <em>*</em></span><textarea name="change_summary" rows="3" required><?= e($r['change_summary']) ?></textarea></label>
        <label class="full"><span>Ganti berkas (<?= e(implode(', ', array_keys(DOC_EXT))) ?>; maks. <?= DOC_MAX_BYTES / 1048576 ?> MB)<?= $r['file_orig'] ? ' · saat ini: ' . e($r['file_orig']) : '' ?></span><input type="file" name="doc_file" accept=".<?= e(implode(',.', array_keys(DOC_EXT))) ?>"></label>
        <div class="full"><button class="btn primary sm">Simpan perubahan</button><?= $r['status'] === 'Ditolak' ? ' <small class="muted">Setelah disimpan, status kembali Draft.</small>' : '' ?></div>
      </form></details>
    <?php endif ?>

    <?php if ($r['status'] === 'Diajukan'): ?>
      <?php if ($canA && $okAp): ?>
      <form method="post" class="appr-form no-print" autocomplete="off" style="margin-top:10px">
        <input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="rev_id" value="<?= (int)$r['id'] ?>">
        <p class="muted" style="margin:0 0 10px">Anda memutuskan <b><?= e($doc['doc_no']) ?> <?= e(doc_rev_label($r['rev_no'])) ?></b>. Menyetujui perlu konfirmasi password<?= $tot ? ' dan kode 2FA' : '' ?>. Revisi yang berlaku sekarang otomatis menjadi Usang.</p>
        <div class="appr-fields">
          <label><span>Berlaku sejak</span><input type="date" name="effective_date" value="<?= e(date('Y-m-d')) ?>"></label>
          <label><span>Tinjau ulang (kosong = <?= (int)$doc['review_cycle'] ?> bulan)</span><input type="date" name="review_date"></label>
          <label><span>Password Anda</span><input type="password" name="sign_password" autocomplete="current-password"></label>
          <?php if ($tot): ?><label><span>Kode 2FA (6 digit)</span><input type="text" name="sign_totp" inputmode="numeric" maxlength="7" autocomplete="one-time-code"></label><?php endif ?>
          <label class="grow"><span>Catatan (wajib bila menolak)</span><input type="text" name="note" maxlength="500"></label>
        </div>
        <div class="appr-btns">
          <button class="btn primary" name="do" value="approve"><?= icon('shieldcheck', 15) ?> Setujui revisi</button>
          <button class="btn danger-o" name="do" value="reject" onclick="return confirm('Tolak revisi ini? Alasan wajib diisi pada kolom Catatan.')"><?= icon('shieldx', 15) ?> Tolak</button>
        </div>
      </form>
      <?php elseif ($canA || $canW): ?><p class="muted appr-note no-print" style="margin-top:8px"><?= e($whyAp ?: 'Menunggu persetujuan HSE Manager / Admin.') ?></p><?php endif ?>
      <?php if ($canA || ($canW && (int)$r['submitted_by_id'] === $uid)): ?>
      <form method="post" class="no-print" style="margin-top:8px" onsubmit="return confirm('Tarik pengajuan dan kembalikan ke Draft?')"><input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="withdraw"><input type="hidden" name="rev_id" value="<?= (int)$r['id'] ?>">
        <button class="btn sm">Tarik pengajuan</button></form>
      <?php endif ?>
    <?php endif ?>
  </div>
  <?php endforeach ?>
</section>

<?php if ($canW && !$open): ?>
<section class="card pad no-print">
  <h3><?= $revs ? 'Buat revisi baru' : 'Terbitkan revisi pertama' ?></h3>
  <p class="muted" style="margin-top:0">Nomor revisi diberikan otomatis (<?= e(doc_rev_label(doc_next_rev($id))) ?>). Revisi lama tetap berlaku sampai revisi baru disetujui.</p>
  <form method="post" enctype="multipart/form-data" class="fgrid">
    <input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="new_rev">
    <label><span>Tanggal revisi</span><input type="date" name="rev_date" value="<?= e(date('Y-m-d')) ?>" required></label>
    <label><span>Lokasi / tautan dokumen (opsional bila ada berkas)</span><input type="text" name="location" maxlength="255" placeholder="mis. Lemari QHSE rak 2, atau tautan folder bersama"></label>
    <label class="full"><span>Ringkasan perubahan <em>*</em></span><textarea name="change_summary" rows="3" required placeholder="<?= $revs ? 'Apa yang berubah dibanding revisi sebelumnya dan mengapa' : 'mis. Penerbitan awal' ?>"></textarea></label>
    <label class="full"><span>Berkas (<?= e(implode(', ', array_keys(DOC_EXT))) ?>; maks. <?= DOC_MAX_BYTES / 1048576 ?> MB)</span><input type="file" name="doc_file" accept=".<?= e(implode(',.', array_keys(DOC_EXT))) ?>"></label>
    <div class="full"><button class="btn primary"><?= icon('plus', 15) ?> Simpan sebagai Draft</button></div>
  </form>
</section>
<?php elseif ($canW && $open): ?>
<div class="alert amber-note no-print" style="margin-top:16px">Revisi baru bisa dibuat setelah <?= e(doc_rev_label($open['rev_no'])) ?> (<?= e($open['status']) ?>) selesai diproses atau dihapus.</div>
<?php endif ?>

<?php if ($canW && $doc['status'] === 'Berlaku'): ?>
<section class="card pad no-print">
  <h3>Tinjauan berkala</h3>
  <p class="muted" style="margin-top:0">Catat bahwa dokumen sudah ditinjau dan <b>tetap berlaku tanpa perubahan</b>. Tanggal tinjau ulang dimajukan dan tinjauan tercatat sebagai bukti. Bila isi perlu diubah, buat revisi baru.</p>
  <form method="post" class="upl-form">
    <input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="review">
    <label><span>Tinjau ulang berikutnya (kosong = <?= (int)$doc['review_cycle'] ?> bulan dari hari ini)</span><input type="date" name="new_review_date"></label>
    <label class="grow"><span>Catatan tinjauan (opsional)</span><input type="text" name="note" maxlength="500" placeholder="mis. Prosedur masih sesuai dengan praktik lapangan"></label>
    <button class="btn primary" onclick="return confirm('Catat bahwa dokumen ini sudah ditinjau dan tetap berlaku?')">Catat tinjauan</button>
  </form>
</section>
<?php endif ?>

<?php if ($reviews): ?>
<section class="card pad">
  <h3>Riwayat tinjauan berkala <span class="muted pcount-h"><?= count($reviews) ?></span></h3>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Tanggal</th><th>Peninjau</th><th>Hasil</th><th>Tinjau ulang</th><th>Catatan</th></tr></thead><tbody>
  <?php foreach ($reviews as $v): ?>
    <tr><td><?= e(fdate($v['reviewed_at'])) ?></td><td><?= e($v['reviewer']) ?></td><td><?= e($v['outcome']) ?></td>
      <td><?= e(fdate($v['prev_review_date'])) ?> → <b><?= e(fdate($v['new_review_date'])) ?></b></td><td><?= e($v['note'] ?: '—') ?></td></tr>
  <?php endforeach ?></tbody></table></div>
</section>
<?php endif ?>

<?php if ($canA && $doc['status'] === 'Berlaku'): ?>
<section class="card pad no-print">
  <h3>Tarik dari peredaran</h3>
  <p class="muted" style="margin-top:0">Tandai dokumen <b>Usang</b> bila sudah tidak dipakai. Berkas hanya dapat diunduh penyusun, dan dokumen baru bisa dihapus setelah Usang. Untuk mengaktifkan lagi, terbitkan dan setujui revisi baru.</p>
  <form method="post" class="upl-form" onsubmit="return confirm('Tandai dokumen ini Usang dan tarik dari peredaran?')">
    <input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="obsolete">
    <label class="grow"><span>Alasan <em>*</em></span><input type="text" name="note" maxlength="500" required minlength="5" placeholder="mis. Digantikan SOP baru nomor …"></label>
    <button class="btn danger-o">Tandai Usang</button>
  </form>
</section>
<?php endif ?>
<?php layout_bottom();
