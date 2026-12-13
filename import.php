<?php
// Impor Karyawan & Pekerja Kontraktor dari Excel (.xlsx) / CSV.
// Alur: Unduh templat -> isi -> unggah -> PRATINJAU (belum ada yang tersimpan) -> konfirmasi Impor.
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/hooks.php';
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/xlsx_io.php';
require_once __DIR__ . '/includes/import_data.php';
require_login();

$key = (string)($_GET['m'] ?? '');
$defs = imp_defs();
if (!isset($defs[$key])) { http_response_code(404); exit('Modul tidak mendukung impor.'); }
$def = $defs[$key]; $M = cfg()['modules'][$key]; $T = $M['table'];
menu_require($key);
if (!module_can_write($T)) { http_response_code(403); exit('Akses ditolak: hanya Admin, HSE Manager, dan Supervisor yang dapat mengimpor data.'); }
if (!imp_schema_ready($T)) { http_response_code(500); exit('Database belum dimigrasi untuk modul ini. Jalankan file migrate_*.sql yang sesuai (lihat README).'); }

$self = 'import.php?m=' . urlencode($key);
$back = 'module.php?m=' . urlencode($key);
$act = (string)($_GET['a'] ?? '');

// ---------- unduh templat
if ($act === 'template') {
    audit_log('export', $T, null, null, 'Templat impor ' . $def['title'] . ' diunduh');
    xlsx_download(imp_template_sheets($key), $def['file']);
}

// ---------- POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$_POST && !$_FILES && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        flash('Ukuran berkas melebihi batas server (' . ini_get('post_max_size') . '). Kurangi jumlah baris atau naikkan post_max_size.', 'red');
        header('Location: ' . $self); exit;
    }
    csrf_check();
    $do = (string)($_POST['do'] ?? '');

    if ($do === 'cancel') { unset($_SESSION['imp']); header('Location: ' . $self); exit; }

    if ($do === 'preview') {
        $f = $_FILES['file'] ?? null;
        $mode = ($_POST['mode'] ?? 'skip') === 'update' ? 'update' : 'skip';
        if (!$f || $f['error'] !== UPLOAD_ERR_OK) {
            $m = [UPLOAD_ERR_INI_SIZE => 'Berkas melebihi batas upload server.', UPLOAD_ERR_FORM_SIZE => 'Berkas terlalu besar.', UPLOAD_ERR_NO_FILE => 'Pilih berkas Excel (.xlsx) atau CSV terlebih dulu.'][$f['error'] ?? UPLOAD_ERR_NO_FILE] ?? 'Berkas gagal diunggah.';
            flash($m, 'red'); header('Location: ' . $self); exit;
        }
        $ext = strtolower(pathinfo((string)$f['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['xlsx', 'csv'], true)) { flash('Format berkas harus .xlsx atau .csv. File .xls lama: buka di Excel lalu "Simpan Sebagai" .xlsx.', 'red'); header('Location: ' . $self); exit; }
        if ($f['size'] > IMP_MAX_BYTES) { flash('Berkas lebih dari ' . (IMP_MAX_BYTES / 1048576) . ' MB.', 'red'); header('Location: ' . $self); exit; }
        try {
            $rows = $ext === 'csv' ? csv_read($f['tmp_name']) : xlsx_read($f['tmp_name'], 'Data');
        } catch (Throwable $e) {
            flash($e instanceof RuntimeException ? $e->getMessage() : 'Berkas tidak dapat dibaca.', 'red'); header('Location: ' . $self); exit;
        }
        $res = imp_prepare($key, $rows, $mode);
        if ($res['fatal']) { flash($res['fatal'], 'red'); header('Location: ' . $self); exit; }
        foreach ($res['items'] as $i => &$it) if ($i >= 300) $it['show'] = [];   // pratinjau hanya 300 baris pertama (hemat sesi)
        unset($it);
        $_SESSION['imp'] = ['tok' => bin2hex(random_bytes(8)), 'key' => $key, 'mode' => $mode, 'file' => mb_substr((string)$f['name'], 0, 150), 'at' => time(), 'uid' => (int)(user()['id'] ?? 0), 'res' => $res];
        header('Location: ' . $self . '&a=preview'); exit;
    }

    if ($do === 'commit') {
        $S = $_SESSION['imp'] ?? null;
        if (!$S || !hash_equals((string)$S['tok'], (string)($_POST['tok'] ?? '')) || $S['key'] !== $key || $S['uid'] !== (int)(user()['id'] ?? 0) || time() - (int)$S['at'] > 1800) {
            unset($_SESSION['imp']); flash('Pratinjau sudah kedaluwarsa atau tidak cocok. Unggah ulang berkasnya.', 'red'); header('Location: ' . $self); exit;
        }
        unset($_SESSION['imp']);   // sekali pakai: klik ganda / refresh tidak menyimpan dua kali
        @set_time_limit(300);
        $out = imp_commit($key, $S['res']['items'], $S['file']);
        $_SESSION['imp_done'] = ['key' => $key, 'out' => $out, 'file' => $S['file'], 'skip' => $S['res']['count']['skip'], 'err' => $S['res']['count']['error']];
        header('Location: ' . $self . '&a=done'); exit;
    }
    http_response_code(400); exit('Permintaan tidak dikenal.');
}

// ---------- tampilan
layout_top('Impor ' . $def['title'], $key);
$fl = flash();
if ($fl): ?><div class="alert <?= $fl[1] === 'ok' ? 'green' : 'red' ?>"><?= e($fl[0]) ?></div><?php endif;

$tone = ['new' => ['green', 'Baru'], 'update' => ['amber', 'Perbarui'], 'skip' => ['gray', 'Lewati'], 'error' => ['red', 'Error']];
?>
<div class="page-head">
  <div><p class="mono eyebrow"><?= e(strtoupper($M['group'])) ?></p><h1>Impor <?= e($def['title']) ?> dari Excel</h1>
    <p class="muted">Unggah banyak data sekaligus. Data diperiksa lebih dulu dan baru tersimpan setelah Anda mengonfirmasi.</p></div>
  <div class="head-acts"><a class="btn" href="<?= e($back) ?>"><?= icon('back', 15) ?> Kembali ke daftar</a></div>
</div>
<?php

// ============ HASIL
if ($act === 'done') {
    $D = $_SESSION['imp_done'] ?? null; unset($_SESSION['imp_done']);
    if (!$D || $D['key'] !== $key) { echo '<div class="alert amber-note">Tidak ada hasil impor untuk ditampilkan. <a href="' . e($self) . '">Impor lagi</a></div>'; layout_bottom(); exit; }
    $o = $D['out']; ?>
    <div class="card pad">
      <h3 style="margin-top:0">Impor selesai · <?= e($D['file']) ?></h3>
      <p><span class="badge b-green"><?= (int)$o['new'] ?> data baru</span> <span class="badge b-amber"><?= (int)$o['update'] ?> diperbarui</span>
        <span class="badge b-gray"><?= (int)$D['skip'] ?> dilewati</span> <span class="badge b-red"><?= (int)$D['err'] + count($o['failed']) ?> tidak diimpor</span></p>
      <?php if ($o['failed']): ?><div class="alert red" style="margin-top:12px"><b>Gagal saat menyimpan:</b><br><?php foreach ($o['failed'] as [$r, $m]): ?>Baris <?= (int)$r ?>: <?= e($m) ?><br><?php endforeach ?></div><?php endif ?>
      <?php if ($D['err']): ?><p class="muted">Baris ber-Error pada pratinjau tidak diimpor. Perbaiki di berkas Anda lalu impor ulang (baris yang sudah masuk akan dikenali sebagai data yang sudah ada).</p><?php endif ?>
      <p style="margin-bottom:0"><a class="btn primary" href="<?= e($back) ?>">Lihat daftar <?= e(mb_strtolower($def['title'])) ?></a> <a class="btn" href="<?= e($self) ?>">Impor lagi</a></p>
    </div>
    <?php layout_bottom(); exit;
}

// ============ PRATINJAU
if ($act === 'preview') {
    $S = $_SESSION['imp'] ?? null;
    if (!$S || $S['key'] !== $key || $S['uid'] !== (int)(user()['id'] ?? 0)) { echo '<div class="alert amber-note">Tidak ada berkas yang menunggu konfirmasi. <a href="' . e($self) . '">Unggah berkas</a></div>'; layout_bottom(); exit; }
    $res = $S['res']; $c = $res['count']; $importable = $c['new'] + $c['update']; $cols = $res['pcols'];
    ?>
    <div class="card pad">
      <h3 style="margin-top:0">Pratinjau · <?= e($S['file']) ?></h3>
      <p>
        <span class="badge b-green"><?= $c['new'] ?> baru</span>
        <span class="badge b-amber"><?= $c['update'] ?> diperbarui</span>
        <span class="badge b-gray"><?= $c['skip'] ?> dilewati</span>
        <span class="badge b-red"><?= $c['error'] ?> error</span>
        <span class="muted">· mode: <?= $S['mode'] === 'update' ? 'perbarui data yang sudah ada' : 'lewati data yang sudah ada' ?></span></p>
      <?php if ($c['error']): ?><div class="alert amber-note" style="margin-bottom:12px">Baris ber-<b>Error</b> tidak akan diimpor; baris lainnya tetap bisa diimpor. Anda juga bisa membatalkan, memperbaiki berkasnya, lalu mengunggah ulang.</div><?php endif ?>
      <form method="post" style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:14px">
        <input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="tok" value="<?= e($S['tok']) ?>">
        <?php if ($importable): ?><button class="btn primary" name="do" value="commit" onclick="var b=this;setTimeout(function(){b.disabled=true;b.textContent='Menyimpan…'},0)"><?= icon('check', 15) ?> Impor <?= $importable ?> baris</button>
        <?php else: ?><span class="muted" style="align-self:center">Tidak ada baris yang dapat diimpor.</span><?php endif ?>
        <button class="btn" name="do" value="cancel" formnovalidate>Batalkan</button>
      </form>
      <div class="tbl-wrap"><table class="tbl">
        <thead><tr><th>Baris</th><th>Hasil</th><?php foreach ($cols as $col): ?><th><?= e($col['label']) ?></th><?php endforeach ?><th>Catatan</th></tr></thead>
        <tbody>
        <?php foreach ($res['items'] as $i => $it): if ($i >= 300) break; [$cl, $lb] = $tone[$it['action']]; ?>
          <tr><td class="muted"><?= (int)$it['row'] ?></td><td><span class="badge b-<?= $cl ?>"><?= $lb ?></span></td>
            <?php foreach ($cols as $col): ?><td><?= e(mb_strimwidth((string)($it['show'][$col['k']] ?? ''), 0, 40, '…')) ?: '<span class="muted">—</span>' ?></td><?php endforeach ?>
            <td<?= $it['action'] === 'error' ? ' class="txt-red"' : '' ?>><?= implode('<br>', array_map('e', $it['msgs'])) ?></td></tr>
        <?php endforeach ?>
        </tbody></table></div>
      <?php if (count($res['items']) > 300): ?><p class="muted">Menampilkan 300 baris pertama dari <?= count($res['items']) ?>. Seluruh baris tetap diperiksa dan akan diimpor.</p><?php endif ?>
    </div>
    <?php layout_bottom(); exit;
}

// ============ FORM UNGGAH
?>
<div class="g2 wide-left" style="display:grid;grid-template-columns:minmax(0,1.3fr) minmax(0,1fr);gap:16px;align-items:start">
  <section class="card pad">
    <h3 style="margin-top:0">1. Unduh templat</h3>
    <p class="muted">Templat berisi judul kolom, daftar pilihan (dropdown) dari data aplikasi Anda, lembar Petunjuk, dan lembar Referensi. Berkas hasil <b>Ekspor</b> dari daftar yang sama juga dapat diunggah kembali (untuk memperbarui data secara massal).</p>
    <p><a class="btn" href="<?= e($self) ?>&a=template"><?= icon('download', 15) ?> Unduh Templat Excel</a></p>
    <h3 class="sub">2. Unggah berkas yang sudah diisi</h3>
    <form method="post" enctype="multipart/form-data">
      <input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="preview">
      <p><input type="file" name="file" accept=".xlsx,.csv" required></p>
      <fieldset style="border:1px solid var(--line);border-radius:8px;padding:10px 14px;margin:0 0 14px">
        <legend class="muted" style="font-size:12px;padding:0 6px">Bila data sudah ada (<?= e($def['unique']) ?> sama)</legend>
        <label style="display:flex;gap:8px;align-items:center;margin:4px 0"><input type="radio" name="mode" value="skip" checked> Lewati (data lama tidak diubah)</label>
        <label style="display:flex;gap:8px;align-items:center;margin:4px 0"><input type="radio" name="mode" value="update"> Perbarui dengan isi berkas (sel kosong tidak menimpa data lama)</label>
      </fieldset>
      <button class="btn primary"><?= icon('search', 15) ?> Periksa &amp; Pratinjau</button>
    </form>
    <?php if (!xlsx_available()): ?><div class="alert amber-note" style="margin-top:14px">Ekstensi PHP <code>zip</code> belum aktif di server ini: hanya berkas <b>CSV</b> yang dapat diunggah, dan templat Excel tidak dapat dibuat. Minta pengelola hosting mengaktifkan <code>zip</code>.</div><?php endif ?>
  </section>
  <section class="card pad">
    <h3 style="margin-top:0">Aturan singkat</h3>
    <ul style="margin:0;padding-left:18px;line-height:1.7;font-size:13px">
      <?php foreach ($def['cols'] as $col): ?><li><b><?= e($col['label']) ?></b><?= !empty($col['req']) ? ' <span class="badge b-red">wajib</span>' : '' ?></li><?php endforeach ?>
    </ul>
    <ul class="muted" style="margin:10px 0 0;padding-left:18px;font-size:12.5px;line-height:1.6"><?php foreach ($def['help'] as $line): ?><li><?= e($line) ?></li><?php endforeach ?></ul>
    <p class="muted" style="font-size:12.5px;margin-bottom:0">
      Maksimal <?= IMP_MAX_ROWS ?> baris per berkas · .xlsx atau .csv · setiap baris yang diimpor tercatat di Jejak Audit.</p>
  </section>
</div>
<?php layout_bottom();
