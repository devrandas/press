<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/hooks.php';
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/laporan.php';
require_login();
menu_require('management_reviews');   // Akses Menu User
if (!sasaran_ready()) { http_response_code(500); exit('Tabel modul Tinjauan Manajemen belum ada. Jalankan migrate_sasaran.sql.'); }

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$self = 'tinjauan_view.php?id=' . $id;
$fetch = function () use ($id) {
    $s = db()->prepare('SELECT m.*, e.name AS chair_name FROM management_reviews m LEFT JOIN employees e ON e.id = m.chair_id AND e.deleted_at IS NULL WHERE m.id = ? AND m.deleted_at IS NULL');
    $s->execute([$id]);
    return $s->fetch() ?: null;
};
$rev = $fetch();
if (!$rev) { http_response_code(404); exit('Tinjauan tidak ditemukan.'); }

// ---------- POST: alur status, pengesahan, keputusan
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $do = (string)($_POST['do'] ?? '');
    switch ($do) {
        case 'finish':   $res = tm_finish($id); break;
        case 'refresh':  $res = tm_refresh($id); break;
        case 'unfinish': $res = tm_unfinish($id); break;
        case 'approve':  $res = tm_approve($id, ['password' => (string)($_POST['sign_password'] ?? ''), 'totp' => (string)($_POST['sign_totp'] ?? ''), 'note' => (string)($_POST['note'] ?? '')]); break;
        case 'reopen':   $res = tm_reopen($id, (string)($_POST['reason'] ?? '')); break;
        case 'add_action': $res = tm_add_action($id, $_POST); break;
        case 'set_action': $res = tm_set_action((int)($_POST['action_id'] ?? 0), $_POST); break;
        default: $res = [false, 'Aksi tidak dikenal.'];
    }
    unset($_SESSION['_sasaran_dash']);
    flash($res[1], $res[0] ? 'ok' : 'red');
    header('Location: ' . $self . ($do === 'add_action' || $do === 'set_action' ? '#keputusan' : '')); exit;
}

$actions = tm_actions($id);
$pkg = tm_package_for($rev);
$integrity = tm_integrity($rev);
$canW = can_write(); $st = $rev['status'];
$check = tm_inputs_checklist($rev, $pkg, $actions);
$ready = count(array_filter($check, fn($c) => $c[1]));
$problems = $st === 'Direncanakan' ? tm_finish_problems($rev) : [];
$totp = !empty($_SESSION['sec']['totp']);
$steps = ['Direncanakan', 'Dilaksanakan', 'Disahkan']; $cur = array_search($st, $steps, true);
$sc = $pkg['scorecard']['summary'] ?? null;

layout_top('Tinjauan ' . $rev['code'], 'management_reviews');
$fl = flash();
if ($fl): ?><div class="alert <?= $fl[1] === 'ok' ? 'green' : 'red' ?>"><?= e($fl[0]) ?></div><?php endif ?>
<div class="page-head">
  <div><p class="mono eyebrow"><?= e($rev['code']) ?> · TINJAUAN MANAJEMEN <?= (int)$rev['review_year'] ?></p><h1><?= e($rev['title']) ?></h1>
    <p class="muted">Periode <?= e(fdate($rev['period_start'])) ?> – <?= e(fdate($rev['period_end'])) ?><?= $rev['review_date'] ? ' · tinjauan ' . e(fdate($rev['review_date'])) : '' ?><?= $rev['chair_name'] ? ' · dipimpin ' . e($rev['chair_name']) : '' ?></p></div>
  <div class="head-acts">
    <a class="btn" href="module.php?m=management_reviews"><?= icon('back', 15) ?> Daftar</a>
    <?php if ($canW && $st !== 'Disahkan'): ?><a class="btn" href="module.php?m=management_reviews&a=edit&id=<?= $id ?>"><?= icon('edit', 15) ?> Ubah Data &amp; Masukan</a><?php endif ?>
    <a class="btn" href="laporan_direksi_pdf.php?review=<?= $id ?>"><?= icon('download', 15) ?> PDF</a>
    <a class="btn primary" href="laporan_direksi.php?review=<?= $id ?>"><?= icon('file', 15) ?> Laporan Direksi</a>
  </div>
</div>
<?php if ($integrity): ?><div class="alert red"><b>Integritas gagal.</b> <?= e($integrity) ?></div><?php endif ?>

<div class="card pad">
  <div class="tm-steps"><?php foreach ($steps as $i => $s): ?><div class="tm-step <?= $i < $cur ? 'done' : ($i === $cur ? 'now' : '') ?>"><i><?= $i < $cur ? '✓' : $i + 1 ?></i><span><?= e($s) ?></span></div><?php endforeach ?></div>
  <dl class="dl" style="margin-top:14px">
    <div><dt>Data bahan</dt><dd><?= !empty($pkg['frozen']) ? 'Dibekukan (snapshot) per ' . e(fdate(substr((string)$rev['snapshot_at'], 0, 10)) . ' ' . substr((string)$rev['snapshot_at'], 11, 5)) : 'Pratinjau: dihitung langsung dari data terkini, dibekukan saat ditandai Dilaksanakan' ?></dd></div>
    <?php if ($rev['finished_by']): ?><div><dt>Dilaksanakan</dt><dd><?= e($rev['finished_by']) ?><small><?= e(fdate(substr((string)$rev['finished_at'], 0, 10))) ?></small></dd></div><?php endif ?>
    <?php if ($st === 'Disahkan'): ?><div><dt>Disahkan</dt><dd><?= e($rev['approved_by']) ?><small><?= e(fdate(substr((string)$rev['approved_at'], 0, 10)) . ' ' . substr((string)$rev['approved_at'], 11, 5)) ?> WIB · kode verifikasi <span class="mono"><?= e(tm_verify_code($rev['content_hash'])) ?></span><?= $rev['approval_note'] ? ' · ' . e($rev['approval_note']) : '' ?></small></dd></div><?php endif ?>
  </dl>
</div>

<div class="g2 wide-left" style="margin-top:16px">
  <section class="card pad"><p class="mono eyebrow">BAHAN TINJAUAN</p><h3>Kelengkapan masukan <span class="badge b-<?= $ready === count($check) ? 'green' : 'amber' ?>"><?= $ready ?>/<?= count($check) ?></span></h3>
    <ul class="tm-check"><?php foreach ($check as [$l, $ok, $note]): ?><li class="<?= $ok ? 'ok' : 'no' ?>"><i><?= $ok ? '✓' : '○' ?></i><span><b><?= e($l) ?></b><small><?= e($note) ?></small></span></li><?php endforeach ?></ul>
    <?php if ($sc): ?><p class="muted" style="margin:10px 0 0">Sasaran HSE <?= (int)$rev['review_year'] ?>: <b><?= $sc['total'] ?></b> sasaran, skor <b><?= $sc['score'] === null ? '—' : $sc['score'] . '%' ?></b> · <a class="lnk" href="sasaran_capaian.php?y=<?= (int)$rev['review_year'] ?>">Papan Capaian</a></p><?php endif ?></section>
  <section class="card pad"><p class="mono eyebrow">PERLU PERHATIAN</p><h3>Dari data periode ini</h3>
    <?php if (empty($pkg['attention'])): ?><p class="muted">Tidak ada hal mendesak yang terdeteksi.</p><?php endif ?>
    <ul class="rp-att"><?php foreach (array_slice($pkg['attention'] ?? [], 0, 8) as $a): ?><li class="<?= e($a['lvl']) ?>"><?= e($a['text']) ?></li><?php endforeach ?></ul></section>
</div>

<section class="card pad" id="keputusan" style="margin-top:16px"><p class="mono eyebrow">KELUARAN TINJAUAN</p><h3>Keputusan &amp; tindak lanjut <span class="badge b-gray"><?= count($actions) ?></span></h3>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Kode</th><th>Keputusan</th><th>Kategori</th><th>PIC</th><th>Target</th><th>Status</th><?php if ($canW): ?><th class="r">Perbarui</th><?php endif ?></tr></thead><tbody>
  <?php if (!$actions): ?><tr><td colspan="7" class="empty">Belum ada keputusan. Catat keputusan yang dihasilkan rapat.</td></tr><?php endif ?>
  <?php foreach ($actions as $a): ?><tr><td class="mono"><?= e($a['code']) ?></td><td><?= e($a['decision']) ?><?php if ($a['capa_code']): ?><small class="muted">CAPA <?= e($a['capa_code']) ?></small><?php endif ?></td><td><?= e($a['category']) ?></td><td><?= e($a['pic_name'] ?: '—') ?></td><td><?= e(fdate($a['due_date'])) ?></td><td><?= badge($a['status']) ?></td>
    <?php if ($canW): ?><td class="r"><form method="post" class="tm-inline"><input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="set_action"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action_id" value="<?= (int)$a['id'] ?>">
      <select name="status"><?php foreach (['Open', 'Progress', 'Selesai', 'Dibatalkan'] as $o): ?><option<?= $a['status'] === $o || ($o === 'Open' && $a['status'] === 'Terlambat') ? ' selected' : '' ?>><?= $o ?></option><?php endforeach ?></select>
      <input type="date" name="completed_date" value="<?= e($a['completed_date']) ?>" title="Tanggal selesai (bila Selesai)"><button class="btn">Simpan</button></form></td><?php endif ?></tr><?php endforeach ?></tbody></table></div>
  <?php if ($canW && $st !== 'Disahkan'): ?>
  <form method="post" class="appr-form" style="margin-top:14px"><input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="add_action"><input type="hidden" name="id" value="<?= $id ?>">
    <div class="appr-fields">
      <label class="grow"><span>Keputusan / tindak lanjut baru</span><textarea name="decision" rows="2" required placeholder="Mis. Tambah anggaran APD kerja di ketinggian Rp… dan selesaikan pada Q1"></textarea></label>
      <label><span>Kategori</span><select name="category"><?php foreach (TM_ACTION_CATS as $c): ?><option><?= e($c) ?></option><?php endforeach ?></select></label>
      <label><span>PIC</span><select name="pic_id"><option value="">— pilih —</option><?php foreach (ref_options_simple('employees') as $r): ?><option value="<?= (int)$r['id'] ?>"><?= e($r['l']) ?></option><?php endforeach ?></select></label>
      <label><span>Target selesai</span><input type="date" name="due_date"></label>
    </div><button class="btn primary"><?= icon('plus', 15) ?> Catat keputusan</button></form>
  <?php elseif ($st === 'Disahkan'): ?><p class="muted" style="margin:10px 0 0">Tinjauan sudah disahkan: keputusan tidak dapat ditambah, tetapi status dan tanggal selesai tetap dapat diperbarui.</p><?php endif ?>
</section>

<?php if ($canW || tm_can_approve()): ?>
<section class="card pad" style="margin-top:16px"><p class="mono eyebrow">ALUR</p><h3>Tindakan</h3>
  <?php if ($st === 'Direncanakan'): ?>
    <p class="muted">Setelah rapat selesai dan notulen (peserta, kesimpulan, keputusan) terisi, tandai <b>Dilaksanakan</b>. Data bahan tinjauan akan dibekukan agar laporan tetap sama walau data modul berubah.</p>
    <?php if ($problems): ?><div class="alert amber-note" style="margin-bottom:12px">Belum dapat ditandai dilaksanakan: <?= e(implode('; ', $problems)) ?>.</div><?php endif ?>
    <?php if ($canW): ?><form method="post" onsubmit="return confirm('Tandai tinjauan ini Dilaksanakan? Data bahan tinjauan akan dibekukan.')"><input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="finish"><input type="hidden" name="id" value="<?= $id ?>"><button class="btn primary"<?= $problems ? ' disabled' : '' ?>><?= icon('check', 15) ?> Tandai Dilaksanakan &amp; bekukan data</button></form><?php endif ?>
  <?php elseif ($st === 'Dilaksanakan'): ?>
    <div class="head-acts" style="justify-content:flex-start;margin-bottom:14px">
    <?php if ($canW): ?>
      <form method="post" onsubmit="return confirm('Ambil ulang data bahan tinjauan dari data terkini?')"><input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="refresh"><input type="hidden" name="id" value="<?= $id ?>"><button class="btn"><?= icon('history', 15) ?> Perbarui snapshot data</button></form>
      <form method="post" onsubmit="return confirm('Kembalikan ke Direncanakan? Snapshot akan dibuang.')"><input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="unfinish"><input type="hidden" name="id" value="<?= $id ?>"><button class="btn">Kembalikan ke Direncanakan</button></form>
    <?php endif ?></div>
    <?php if (tm_can_approve()): ?>
    <form method="post" class="appr-form"><input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="approve"><input type="hidden" name="id" value="<?= $id ?>">
      <p class="muted" style="margin:0 0 10px">Pengesahan oleh Direksi / Manajemen Puncak mengunci isi tinjauan dan keputusan. Perlu konfirmasi password<?= $totp ? ' dan kode 2FA' : '' ?>.<?= tm_allow_self_approve() ? '' : ' Pengesah harus pengguna lain dari yang menandai Dilaksanakan.' ?></p>
      <div class="appr-fields"><label><span>Password Anda</span><input type="password" name="sign_password" autocomplete="current-password"></label>
        <?php if ($totp): ?><label><span>Kode 2FA (6 digit)</span><input type="text" name="sign_totp" inputmode="numeric" maxlength="7" autocomplete="one-time-code"></label><?php endif ?>
        <label class="grow"><span>Catatan pengesahan (opsional)</span><input type="text" name="note" maxlength="500"></label></div>
      <button class="btn primary"><?= icon('shieldcheck', 15) ?> Sahkan tinjauan manajemen</button></form>
    <?php else: ?><p class="muted">Menunggu pengesahan Admin / HSE Manager.</p><?php endif ?>
  <?php else: ?>
    <p class="muted">Tinjauan disahkan dan terkunci.</p>
    <?php if (($_SESSION['user']['role'] ?? '') === 'admin'): ?>
    <form method="post" class="appr-form" onsubmit="return confirm('Buka kembali pengesahan? Kode verifikasi lama menjadi tidak berlaku.')"><input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="reopen"><input type="hidden" name="id" value="<?= $id ?>">
      <div class="appr-fields"><label class="grow"><span>Alasan membuka kembali (wajib, tercatat di jejak audit)</span><input type="text" name="reason" maxlength="300" required></label></div><button class="btn">Buka kembali pengesahan</button></form>
    <?php endif ?>
  <?php endif ?>
</section>
<?php endif ?>
<?php layout_bottom();

/** Daftar karyawan aktif untuk pilihan PIC */
function ref_options_simple(string $table): array
{
    $expr = cfg()['refs'][$table];
    return db()->query("SELECT r.id, $expr AS l FROM `$table` r WHERE r.deleted_at IS NULL " . ($table === 'employees' ? "AND r.status <> 'Nonaktif' " : '') . 'ORDER BY l')->fetchAll();
}
