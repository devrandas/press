<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/hooks.php';
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/charts.php';
require_once __DIR__ . '/includes/inspeksi.php';
require_login();
menu_require('asset_insp');   // Akses Menu User
insp_require_ready();

$pdo = db(); $canW = can_write(); $canD = can_delete();
$self = 'inspeksi_aset.php';
$fe = (int)($_GET['equipment'] ?? 0);   // filter riwayat per aset

// ---------- POST: mulai inspeksi / hapus
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $do = $_POST['do'] ?? '';
    if ($do === 'start') {
        if (!$canW) { http_response_code(403); exit('Akses ditolak'); }
        [$nid, $err, $existed] = insp_create((int)($_POST['equipment_id'] ?? 0), (int)($_POST['template_id'] ?? 0) ?: null, (string)($_POST['inspect_date'] ?? date('Y-m-d')), (int)($_POST['inspector_id'] ?? 0) ?: null);
        if ($err) { flash($err, 'red'); header('Location: ' . $self . ($fe ? '?equipment=' . $fe : '')); exit; }
        if ($existed) flash('Aset ini masih punya inspeksi draf. Dilanjutkan dari draf tersebut.');
        header('Location: asset_inspect.php?id=' . $nid); exit;
    }
    if ($do === 'delete') {
        if (!$canD) { http_response_code(403); exit('Akses ditolak'); }
        flash(insp_delete((int)($_POST['id'] ?? 0)) ? 'Inspeksi dihapus. CAPA yang sudah terbit tetap tersimpan.' : 'Inspeksi tidak ditemukan.', 'ok');
        header('Location: ' . $self . ($fe ? '?equipment=' . $fe : '')); exit;
    }
    header('Location: ' . $self); exit;
}

$S = insp_stats();
$today = date('Y-m-d');

// ---------- data referensi
$equip = $pdo->query('SELECT id, code, name, type FROM equipment WHERE deleted_at IS NULL ORDER BY code')->fetchAll();
$tpls = $pdo->query("SELECT id, code, name, equipment_type FROM checklist_templates WHERE status = 'Aktif' AND deleted_at IS NULL ORDER BY name")->fetchAll();
$emps = $pdo->query("SELECT id, CONCAT(nik,' - ',name) AS l FROM employees WHERE deleted_at IS NULL ORDER BY l")->fetchAll();

// ---------- prioritas inspeksi
$pr = $pdo->query("SELECT e.*, e.`condition` AS cond,
        (SELECT COUNT(*) FROM capa c WHERE c.deleted_at IS NULL AND c.equipment_id = e.id AND c.status <> 'Selesai') AS open_capa,
        (SELECT id FROM asset_inspections a WHERE a.deleted_at IS NULL AND a.equipment_id = e.id AND a.status = 'Draft' ORDER BY id DESC LIMIT 1) AS draft_id
    FROM equipment e WHERE e.deleted_at IS NULL")->fetchAll();
$soon = date('Y-m-d', strtotime('+14 days'));
$pr = array_values(array_filter($pr, fn($r) => $r['draft_id'] || $r['next_inspection'] === null || $r['next_inspection'] <= $soon || $r['cond'] !== 'Baik' || $r['open_capa'] > 0));
usort($pr, function ($a, $b) use ($today) {
    $ka = [$a['next_inspection'] !== null && $a['next_inspection'] < $today ? 0 : 1, $a['cond'] === 'Rusak' ? 0 : 1, $a['next_inspection'] ?? '9999-12-31'];
    $kb = [$b['next_inspection'] !== null && $b['next_inspection'] < $today ? 0 : 1, $b['cond'] === 'Rusak' ? 0 : 1, $b['next_inspection'] ?? '9999-12-31'];
    return $ka <=> $kb;
});
$pr = array_slice($pr, 0, 12);

// ---------- grafik
$labels = []; $cntI = []; $cntF = [];
for ($i = 5; $i >= 0; $i--) {
    $t = strtotime("first day of -$i month"); $k = date('Y-m', $t); $labels[] = BULAN[(int)date('n', $t)];
    $cntI[] = (int)insp_one("SELECT COUNT(*) FROM asset_inspections WHERE deleted_at IS NULL AND status='Selesai' AND DATE_FORMAT(inspect_date,'%Y-%m')=?", [$k]);
    $cntF[] = (int)insp_one("SELECT COUNT(*) FROM asset_inspection_items i JOIN asset_inspections a ON a.id=i.inspection_id WHERE a.deleted_at IS NULL AND a.status='Selesai' AND i.result='Tidak Sesuai' AND DATE_FORMAT(a.inspect_date,'%Y-%m')=?", [$k]);
}
$resCol = ['Lulus' => '#16a34a', 'Perlu Tindak Lanjut' => '#c98324', 'Tidak Lulus' => '#dc2626'];
$res = [];
foreach ($resCol as $l => $c) $res[$l] = [(int)insp_one("SELECT COUNT(*) FROM asset_inspections WHERE deleted_at IS NULL AND status='Selesai' AND result=? AND inspect_date >= ?", [$l, date('Y-m-d', strtotime('-90 days'))]), $c];
$byType = insp_compliance_by_type();

// ---------- riwayat
$page = max(1, (int)($_GET['p'] ?? 1));
$where = 'WHERE a.deleted_at IS NULL' . ($fe ? ' AND a.equipment_id = ?' : ''); $params = $fe ? [$fe] : [];
$total = (int)insp_one("SELECT COUNT(*) FROM asset_inspections a $where", $params);
$pages = max(1, (int)ceil($total / PER_PAGE)); $page = min($page, $pages);
$st = $pdo->prepare("SELECT a.*, e.code AS eq_code, e.name AS eq_name, p.name AS ins_name,
        (SELECT COUNT(*) FROM asset_inspection_items i WHERE i.inspection_id = a.id AND i.capa_id IS NOT NULL) AS capa_n,
        (SELECT COUNT(*) FROM asset_inspection_items i JOIN capa c ON c.id = i.capa_id WHERE i.inspection_id = a.id AND c.deleted_at IS NULL AND c.status = 'Selesai') AS capa_done
    FROM asset_inspections a JOIN equipment e ON e.id = a.equipment_id LEFT JOIN employees p ON p.id = a.inspector_id
    $where ORDER BY a.inspect_date DESC, a.id DESC LIMIT " . PER_PAGE . ' OFFSET ' . (($page - 1) * PER_PAGE));
$st->execute($params); $hist = $st->fetchAll();
$fEq = null; if ($fe) foreach ($equip as $q) if ((int)$q['id'] === $fe) $fEq = $q;

layout_top('Inspeksi Aset', 'asset_insp');
$fl = flash();
?>
<?php if ($fl): ?><div class="alert <?= $fl[1] === 'ok' ? 'green' : 'red' ?>"><?= e($fl[0]) ?></div><?php endif ?>

<div class="page-head">
  <div><p class="mono eyebrow">INSPEKSI &amp; KEPATUHAN</p>
    <h1>Inspeksi Aset Keselamatan</h1>
    <p class="muted">Checklist per butir, foto bukti, CAPA otomatis untuk temuan, dan pemantauan jadwal agar risiko ditangani sebelum menjadi insiden.</p></div>
  <div class="head-acts">
    <a class="btn" href="module.php?m=checklist_templates"><?= icon('clipboard', 15) ?> Template Checklist</a>
    <?php if ($canW): ?><a class="btn primary" href="#mulai"><?= icon('plus', 16) ?> Mulai Inspeksi</a><?php endif ?>
  </div>
</div>

<div class="kpis">
  <a class="kpi" href="module.php?m=equipment"><span class="ki teal"><?= icon('shieldcheck', 20) ?></span><p>Kepatuhan Jadwal Inspeksi</p><div><b><?= $S['compliance'] ?>%</b><small><?= $S['total'] ?> aset terdaftar</small></div></a>
  <a class="kpi" href="#prioritas"><span class="ki red"><?= icon('calendar', 20) ?></span><p>Aset Terlambat Inspeksi</p><div><b><?= $S['overdue'] ?></b><small class="<?= $S['overdue'] ? 'red' : '' ?>"><?= $S['due7'] ?> jatuh tempo ≤ 7 hari</small></div></a>
  <a class="kpi" href="#prioritas"><span class="ki amber"><?= icon('shieldalert', 20) ?></span><p>Aset Tidak Laik</p><div><b><?= $S['unfit'] ?></b><small class="<?= $S['unfit'] ? 'red' : '' ?>">perlu perbaikan / rusak</small></div></a>
  <a class="kpi" href="module.php?m=capa"><span class="ki blue"><?= icon('check', 20) ?></span><p>CAPA Aset Terbuka</p><div><b><?= $S['capa_open'] ?></b><small class="<?= $S['capa_late'] ? 'red' : '' ?>"><?= $S['capa_late'] ?> terlambat</small></div></a>
</div>
<div class="kpis mini">
  <div class="kpi"><p>Menunggu Verifikasi Ulang</p><div><b><?= $S['verify'] ?></b><small>CAPA selesai, aset belum Baik</small></div></div>
  <div class="kpi"><p>Inspeksi Draf</p><div><b><?= $S['drafts'] ?></b><small>belum diselesaikan</small></div></div>
  <div class="kpi"><p>Belum Terjadwal</p><div><b><?= $S['unsched'] ?></b><small>aset tanpa jadwal</small></div></div>
  <div class="kpi"><p>Template Aktif</p><div><b><?= count($tpls) ?></b><small>checklist</small></div></div>
</div>

<div class="g3">
  <section class="card pad"><p class="mono eyebrow">TREN</p><h3>Inspeksi &amp; temuan 6 bulan</h3>
    <div class="legend inline"><span><i style="background:#0f766e"></i>Inspeksi selesai</span><span><i style="background:#dc2626"></i>Butir tidak sesuai</span></div>
    <?= chart_area($labels, ['Inspeksi' => $cntI, 'Temuan' => $cntF], ['#0f766e', '#dc2626']) ?></section>
  <section class="card pad"><p class="mono eyebrow">HASIL 90 HARI</p><h3>Hasil inspeksi</h3><?= chart_donut($res) ?></section>
  <section class="card pad"><p class="mono eyebrow">KEPATUHAN JADWAL</p><h3>Per tipe aset</h3><?= chart_hbars($byType, '#1780a8', '%') ?></section>
</div>

<section class="card" id="prioritas">
  <div class="pad" style="padding-bottom:6px"><p class="mono eyebrow">MITIGASI PROAKTIF</p><h3>Prioritas inspeksi</h3>
    <p class="muted" style="margin:4px 0 0">Aset terlambat, tidak laik, menunggu verifikasi, atau jatuh tempo dalam 14 hari.</p></div>
  <div class="tbl-wrap"><table class="tbl">
    <thead><tr><th>Aset</th><th>Tipe</th><th>Lokasi</th><th>Jadwal</th><th>Kondisi</th><th>CAPA terbuka</th><th class="r">Aksi</th></tr></thead>
    <tbody>
    <?php if (!$pr): ?><tr><td colspan="7" class="empty">Semua aset terjadwal dan dalam kondisi baik.</td></tr><?php endif ?>
    <?php foreach ($pr as $r): $late = $r['next_inspection'] !== null && $r['next_inspection'] < $today;
        $d = $r['next_inspection'] ? (int)floor((strtotime($today) - strtotime($r['next_inspection'])) / 86400) : 0; ?>
      <tr>
        <td><b><?= e($r['name']) ?></b><br><span class="mono code"><?= e($r['code']) ?></span></td>
        <td><?= e($r['type'] ?: '—') ?></td><td><?= e($r['location'] ?: '—') ?></td>
        <td><?= $r['next_inspection'] ? e(fdate($r['next_inspection'])) : '<span class="muted">Belum terjadwal</span>' ?><?= $late ? '<br><small class="muted" style="color:var(--red)">lewat ' . $d . ' hari</small>' : '' ?></td>
        <td><?= badge($r['cond']) ?></td>
        <td><?= $r['open_capa'] ? '<a class="lnk" href="module.php?m=capa&q=' . urlencode((string)$r['code']) . '">' . (int)$r['open_capa'] . '</a>' : '<span class="muted">0</span>' ?></td>
        <td class="r acts">
          <?php if ($canW): ?>
            <?php if ($r['draft_id']): ?><a class="btn sm" href="asset_inspect.php?id=<?= (int)$r['draft_id'] ?>">Lanjutkan draf</a>
            <?php else: ?><form method="post" style="display:inline"><input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="start"><input type="hidden" name="equipment_id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="inspect_date" value="<?= e($today) ?>"><button class="btn sm primary">Inspeksi</button></form><?php endif ?>
          <?php endif ?>
          <a href="<?= e($self) ?>?equipment=<?= (int)$r['id'] ?>#riwayat" title="Riwayat inspeksi aset"><?= icon('file', 16) ?></a>
        </td>
      </tr>
    <?php endforeach ?>
    </tbody></table></div>
</section>

<?php if ($canW): ?>
<section class="card pad no-print" id="mulai">
  <h3>Mulai inspeksi</h3>
  <form method="post" class="upl-form">
    <input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="start">
    <label class="grow"><span>Aset</span><select name="equipment_id" required><option value="">— pilih aset —</option>
      <?php foreach ($equip as $q): ?><option value="<?= (int)$q['id'] ?>"<?= $fe === (int)$q['id'] ? ' selected' : '' ?>><?= e($q['code'] . ' · ' . $q['name'] . ($q['type'] ? ' (' . $q['type'] . ')' : '')) ?></option><?php endforeach ?></select></label>
    <label class="grow"><span>Template checklist</span><select name="template_id"><option value="">Otomatis sesuai tipe aset</option>
      <?php foreach ($tpls as $q): ?><option value="<?= (int)$q['id'] ?>"><?= e($q['name'] . ($q['equipment_type'] ? ' (' . $q['equipment_type'] . ')' : '')) ?></option><?php endforeach ?></select></label>
    <label><span>Tanggal</span><input type="date" name="inspect_date" value="<?= e($today) ?>" required></label>
    <label class="grow"><span>Inspektor</span><select name="inspector_id"><option value="">— pilih —</option>
      <?php foreach ($emps as $q): ?><option value="<?= (int)$q['id'] ?>"><?= e($q['l']) ?></option><?php endforeach ?></select></label>
    <button class="btn primary"><?= icon('clipboard', 15) ?> Buat checklist</button>
  </form>
</section>
<?php endif ?>

<section class="card" id="riwayat">
  <div class="pad" style="padding-bottom:6px"><p class="mono eyebrow">RIWAYAT</p>
    <h3>Riwayat inspeksi<?= $fEq ? ' · ' . e($fEq['code'] . ' ' . $fEq['name']) : '' ?></h3>
    <?php if ($fEq): ?><p style="margin:4px 0 0"><a class="lnk" href="<?= e($self) ?>#riwayat">Tampilkan semua aset</a></p><?php endif ?></div>
  <div class="tbl-wrap"><table class="tbl">
    <thead><tr><th>Kode</th><th>Tanggal</th><th>Aset</th><th>Inspektor</th><th>Hasil</th><th>Skor</th><th>Tindak lanjut</th><th class="r">Aksi</th></tr></thead>
    <tbody>
    <?php if (!$hist): ?><tr><td colspan="8" class="empty">Belum ada inspeksi.</td></tr><?php endif ?>
    <?php foreach ($hist as $r): ?>
      <tr>
        <td><span class="mono code"><?= e($r['code']) ?></span></td>
        <td><?= e(fdate($r['inspect_date'])) ?></td>
        <td><?= e($r['eq_code'] . ' · ' . $r['eq_name']) ?></td>
        <td><?= e($r['ins_name'] ?: '—') ?></td>
        <td><?= $r['status'] === 'Draft' ? badge('Draft') : badge($r['result']) ?></td>
        <td><?= $r['score'] !== null ? (int)$r['score'] . '%' : '—' ?></td>
        <td><?= $r['capa_n'] ? (int)$r['capa_done'] . ' / ' . (int)$r['capa_n'] . ' CAPA selesai' : '<span class="muted">—</span>' ?></td>
        <td class="r acts">
          <a href="asset_inspect.php?id=<?= (int)$r['id'] ?>" title="<?= $r['status'] === 'Draft' ? 'Lanjutkan' : 'Lihat detail' ?>"><?= icon('file', 16) ?></a>
          <?php if ($r['status'] === 'Selesai'): ?><a href="asset_inspect_pdf.php?id=<?= (int)$r['id'] ?>" title="Unduh PDF"><?= icon('download', 16) ?></a><?php endif ?>
          <?php if ($canD): ?><form method="post" onsubmit="return confirm('Hapus inspeksi ini beserta fotonya? CAPA yang sudah terbit tidak ikut terhapus.')"><input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="delete"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button title="Hapus" class="danger"><?= icon('trash', 16) ?></button></form><?php endif ?>
        </td>
      </tr>
    <?php endforeach ?>
    </tbody></table></div>
  <?php if ($pages > 1): ?><div class="pager"><?php for ($i = 1; $i <= $pages; $i++): ?><a class="<?= $i === $page ? 'on' : '' ?>" href="<?= e($self) ?>?<?= $fe ? 'equipment=' . $fe . '&' : '' ?>p=<?= $i ?>#riwayat"><?= $i ?></a><?php endfor ?></div><?php endif ?>
</section>
<?php layout_bottom();
