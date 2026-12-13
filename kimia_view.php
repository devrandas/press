<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';
require_login();
menu_require('chemicals');   // Akses Menu User
if (!kim_ready()) { http_response_code(500); exit('Tabel modul Bahan Kimia belum ada. Jalankan migrate_kimia.sql.'); }

$id = (int)($_GET['id'] ?? 0);
$chem = kim_chem_fetch($id);
if (!$chem) { http_response_code(404); exit('Bahan kimia tidak ditemukan atau sudah dihapus.'); }
$self = 'kimia_view.php?id=' . $id;
$canW = can_write(); $canD = can_delete();

// ---------------------------------------------------------------- POST (kelola versi SDS)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$_POST && !$_FILES && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        flash('Ukuran berkas melebihi batas server (' . ini_get('post_max_size') . '). Perkecil berkas atau naikkan post_max_size / upload_max_filesize di php.ini.', 'red');
        header('Location: ' . $self . '#sds'); exit;
    }
    csrf_check();
    if (!$canW) { http_response_code(403); exit('Akses ditolak'); }
    $do = (string)($_POST['do'] ?? '');
    $back = function (string $msg, string $type = 'ok') use ($self) { flash($msg, $type); header('Location: ' . $self . '#sds'); exit; };
    $pdo = db(); $uid = (int)user()['id']; $uname = mb_substr((string)user()['name'], 0, 150);
    $sid = (int)($_POST['sds_id'] ?? 0);
    $row = $sid ? kim_sds_fetch($sid) : null;
    if ($sid && (!$row || (int)$row['chemical_id'] !== $id)) $back('Versi SDS tidak ditemukan.', 'red');

    switch ($do) {
        case 'add_sds':
        case 'edit_sds': {
            if ($do === 'edit_sds' && !$row) $back('Versi SDS tidak ditemukan.', 'red');
            $issue = trim((string)($_POST['issue_date'] ?? ''));
            $exp   = trim((string)($_POST['expiry_date'] ?? ''));
            $ver   = mb_substr(trim((string)($_POST['version'] ?? '')), 0, 60);
            $lang  = trim((string)($_POST['language'] ?? '')) ?: 'Indonesia';
            $src   = trim((string)($_POST['source'] ?? '')) ?: 'Pemasok';
            $notes = mb_substr(trim((string)($_POST['notes'] ?? '')), 0, 500);
            if (!doc_valid_date($issue)) $back('Tanggal terbit / revisi SDS wajib diisi dengan benar.', 'red');
            if ($issue > date('Y-m-d')) $back('Tanggal terbit SDS tidak boleh di masa depan.', 'red');
            if ($exp !== '' && !doc_valid_date($exp)) $back('Tanggal "Berlaku sampai" tidak valid.', 'red');
            if ($exp === '') $exp = (string)kim_add_years($issue, kim_sds_years());   // kebijakan internal: terbit + KIMIA_SDS_VALID_YEARS
            if ($exp !== '' && $exp < $issue) $back('"Berlaku sampai" tidak boleh sebelum tanggal terbit.', 'red');
            if (!in_array($lang, KIM_SDS_LANG, true)) $back('Bahasa SDS tidak dikenal.', 'red');
            if (!in_array($src, KIM_SDS_SOURCE, true)) $back('Sumber SDS tidak dikenal.', 'red');
            $fd = null;
            if ($f = doc_upload_field('sds_file')) {
                [$fd, $err] = kim_store_file($f);
                if (!$fd) $back($err, 'red');
            }
            if ($do === 'add_sds' && !$fd) $back('Berkas SDS wajib diunggah (PDF disarankan).', 'red');
            $hashNote = $fd ? ', berkas ' . $fd['file_orig'] . ' (SHA-256 ' . substr($fd['file_sha256'], 0, 12) . '…)' : '';

            if ($do === 'add_sds') {
                if ($ver === '') $ver = 'v' . (count(kim_sds_list($id)) + 1);
                $cols = ['chemical_id' => $id, 'version' => $ver, 'issue_date' => $issue, 'expiry_date' => $exp ?: null, 'language' => $lang,
                         'source' => $src, 'notes' => $notes ?: null, 'uploaded_by_id' => $uid, 'uploaded_by' => $uname] + $fd;
                try {
                    $pdo->prepare('INSERT INTO chemical_sds (' . implode(',', array_map(fn($c) => "`$c`", array_keys($cols))) . ') VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')')
                        ->execute(array_values($cols));
                } catch (PDOException $e) {
                    $back('SDS gagal disimpan.' . (APP_DEBUG ? ' ' . $e->getMessage() : ''), 'red');
                }
                $newId = (int)$pdo->lastInsertId();
                kim_after_change('chemical_sds', $newId, null);
                audit_log('file_add', 'chemicals', $id, $chem['code'], 'SDS ' . $ver . ' ditambahkan (terbit ' . $issue . ', berlaku s.d. ' . $exp . ')' . $hashNote);
                $now = kim_sds_fetch($newId);
                $back('SDS ' . $ver . ' disimpan.' . (($now['status'] ?? '') === 'Digantikan'
                    ? ' Tanggal terbitnya lebih lama dari SDS aktif, sehingga berstatus Digantikan.' : ' Menjadi SDS aktif; versi sebelumnya otomatis Digantikan.'));
            }

            $set = ['version' => $ver !== '' ? $ver : $row['version'], 'issue_date' => $issue, 'expiry_date' => $exp ?: null, 'language' => $lang,
                    'source' => $src, 'notes' => $notes ?: null] + ($fd ?: []);
            $pdo->prepare('UPDATE chemical_sds SET ' . implode(',', array_map(fn($c) => "`$c`=?", array_keys($set))) . ' WHERE id=?')
                ->execute(array_merge(array_values($set), [$sid]));
            kim_after_change('chemical_sds', $sid, null);
            audit_log($fd ? 'file_add' : 'update', 'chemicals', $id, $chem['code'], 'SDS ' . $set['version'] . ' diubah (terbit ' . $issue . ', berlaku s.d. ' . $exp . ')' . $hashNote);
            $back('SDS ' . $set['version'] . ' diperbarui.');
        }
        case 'delete_sds': {
            if (!$canD) { http_response_code(403); exit('Akses ditolak'); }
            if (!$row) $back('Versi SDS tidak ditemukan.', 'red');
            [$delAt, $delBy] = audit_del_params();
            $st = $pdo->prepare('UPDATE chemical_sds SET deleted_at=?, deleted_by=? WHERE id=? AND deleted_at IS NULL');
            $st->execute([$delAt, $delBy, $sid]);
            if ($st->rowCount() > 0) {
                kim_after_change('chemical_sds', $sid, null);
                audit_log('file_delete', 'chemicals', $id, $chem['code'], 'SDS ' . $row['version'] . ' dihapus (tersimpan, dapat dipulihkan dari menu Data Terhapus)');
                $back('SDS ' . $row['version'] . ' dihapus. Data masih tersimpan dan dapat dipulihkan dari menu Data Terhapus.');
            }
            $back('SDS tidak ditemukan atau sudah dihapus.', 'red');
        }
    }
    header('Location: ' . $self); exit;
}

// ---------------------------------------------------------------- tampilan
$chem = kim_chem_fetch($id);
$sds = kim_sds_list($id);
$visible = $canW ? $sds : array_values(array_filter($sds, fn($r) => $r['status'] !== 'Digantikan'));
$stock = kim_stock_rows($id);
$stt = (string)$chem['sds_status'];
$tone = ['Berlaku' => 'green', 'Segera Kedaluwarsa' => 'amber', 'Kedaluwarsa' => 'red', 'Belum Ada SDS' => 'red'][$stt] ?? 'gray';
$cls = trim((string)$chem['compat_class'] . ($chem['compat_class2'] ? ' + ' . $chem['compat_class2'] : ''));
$today = date('Y-m-d');

layout_top('Bahan Kimia', 'chemicals');
$fl = flash();
?>
<?php if ($fl): ?><div class="alert <?= $fl[1] === 'ok' ? 'green' : 'red' ?>"><?= e($fl[0]) ?></div><?php endif ?>

<div class="page-head">
  <div><p class="mono eyebrow">BAHAN KIMIA &amp; SDS · <?= e(strtoupper($chem['compat_class'] ?: 'BAHAN')) ?></p>
    <h1><?= e($chem['name']) ?></h1>
    <p class="muted"><span class="mono code"><?= e($chem['code']) ?></span><?= $chem['cas_no'] ? ' · CAS ' . e($chem['cas_no']) : '' ?></p></div>
  <div class="head-acts">
    <a class="btn" href="module.php?m=chemicals"><?= icon('back', 15) ?> Kembali</a>
    <?php if ($canW): ?><a class="btn" href="module.php?m=chemicals&amp;a=edit&amp;id=<?= $id ?>"><?= icon('edit', 15) ?> Ubah data</a><?php endif ?>
    <a class="btn" href="kimia.php"><?= icon('droplet', 15) ?> Papan Bahan Kimia</a>
  </div>
</div>

<div class="ptw-state <?= e($tone) ?>"><span class="dot-s"></span><b><?= e($stt ?: 'Belum Ada SDS') ?></b>
  <span><?php
    if ($stt === 'Belum Ada SDS' || $stt === '') echo 'Bahan ini belum punya SDS. Unggah SDS di bawah sebelum bahan dipakai atau disimpan.';
    elseif ($stt === 'Kedaluwarsa') echo 'SDS ' . e($chem['sds_version']) . ' sudah melewati masa berlakunya (' . e(fdate($chem['sds_expiry'])) . '). Minta revisi terbaru dari pemasok / produsen.';
    elseif ($stt === 'Segera Kedaluwarsa') echo 'SDS ' . e($chem['sds_version']) . ' berlaku sampai ' . e(fdate($chem['sds_expiry'])) . ' (≤ ' . kim_warn_days() . ' hari). Mulai minta revisi terbaru.';
    else echo 'SDS ' . e($chem['sds_version']) . ' berlaku sampai ' . e(fdate($chem['sds_expiry'])) . '.';
  ?></span></div>

<section class="card pad">
  <h3>Informasi bahan</h3>
  <dl class="dl">
    <div><dt>Wujud</dt><dd><?= e($chem['physical_state'] ?: '—') ?></dd></div>
    <div><dt>Kelas bahaya</dt><dd><?= e($cls ?: '—') ?><small>Dipakai untuk menilai kompatibilitas penyimpanan</small></dd></div>
    <div><dt>Kata sinyal / GHS</dt><dd><?= e($chem['signal_word'] ?: '—') ?><?= $chem['ghs_codes'] ? '<small>' . e($chem['ghs_codes']) . '</small>' : '' ?></dd></div>
    <?php if ($chem['hazard_stmt']): ?><div><dt>Pernyataan bahaya</dt><dd><?= nl2br(e($chem['hazard_stmt'])) ?></dd></div><?php endif ?>
    <div><dt>B3 / Nomor UN</dt><dd><?= e($chem['is_b3'] ?: '—') ?><?= $chem['un_no'] ? ' · ' . e($chem['un_no']) : '' ?></dd></div>
    <div><dt>NAB</dt><dd><?= $chem['nab_value'] !== null && $chem['nab_value'] !== '' ? e(kim_qty($chem['nab_value'])) . ' ' . e($chem['nab_unit']) : '<span class="muted">Belum diisi</span>' ?></dd></div>
    <?php if ($chem['ppe_required']): ?><div><dt>APD</dt><dd><?= e($chem['ppe_required']) ?></dd></div><?php endif ?>
    <?php if ($chem['incompat_note']): ?><div><dt>Tidak boleh dekat</dt><dd><?= nl2br(e($chem['incompat_note'])) ?></dd></div><?php endif ?>
    <div><dt>Pemasok / produsen</dt><dd><?= e($chem['supplier_name'] ?: '—') ?><?= $chem['manufacturer'] ? '<small>' . e($chem['manufacturer']) . '</small>' : '' ?></dd></div>
    <div><dt>Departemen / penggunaan</dt><dd><?= e($chem['dept_name'] ?: '—') ?><?= $chem['use_desc'] ? '<small>' . e($chem['use_desc']) . '</small>' : '' ?></dd></div>
    <div><dt>Total stok</dt><dd><b><?= e(kim_qty($chem['total_qty'])) ?> <?= e($chem['unit']) ?></b><small>Dihitung dari stok per lokasi di bawah</small></dd></div>
    <div><dt>Status</dt><dd><?= badge($chem['status']) ?></dd></div>
  </dl>
</section>

<section class="card pad" id="sds" style="margin-top:16px">
  <p class="mono eyebrow">LEMBAR DATA KESELAMATAN (SDS / LDKB)</p>
  <h3>Riwayat SDS <span class="badge b-gray"><?= count($visible) ?> versi</span></h3>
  <?php if (!$visible): ?><div class="alert amber-note">Belum ada SDS.<?= $canW ? ' Unggah SDS dari pemasok / produsen di bawah, lengkap dengan tanggal terbit dan masa berlakunya.' : '' ?></div><?php endif ?>

  <?php foreach ($visible as $r): $isCur = $r['status'] !== 'Digantikan'; ?>
  <div style="border:1px solid var(--line);border-radius:10px;padding:16px;margin-top:14px<?= $isCur ? '' : ';opacity:.75' ?>">
    <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap">
      <b style="font-size:15px"><?= e($r['version']) ?></b><?= badge($r['status']) ?>
      <span class="muted" style="margin-left:auto">Terbit <?= e(fdate($r['issue_date'])) ?> · berlaku s.d. <?= e(fdate($r['expiry_date'])) ?></span>
    </div>
    <dl class="dl" style="margin-top:8px">
      <div><dt>Berkas</dt><dd><?php if ($r['file_stored']): ?><a class="lnk" href="kimia_sds_file.php?id=<?= (int)$r['id'] ?>" target="_blank" rel="noopener"><?= icon('download', 14) ?> <?= e($r['file_orig']) ?></a>
        <small><?= e(doc_size_text((int)$r['file_size'])) ?> · SHA-256 <span class="mono"><?= e(substr((string)$r['file_sha256'], 0, 16)) ?>…</span></small><?php else: ?>—<?php endif ?></dd></div>
      <div><dt>Bahasa / sumber</dt><dd><?= e($r['language'] ?: '—') ?> · <?= e($r['source'] ?: '—') ?></dd></div>
      <div><dt>Diunggah oleh</dt><dd><?= e($r['uploaded_by'] ?: '—') ?><small><?= e(fdate(substr((string)$r['created_at'], 0, 10))) ?></small></dd></div>
      <?php if ($r['notes']): ?><div><dt>Catatan</dt><dd><?= nl2br(e($r['notes'])) ?></dd></div><?php endif ?>
    </dl>
    <?php if ($canW): ?>
    <details class="no-print" style="margin-top:10px"><summary style="cursor:pointer;font-weight:600">Ubah data / ganti berkas</summary>
      <form method="post" enctype="multipart/form-data" class="fgrid" style="margin-top:12px">
        <input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="edit_sds"><input type="hidden" name="sds_id" value="<?= (int)$r['id'] ?>">
        <label><span>Versi / nomor SDS</span><input type="text" name="version" maxlength="60" value="<?= e($r['version']) ?>"></label>
        <label><span>Tanggal terbit / revisi <em>*</em></span><input type="date" name="issue_date" max="<?= e($today) ?>" value="<?= e($r['issue_date']) ?>" required></label>
        <label><span>Berlaku sampai (kosong = terbit + <?= kim_sds_years() ?> tahun)</span><input type="date" name="expiry_date" value="<?= e($r['expiry_date']) ?>"></label>
        <label><span>Bahasa</span><select name="language"><?php foreach (KIM_SDS_LANG as $o): ?><option<?= $r['language'] === $o ? ' selected' : '' ?>><?= e($o) ?></option><?php endforeach ?></select></label>
        <label><span>Sumber</span><select name="source"><?php foreach (KIM_SDS_SOURCE as $o): ?><option<?= $r['source'] === $o ? ' selected' : '' ?>><?= e($o) ?></option><?php endforeach ?></select></label>
        <label><span>Catatan</span><input type="text" name="notes" maxlength="500" value="<?= e($r['notes']) ?>"></label>
        <label class="full"><span>Ganti berkas (<?= e(implode(', ', KIM_SDS_EXT)) ?>; maks. <?= DOC_MAX_BYTES / 1048576 ?> MB) · saat ini: <?= e($r['file_orig']) ?></span><input type="file" name="sds_file" accept=".<?= e(implode(',.', KIM_SDS_EXT)) ?>"></label>
        <div class="full"><button class="btn primary sm">Simpan perubahan</button></div>
      </form>
      <?php if ($canD): ?>
      <form method="post" style="margin-top:8px" onsubmit="return confirm('Hapus versi SDS ini? Data tetap tersimpan dan dapat dipulihkan dari menu Data Terhapus.')">
        <input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="delete_sds"><input type="hidden" name="sds_id" value="<?= (int)$r['id'] ?>">
        <button class="btn sm"><?= icon('trash', 14) ?> Hapus versi ini</button></form>
      <?php endif ?>
    </details>
    <?php endif ?>
  </div>
  <?php endforeach ?>

  <?php if ($canW): ?>
  <h3 style="margin-top:22px">Tambah SDS baru</h3>
  <p class="muted" style="margin:0 0 10px">SDS dengan tanggal terbit terbaru otomatis menjadi SDS aktif; versi sebelumnya menjadi Digantikan dan tidak dapat diunduh pengguna biasa. Masa berlaku bawaan adalah kebijakan internal (terbit + <?= kim_sds_years() ?> tahun), bukan angka dari regulasi: isi sendiri bila produsen menentukan lain.</p>
  <form method="post" enctype="multipart/form-data" class="fgrid" autocomplete="off">
    <input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="add_sds">
    <label><span>Versi / nomor SDS (kosong = otomatis)</span><input type="text" name="version" maxlength="60" placeholder="mis. Rev. 4 / 2025-03"></label>
    <label><span>Tanggal terbit / revisi <em>*</em></span><input type="date" name="issue_date" max="<?= e($today) ?>" required></label>
    <label><span>Berlaku sampai (kosong = terbit + <?= kim_sds_years() ?> tahun)</span><input type="date" name="expiry_date"></label>
    <label><span>Bahasa</span><select name="language"><?php foreach (KIM_SDS_LANG as $o): ?><option><?= e($o) ?></option><?php endforeach ?></select></label>
    <label><span>Sumber</span><select name="source"><?php foreach (KIM_SDS_SOURCE as $o): ?><option><?= e($o) ?></option><?php endforeach ?></select></label>
    <label><span>Catatan</span><input type="text" name="notes" maxlength="500"></label>
    <label class="full"><span>Berkas SDS <em>*</em> (<?= e(implode(', ', KIM_SDS_EXT)) ?>; maks. <?= DOC_MAX_BYTES / 1048576 ?> MB)</span><input type="file" name="sds_file" accept=".<?= e(implode(',.', KIM_SDS_EXT)) ?>" required></label>
    <div class="full"><button class="btn primary"><?= icon('plus', 16) ?> Simpan SDS</button></div>
  </form>
  <?php endif ?>
</section>

<section class="card pad" id="stok" style="margin-top:16px">
  <p class="mono eyebrow">LOKASI SIMPAN &amp; KOMPATIBILITAS</p>
  <h3>Stok per lokasi <span class="badge b-gray"><?= count($stock) ?></span></h3>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Lokasi</th><th>Jumlah</th><th>Wadah</th><th>Batch</th><th>Kedaluwarsa bahan</th><th>Kompatibilitas</th><?php if ($canW): ?><th class="r">Aksi</th><?php endif ?></tr></thead><tbody>
  <?php if (!$stock): ?><tr><td colspan="7" class="empty">Belum ada stok tercatat untuk bahan ini.</td></tr><?php endif ?>
  <?php foreach ($stock as $s): $exp = $s['expiry_date'] && (float)$s['quantity'] > 0 && $s['expiry_date'] < $today; ?>
    <tr><td><b><?= e($s['loc_name'] ?: '—') ?></b><small class="muted"><?= e($s['loc_code']) ?></small></td>
      <td><?= e(kim_qty($s['quantity'])) ?> <?= e($s['unit']) ?></td><td><?= e($s['container'] ?: '—') ?></td><td><?= e($s['batch_no'] ?: '—') ?></td>
      <td><?= $s['expiry_date'] ? e(fdate($s['expiry_date'])) . ($exp ? ' ' . badge('Kedaluwarsa') : '') : '—' ?></td>
      <td><?= badge($s['compat_status']) ?><?php if ($s['compat_note']): ?><small class="err" style="display:block;max-width:420px"><?= nl2br(e($s['compat_note'])) ?></small><?php endif ?></td>
      <?php if ($canW): ?><td class="r acts"><a href="module.php?m=chemical_stock&amp;a=edit&amp;id=<?= (int)$s['id'] ?>" title="Ubah stok"><?= icon('edit', 16) ?></a></td><?php endif ?></tr>
  <?php endforeach ?></tbody></table></div>
  <?php if ($canW): ?><p style="margin:14px 0 0"><a class="btn" href="module.php?m=chemical_stock&amp;a=new"><?= icon('plus', 15) ?> Tambah stok</a></p><?php endif ?>
</section>
<?php layout_bottom();
