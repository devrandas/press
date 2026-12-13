<?php
// Cadangan database & uji pemulihan (khusus admin). Penjadwalan lewat cron_backup.php; halaman ini untuk memantau, membuat cadangan manual, dan menguji.
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/cadangan.php';
require_login();
menu_require('cadangan');
if ((user()['role'] ?? '') !== 'admin') { http_response_code(403); exit('Akses ditolak: hanya admin.'); }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $do = (string)($_POST['do'] ?? '');
    if ($do === 'backup') { $r = bk_run(); flash($r['ok'] ? 'Cadangan dibuat: ' . $r['file'] . ' (' . round($r['bytes'] / 1048576, 2) . ' MB).' : 'Cadangan gagal: ' . $r['error'], $r['ok'] ? 'ok' : 'red'); }
    if ($do === 'test') { $r = bk_test((string)($_POST['file'] ?? '')); flash('Uji pemulihan: ' . ['ok' => 'BERHASIL', 'partial' => 'SEBAGIAN', 'fail' => 'GAGAL'][$r['status']] . '. Rincian di tabel.', $r['status'] === 'ok' ? 'ok' : 'red'); }
    header('Location: cadangan.php'); exit;
}
$dirErr = bk_ensure_dir(); $list = $dirErr ? [] : bk_list();
$latest = $list[0] ?? null; $age = $latest ? (time() - $latest['mtime']) : null;
$lastOkTest = null; foreach ($list as $b) if (($b['test']['status'] ?? '') === 'ok') { $lastOkTest = $b; break; }
$AC = ['ok' => ['Berhasil', 'green'], 'partial' => ['Sebagian', 'amber'], 'fail' => ['Gagal', 'red']];
layout_top('Cadangan Database', 'cadangan');
?>
<style>.bk-k{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:12px;margin-bottom:16px}.bk-k div{background:var(--card);border:1px solid var(--line);border-radius:10px;padding:12px 14px}.bk-k b{display:block;font-size:18px}.bk-k span{font-size:12px;color:var(--mut)}.bk-st{margin:4px 0 0;padding-left:18px;font-size:12px}.bk-code{background:var(--raised);border-radius:8px;padding:10px 12px;font:12px var(--m,monospace);white-space:pre-wrap;overflow-x:auto}</style>
<div class="page-head"><div><p class="mono eyebrow">OPERASIONAL</p><h1>Cadangan Database</h1>
<p class="muted">Cadangan terjadwal dan uji pemulihan. Uji memulihkan cadangan ke database sementara, mencocokkan jumlah baris, lalu memverifikasi rantai hash Jejak Audit pada hasil pemulihan.</p></div>
<div class="head-acts"><form method="post" onsubmit="return confirm('Buat cadangan sekarang? Pada database besar ini dapat memakan waktu.')"><input type="hidden" name="_csrf" value="<?= csrf() ?>"><button class="btn primary" name="do" value="backup">Buat cadangan sekarang</button></form></div></div>
<?php if ($dirErr): ?><div class="alert"><?= e($dirErr) ?></div><?php endif ?>
<div class="bk-k">
  <div><b><?= $latest ? e(date('d-m-Y H:i', $latest['mtime'])) : 'Belum ada' ?></b><span>Cadangan terakhir<?= $age !== null && $age > 129600 ? ' · LEBIH DARI 36 JAM, periksa cron' : '' ?></span></div>
  <div><b><?= $lastOkTest ? e($lastOkTest['test']['at']) : 'Belum pernah' ?></b><span>Uji pemulihan berhasil terakhir</span></div>
  <div><b><?= count($list) ?> / <?= bk_keep() ?></b><span>Berkas tersimpan / batas simpan</span></div>
  <div><b style="font-size:13px;word-break:break-all"><?= e(bk_dir()) ?></b><span>Folder cadangan (BACKUP_DIR)</span></div>
</div>
<?php if ($list && !$lastOkTest): ?><div class="alert amber-note">Belum ada uji pemulihan yang berhasil. Cadangan yang belum pernah diuji belum terbukti dapat dipulihkan.</div><?php endif ?>

<section class="card pad"><h3>Berkas cadangan</h3>
<div class="tbl-wrap"><table class="tbl"><thead><tr><th>Berkas</th><th>Dibuat</th><th class="r">Ukuran</th><th class="r">Baris</th><th>Rantai audit (ujung)</th><th>Uji pemulihan</th><th></th></tr></thead><tbody>
<?php foreach ($list as $b): $m = $b['man']; $t = $b['test']; ?><tr>
  <td><?= e($b['file']) ?></td><td><?= e(date('d-m-Y H:i', $b['mtime'])) ?></td><td class="r"><?= e(number_format($b['size'] / 1048576, 2, ',', '.')) ?> MB</td>
  <td class="r"><?= $m ? number_format((int)$m['rows'], 0, ',', '.') : '—' ?></td><td><?= $m ? '#' . (int)$m['audit']['last_id'] : '—' ?></td>
  <td><?php if ($t): [$l, $c] = $AC[$t['status']] ?? ['?', 'gray']; ?><span class="badge b-<?= $c ?>"><?= e($l) ?></span> <small class="muted"><?= e($t['at']) ?></small>
      <ul class="bk-st"><?php foreach ($t['steps'] as $s): ?><li><?= $s['ok'] ? '✓' : '✗' ?> <b><?= e($s['step']) ?></b>: <?= e($s['msg']) ?></li><?php endforeach ?></ul>
      <?php else: ?><span class="badge b-gray">Belum diuji</span><?php endif ?></td>
  <td class="r"><form method="post" onsubmit="return confirm('Jalankan uji pemulihan? Membuat database sementara lalu menghapusnya; dapat memakan waktu.')"><input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="file" value="<?= e($b['file']) ?>"><button class="btn" name="do" value="test">Uji pemulihan</button></form></td>
</tr><?php endforeach ?><?php if (!$list): ?><tr><td colspan="7" class="muted">Belum ada cadangan.</td></tr><?php endif ?></tbody></table></div></section>

<section class="card pad" style="margin-top:14px"><h3>Penjadwalan &amp; hal yang wajib diperhatikan</h3>
<p class="muted">Tambahkan ke crontab server (sesuaikan path):</p>
<div class="bk-code">15 1 * * *  php /path/qhses/cron_backup.php --quiet &gt;&gt; /var/log/qhses-backup.log 2&gt;&amp;1
45 2 * * 0  php /path/qhses/cron_backup.php --test-only --quiet &gt;&gt; /var/log/qhses-backup.log 2&gt;&amp;1</div>
<ul>
<li><b>APP_KEY (.env) wajib disimpan terpisah dan aman.</b> Sidik rantai audit memakai APP_KEY; cadangan tanpa APP_KEY yang sama tidak lolos verifikasi rantai. APP_KEY sengaja tidak ada di dalam cadangan.</li>
<li><b>Folder uploads/</b> (foto, berkas dokumen, SDS, dst.) tidak termasuk cadangan database. Salin terpisah, mis. <code>rsync -a uploads/ tujuan/uploads/</code>.</li>
<li><b>Salin keluar server.</b> Cadangan di server yang sama ikut hilang bersama server. Cadangan berisi data pribadi: jaga izin folder dan jangan simpan di dalam web root.</li>
<li><b>Uji pemulihan</b> butuh hak <code>CREATE DATABASE</code> pada akun DB, atau sediakan database kosong lewat <code>BACKUP_TEST_DB</code> di .env (namanya harus mengandung test / restore / scratch / uji; seluruh tabelnya dihapus tiap uji).</li>
<li>Pemulihan nyata: <code>gunzip -c qhses_XXXX.sql.gz | mysql nama_database</code>, pasang APP_KEY lama, lalu buka Jejak Audit untuk memastikan rantai utuh.</li>
</ul></section>
<?php layout_bottom();
