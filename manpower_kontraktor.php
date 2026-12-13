<?php
// Portal Safety kontraktor: kirim jumlah manpower tiap site yang dijaga per tanggal. Memakai login yang sama dengan
// Hazard Observation dan PTW Kontraktor (tautan pribadi + PIN). Lihat includes/kontraktor_manpower.php.
require_once __DIR__ . '/includes/bootstrap.php';
kont_pub_headers();

$t = strtolower(trim((string)($_GET['t'] ?? $_POST['t'] ?? '')));
$ready = ptw2_ready() && hazard_ready() && kmp_ready();
$hit = $ready ? kont_find_by_token($t) : null;
if (!$hit || $hit['type'] !== 'worker') {
    http_response_code(404);
    kont_pub_top('Tautan tidak dikenal', 'id'); ?>
  <div class="vf-ico red"><?= icon('shieldx', 38) ?></div>
  <h1>Tautan tidak dikenal</h1><p class="vf-note"><?= $ready ? 'Tautan ini tidak valid. Minta tautan yang benar kepada HSE.' : 'Layanan manpower kontraktor belum siap. Hubungi admin.' ?></p>
<?php kont_pub_bottom(); exit; }

$self = 'manpower_kontraktor.php?t=' . $t;
$login = 'ptw2_kontraktor.php?t=' . $t;
$w = ptw2_portal_worker($t);
if (!$w) { header('Location: ' . $login); exit; }
$block = hazard_worker_problem($w);

$date = (string)($_GET['d'] ?? $_POST['d'] ?? date('Y-m-d'));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !strtotime($date) || $date > date('Y-m-d')) $date = date('Y-m-d');
$msg = '';

if ($block === null && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    [$ok, $m] = kmp_save($w, $date, $_POST);
    if ($ok) { flash($m); header('Location: ' . $self . '&d=' . $date); exit; }
    $msg = $m;
}

$fl = flash();
$sites = $block === null ? kmp_worker_sites($w) : [];
$sent = $block === null ? kmp_for_contractor_date((int)$w['contractor_id'], $date) : [];
$minDate = date('Y-m-d', strtotime('-' . kmp_back_days() . ' days'));

kont_pub_top('Manpower Harian', 'id', true); ?>
<style>
.pub-form input[type=date]{width:100%;min-height:46px;padding:11px 13px;font:16px var(--f);color:var(--ink);background:#fff;border:1px solid var(--line);border-radius:10px}
.mp-site{border:1px solid var(--line);border-radius:12px;padding:10px 12px;margin:0 0 10px;text-align:left}
.mp-site h3{margin:0 0 6px;font-size:15px}
.mp-grid{display:grid;grid-template-columns:repeat(4,1fr);gap:8px}
.mp-grid label{font-size:12px;color:var(--muted,#667)}
.mp-grid input{width:100%;min-height:44px;padding:8px;font:16px var(--f);text-align:center;border:1px solid var(--line);border-radius:10px;background:#fff;color:var(--ink);box-sizing:border-box}
.hz-warn{background:#fde8e6;border-radius:12px;padding:10px 14px;margin:0 0 12px;font-size:13px;text-align:left}
.hz-ok{background:#e6f5f1;border-radius:12px;padding:10px 14px;margin:0 0 12px;font-size:13px;text-align:left}
</style>
<h1>Manpower Harian</h1>
<?php if ($fl): ?><div class="<?= $fl[1] === 'ok' ? 'hz-ok' : 'hz-warn' ?>"><?= e($fl[0]) ?></div><?php endif ?>
<?php if ($msg !== ''): ?><div class="hz-warn"><?= e($msg) ?></div><?php endif ?>
<p class="vf-note" style="text-align:left;margin:0 0 12px"><b><?= e($w['name']) ?></b> · <?= e((string)$w['position']) ?><br><?= e($w['contractor_name']) ?></p>

<?php if ($block !== null): ?>
  <div class="hz-warn"><?= e($block) ?></div>
<?php elseif (!$sites): ?>
  <div class="hz-warn">Belum ada site aktif yang Anda jaga. Hubungi HSE.</div>
<?php else: ?>
  <form method="get" action="manpower_kontraktor.php" class="pub-form" style="margin:0 0 12px">
    <input type="hidden" name="t" value="<?= e($t) ?>">
    <label>Tanggal<input type="date" name="d" value="<?= e($date) ?>" min="<?= e($minDate) ?>" max="<?= e(date('Y-m-d')) ?>" onchange="this.form.submit()"></label>
  </form>
  <p class="vf-note" style="text-align:left;margin:0 0 10px">Kirim jumlah pekerja <b><?= e($w['contractor_name']) ?></b> di setiap site yang Anda jaga. Kosongkan site yang tidak ada kegiatan; isi <b>0</b> bila ada kegiatan tetapi tanpa pekerja. Dapat diperbarui sampai Formulir HSE Harian site itu disahkan HSE Officer.</p>
  <form method="post" action="<?= e($self) ?>" class="pub-form">
    <input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="t" value="<?= e($t) ?>"><input type="hidden" name="d" value="<?= e($date) ?>">
    <?php foreach ($sites as $s): $sid = (int)$s['id']; $r = $sent[$sid] ?? null; $post = $_POST['mp'][$sid] ?? null; $lock = kmp_locked($sid, $date);
      $val = fn(string $k, string $col) => $post !== null ? (string)($post[$k] ?? '') : ($r ? (string)(int)$r[$col] : ''); ?>
    <div class="mp-site">
      <h3><?= e($s['name']) ?>
        <?php if ($lock): ?><span class="badge b-gray">Terkunci</span><?php elseif ($r): ?><span class="badge b-green">Terkirim</span><?php endif ?></h3>
      <div class="mp-grid">
        <label>HSE<input type="text" inputmode="numeric" name="mp[<?= $sid ?>][hse]" value="<?= e($val('hse', 'hse')) ?>"<?= $lock ? ' disabled' : '' ?>></label>
        <label>Office<input type="text" inputmode="numeric" name="mp[<?= $sid ?>][office]" value="<?= e($val('office', 'office')) ?>"<?= $lock ? ' disabled' : '' ?>></label>
        <label>Site<input type="text" inputmode="numeric" name="mp[<?= $sid ?>][site]" value="<?= e($val('site', 'site_cnt')) ?>"<?= $lock ? ' disabled' : '' ?>></label>
        <label>Jam kerja<input type="text" inputmode="numeric" name="mp[<?= $sid ?>][hours]" value="<?= e($val('hours', 'hours')) ?>"<?= $lock ? ' disabled' : '' ?>></label>
      </div>
      <?php if ($r): ?><small class="muted">Total <?= (int)$r['hse'] + (int)$r['office'] + (int)$r['site_cnt'] ?> orang · dikirim <?= e((string)$r['worker_name']) ?>, <?= e(hazard_dt($r['updated_at'])) ?></small><?php endif ?>
      <?php if ($lock): ?><br><small class="muted">Formulir HSE Harian tanggal ini sudah disahkan.</small><?php endif ?>
    </div>
    <?php endforeach ?>
    <button class="btn primary" type="submit">Kirim manpower</button>
  </form>
<?php endif ?>
<p class="pub-acts" style="display:flex;gap:8px;flex-wrap:wrap"><a class="btn" href="hazard_kontraktor.php?t=<?= e($t) ?>">Hazard Observation</a><a class="btn" href="<?= e($login) ?>">PTW Kontraktor</a></p>
<?php kont_pub_bottom();
