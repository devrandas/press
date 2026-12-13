<?php
// Pencarian global: satu kata kunci dicari di semua modul yang boleh dibuka akun ini (kode, judul, nama, status, tanggal, label referensi).
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/pencarian.php';
require_login();

$q = trim((string)($_GET['q'] ?? ''));
$cfg = cfg(); $pdo = db();
$minLen = 2; $perMod = 5;
$results = []; $skipped = 0; $totalHits = 0;

if (mb_strlen($q) >= $minLen) {
    // Judul menu per grup supaya hasil diurutkan seperti sidebar
    $order = [];
    foreach ($cfg['menu'] as $g) foreach ($g['items'] as $it) if (($it['type'] ?? '') === 'module') $order[$it['key']] = $g['label'];
    foreach ($cfg['modules'] as $key => $M) {
        if (!isset($order[$key])) continue;                                     // modul yang tidak ada di menu tidak dicari
        if (!empty($M['admin_only'])) continue;                                 // Pengguna & sejenisnya
        if (in_array($M['table'], ['users'], true) || in_array($key, pdp_medical_modules(), true)) continue;   // data medis (UU PDP) hanya lewat modulnya, yang mencatat akses
        if (!menu_can($key)) continue;                                          // hormati Akses Menu User
        $F = $M['fields'];
        [$qSql, $qPar] = srch_where($F, $cfg['refs'], $q);
        if ($qSql === '') continue;
        $T = $M['table'];
        try {
            $c = $pdo->prepare("SELECT COUNT(*) FROM `$T` t WHERE t.deleted_at IS NULL AND $qSql"); $c->execute($qPar);
            $n = (int)$c->fetchColumn();
            if ($n === 0) continue;
            $sel = ['t.id'];
            $labelCols = [];
            foreach ($F as $f) {
                if (empty($f['list']) || count($labelCols) >= 3) continue;
                if (in_array($f['type'], ['text', 'select', 'email', 'date', 'int', 'num'], true) && empty($f['badge'])) $labelCols[] = $f['name'];
            }
            foreach ($labelCols as $i => $lc) $sel[] = "t.`$lc` AS l$i";
            $s = $pdo->prepare('SELECT ' . implode(',', $sel) . " FROM `$T` t WHERE t.deleted_at IS NULL AND $qSql ORDER BY t.id DESC LIMIT $perMod"); $s->execute($qPar);
            $hits = [];
            foreach ($s->fetchAll() as $r) {
                $parts = [];
                foreach ($labelCols as $i => $lc) { $v = trim((string)($r["l$i"] ?? '')); if ($v !== '') $parts[] = mb_strimwidth($v, 0, 60, '…'); }
                $hits[] = ['id' => (int)$r['id'], 'label' => $parts ? implode(' · ', $parts) : ('#' . $r['id'])];
            }
            $results[] = ['key' => $key, 'title' => $M['title'], 'group' => $order[$key], 'n' => $n, 'hits' => $hits];
            $totalHits += $n;
        } catch (PDOException $e) {
            $skipped++;   // tabel modul ini belum dibuat (migrasi belum dijalankan): lewati, jangan hentikan pencarian
            error_log('QHSES cari ' . $key . ': ' . $e->getMessage());
        }
    }
}

layout_top('Pencarian', 'cari');
?>
<div class="page-head"><div><p class="mono eyebrow">PENCARIAN</p><h1>Cari di semua modul</h1>
  <p class="muted">Ketik beberapa kata sekaligus (semua kata harus cocok). Tanggal boleh ditulis dd-mm-yyyy. Hanya modul yang boleh Anda buka yang dicari.</p></div></div>
<div class="card">
  <form class="toolbar" method="get" action="cari.php">
    <div class="search" style="max-width:none"><?= icon('search', 16) ?><input type="search" name="q" value="<?= e($q) ?>" placeholder="Cari kode, judul, nama, status, tanggal…" autofocus aria-label="Cari"></div>
    <button class="btn primary" type="submit"><?= icon('search', 15) ?> Cari</button>
  </form>
  <div style="padding:16px">
  <?php if ($q === ''): ?>
    <p class="muted">Masukkan kata kunci untuk memulai.</p>
  <?php elseif (mb_strlen($q) < $minLen): ?>
    <p class="muted">Kata kunci minimal <?= $minLen ?> karakter.</p>
  <?php elseif (!$results): ?>
    <p class="muted">Tidak ada data yang cocok dengan “<?= e($q) ?>”.</p>
  <?php else: ?>
    <p class="muted" style="margin:0 0 12px"><?= number_format($totalHits, 0, ',', '.') ?> data cocok di <?= count($results) ?> modul.</p>
    <?php foreach ($results as $r): ?>
      <section style="margin-bottom:18px">
        <h3 class="sub" style="margin:0 0 6px"><?= e($r['title']) ?> <small class="muted">· <?= e($r['group']) ?> · <?= (int)$r['n'] ?> data</small></h3>
        <ul style="margin:0;padding-left:18px">
          <?php foreach ($r['hits'] as $h): ?><li><a href="module.php?<?= e(http_build_query(['m' => $r['key'], 'q' => $q])) ?>"><?= e($h['label']) ?></a></li><?php endforeach ?>
        </ul>
        <?php if ($r['n'] > count($r['hits'])): ?><p style="margin:6px 0 0"><a class="btn" href="module.php?<?= e(http_build_query(['m' => $r['key'], 'q' => $q])) ?>">Lihat semua <?= (int)$r['n'] ?> data</a></p><?php endif ?>
      </section>
    <?php endforeach ?>
  <?php endif ?>
  <?php if ($skipped): ?><p class="muted" style="margin-top:12px"><?= (int)$skipped ?> modul dilewati karena tabelnya belum dibuat (jalankan file migrate_*.sql yang sesuai).</p><?php endif ?>
  </div>
</div>
<?php layout_bottom();
