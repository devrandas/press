<?php
// Portal PTW Kontraktor (Izin Kerja Tipe 2) untuk Pekerja Kontraktor. Masuk dengan tautan pribadi + PIN dari HSE.
// Pemohon (jabatan supervisor ke atas) mengajukan izin; Safety kontraktor menginspeksi area kerja (foto HP + aman / tidak aman + alasan).
// Persetujuan tetap oleh HSE Officer dan Ship Repair Manager / Project Superintendent (login internal, berdasarkan Mandat per Site).
require_once __DIR__ . '/includes/bootstrap.php';
kont_pub_headers();

$t = strtolower(trim((string)($_GET['t'] ?? $_POST['t'] ?? '')));
$ready = ptw2_ready();
$hit = $ready ? kont_find_by_token($t) : null;
if (!$hit || $hit['type'] !== 'worker') {
    http_response_code(404);
    kont_pub_top('Tautan tidak dikenal', 'id'); ?>
  <div class="vf-ico red"><?= icon('shieldx', 38) ?></div>
  <h1>Tautan tidak dikenal</h1><p class="vf-note"><?= $ready ? 'Tautan ini tidak valid. Minta tautan yang benar kepada HSE.' : 'Layanan PTW Kontraktor belum siap. Hubungi admin.' ?></p>
<?php kont_pub_bottom(); exit; }

$self = 'ptw2_kontraktor.php?t=' . $t;
$w = ptw2_portal_worker($t);
$msg = ''; $tone = 'red';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $do = (string)($_POST['do'] ?? '');
    if ($do === 'login') {
        [$ok, $m] = ptw2_portal_login($t, trim((string)($_POST['pin'] ?? '')));
        if ($ok) { header('Location: ' . $self); exit; }
        $msg = $m;
    } elseif (!$w) {
        $msg = 'Sesi berakhir. Masuk kembali dengan PIN Anda.';
    } elseif ($do === 'logout') {
        ptw2_portal_logout(); header('Location: ' . $self); exit;
    } else {
        $id = (int)($_POST['id'] ?? 0); $res = [false, 'Aksi tidak dikenal.']; $back = $self;
        if ($do === 'create') {
            $res = ptw2_create($w, $_POST);
            if ($res[0]) { $back = $self . '&a=view&id=' . (int)$res[2]; } else { $back = null; $msg = $res[1]; $_GET['a'] = 'new'; }
        } elseif ($do === 'inspect') {
            $files = [];
            if (!empty($_FILES['photos']['name']) && is_array($_FILES['photos']['name']))
                foreach ($_FILES['photos']['name'] as $i => $nm) $files[] = ['name' => (string)$nm, 'tmp' => (string)($_FILES['photos']['tmp_name'][$i] ?? ''), 'error' => (int)($_FILES['photos']['error'][$i] ?? UPLOAD_ERR_NO_FILE)];
            $res = ptw2_inspect($w, $id, $_POST, $files);
            if ($res[0]) $back = $self . '&a=view&id=' . $id; else { $back = null; $msg = $res[1]; $_GET['a'] = 'inspect'; $_GET['id'] = $id; }
        } elseif ($do === 'cancel') { $res = ptw2_cancel($w, $id); $back = $self . '&a=view&id=' . $id; }
        elseif ($do === 'complete') { $res = ptw2_complete_by_worker($w, $id); $back = $self . '&a=view&id=' . $id; }
        if ($back !== null) { flash($res[1], $res[0] ? 'ok' : 'red'); header('Location: ' . $back); exit; }
    }
}

$a = (string)($_GET['a'] ?? '');
if ($w && $a === 'foto') ptw2_photo_stream((int)($_GET['id'] ?? 0), (int)$w['contractor_id']);
if ($w && $a === 'pdf') {   // PDF: hanya pemohon izin itu, atau Safety dari kontraktor yang sama
    $pp = ptw2_permit((int)($_GET['id'] ?? 0)); $rr = ptw2_worker_roles($w);
    if (!$pp || !((int)$pp['requester_worker_id'] === (int)$w['id'] || ($rr['safety'] && (int)$pp['contractor_id'] === (int)$w['contractor_id']))) { http_response_code(404); exit('Izin tidak ditemukan.'); }
    ptw2_pdf_send($pp, 'Kontraktor: ' . (string)$w['name']);
}
$photoUrl = fn(int $id): string => $self . '&a=foto&id=' . $id;
$fl = flash();

kont_pub_top('PTW Kontraktor', 'id', true); ?>
<style>
.pub-form textarea{width:100%;min-height:90px;padding:11px 13px;font:16px var(--f);color:var(--ink);background:#fff;border:1px solid var(--line);border-radius:10px}
.pub-form input[type=date],.pub-form input[type=password],.pub-form input[type=number]{width:100%;min-height:46px;padding:11px 13px;font:16px var(--f);color:var(--ink);background:#fff;border:1px solid var(--line);border-radius:10px}
.pub-form input[type=file]{width:100%;font:15px var(--f)}
.p2-row{border:1px solid var(--line);border-radius:12px;padding:10px 12px;margin:0 0 8px;text-align:left}
.p2-row a{font-weight:600;color:var(--teal-d)}
.p2-opt{display:flex;gap:10px;align-items:flex-start;padding:10px 12px;border:1px solid var(--line);border-radius:12px;cursor:pointer}
.p2-opt input{width:auto;margin-top:3px}
.p2-warn{background:#fde8e6;border-radius:12px;padding:10px 14px;margin:0 0 12px;font-size:13px;text-align:left}
.p2-ok{background:#e6f5f1;border-radius:12px;padding:10px 14px;margin:0 0 12px;font-size:13px;text-align:left}
</style>
<h1>PTW Kontraktor</h1>
<?php if ($fl): ?><div class="<?= $fl[1] === 'ok' ? 'p2-ok' : 'p2-warn' ?>"><?= e($fl[0]) ?></div><?php endif ?>
<?php if ($msg !== ''): ?><div class="p2-warn"><?= e($msg) ?></div><?php endif ?>

<?php if (!$w): ?>
  <?php $wr = $hit['row']; ?>
  <p class="vf-note">Masuk sebagai <b><?= e(kont_mask_name((string)$wr['name'])) ?></b><?= !empty($wr['contractor_name']) ? ' · ' . e((string)$wr['contractor_name']) : '' ?>. Masukkan PIN 6 digit dari HSE.</p>
  <form method="post" action="<?= e($self) ?>" class="pub-form"><input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="login"><input type="hidden" name="t" value="<?= e($t) ?>">
    <label>PIN<input type="password" name="pin" inputmode="numeric" pattern="\d{6}" maxlength="6" autocomplete="one-time-code" required></label>
    <button class="btn primary" type="submit">Masuk</button>
  </form>
  <p class="vf-note" style="margin-top:14px">PIN hilang atau terkunci? Minta HSE mereset PIN Anda.</p>

<?php else:
  $roles = ptw2_worker_roles($w);
  $sites = array_values(array_filter(hse_sites(true), fn($s) => ptw2_site_type((int)$s['id']) === 2));
  ?>
  <p class="vf-note" style="text-align:left;margin:0 0 12px"><b><?= e($w['name']) ?></b> · <?= e((string)$w['position']) ?><br><?= e($w['contractor_name']) ?>
    <?= $roles['requester'] ? '<span class="badge b-blue">Pemohon</span>' : '' ?> <?= $roles['safety'] ? '<span class="badge b-green">Safety (inspektur)</span>' : '' ?></p>

<?php if ($a === 'new'): ?>
  <?php if (!$roles['requester']): ?><div class="p2-warn">Jabatan Anda belum memenuhi syarat pemohon PTW (minimal <?= e(PTW2_REQUESTER_TEXT) ?>).</div>
  <?php elseif (!$sites): ?><div class="p2-warn">Belum ada site yang memakai Izin Kerja Tipe 2. Hubungi HSE.</div>
  <?php else: ?>
  <h2 class="pub-h2">Ajukan PTW baru</h2>
  <form method="post" action="<?= e($self) ?>" class="pub-form"><input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="create"><input type="hidden" name="t" value="<?= e($t) ?>">
    <label>Site<select name="site_id" required><option value="">— pilih —</option><?php foreach ($sites as $s): ?><option value="<?= (int)$s['id'] ?>"<?= (int)($_POST['site_id'] ?? 0) === (int)$s['id'] ? ' selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach ?></select></label>
    <label>Jenis pekerjaan<select name="work_type" id="wt" required><option value="">— pilih —</option><?php foreach (PTW2_WORK_TYPES as $o): ?><option<?= ($_POST['work_type'] ?? '') === $o ? ' selected' : '' ?>><?= e($o) ?></option><?php endforeach ?></select></label>
    <label>Lokasi kerja (mis. kapal, dock, blok, ruang)<input type="text" name="location" maxlength="255" value="<?= e((string)($_POST['location'] ?? '')) ?>" required></label>
    <label>Mulai<input type="date" name="start_date" id="sd" min="<?= date('Y-m-d') ?>" value="<?= e((string)($_POST['start_date'] ?? date('Y-m-d'))) ?>" required></label>
    <label>Selesai<input type="date" name="end_date" id="ed" min="<?= date('Y-m-d') ?>" value="<?= e((string)($_POST['end_date'] ?? date('Y-m-d'))) ?>" required></label>
    <label>Uraian pekerjaan<textarea name="work_desc" required><?= e((string)($_POST['work_desc'] ?? '')) ?></textarea></label>
    <label>Tindakan pencegahan (APD, isolasi, pemadam, ventilasi, dst.)<textarea name="precautions" required><?= e((string)($_POST['precautions'] ?? '')) ?></textarea></label>
    <label>Standby Man (wajib untuk Ruang Terbatas)<input type="text" name="standby_man" maxlength="190" value="<?= e((string)($_POST['standby_man'] ?? '')) ?>"></label>
    <?php $jsas = ptw2_jsa_options((int)$w['contractor_id']); ?>
    <label>JSA (opsional, boleh dikosongkan)<select name="jsa_id"><option value="">— tanpa JSA —</option><?php foreach ($jsas as $j): ?><option value="<?= (int)$j['id'] ?>"<?= (int)($_POST['jsa_id'] ?? 0) === (int)$j['id'] ? ' selected' : '' ?>><?= e($j['code'] . ' · ' . $j['job_title']) ?></option><?php endforeach ?></select></label>
    <?php if (!$jsas): ?><p class="vf-note" style="margin:0;text-align:left">Belum ada JSA berstatus Disetujui atas nama kontraktor Anda. Izin tetap dapat diajukan tanpa JSA.</p><?php endif ?>
    <p class="vf-note" id="n-paint" style="margin:0;text-align:left;display:none"><b>Painting</b> hanya berlaku 1 hari (24 jam sejak persetujuan akhir). Tanggal selesai otomatis sama dengan tanggal mulai.</p>
    <p class="vf-note" id="n-cs" style="margin:0;text-align:left;display:none"><b>Ruang Terbatas</b>: Standby Man wajib. HSE Officer akan membuat Gas Testing Result sebelum izin disetujui.</p>
    <button class="btn primary" type="submit">Ajukan PTW</button>
  </form>
  <script>(function(){var wt=document.getElementById('wt'),sd=document.getElementById('sd'),ed=document.getElementById('ed'),np=document.getElementById('n-paint'),nc=document.getElementById('n-cs');
  function sync(){var paint=wt.value==='Painting';np.style.display=paint?'block':'none';nc.style.display=wt.value==='Ruang Terbatas'?'block':'none';if(paint){ed.value=sd.value;ed.readOnly=true;}else{ed.readOnly=false;}}
  wt.addEventListener('change',sync);sd.addEventListener('change',function(){if(wt.value==='Painting')ed.value=sd.value;});sync();})();</script>
  <?php endif ?>
  <p class="pub-acts"><a class="btn" href="<?= e($self) ?>">Kembali</a></p>

<?php elseif ($a === 'inspect'):
  $p = ptw2_permit((int)($_GET['id'] ?? 0)); $why = $p ? ptw2_inspect_problem($p, $w) : 'Izin tidak ditemukan.'; ?>
  <?php if ($why): ?><div class="p2-warn"><?= e($why) ?></div>
  <?php else: ?>
  <h2 class="pub-h2">Inspeksi area kerja <small><?= e($p['code']) ?></small></h2>
  <p class="vf-note" style="text-align:left"><?= e($p['work_type']) ?> · <?= e($p['location']) ?> · <?= e((string)$p['site_name']) ?><br>Pemohon: <?= e($p['requester_name']) ?><br><?= e($p['work_desc']) ?></p>
  <form method="post" action="<?= e($self) ?>" class="pub-form" enctype="multipart/form-data"><input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="inspect"><input type="hidden" name="t" value="<?= e($t) ?>"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
    <label>Foto lokasi (ambil langsung dengan kamera HP, 1 sampai <?= PTW2_MAX_PHOTOS ?> foto)<input type="file" name="photos[]" accept="image/*" capture="environment" multiple required></label>
    <label class="p2-opt"><input type="radio" name="is_safe" value="1"<?= ($_POST['is_safe'] ?? '') === '1' ? ' checked' : '' ?> required><span><b>AMAN</b> untuk dilakukan pekerjaan</span></label>
    <label class="p2-opt"><input type="radio" name="is_safe" value="0"<?= ($_POST['is_safe'] ?? '') === '0' ? ' checked' : '' ?> required><span><b>TIDAK AMAN</b> untuk dilakukan pekerjaan</span></label>
    <label>Alasan atau masukan (wajib)<textarea name="notes" required><?= e((string)($_POST['notes'] ?? '')) ?></textarea></label>
    <input type="hidden" name="lat" id="lat"><input type="hidden" name="lng" id="lng">
    <button class="btn" type="button" id="geo">Ambil koordinat lokasi (opsional)</button><small class="muted" id="geo-s"></small>
    <p class="vf-note" style="margin:0;text-align:left">Hasil inspeksi Anda diteruskan ke HSE Officer dan Ship Repair Manager / Project Superintendent. Keputusan izin tetap pada mereka.</p>
    <button class="btn primary" type="submit">Kirim inspeksi</button>
  </form>
  <script>document.getElementById('geo').addEventListener('click',function(){var s=document.getElementById('geo-s');if(!navigator.geolocation){s.textContent=' Peramban tidak mendukung.';return;}s.textContent=' Mengambil…';navigator.geolocation.getCurrentPosition(function(p){document.getElementById('lat').value=p.coords.latitude.toFixed(7);document.getElementById('lng').value=p.coords.longitude.toFixed(7);s.textContent=' Koordinat terisi.';},function(){s.textContent=' Tidak diizinkan / gagal.';},{enableHighAccuracy:true,timeout:15000});});</script>
  <?php endif ?>
  <p class="pub-acts"><a class="btn" href="<?= e($self) ?>">Kembali</a></p>

<?php elseif ($a === 'view' || $a === 'print'):
  $p = ptw2_permit((int)($_GET['id'] ?? 0));
  $mine = $p && ((int)$p['requester_worker_id'] === (int)$w['id'] || ($roles['safety'] && (int)$p['contractor_id'] === (int)$w['contractor_id'])); ?>
  <?php if (!$mine): ?><div class="p2-warn">Izin tidak ditemukan.</div>
  <?php else: ptw2_detail_html($p, $photoUrl, $self . '&a=pdf&id=' . (int)$p['id']); ?>
    <div class="pub-acts" style="display:flex;gap:8px;flex-wrap:wrap">
      <button class="btn" type="button" onclick="window.print()">Cetak</button>
      <?php if ($p['status'] === 'Menunggu Inspeksi' && ptw2_inspect_problem($p, $w) === null): ?><a class="btn primary" href="<?= e($self) ?>&a=inspect&id=<?= (int)$p['id'] ?>">Inspeksi area kerja</a><?php endif ?>
      <?php if ((int)$p['requester_worker_id'] === (int)$w['id'] && in_array($p['status'], PTW2_OPEN, true)): ?>
        <form method="post" action="<?= e($self) ?>"><input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="t" value="<?= e($t) ?>"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><button class="btn" name="do" value="cancel" onclick="return confirm('Batalkan izin ini?')">Batalkan izin</button></form><?php endif ?>
      <?php if ((int)$p['requester_worker_id'] === (int)$w['id'] && $p['status'] === 'Disetujui'): ?>
        <form method="post" action="<?= e($self) ?>"><input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="t" value="<?= e($t) ?>"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><button class="btn primary" name="do" value="complete" onclick="return confirm('Nyatakan pekerjaan selesai dan tutup izin?')">Pekerjaan selesai</button></form><?php endif ?>
    </div>
  <?php endif ?>
  <p class="pub-acts"><a class="btn" href="<?= e($self) ?>">Kembali</a></p>

<?php else:
  $where = $roles['safety'] ? 'p.contractor_id = ?' : 'p.requester_worker_id = ?'; $arg = $roles['safety'] ? (int)$w['contractor_id'] : (int)$w['id'];
  $rows = ptw2_q("SELECT p.*, s.name AS site_name FROM ptw2_permits p LEFT JOIN hse_sites s ON s.id = p.site_id WHERE $where ORDER BY p.id DESC LIMIT 100", [$arg]);
  $toInspect = array_filter($rows, fn($r) => $r['status'] === 'Menunggu Inspeksi' && ptw2_inspect_problem($r, $w) === null); ?>
  <div class="pub-acts" style="display:flex;gap:8px;flex-wrap:wrap;margin:0 0 12px">
    <?php if ($roles['requester']): ?><a class="btn primary" href="<?= e($self) ?>&a=new">+ Ajukan PTW</a><?php endif ?>
    <?php if ($roles['safety']): ?><a class="btn" href="hazard_kontraktor.php?t=<?= e($t) ?>">Hazard Observation</a><?php endif ?>
    <form method="post" action="<?= e($self) ?>"><input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="t" value="<?= e($t) ?>"><button class="btn" name="do" value="logout">Keluar</button></form>
  </div>
  <?php if ($toInspect): ?><h2 class="pub-h2">Menunggu inspeksi Anda <small><?= count($toInspect) ?></small></h2>
    <?php foreach ($toInspect as $r): ?><div class="p2-row"><a href="<?= e($self) ?>&a=inspect&id=<?= (int)$r['id'] ?>"><?= e($r['code']) ?></a> · <?= e($r['work_type']) ?><br><small class="muted"><?= e($r['location']) ?> · <?= e((string)$r['site_name']) ?> · pemohon <?= e($r['requester_name']) ?></small></div><?php endforeach ?><?php endif ?>
  <h2 class="pub-h2"><?= $roles['safety'] ? 'Izin kontraktor Anda' : 'Izin saya' ?> <small><?= count($rows) ?></small></h2>
  <?php if (!$rows): ?><p class="vf-note">Belum ada izin.</p><?php endif ?>
  <?php foreach ($rows as $r): ?><div class="p2-row"><a href="<?= e($self) ?>&a=view&id=<?= (int)$r['id'] ?>"><?= e($r['code']) ?></a> <?= ptw2_badge((string)$r['status']) ?><br>
    <?= e($r['work_type']) ?> · <?= e($r['location']) ?><br><small class="muted"><?= e((string)$r['site_name']) ?> · <?= e(fdate($r['start_date'])) ?> s.d. <?= e(fdate($r['end_date'])) ?></small></div><?php endforeach ?>
<?php endif ?>
<?php endif ?>
<?php kont_pub_bottom();
