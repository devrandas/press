<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';
require_login();
menu_require('reg_obligations');   // Akses Menu User
if (!rg_ready()) { http_response_code(500); exit('Tabel modul Kepatuhan Hukum belum ada. Jalankan migrate_regulasi.sql.'); }

$id = (int)($_GET['id'] ?? 0);
$o = rg_obligation_fetch($id);
if (!$o) { http_response_code(404); exit('Kewajiban tidak ditemukan atau sudah dihapus.'); }
$self = 'regulasi_eval.php?id=' . $id;
$canW = can_write(); $canD = can_delete();
$today = date('Y-m-d');

// ---------------------------------------------------------------- POST (kelola evaluasi kepatuhan)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$_POST && !$_FILES && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        flash('Ukuran berkas melebihi batas server (' . ini_get('post_max_size') . '). Perkecil berkas atau naikkan post_max_size / upload_max_filesize di php.ini.', 'red');
        header('Location: ' . $self . '#evaluasi'); exit;
    }
    csrf_check();
    if (!$canW) { http_response_code(403); exit('Akses ditolak'); }
    $do = (string)($_POST['do'] ?? '');
    $back = function (string $msg, string $type = 'ok') use ($self) { flash($msg, $type); header('Location: ' . $self . '#evaluasi'); exit; };
    $pdo = db(); $uid = (int)user()['id']; $uname = mb_substr((string)user()['name'], 0, 150);
    $eid = (int)($_POST['eval_id'] ?? 0);
    $row = $eid ? rg_eval_fetch($eid) : null;
    if ($eid && (!$row || (int)$row['obligation_id'] !== $id)) $back('Catatan evaluasi tidak ditemukan.', 'red');

    switch ($do) {
        case 'add_eval':
        case 'edit_eval': {
            if ($do === 'edit_eval' && !$row) $back('Catatan evaluasi tidak ditemukan.', 'red');
            $in = ['eval_date' => trim((string)($_POST['eval_date'] ?? '')), 'action_due' => trim((string)($_POST['action_due'] ?? ''))];
            foreach (['evaluator' => 150] as $k => $n) $in[$k] = mb_substr(trim((string)($_POST[$k] ?? '')), 0, $n);
            foreach (['evidence', 'gap', 'action'] as $k) $in[$k] = mb_substr(trim((string)($_POST[$k] ?? '')), 0, 4000);
            $method = (string)($_POST['method'] ?? ''); $result = (string)($_POST['result'] ?? '');
            $capa = (int)($_POST['capa_id'] ?? 0);
            if (!in_array($method, RG_METHODS, true)) $back('Metode evaluasi wajib dipilih.', 'red');
            if (!in_array($result, RG_RESULTS, true)) $back('Hasil evaluasi wajib dipilih.', 'red');
            if (!doc_valid_date($in['eval_date'])) $back('Tanggal evaluasi wajib diisi dengan benar.', 'red');
            if ($in['eval_date'] > $today) $back('Tanggal evaluasi tidak boleh di masa depan.', 'red');
            if ($in['evaluator'] === '') $back('Nama evaluator wajib diisi.', 'red');
            if ($in['action_due'] !== '' && !doc_valid_date($in['action_due'])) $back('Batas waktu tindak lanjut tidak valid.', 'red');
            $fd = null;
            if ($f = doc_upload_field('eval_file')) {
                [$fd, $err] = rg_store_upload($f, 'regulasi', RG_EXT, 'regulasi_file.php');
                if (!$fd) $back($err, 'red');
            }
            $hasFile = $fd || ($row && $row['file_stored']);
            if ($result === 'Patuh' && mb_strlen($in['evidence']) < 10 && !$hasFile) $back('Hasil Patuh wajib disertai bukti: uraikan bukti / nomor dokumen (min. 10 karakter) atau unggah berkas bukti.', 'red');
            if ($result !== 'Patuh') {
                if ($in['gap'] === '') $back('Temuan / kesenjangan wajib diisi bila hasil Sebagian atau Tidak Patuh.', 'red');
                if ($in['action'] === '') $back('Tindak lanjut wajib diisi bila hasil Sebagian atau Tidak Patuh.', 'red');
                if ($in['action_due'] === '') $back('Batas waktu tindak lanjut wajib diisi bila hasil Sebagian atau Tidak Patuh.', 'red');
                if ($in['action_due'] < $in['eval_date']) $back('Batas waktu tindak lanjut tidak boleh sebelum tanggal evaluasi.', 'red');
            }
            if ($capa && !rg_v('SELECT COUNT(*) FROM capa WHERE id = ? AND deleted_at IS NULL', [$capa])) $back('CAPA yang dipilih tidak ditemukan.', 'red');
            $set = ['eval_date' => $in['eval_date'], 'method' => $method, 'evaluator' => $in['evaluator'], 'result' => $result,
                    'evidence' => $in['evidence'] ?: null, 'gap' => $result === 'Patuh' ? null : $in['gap'], 'action' => $result === 'Patuh' ? null : $in['action'],
                    'action_due' => $result === 'Patuh' ? null : $in['action_due'], 'capa_id' => $result === 'Patuh' ? null : ($capa ?: null)] + ($fd ?: []);
            $hashNote = $fd ? ', berkas ' . $fd['file_orig'] . ' (SHA-256 ' . substr($fd['file_sha256'], 0, 12) . '…)' : '';
            $sum = 'Evaluasi ' . $in['eval_date'] . ' (' . $method . '): ' . $result . ', evaluator ' . $in['evaluator'];
            if ($do === 'add_eval') {
                $cols = ['obligation_id' => $id, 'uploaded_by_id' => $uid, 'uploaded_by' => $uname] + $set;
                try {
                    $pdo->prepare('INSERT INTO reg_evaluations (' . implode(',', array_map(fn($c) => "`$c`", array_keys($cols))) . ') VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')')
                        ->execute(array_values($cols));
                } catch (PDOException $e) { $back('Evaluasi gagal disimpan.' . (APP_DEBUG ? ' ' . $e->getMessage() : ''), 'red'); }
                $newId = (int)$pdo->lastInsertId();
                rg_after_change('reg_evaluations', $newId, null);
                audit_log($fd ? 'file_add' : 'create', 'reg_obligations', $id, $o['code'], $sum . $hashNote);
                $now = rg_obligation_fetch($id); $ev = rg_eval_fetch($newId);
                $back('Evaluasi disimpan. Status kewajiban sekarang: ' . ($now['compliance'] ?? '—') . '; evaluasi berikutnya ' . fdate($now['next_eval_date'] ?? null) . (($ev['status'] ?? '') === 'Digantikan' ? ' (tanggalnya lebih lama dari evaluasi terkini, jadi berstatus Digantikan).' : '.'));
            }
            $pdo->prepare('UPDATE reg_evaluations SET ' . implode(',', array_map(fn($c) => "`$c`=?", array_keys($set))) . ' WHERE id=?')->execute(array_merge(array_values($set), [$eid]));
            rg_after_change('reg_evaluations', $eid, null);
            audit_log($fd ? 'file_add' : 'update', 'reg_obligations', $id, $o['code'], 'Evaluasi diubah: ' . $sum . $hashNote);
            $back('Evaluasi diperbarui.');
        }
        case 'delete_eval': {
            if (!$canD) { http_response_code(403); exit('Akses ditolak'); }
            if (!$row) $back('Catatan evaluasi tidak ditemukan.', 'red');
            [$delAt, $delBy] = audit_del_params();
            $st = $pdo->prepare('UPDATE reg_evaluations SET deleted_at=?, deleted_by=? WHERE id=? AND deleted_at IS NULL');
            $st->execute([$delAt, $delBy, $eid]);
            if ($st->rowCount() > 0) {
                rg_after_change('reg_evaluations', $eid, null);
                audit_log('file_delete', 'reg_obligations', $id, $o['code'], 'Evaluasi ' . $row['eval_date'] . ' (' . $row['result'] . ') dihapus (tersimpan, dapat dipulihkan dari menu Data Terhapus)');
                $back('Evaluasi dihapus. Data masih tersimpan dan dapat dipulihkan dari menu Data Terhapus.');
            }
            $back('Catatan tidak ditemukan atau sudah dihapus.', 'red');
        }
    }
    header('Location: ' . $self); exit;
}

// ---------------------------------------------------------------- tampilan
$o = rg_obligation_fetch($id);
$evs = rg_eval_list($id);
$comp = (string)$o['compliance']; $es = (string)$o['eval_status'];
$tone = ['Patuh' => 'green', 'Sebagian' => 'amber', 'Tidak Patuh' => 'red', 'Belum Dievaluasi' => 'amber'][$comp] ?? 'gray';
if ($es === 'Terlambat') $tone = 'red';
$permit = null;
if (!empty($o['permit_id'])) { try { $permit = izn_fetch((int)$o['permit_id']); } catch (Throwable $e) { $permit = null; } }
$capas = db()->query("SELECT id, CONCAT(code, ' · ', LEFT(action, 60)) AS l FROM capa WHERE deleted_at IS NULL ORDER BY id DESC LIMIT 300")->fetchAll();
$sel = function (array $opts, ?string $cur = null): string { $x = ''; foreach ($opts as $v) $x .= '<option' . ($cur === $v ? ' selected' : '') . '>' . e($v) . '</option>'; return $x; };
$capaSel = function (?int $cur) use ($capas): string { $x = '<option value="">— tidak ditautkan —</option>'; foreach ($capas as $c) $x .= '<option value="' . (int)$c['id'] . '"' . ((int)$cur === (int)$c['id'] ? ' selected' : '') . '>' . e($c['l']) . '</option>'; return $x; };

layout_top('Evaluasi Kepatuhan', 'reg_obligations');
$fl = flash();
?>
<?php if ($fl): ?><div class="alert <?= $fl[1] === 'ok' ? 'green' : 'red' ?>"><?= e($fl[0]) ?></div><?php endif ?>

<div class="page-head">
  <div><p class="mono eyebrow">KEWAJIBAN HUKUM · <?= e($o['reg_number'] ?: '') ?></p>
    <h1><?= e($o['code']) ?><?= $o['clause'] ? ' · ' . e($o['clause']) : '' ?></h1>
    <p class="muted"><a class="lnk" href="regulasi_view.php?id=<?= (int)$o['regulation_id'] ?>"><?= e($o['reg_title']) ?></a></p></div>
  <div class="head-acts">
    <a class="btn" href="regulasi_view.php?id=<?= (int)$o['regulation_id'] ?>"><?= icon('back', 15) ?> Peraturan</a>
    <?php if ($canW): ?><a class="btn" href="module.php?m=reg_obligations&amp;a=edit&amp;id=<?= $id ?>"><?= icon('edit', 15) ?> Ubah kewajiban</a><?php endif ?>
    <a class="btn" href="regulasi.php"><?= icon('shieldcheck', 15) ?> Papan</a>
  </div>
</div>

<div class="ptw-state <?= e($tone) ?>"><span class="dot-s"></span><b><?= e($comp ?: 'Belum Dievaluasi') ?></b>
  <span><?php
    if ($comp === 'Tidak Berlaku') echo 'Kewajiban ini dinyatakan tidak berlaku: ' . e($o['na_reason'] ?: '—');
    elseif ($comp === 'Belum Dievaluasi' || $comp === '') echo 'Belum pernah dievaluasi. ISO 45001 9.1.2 meminta pemenuhan kewajiban hukum dievaluasi dan buktinya disimpan.';
    elseif ($es === 'Terlambat') echo 'Evaluasi terakhir ' . e(fdate($o['last_eval_date'])) . ' (' . e($comp) . '); jadwal evaluasi ' . e(fdate($o['next_eval_date'])) . ' sudah lewat.';
    elseif ($es === 'Segera Dievaluasi') echo 'Evaluasi berikutnya ' . e(fdate($o['next_eval_date'])) . ' (≤ ' . rg_warn_days() . ' hari).';
    else echo 'Evaluasi terakhir ' . e(fdate($o['last_eval_date'])) . '; berikutnya ' . e(fdate($o['next_eval_date'])) . '.';
  ?></span></div>

<section class="card pad">
  <h3>Kewajiban</h3>
  <dl class="dl">
    <div><dt>Kewajiban</dt><dd><?= nl2br(e($o['obligation'])) ?></dd></div>
    <div><dt>Peraturan</dt><dd><?= e($o['reg_number'] ?: '—') ?><small><?= e($o['reg_title']) ?></small><?php if (($o['reg_applicability'] ?? '') === 'Dalam Kajian'): ?><small>Keberlakuan peraturan ini masih Dalam Kajian</small><?php endif ?></dd></div>
    <div><dt>Penanggung jawab</dt><dd><?= $o['owner_name'] ? e($o['owner_name']) : '<span class="muted">Belum ditetapkan</span>' ?><?= $o['dept_name'] ? '<small>' . e($o['dept_name']) . '</small>' : '' ?></dd></div>
    <div><dt>Berlaku untuk</dt><dd><?= e($o['applies_to'] ?: '—') ?></dd></div>
    <div><dt>Bukti yang diperlukan</dt><dd><?= nl2br(e($o['evidence_required'] ?: '—')) ?><?= $o['evidence_ref'] ? '<small>Lokasi bukti: ' . e($o['evidence_ref']) . '</small>' : '' ?></dd></div>
    <div><dt>Siklus evaluasi</dt><dd>Setiap <?= (int)$o['frequency_months'] ?> bulan<small>Kebijakan internal, bukan angka hukum</small></dd></div>
    <?php if ($permit): ?><div><dt>Izin / sertifikat terkait</dt><dd><a class="lnk" href="izin_berkas.php?id=<?= (int)$permit['id'] ?>"><?= e($permit['code'] . ' · ' . $permit['title']) ?></a> <?= badge($permit['validity_status']) ?><small><?= e($permit['doc_no']) ?> · <?= $permit['expiry_date'] ? 'berlaku sampai ' . e(fdate($permit['expiry_date'])) : 'tanpa batas waktu' ?></small></dd></div><?php endif ?>
  </dl>
</section>

<section class="card pad" id="evaluasi" style="margin-top:16px">
  <p class="mono eyebrow">EVALUASI KEPATUHAN (ISO 45001 9.1.2)</p>
  <h3>Riwayat evaluasi <span class="badge b-gray"><?= count($evs) ?></span></h3>
  <?php if (!$evs): ?><div class="alert amber-note">Belum ada evaluasi.<?= $canW ? ' Catat evaluasi pertama di bawah.' : '' ?></div><?php endif ?>

  <?php foreach ($evs as $r): $isCur = $r['status'] !== 'Digantikan'; ?>
  <div style="border:1px solid var(--line);border-radius:10px;padding:16px;margin-top:14px<?= $isCur ? '' : ';opacity:.75' ?>">
    <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap">
      <b style="font-size:15px"><?= e(fdate($r['eval_date'])) ?> · <?= e($r['method']) ?></b><?= badge($r['result']) ?><?= badge($r['status']) ?>
      <span class="muted" style="margin-left:auto">Evaluator: <?= e($r['evaluator']) ?></span>
    </div>
    <dl class="dl" style="margin-top:8px">
      <?php if ($r['evidence']): ?><div><dt>Bukti</dt><dd><?= nl2br(e($r['evidence'])) ?></dd></div><?php endif ?>
      <div><dt>Berkas bukti</dt><dd><?php if ($r['file_stored']): ?><a class="lnk" href="regulasi_file.php?id=<?= (int)$r['id'] ?>" target="_blank" rel="noopener"><?= icon('download', 14) ?> <?= e($r['file_orig']) ?></a>
        <small><?= e(doc_size_text((int)$r['file_size'])) ?> · SHA-256 <span class="mono"><?= e(substr((string)$r['file_sha256'], 0, 16)) ?>…</span></small><?php else: ?><span class="muted">Tidak ada</span><?php endif ?></dd></div>
      <?php if ($r['gap']): ?><div><dt>Temuan / kesenjangan</dt><dd><?= nl2br(e($r['gap'])) ?></dd></div><?php endif ?>
      <?php if ($r['action']): ?><div><dt>Tindak lanjut</dt><dd><?= nl2br(e($r['action'])) ?><small>Batas waktu <?= e(fdate($r['action_due'])) ?><?= ($isCur && $r['action_due'] && $r['action_due'] < $today) ? ' · TERLAMBAT' : '' ?></small>
        <?php if ($r['capa_id']): ?><small><a class="lnk" href="capa_view.php?id=<?= (int)$r['capa_id'] ?>">Lihat CAPA terkait</a></small><?php endif ?></dd></div><?php endif ?>
      <div><dt>Dicatat oleh</dt><dd><?= e($r['uploaded_by'] ?: '—') ?><small><?= e(fdate(substr((string)$r['created_at'], 0, 10))) ?></small></dd></div>
    </dl>
    <?php if ($canW): ?>
    <details class="no-print" style="margin-top:10px"><summary style="cursor:pointer;font-weight:600">Ubah data / ganti berkas</summary>
      <form method="post" enctype="multipart/form-data" class="fgrid" style="margin-top:12px">
        <input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="edit_eval"><input type="hidden" name="eval_id" value="<?= (int)$r['id'] ?>">
        <label><span>Tanggal evaluasi <em>*</em></span><input type="date" name="eval_date" max="<?= e($today) ?>" value="<?= e($r['eval_date']) ?>" required></label>
        <label><span>Metode <em>*</em></span><select name="method"><?= $sel(RG_METHODS, $r['method']) ?></select></label>
        <label><span>Evaluator <em>*</em></span><input type="text" name="evaluator" maxlength="150" value="<?= e($r['evaluator']) ?>" required></label>
        <label><span>Hasil <em>*</em></span><select name="result"><?= $sel(RG_RESULTS, $r['result']) ?></select></label>
        <label class="full"><span>Bukti (uraian / nomor dokumen)</span><textarea name="evidence" rows="2" maxlength="4000"><?= e($r['evidence']) ?></textarea></label>
        <label class="full"><span>Temuan / kesenjangan (wajib bila Sebagian / Tidak Patuh)</span><textarea name="gap" rows="2" maxlength="4000"><?= e($r['gap']) ?></textarea></label>
        <label class="full"><span>Tindak lanjut (wajib bila Sebagian / Tidak Patuh)</span><textarea name="action" rows="2" maxlength="4000"><?= e($r['action']) ?></textarea></label>
        <label><span>Batas waktu tindak lanjut</span><input type="date" name="action_due" value="<?= e($r['action_due']) ?>"></label>
        <label><span>CAPA terkait</span><select name="capa_id"><?= $capaSel((int)$r['capa_id']) ?></select></label>
        <label class="full"><span>Ganti berkas bukti (<?= e(implode(', ', RG_EXT)) ?>; maks. <?= DOC_MAX_BYTES / 1048576 ?> MB)<?= $r['file_orig'] ? ' · saat ini: ' . e($r['file_orig']) : '' ?></span><input type="file" name="eval_file" accept=".<?= e(implode(',.', RG_EXT)) ?>"></label>
        <div class="full"><button class="btn primary sm">Simpan perubahan</button></div>
      </form>
      <?php if ($canD): ?>
      <form method="post" style="margin-top:8px" onsubmit="return confirm('Hapus evaluasi ini? Data tetap tersimpan dan dapat dipulihkan dari menu Data Terhapus.')">
        <input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="delete_eval"><input type="hidden" name="eval_id" value="<?= (int)$r['id'] ?>">
        <button class="btn sm"><?= icon('trash', 14) ?> Hapus evaluasi ini</button></form>
      <?php endif ?>
    </details>
    <?php endif ?>
  </div>
  <?php endforeach ?>

  <?php if ($canW && $comp !== 'Tidak Berlaku'): ?>
  <h3 style="margin-top:22px">Catat evaluasi baru</h3>
  <p class="muted" style="margin:0 0 10px">Evaluasi dengan tanggal terbaru menjadi evaluasi terkini; yang lama menjadi Digantikan. Evaluasi berikutnya = tanggal evaluasi + <?= (int)$o['frequency_months'] ?> bulan. Hasil Patuh wajib disertai bukti; hasil Sebagian / Tidak Patuh wajib disertai temuan, tindak lanjut, dan batas waktu (tautkan ke CAPA bila ada).</p>
  <form method="post" enctype="multipart/form-data" class="fgrid" autocomplete="off">
    <input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="add_eval">
    <label><span>Tanggal evaluasi <em>*</em></span><input type="date" name="eval_date" max="<?= e($today) ?>" value="<?= e($today) ?>" required></label>
    <label><span>Metode <em>*</em></span><select name="method"><?= $sel(RG_METHODS) ?></select></label>
    <label><span>Evaluator <em>*</em></span><input type="text" name="evaluator" maxlength="150" value="<?= e(user()['name']) ?>" required></label>
    <label><span>Hasil <em>*</em></span><select name="result"><?= $sel(RG_RESULTS) ?></select></label>
    <label class="full"><span>Bukti (uraian / nomor dokumen)</span><textarea name="evidence" rows="2" maxlength="4000" placeholder="Mis. Laporan pengukuran kebisingan No. …, hasil di bawah NAB"></textarea></label>
    <label class="full"><span>Temuan / kesenjangan (wajib bila Sebagian / Tidak Patuh)</span><textarea name="gap" rows="2" maxlength="4000"></textarea></label>
    <label class="full"><span>Tindak lanjut (wajib bila Sebagian / Tidak Patuh)</span><textarea name="action" rows="2" maxlength="4000"></textarea></label>
    <label><span>Batas waktu tindak lanjut</span><input type="date" name="action_due"></label>
    <label><span>CAPA terkait</span><select name="capa_id"><?= $capaSel(null) ?></select></label>
    <label class="full"><span>Berkas bukti (<?= e(implode(', ', RG_EXT)) ?>; maks. <?= DOC_MAX_BYTES / 1048576 ?> MB)</span><input type="file" name="eval_file" accept=".<?= e(implode(',.', RG_EXT)) ?>"></label>
    <div class="full"><button class="btn primary"><?= icon('plus', 16) ?> Simpan evaluasi</button></div>
  </form>
  <?php endif ?>
</section>
<?php layout_bottom();
