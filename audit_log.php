<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';
require_login();
if (!can_delete()) { http_response_code(403); exit('Akses ditolak'); }   // admin & HSE manager
$pdo = db();
const AUDIT_PER_PAGE = 25;

// ---------- filter
$from = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET['from'] ?? '')) ? $_GET['from'] : '';
$to   = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET['to'] ?? '')) ? $_GET['to'] : '';
$fu   = (int)($_GET['u'] ?? 0);
$fa   = isset(AUDIT_ACTIONS[$_GET['a'] ?? '']) ? $_GET['a'] : '';
$fe   = preg_match('/^[a-z_]{1,60}$/', (string)($_GET['e'] ?? '')) ? $_GET['e'] : '';
$rid  = (int)($_GET['rid'] ?? 0);
$q    = trim((string)($_GET['q'] ?? ''));
$w = []; $p = [];
if ($from !== '') { $w[] = 'created_at >= ?'; $p[] = $from . ' 00:00:00'; }
if ($to !== '')   { $w[] = 'created_at <= ?'; $p[] = $to . ' 23:59:59'; }
if ($fu)          { $w[] = 'user_id = ?'; $p[] = $fu; }
if ($fa !== '')   { $w[] = 'action = ?'; $p[] = $fa; }
if ($fe !== '')   { $w[] = 'entity = ?'; $p[] = $fe; }
if ($rid && $fe !== '') { $w[] = 'record_id = ?'; $p[] = $rid; }
if ($q !== '')    { $w[] = '(summary LIKE ? OR record_code LIKE ? OR user_name LIKE ? OR changes LIKE ?)'; array_push($p, "%$q%", "%$q%", "%$q%", "%$q%"); }
$where = $w ? 'WHERE ' . implode(' AND ', $w) : '';

function audit_changes_text(?string $json): string {
    $c = json_decode((string)$json, true); if (!is_array($c)) return '';
    $o = [];
    foreach ($c as $x) {
        $l = (string)($x['label'] ?? '');
        $old = $x['old'] ?? null; $new = $x['new'] ?? null;
        $o[] = $l . ': ' . (array_key_exists('old', $x) ? (($old ?? '—') . ' → ' . ($new ?? '—')) : ($new ?? '—'));
    }
    return implode('; ', $o);
}

// ---------- ekspor CSV
if (($_GET['export'] ?? '') === 'csv') {
    $st = $pdo->prepare("SELECT * FROM audit_log $where ORDER BY id DESC LIMIT 100000"); $st->execute($p);
    audit_log('export', 'audit_log', null, null, 'Ekspor jejak audit ke CSV');
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="jejak-audit-' . date('Ymd-His') . '.csv"');
    $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF");
    fputcsv($o, ['Waktu', 'Pengguna', 'Peran', 'IP', 'Aksi', 'Modul', 'ID Data', 'Kode / Nama Data', 'Ringkasan', 'Perubahan', 'ID Baris', 'Sidik Sebelumnya', 'Sidik Baris']);
    foreach ($st as $r) {
        $cell = fn($v) => preg_match('/^[=+\-@\t\r]/', (string)$v) ? "'" . $v : $v;   // cegah formula injection di Excel
        fputcsv($o, array_map($cell, [$r['created_at'], $r['user_name'], $r['user_role'], $r['ip'], AUDIT_ACTIONS[$r['action']] ?? $r['action'],
            audit_entity_title($r['entity']), $r['record_id'], $r['record_code'], $r['summary'], audit_changes_text($r['changes']), $r['id'], $r['prev_hash'] ?? '', $r['row_hash'] ?? '']));
    }
    fclose($o); exit;
}

// ---------- verifikasi rantai sidik (hanya-baca; hanya dijalankan saat tombol ditekan)
$ver = (($_GET['verify'] ?? '') === '1') ? audit_verify() : null;
if ($ver) audit_log('view', 'audit_log', null, null, 'Verifikasi integritas jejak audit: ' . ($ver['ok'] ? 'utuh' : 'RUSAK (baris #' . ($ver['break']['id'] ?? '?') . ')'));
$headRow = null; try { $headRow = $pdo->query('SELECT last_id, last_hash FROM audit_chain_head WHERE id = 1')->fetch() ?: null; } catch (Throwable $e) {}

// ---------- data
$cnt = $pdo->prepare("SELECT COUNT(*) FROM audit_log $where"); $cnt->execute($p); $total = (int)$cnt->fetchColumn();
$pages = max(1, (int)ceil($total / AUDIT_PER_PAGE)); $page = min($pages, max(1, (int)($_GET['p'] ?? 1)));
$st = $pdo->prepare("SELECT * FROM audit_log $where ORDER BY id DESC LIMIT " . AUDIT_PER_PAGE . ' OFFSET ' . (($page - 1) * AUDIT_PER_PAGE)); $st->execute($p);
$rows = $st->fetchAll();
$users = $pdo->query('SELECT user_id, MAX(user_name) n FROM audit_log WHERE user_id IS NOT NULL GROUP BY user_id ORDER BY n')->fetchAll();
$ents = $pdo->query('SELECT DISTINCT entity FROM audit_log ORDER BY entity')->fetchAll(PDO::FETCH_COLUMN);
$qs = function (array $o = []) use ($from, $to, $fu, $fa, $fe, $rid, $q) {
    return http_build_query(array_filter(array_merge(['from' => $from, 'to' => $to, 'u' => $fu ?: '', 'a' => $fa, 'e' => $fe, 'rid' => $rid ?: '', 'q' => $q], $o), fn($v) => $v !== '' && $v !== null));
};
layout_top('Jejak Audit', 'audit_log');
?>
<div class="page-head"><div><p class="mono eyebrow">PENGATURAN · KEPATUHAN</p><h1>Jejak Audit</h1>
  <p class="muted">Catatan siapa menambah, mengubah, menghapus, memulihkan, dan menyetujui data, beserta waktu dan alamat IP. Log hanya bisa bertambah dan berantai sidik: perubahan langsung di database terdeteksi lewat verifikasi.</p></div>
  <div class="head-acts"><a class="btn" href="audit_log.php?<?= e($qs(['export' => 'csv'])) ?>"><?= icon('download', 15) ?> Ekspor CSV</a></div></div>
<div class="card" style="margin-bottom:14px"><div style="display:flex;gap:14px;align-items:center;flex-wrap:wrap;justify-content:space-between">
  <div><b>Integritas rantai sidik</b>
    <p class="muted" style="margin:4px 0 0">Tiap catatan memuat sidik HMAC (kunci <code>APP_KEY</code>) yang menyambung ke catatan sebelumnya. Mengubah, menyisipkan, atau menghapus catatan lewat database memutus rantai.<?php if (!audit_chain_keyed()): ?> <b class="txt-orange">APP_KEY belum diisi: sidik tidak berkunci sehingga bisa dihitung ulang oleh pihak yang mengakses database. Isi APP_KEY di .env.</b><?php endif ?></p>
    <?php if ($headRow && $headRow['last_hash']): ?><p class="muted mono" style="margin:4px 0 0;font-size:12px">Ujung rantai: #<?= (int)$headRow['last_id'] ?> · <?= e(substr((string)$headRow['last_hash'], 0, 16)) ?>…</p><?php endif ?></div>
  <a class="btn" href="audit_log.php?verify=1">Verifikasi sekarang</a></div>
  <?php if ($ver): ?>
    <?php if ($ver['ok']): ?><div class="alert green" style="margin-top:10px">Rantai utuh: <?= number_format($ver['rows'], 0, ',', '.') ?> catatan berantai terverifikasi<?= $ver['legacy'] ? ', ' . number_format($ver['legacy'], 0, ',', '.') . ' catatan lama (sebelum fitur ini) tidak bersidik' : '' ?>.</div>
    <?php else: ?><div class="alert red" style="margin-top:10px"><b>RANTAI RUSAK.</b> <?= e($ver['break']['reason'] ?? '') ?>. Catatan pertama yang bermasalah: <b>#<?= (int)($ver['break']['id'] ?? 0) ?></b>. Catatan sejak titik itu tidak dapat dipercaya; bandingkan dengan cadangan database dan titik jangkar harian (cron_audit_verify.php).</div><?php endif ?>
  <?php endif ?></div>
<div class="card">
  <form class="toolbar aud-filter" method="get">
    <label>Dari <input type="date" name="from" value="<?= e($from) ?>"></label>
    <label>Sampai <input type="date" name="to" value="<?= e($to) ?>"></label>
    <select name="u"><option value="">Semua pengguna</option><?php foreach ($users as $u): ?><option value="<?= (int)$u['user_id'] ?>"<?= $fu === (int)$u['user_id'] ? ' selected' : '' ?>><?= e($u['n']) ?></option><?php endforeach ?></select>
    <select name="a"><option value="">Semua aksi</option><?php foreach (AUDIT_ACTIONS as $k => $l): ?><option value="<?= e($k) ?>"<?= $fa === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach ?></select>
    <select name="e"><option value="">Semua modul</option><?php foreach ($ents as $en): ?><option value="<?= e($en) ?>"<?= $fe === $en ? ' selected' : '' ?>><?= e(audit_entity_title($en)) ?></option><?php endforeach ?></select>
    <div class="search"><?= icon('search', 16) ?><input type="search" name="q" value="<?= e($q) ?>" placeholder="Cari kode, ringkasan, nama…"></div>
    <?php if ($rid): ?><input type="hidden" name="rid" value="<?= $rid ?>"><?php endif ?>
    <button class="btn">Terapkan</button><span class="muted"><?= number_format($total, 0, ',', '.') ?> catatan</span>
  </form>
  <div class="tbl-wrap"><table class="tbl">
    <thead><tr><th>Waktu</th><th>Pengguna</th><th>Aksi</th><th>Data</th><th>Rincian</th></tr></thead><tbody>
    <?php if (!$rows): ?><tr><td colspan="5" class="empty">Belum ada catatan yang cocok.</td></tr><?php endif ?>
    <?php foreach ($rows as $r): $ch = json_decode((string)$r['changes'], true); ?>
      <tr>
        <td class="mono" style="white-space:nowrap"><?= e(fdate($r['created_at'])) ?><br><small class="muted"><?= e(date('H:i:s', strtotime($r['created_at']))) ?></small></td>
        <td><b><?= e($r['user_name']) ?></b><br><small class="muted"><?= e(trim(($r['user_role'] ?? '') . ' · ' . ($r['ip'] ?? ''), ' ·')) ?></small></td>
        <td><span class="badge b-<?= e(AUDIT_ACTION_TONE[$r['action']] ?? 'gray') ?>"><?= e(AUDIT_ACTIONS[$r['action']] ?? $r['action']) ?></span></td>
        <td><?= e(audit_entity_title($r['entity'])) ?><br>
          <?php if ($r['record_id']): ?><a class="mono code" href="audit_log.php?e=<?= e($r['entity']) ?>&rid=<?= (int)$r['record_id'] ?>" title="Lihat seluruh riwayat data ini"><?= e($r['record_code'] ?: '#' . $r['record_id']) ?></a>
          <?php else: ?><small class="muted"><?= e((string)$r['record_code']) ?></small><?php endif ?></td>
        <td><?= e((string)$r['summary']) ?>
          <?php if (is_array($ch) && $ch): ?><details class="aud-chg"><summary>Lihat perubahan (<?= count($ch) ?>)</summary><ul>
            <?php foreach ($ch as $x): ?><li><b><?= e($x['label'] ?? '') ?></b>:
              <?php if (array_key_exists('old', $x)): ?><span class="aud-old"><?= e($x['old'] ?? '—') ?></span> → <?php endif ?><span class="aud-new"><?= e($x['new'] ?? '—') ?></span></li><?php endforeach ?>
          </ul></details><?php endif ?></td>
      </tr>
    <?php endforeach ?></tbody></table></div>
  <?php if ($pages > 1): ?><div class="pager"><?php for ($i = 1; $i <= $pages; $i++): if ($i > 1 && $i < $pages && abs($i - $page) > 3) { if (abs($i - $page) === 4) echo '<span class="muted">…</span>'; continue; } ?>
    <a class="<?= $i === $page ? 'on' : '' ?>" href="audit_log.php?<?= e($qs(['p' => $i])) ?>"><?= $i ?></a><?php endfor ?></div><?php endif ?>
</div>
<?php layout_bottom();
