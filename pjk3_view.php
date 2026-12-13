<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';
require_login();
menu_require('reg_equipment');   // Akses Menu User
if (!pjk_ready()) { http_response_code(500); exit('Tabel modul Pesawat & Instalasi belum ada. Jalankan migrate_pjk3.sql.'); }

$id = (int)($_GET['id'] ?? 0);
$eq = pjk_equipment_fetch($id);
if (!$eq) { http_response_code(404); exit('Alat tidak ditemukan atau sudah dihapus.'); }
$self = 'pjk3_view.php?id=' . $id;
$canW = can_write(); $canD = can_delete();

// ---------------------------------------------------------------- POST (kelola riwayat pemeriksaan & pengujian)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$_POST && !$_FILES && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        flash('Ukuran berkas melebihi batas server (' . ini_get('post_max_size') . '). Perkecil berkas atau naikkan post_max_size / upload_max_filesize di php.ini.', 'red');
        header('Location: ' . $self . '#uji'); exit;
    }
    csrf_check();
    if (!$canW) { http_response_code(403); exit('Akses ditolak'); }
    $do = (string)($_POST['do'] ?? '');
    $back = function (string $msg, string $type = 'ok') use ($self) { flash($msg, $type); header('Location: ' . $self . '#uji'); exit; };
    $pdo = db(); $uid = (int)user()['id']; $uname = mb_substr((string)user()['name'], 0, 150);
    $iid = (int)($_POST['insp_id'] ?? 0);
    $row = $iid ? pjk_insp_fetch($iid) : null;
    if ($iid && (!$row || (int)$row['equipment_id'] !== $id)) $back('Catatan pemeriksaan tidak ditemukan.', 'red');

    switch ($do) {
        case 'add_insp':
        case 'edit_insp': {
            if ($do === 'edit_insp' && !$row) $back('Catatan pemeriksaan tidak ditemukan.', 'red');
            $in = [];
            foreach (['test_date', 'valid_until'] as $k) $in[$k] = trim((string)($_POST[$k] ?? ''));
            foreach (['pjk3_name' => 190, 'pjk3_license_no' => 120, 'inspector' => 150, 'report_no' => 120, 'cert_no' => 120] as $k => $n)
                $in[$k] = mb_substr(trim((string)($_POST[$k] ?? '')), 0, $n);
            foreach (['findings', 'followup'] as $k) $in[$k] = mb_substr(trim((string)($_POST[$k] ?? '')), 0, 4000);
            $kind = (string)($_POST['test_kind'] ?? ''); $result = (string)($_POST['result'] ?? '');
            if (!in_array($kind, PJK_TEST_KINDS, true)) $back('Jenis pemeriksaan wajib dipilih.', 'red');
            if (!in_array($result, PJK_RESULTS, true)) $back('Hasil pemeriksaan wajib dipilih.', 'red');
            if (!doc_valid_date($in['test_date'])) $back('Tanggal pemeriksaan wajib diisi dengan benar.', 'red');
            if ($in['test_date'] > date('Y-m-d')) $back('Tanggal pemeriksaan tidak boleh di masa depan.', 'red');
            if ($in['valid_until'] !== '' && !doc_valid_date($in['valid_until'])) $back('Tanggal "SKP berlaku sampai" tidak valid.', 'red');
            if ($in['valid_until'] !== '' && $in['valid_until'] < $in['test_date']) $back('"SKP berlaku sampai" tidak boleh sebelum tanggal pemeriksaan.', 'red');
            if ($in['pjk3_name'] === '') $back('Nama PJK3 / pemeriksa wajib diisi.', 'red');
            if ($in['report_no'] === '') $back('Nomor laporan pemeriksaan wajib diisi.', 'red');
            if ($result !== 'Layak Operasi' && $in['findings'] === '') $back('Temuan wajib diisi bila hasil Layak Bersyarat atau Tidak Layak.', 'red');
            $fd = null;
            if ($f = doc_upload_field('insp_file')) {
                [$fd, $err] = pjk_store_file($f);
                if (!$fd) $back($err, 'red');
            }
            if ($do === 'add_insp' && !$fd) $back('Berkas laporan / SKP wajib diunggah (PDF disarankan).', 'red');
            $hashNote = $fd ? ', berkas ' . $fd['file_orig'] . ' (SHA-256 ' . substr($fd['file_sha256'], 0, 12) . '…)' : '';
            $set = ['test_kind' => $kind, 'test_date' => $in['test_date'], 'pjk3_name' => $in['pjk3_name'], 'pjk3_license_no' => $in['pjk3_license_no'] ?: null,
                    'inspector' => $in['inspector'] ?: null, 'report_no' => $in['report_no'], 'cert_no' => $in['cert_no'] ?: null, 'result' => $result,
                    'valid_until' => $in['valid_until'] ?: null, 'findings' => $in['findings'] ?: null, 'followup' => $in['followup'] ?: null] + ($fd ?: []);
            $sum = $kind . ' ' . $in['test_date'] . ', ' . $result . ', laporan ' . $in['report_no'] . ($in['cert_no'] ? ', SKP ' . $in['cert_no'] : '');

            if ($do === 'add_insp') {
                $cols = ['equipment_id' => $id, 'uploaded_by_id' => $uid, 'uploaded_by' => $uname] + $set;
                try {
                    $pdo->prepare('INSERT INTO reg_inspections (' . implode(',', array_map(fn($c) => "`$c`", array_keys($cols))) . ') VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')')
                        ->execute(array_values($cols));
                } catch (PDOException $e) { $back('Catatan pemeriksaan gagal disimpan.' . (APP_DEBUG ? ' ' . $e->getMessage() : ''), 'red'); }
                $newId = (int)$pdo->lastInsertId();
                pjk_after_change('reg_inspections', $newId, null);
                audit_log('file_add', 'reg_equipment', $id, $eq['code'], 'Pemeriksaan & pengujian ditambahkan: ' . $sum . $hashNote);
                $now = pjk_insp_fetch($newId); $eqNow = pjk_equipment_fetch($id);
                $back('Pemeriksaan disimpan. Status uji alat sekarang: ' . ($eqNow['test_status'] ?? '—') . (($now['status'] ?? '') === 'Digantikan' ? ' (tanggalnya lebih lama dari pemeriksaan aktif, jadi berstatus Digantikan).' : '.'));
            }
            $pdo->prepare('UPDATE reg_inspections SET ' . implode(',', array_map(fn($c) => "`$c`=?", array_keys($set))) . ' WHERE id=?')
                ->execute(array_merge(array_values($set), [$iid]));
            pjk_after_change('reg_inspections', $iid, null);
            audit_log($fd ? 'file_add' : 'update', 'reg_equipment', $id, $eq['code'], 'Pemeriksaan & pengujian diubah: ' . $sum . $hashNote);
            $back('Catatan pemeriksaan diperbarui.');
        }
        case 'delete_insp': {
            if (!$canD) { http_response_code(403); exit('Akses ditolak'); }
            if (!$row) $back('Catatan pemeriksaan tidak ditemukan.', 'red');
            [$delAt, $delBy] = audit_del_params();
            $st = $pdo->prepare('UPDATE reg_inspections SET deleted_at=?, deleted_by=? WHERE id=? AND deleted_at IS NULL');
            $st->execute([$delAt, $delBy, $iid]);
            if ($st->rowCount() > 0) {
                pjk_after_change('reg_inspections', $iid, null);
                audit_log('file_delete', 'reg_equipment', $id, $eq['code'], 'Pemeriksaan ' . $row['test_date'] . ' (laporan ' . $row['report_no'] . ') dihapus (tersimpan, dapat dipulihkan dari menu Data Terhapus)');
                $back('Catatan pemeriksaan dihapus. Data masih tersimpan dan dapat dipulihkan dari menu Data Terhapus.');
            }
            $back('Catatan tidak ditemukan atau sudah dihapus.', 'red');
        }
    }
    header('Location: ' . $self); exit;
}

// ---------------------------------------------------------------- tampilan
$eq = pjk_equipment_fetch($id);
$insp = pjk_insp_list($id);
$visible = $canW ? $insp : array_values(array_filter($insp, fn($r) => $r['status'] !== 'Digantikan'));
$ops = pjk_operators_for($eq);
$needOp = pjk_needs_operator($eq);
$ts = (string)$eq['test_status'];
$tone = ['Berlaku' => 'green', 'Segera Jatuh Tempo' => 'amber', 'Jatuh Tempo' => 'red', 'Belum Pernah Diuji' => 'red', 'Tidak Layak' => 'red'][$ts] ?? 'gray';
$today = date('Y-m-d');
$sel = function (array $opts, ?string $cur = null): string { $o = ''; foreach ($opts as $v) $o .= '<option' . ($cur === $v ? ' selected' : '') . '>' . e($v) . '</option>'; return $o; };

layout_top('Pesawat & Instalasi', 'reg_equipment');
$fl = flash();
?>
<?php if ($fl): ?><div class="alert <?= $fl[1] === 'ok' ? 'green' : 'red' ?>"><?= e($fl[0]) ?></div><?php endif ?>

<div class="page-head">
  <div><p class="mono eyebrow">PESAWAT &amp; INSTALASI (PJK3) · <?= e(strtoupper($eq['category'])) ?></p>
    <h1><?= e($eq['name']) ?></h1>
    <p class="muted"><span class="mono code"><?= e($eq['code']) ?></span><?= $eq['serial_no'] ? ' · No. seri ' . e($eq['serial_no']) : '' ?></p></div>
  <div class="head-acts">
    <a class="btn" href="module.php?m=reg_equipment"><?= icon('back', 15) ?> Kembali</a>
    <?php if ($canW): ?><a class="btn" href="module.php?m=reg_equipment&amp;a=edit&amp;id=<?= $id ?>"><?= icon('edit', 15) ?> Ubah data</a><?php endif ?>
    <a class="btn" href="pjk3.php"><?= icon('shieldcheck', 15) ?> Papan</a>
  </div>
</div>

<div class="ptw-state <?= e($tone) ?>"><span class="dot-s"></span><b><?= e($ts ?: 'Belum Pernah Diuji') ?></b>
  <span><?php
    if ($ts === 'Belum Pernah Diuji' || $ts === '') echo 'Belum ada catatan pemeriksaan & pengujian. Alat wajib periksa tidak boleh dioperasikan tanpa pemeriksaan dan pengujian oleh PJK3 / pengawas yang sah.';
    elseif ($ts === 'Tidak Layak') echo 'Hasil pemeriksaan terakhir (' . e(fdate($eq['last_test_date'])) . ') Tidak Layak. Hentikan pemakaian sampai diperbaiki dan diuji ulang.';
    elseif ($ts === 'Jatuh Tempo') echo 'Jatuh tempo ' . e(fdate($eq['next_due'])) . '. Perpanjang SKP / jadwalkan pemeriksaan dan pengujian ulang.';
    elseif ($ts === 'Segera Jatuh Tempo') echo 'Jatuh tempo ' . e(fdate($eq['next_due'])) . ' (≤ ' . pjk_warn_days() . ' hari). Mulai jadwalkan pemeriksaan dan pengujian ulang.';
    else echo 'Berlaku sampai ' . e(fdate($eq['next_due'])) . '.';
  ?></span></div>

<section class="card pad">
  <h3>Informasi alat</h3>
  <dl class="dl">
    <div><dt>Kategori / jenis</dt><dd><?= e($eq['category']) ?><?= $eq['sub_type'] ? '<small>' . e($eq['sub_type']) . '</small>' : '' ?></dd></div>
    <div><dt>Pabrikan / model</dt><dd><?= e($eq['manufacturer'] ?: '—') ?><?= $eq['model'] ? '<small>' . e($eq['model']) . '</small>' : '' ?></dd></div>
    <div><dt>Kapasitas / tahun</dt><dd><?= e($eq['capacity'] ?: '—') ?><?= $eq['year_built'] ? '<small>Tahun ' . e($eq['year_built']) . '</small>' : '' ?></dd></div>
    <div><dt>Lokasi / departemen</dt><dd><?= e($eq['location'] ?: '—') ?><?= $eq['dept_name'] ? '<small>' . e($eq['dept_name']) . '</small>' : '' ?></dd></div>
    <div><dt>Acuan peraturan</dt><dd><?= e($eq['regulation'] ?: '—') ?><small>Usulan awal; verifikasi dengan ketentuan terbaru</small></dd></div>
    <div><dt>Status alat</dt><dd><?= badge($eq['status']) ?></dd></div>
    <div><dt>Uji terakhir</dt><dd><?= $eq['last_test_date'] ? e(fdate($eq['last_test_date'])) . ' · ' . badge($eq['test_result']) : '<span class="muted">Belum ada</span>' ?></dd></div>
    <div><dt>SKP / sertifikat aktif</dt><dd><?= e($eq['skp_no'] ?: '—') ?><?= $eq['valid_until'] ? '<small>Berlaku sampai ' . e(fdate($eq['valid_until'])) . '</small>' : '' ?></dd></div>
    <div><dt>Jatuh tempo berikutnya</dt><dd><b><?= $eq['next_due'] ? e(fdate($eq['next_due'])) : '—' ?></b><small><?= $eq['valid_until'] ? 'Mengikuti SKP berlaku sampai' : 'Uji terakhir + ' . (int)$eq['interval_months'] . ' bulan' ?></small></dd></div>
  </dl>
</section>

<section class="card pad" id="uji" style="margin-top:16px">
  <p class="mono eyebrow">PEMERIKSAAN &amp; PENGUJIAN (PJK3 / PENGAWAS)</p>
  <h3>Riwayat pemeriksaan <span class="badge b-gray"><?= count($visible) ?></span></h3>
  <?php if (!$visible): ?><div class="alert amber-note">Belum ada catatan pemeriksaan.<?= $canW ? ' Catat hasil pemeriksaan dan pengujian beserta nomor SKP dan unggah laporannya di bawah.' : '' ?></div><?php endif ?>

  <?php foreach ($visible as $r): $isCur = $r['status'] !== 'Digantikan'; ?>
  <div style="border:1px solid var(--line);border-radius:10px;padding:16px;margin-top:14px<?= $isCur ? '' : ';opacity:.75' ?>">
    <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap">
      <b style="font-size:15px"><?= e(fdate($r['test_date'])) ?> · <?= e($r['test_kind']) ?></b><?= badge($r['result']) ?><?= badge($r['status']) ?>
      <span class="muted" style="margin-left:auto">Laporan <?= e($r['report_no']) ?><?= $r['cert_no'] ? ' · SKP ' . e($r['cert_no']) : '' ?></span>
    </div>
    <dl class="dl" style="margin-top:8px">
      <div><dt>PJK3 / pemeriksa</dt><dd><?= e($r['pjk3_name']) ?><?= $r['pjk3_license_no'] ? '<small>' . e($r['pjk3_license_no']) . '</small>' : '' ?><?= $r['inspector'] ? '<small>Ahli K3 / pemeriksa: ' . e($r['inspector']) . '</small>' : '' ?></dd></div>
      <div><dt>SKP berlaku sampai</dt><dd><?= $r['valid_until'] ? e(fdate($r['valid_until'])) : '<span class="muted">Tidak diisi (jatuh tempo = uji + interval)</span>' ?></dd></div>
      <div><dt>Berkas</dt><dd><?php if ($r['file_stored']): ?><a class="lnk" href="pjk3_file.php?id=<?= (int)$r['id'] ?>" target="_blank" rel="noopener"><?= icon('download', 14) ?> <?= e($r['file_orig']) ?></a>
        <small><?= e(doc_size_text((int)$r['file_size'])) ?> · SHA-256 <span class="mono"><?= e(substr((string)$r['file_sha256'], 0, 16)) ?>…</span></small><?php else: ?>—<?php endif ?></dd></div>
      <?php if ($r['findings']): ?><div><dt>Temuan</dt><dd><?= nl2br(e($r['findings'])) ?></dd></div><?php endif ?>
      <?php if ($r['followup']): ?><div><dt>Tindak lanjut</dt><dd><?= nl2br(e($r['followup'])) ?></dd></div><?php endif ?>
      <div><dt>Dicatat oleh</dt><dd><?= e($r['uploaded_by'] ?: '—') ?><small><?= e(fdate(substr((string)$r['created_at'], 0, 10))) ?></small></dd></div>
    </dl>
    <?php if ($canW): ?>
    <details class="no-print" style="margin-top:10px"><summary style="cursor:pointer;font-weight:600">Ubah data / ganti berkas</summary>
      <form method="post" enctype="multipart/form-data" class="fgrid" style="margin-top:12px">
        <input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="edit_insp"><input type="hidden" name="insp_id" value="<?= (int)$r['id'] ?>">
        <label><span>Jenis pemeriksaan <em>*</em></span><select name="test_kind"><?= $sel(PJK_TEST_KINDS, $r['test_kind']) ?></select></label>
        <label><span>Tanggal pemeriksaan <em>*</em></span><input type="date" name="test_date" max="<?= e($today) ?>" value="<?= e($r['test_date']) ?>" required></label>
        <label><span>Hasil <em>*</em></span><select name="result"><?= $sel(PJK_RESULTS, $r['result']) ?></select></label>
        <label><span>PJK3 / pemeriksa <em>*</em></span><input type="text" name="pjk3_name" maxlength="190" value="<?= e($r['pjk3_name']) ?>" required></label>
        <label><span>No. SK penunjukan PJK3 / Ahli K3</span><input type="text" name="pjk3_license_no" maxlength="120" value="<?= e($r['pjk3_license_no']) ?>"></label>
        <label><span>Nama Ahli K3 / pemeriksa</span><input type="text" name="inspector" maxlength="150" value="<?= e($r['inspector']) ?>"></label>
        <label><span>No. laporan <em>*</em></span><input type="text" name="report_no" maxlength="120" value="<?= e($r['report_no']) ?>" required></label>
        <label><span>No. SKP / sertifikat</span><input type="text" name="cert_no" maxlength="120" value="<?= e($r['cert_no']) ?>"></label>
        <label><span>SKP berlaku sampai (kosong = uji + interval)</span><input type="date" name="valid_until" value="<?= e($r['valid_until']) ?>"></label>
        <label class="full"><span>Temuan (wajib bila Layak Bersyarat / Tidak Layak)</span><textarea name="findings" rows="2" maxlength="4000"><?= e($r['findings']) ?></textarea></label>
        <label class="full"><span>Tindak lanjut / batas waktu perbaikan</span><textarea name="followup" rows="2" maxlength="4000"><?= e($r['followup']) ?></textarea></label>
        <label class="full"><span>Ganti berkas (<?= e(implode(', ', PJK_EXT)) ?>; maks. <?= DOC_MAX_BYTES / 1048576 ?> MB) · saat ini: <?= e($r['file_orig']) ?></span><input type="file" name="insp_file" accept=".<?= e(implode(',.', PJK_EXT)) ?>"></label>
        <div class="full"><button class="btn primary sm">Simpan perubahan</button></div>
      </form>
      <?php if ($canD): ?>
      <form method="post" style="margin-top:8px" onsubmit="return confirm('Hapus catatan pemeriksaan ini? Data tetap tersimpan dan dapat dipulihkan dari menu Data Terhapus.')">
        <input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="delete_insp"><input type="hidden" name="insp_id" value="<?= (int)$r['id'] ?>">
        <button class="btn sm"><?= icon('trash', 14) ?> Hapus catatan ini</button></form>
      <?php endif ?>
    </details>
    <?php endif ?>
  </div>
  <?php endforeach ?>

  <?php if ($canW): ?>
  <h3 style="margin-top:22px">Catat pemeriksaan &amp; pengujian baru</h3>
  <p class="muted" style="margin:0 0 10px">Pemeriksaan dengan tanggal terbaru menjadi pemeriksaan aktif; yang lama menjadi Digantikan. Jatuh tempo berikutnya mengikuti "SKP berlaku sampai"; bila kosong dihitung tanggal uji + interval alat (<?= (int)$eq['interval_months'] ?> bulan; ubah di data alat sesuai ketentuan jenis alat dan masa berlaku SKP).</p>
  <form method="post" enctype="multipart/form-data" class="fgrid" autocomplete="off">
    <input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="add_insp">
    <label><span>Jenis pemeriksaan <em>*</em></span><select name="test_kind"><?= $sel(PJK_TEST_KINDS) ?></select></label>
    <label><span>Tanggal pemeriksaan <em>*</em></span><input type="date" name="test_date" max="<?= e($today) ?>" required></label>
    <label><span>Hasil <em>*</em></span><select name="result"><?= $sel(PJK_RESULTS) ?></select></label>
    <label><span>PJK3 / pemeriksa <em>*</em></span><input type="text" name="pjk3_name" maxlength="190" required></label>
    <label><span>No. SK penunjukan PJK3 / Ahli K3</span><input type="text" name="pjk3_license_no" maxlength="120"></label>
    <label><span>Nama Ahli K3 / pemeriksa</span><input type="text" name="inspector" maxlength="150"></label>
    <label><span>No. laporan <em>*</em></span><input type="text" name="report_no" maxlength="120" required></label>
    <label><span>No. SKP / sertifikat</span><input type="text" name="cert_no" maxlength="120"></label>
    <label><span>SKP berlaku sampai (kosong = uji + interval)</span><input type="date" name="valid_until"></label>
    <label class="full"><span>Temuan (wajib bila Layak Bersyarat / Tidak Layak)</span><textarea name="findings" rows="2" maxlength="4000"></textarea></label>
    <label class="full"><span>Tindak lanjut / batas waktu perbaikan</span><textarea name="followup" rows="2" maxlength="4000"></textarea></label>
    <label class="full"><span>Berkas laporan / SKP <em>*</em> (<?= e(implode(', ', PJK_EXT)) ?>; maks. <?= DOC_MAX_BYTES / 1048576 ?> MB)</span><input type="file" name="insp_file" accept=".<?= e(implode(',.', PJK_EXT)) ?>" required></label>
    <div class="full"><button class="btn primary"><?= icon('plus', 16) ?> Simpan pemeriksaan</button></div>
  </form>
  <?php endif ?>
</section>

<section class="card pad" id="operator" style="margin-top:16px">
  <p class="mono eyebrow">OPERATOR BER-SIO</p>
  <h3>Operator untuk alat ini <span class="badge b-gray"><?= $needOp ? count($ops) : 'tidak wajib' ?></span></h3>
  <?php if (!$needOp): ?><p class="muted">Alat ini tidak diwajibkan memiliki operator ber-SIO (menurut pengaturan alat / kategori). Ubah di data alat bila ketentuan jenis alat Anda berbeda.</p>
  <?php else: ?>
  <?php if (($eq['operator_status'] ?? '') === 'Tidak Ada Operator Valid'): ?><div class="alert red">Tidak ada operator aktif dengan SIO yang masih berlaku untuk alat ini. Jangan operasikan alat sebelum ada operator ber-SIO.</div><?php endif ?>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Operator</th><th>Jenis / kelas SIO</th><th>No. SIO</th><th>Berlaku sampai</th><th>Status</th></tr></thead><tbody>
  <?php if (!$ops): ?><tr><td colspan="5" class="empty">Belum ada operator terdaftar untuk kategori ini.</td></tr><?php endif ?>
  <?php foreach ($ops as $o): ?>
    <tr><td><b><?= e($o['name']) ?></b><small class="muted"><?= $o['equipment_id'] ? 'Khusus unit ini' : 'Semua alat sekategori' ?></small></td><td><?= e($o['sio_class'] ?: '—') ?></td>
      <td class="mono"><?= e($o['sio_no']) ?></td><td><?= e(fdate($o['expiry_date'])) ?></td><td><?= badge($o['sio_status']) ?></td></tr>
  <?php endforeach ?></tbody></table></div>
  <?php if ($canW): ?><p style="margin:14px 0 0"><a class="btn" href="module.php?m=equipment_operators&amp;a=new"><?= icon('plus', 15) ?> Tambah operator / SIO</a></p><?php endif ?>
  <?php endif ?>
</section>
<?php layout_bottom();
