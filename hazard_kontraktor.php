<?php
// Portal Hazard Observation untuk Pekerja Kontraktor berjabatan Safety. Memakai login yang sama dengan PTW Kontraktor
// (tautan pribadi + PIN dari HSE; lihat ptw2_kontraktor.php). Safety dapat membuat temuan 5W dengan foto Before dan
// menutup (Close) temuan kontraktornya dengan foto After + tindakan perbaikan. Foto wajib dari kamera HP.
require_once __DIR__ . '/includes/bootstrap.php';
kont_pub_headers();

$t = strtolower(trim((string)($_GET['t'] ?? $_POST['t'] ?? '')));
$ready = ptw2_ready() && hazard_ready();
$hit = $ready ? kont_find_by_token($t) : null;
if (!$hit || $hit['type'] !== 'worker') {
    http_response_code(404);
    kont_pub_top('Tautan tidak dikenal', 'id'); ?>
  <div class="vf-ico red"><?= icon('shieldx', 38) ?></div>
  <h1>Tautan tidak dikenal</h1><p class="vf-note"><?= $ready ? 'Tautan ini tidak valid. Minta tautan yang benar kepada HSE.' : 'Layanan Hazard Observation belum siap. Hubungi admin.' ?></p>
<?php kont_pub_bottom(); exit; }

$self = 'hazard_kontraktor.php?t=' . $t;
$login = 'ptw2_kontraktor.php?t=' . $t;   // halaman masuk bersama (sesi portal yang sama)
$w = ptw2_portal_worker($t);
if (!$w) { header('Location: ' . $login); exit; }
$block = hazard_worker_problem($w);
$msg = '';

if ($block === null && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $do = (string)($_POST['do'] ?? ''); $id = (int)($_POST['id'] ?? 0);
    if ($do === 'create') {
        [$ok, $m, $nid] = hazard_create_worker($w, $_POST, hazard_file('photo_before'));
        if ($ok) { flash($m); header('Location: ' . $self . '&a=view&id=' . $nid); exit; }
        $msg = $m; $_GET['a'] = 'new';
    } elseif ($do === 'close') {
        [$ok, $m] = hazard_close($w, $id, $_POST, hazard_file('photo_after'));
        if ($ok) { flash($m); header('Location: ' . $self . '&a=view&id=' . $id); exit; }
        $msg = $m; $_GET['a'] = 'close'; $_GET['id'] = $id;
    }
}

$a = (string)($_GET['a'] ?? '');
$cid = (int)$w['contractor_id'];
if ($block === null && $a === 'foto') hazard_photo_stream((int)($_GET['id'] ?? 0), (($_GET['k'] ?? '') === 'after') ? 'after' : 'before', $cid);
$photoUrl = fn(int $id) => fn(string $k) => $self . '&a=foto&id=' . $id . '&k=' . $k;
$fl = flash();

kont_pub_top('Hazard Observation', 'id', true); ?>
<style>
.pub-form textarea{width:100%;min-height:90px;padding:11px 13px;font:16px var(--f);color:var(--ink);background:#fff;border:1px solid var(--line);border-radius:10px}
.pub-form input[type=text],.pub-form input[type=datetime-local],.pub-form select{width:100%;min-height:46px;padding:11px 13px;font:16px var(--f);color:var(--ink);background:#fff;border:1px solid var(--line);border-radius:10px}
.pub-form input[type=file]{width:100%;font:15px var(--f)}
.hz-row{border:1px solid var(--line);border-radius:12px;padding:10px 12px;margin:0 0 8px;text-align:left}
.hz-row a{font-weight:600;color:var(--teal-d)}
.hz-warn{background:#fde8e6;border-radius:12px;padding:10px 14px;margin:0 0 12px;font-size:13px;text-align:left}
.hz-ok{background:#e6f5f1;border-radius:12px;padding:10px 14px;margin:0 0 12px;font-size:13px;text-align:left}
</style>
<h1>Hazard Observation</h1>
<?php if ($fl): ?><div class="<?= $fl[1] === 'ok' ? 'hz-ok' : 'hz-warn' ?>"><?= e($fl[0]) ?></div><?php endif ?>
<?php if ($msg !== ''): ?><div class="hz-warn"><?= e($msg) ?></div><?php endif ?>
<p class="vf-note" style="text-align:left;margin:0 0 12px"><b><?= e($w['name']) ?></b> · <?= e((string)$w['position']) ?><br><?= e($w['contractor_name']) ?></p>

<?php if ($block !== null): ?>
  <div class="hz-warn"><?= e($block) ?></div>
  <p class="pub-acts"><a class="btn" href="<?= e($login) ?>">Kembali</a></p>

<?php elseif ($a === 'new'):
  $sites = kmp_worker_sites($w); ?>
  <h2 class="pub-h2">Buat temuan hazard</h2>
  <form method="post" action="<?= e($self) ?>" class="pub-form" enctype="multipart/form-data"><input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="create"><input type="hidden" name="t" value="<?= e($t) ?>">
    <label>WHAT · Apa temuannya (bahaya yang diamati)<textarea name="w_what" required><?= e((string)($_POST['w_what'] ?? '')) ?></textarea></label>
    <label>WHO · Siapa yang terlibat / terpapar<input type="text" name="w_who" maxlength="255" value="<?= e((string)($_POST['w_who'] ?? '')) ?>" required></label>
    <label>WHERE · Lokasi (kapal, dock, blok, ruang)<input type="text" name="w_where" maxlength="255" value="<?= e((string)($_POST['w_where'] ?? '')) ?>" required></label>
    <label>WHEN · Tanggal &amp; jam temuan<input type="datetime-local" name="w_when" max="<?= date('Y-m-d\TH:i') ?>" value="<?= e((string)($_POST['w_when'] ?? date('Y-m-d\TH:i'))) ?>" required></label>
    <label>WHY · Mengapa berbahaya / penyebabnya<textarea name="w_why" required><?= e((string)($_POST['w_why'] ?? '')) ?></textarea></label>
    <?php if (count($sites) > 1): ?><label>Site temuan * <small class="muted">(Anda menjaga <?= count($sites) ?> site)</small><select name="site_id" required><option value="">— pilih site —</option><?php foreach ($sites as $s): ?><option value="<?= (int)$s['id'] ?>"<?= (int)($_POST['site_id'] ?? 0) === (int)$s['id'] ? ' selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach ?></select></label>
    <?php elseif (count($sites) === 1): ?><input type="hidden" name="site_id" value="<?= (int)$sites[0]['id'] ?>"><p class="vf-note" style="margin:0;text-align:left">Site: <b><?= e($sites[0]['name']) ?></b></p><?php endif ?>
    <label>Foto BEFORE (ambil langsung dengan kamera HP)<input type="file" name="photo_before" accept="image/*" capture="environment" required></label>
    <p class="vf-note" style="margin:0;text-align:left">Status awal <b>Open</b>. Setelah diperbaiki, tutup temuan dengan foto After.</p>
    <button class="btn primary" type="submit">Simpan temuan</button>
  </form>
  <p class="pub-acts"><a class="btn" href="<?= e($self) ?>">Kembali</a></p>

<?php elseif ($a === 'close'):
  $h = hazard_get((int)($_GET['id'] ?? 0)); $why = $h ? hazard_close_problem($h, $w) : 'Temuan tidak ditemukan.'; ?>
  <?php if ($why): ?><div class="hz-warn"><?= e($why) ?></div>
  <?php else: ?>
  <h2 class="pub-h2">Close temuan <small><?= e($h['code']) ?></small></h2>
  <p class="vf-note" style="text-align:left"><?= e($h['w_where']) ?><br><?= e(mb_strimwidth((string)$h['w_what'], 0, 200, '…')) ?></p>
  <form method="post" action="<?= e($self) ?>" class="pub-form" enctype="multipart/form-data"><input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="close"><input type="hidden" name="t" value="<?= e($t) ?>"><input type="hidden" name="id" value="<?= (int)$h['id'] ?>">
    <label>Foto AFTER (ambil langsung dengan kamera HP setelah perbaikan)<input type="file" name="photo_after" accept="image/*" capture="environment" required></label>
    <label>Tindakan perbaikan yang dilakukan (wajib)<textarea name="close_notes" required><?= e((string)($_POST['close_notes'] ?? '')) ?></textarea></label>
    <p class="vf-note" style="margin:0;text-align:left">Setelah dikirim, status menjadi <b>Close</b> dan tidak dapat dibuka kembali dari portal.</p>
    <button class="btn primary" type="submit" onclick="return confirm('Tutup (Close) temuan ini?')">Close temuan</button>
  </form>
  <?php endif ?>
  <p class="pub-acts"><a class="btn" href="<?= e($self) ?>">Kembali</a></p>

<?php elseif ($a === 'view'):
  $h = hazard_get((int)($_GET['id'] ?? 0)); ?>
  <?php if (!$h || (int)$h['contractor_id'] !== $cid): ?><div class="hz-warn">Temuan tidak ditemukan.</div>
  <?php else: hazard_detail_html($h, $photoUrl((int)$h['id'])); ?>
    <div class="pub-acts" style="display:flex;gap:8px;flex-wrap:wrap">
      <?php if (hazard_close_problem($h, $w) === null): ?><a class="btn primary" href="<?= e($self) ?>&a=close&id=<?= (int)$h['id'] ?>">Close temuan</a><?php endif ?>
    </div>
  <?php endif ?>
  <p class="pub-acts"><a class="btn" href="<?= e($self) ?>">Kembali</a></p>

<?php else:
  $rows = hazard_q("SELECT h.*, c.name AS contractor_name, st.name AS site_name FROM hazard_obs h LEFT JOIN contractors c ON c.id = h.contractor_id LEFT JOIN hse_sites st ON st.id = h.site_id
      WHERE h.contractor_id = ? ORDER BY (h.status = 'Open') DESC, h.id DESC LIMIT 100", [$cid]);
  $open = array_filter($rows, fn($r) => $r['status'] === 'Open'); ?>
  <div class="pub-acts" style="display:flex;gap:8px;flex-wrap:wrap;margin:0 0 12px">
    <a class="btn primary" href="<?= e($self) ?>&a=new">+ Buat temuan</a>
    <a class="btn" href="manpower_kontraktor.php?t=<?= e($t) ?>">Manpower Harian</a>
    <a class="btn" href="<?= e($login) ?>">PTW Kontraktor</a>
  </div>
  <h2 class="pub-h2">Temuan kontraktor Anda <small><?= count($open) ?> open · <?= count($rows) - count($open) ?> close</small></h2>
  <?php if (!$rows): ?><p class="vf-note">Belum ada temuan.</p><?php endif ?>
  <?php foreach ($rows as $r): ?><div class="hz-row"><a href="<?= e($self) ?>&a=view&id=<?= (int)$r['id'] ?>"><?= e($r['code']) ?></a> <?= hazard_badge((string)$r['status']) ?><br>
    <?= e(mb_strimwidth((string)$r['w_what'], 0, 110, '…')) ?><br><small class="muted"><?= !empty($r['site_name']) ? e($r['site_name']) . ' · ' : '' ?><?= e($r['w_where']) ?> · <?= e(hazard_dt($r['w_when'])) ?></small>
    <?php if ($r['status'] === 'Open'): ?><div style="margin-top:6px"><a class="btn sm" href="<?= e($self) ?>&a=close&id=<?= (int)$r['id'] ?>">Close temuan</a></div><?php endif ?></div><?php endforeach ?>
<?php endif ?>
<?php kont_pub_bottom();
