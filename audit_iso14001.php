<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/hooks.php';
require_once __DIR__ . '/includes/layout.php';
require_login();
menu_require('audits');   // Akses Menu User
if (!iso14_ready()) { http_response_code(500); exit('Tabel Audit ISO 14001 belum ada. Jalankan migrate_iso14001_2026.sql (peningkatan dari edisi 2015) atau migrate_iso14001.sql (instalasi baru) di phpMyAdmin, lalu muat ulang halaman ini.'); }

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$audit = iso14_audit($id);
if (!$audit) { http_response_code(404); exit('Audit tidak ditemukan.'); }
if (!iso14_is_audit($audit)) {
    flash('Checklist surveillance ISO 14001 hanya tersedia untuk audit berstandar "' . ISO14_STANDARD . '". Ubah Standar pada data audit bila ini audit ISO 14001.', 'red');
    header('Location: module.php?m=audits'); exit;
}
$canW = module_can_write('audits');
$canReopen = can_delete();
$filter = (string)($_GET['f'] ?? ''); if (!in_array($filter, ['belum', 'nc', 'baru'], true)) $filter = '';
$self = 'audit_iso14001.php?id=' . $id;
$selfQ = $self . ($filter !== '' ? '&f=' . $filter : '');

// ---------- POST: simpan bagian, data audit, buat temuan, finalkan, buka kembali
$errs = []; $oldRes = []; $oldNote = []; $errSec = ''; $rerender = false; $hash = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (!$canW) { http_response_code(403); exit('Akses ditolak'); }
    switch ((string)($_POST['do'] ?? '')) {
        case 'save':
            $sec = (string)($_POST['sec'] ?? '');
            if (!isset(iso14_data()[$sec])) { flash('Bagian tidak dikenal.', 'red'); break; }
            $res = (array)($_POST['res'] ?? []); $note = (array)($_POST['note'] ?? []);
            [$ok, $msg, $errs] = iso14_save_section($id, $sec, $res, $note);
            $hash = '#s' . $sec;
            if ($ok && trim((string)($_POST['finding'] ?? '')) !== '') {   // tombol "Simpan & buat temuan" pada satu butir
                [$ok2, $msg2] = iso14_make_findings($id, [trim((string)$_POST['finding'])]);
                $msg .= ' ' . $msg2; $ok = $ok && $ok2;
            }
            flash($msg, $ok ? 'ok' : 'red');
            if (!$ok && $errs) { $oldRes = $res; $oldNote = $note; $errSec = $sec; $rerender = true; }   // tampilkan ulang dengan isian pengguna
            break;
        case 'meta':
            [$ok, $msg] = iso14_save_meta($id, (string)($_POST['kind'] ?? ''), (string)($_POST['cert_body'] ?? ''), (string)($_POST['cert_no'] ?? ''), (string)($_POST['cert_scope'] ?? ''));
            flash($msg, $ok ? 'ok' : 'red');
            break;
        case 'make_findings':
            [$ok, $msg] = iso14_make_findings($id, null); flash($msg, $ok ? 'ok' : 'red'); $hash = '#checklist';
            break;
        case 'finalize':
            [$ok, $msg] = iso14_finalize($id); flash($msg, $ok ? 'ok' : 'red');
            break;
        case 'reopen':
            if (!$canReopen) { http_response_code(403); exit('Akses ditolak: hanya Admin / HSE Manager yang dapat membuka kembali hasil Final.'); }
            [$ok, $msg] = iso14_reopen($id, (string)($_POST['reason'] ?? '')); flash($msg, $ok ? 'ok' : 'red');
            break;
        default:
            flash('Aksi tidak dikenal.', 'red');
    }
    if (!$rerender) { header('Location: ' . $selfQ . $hash); exit; }
}

// ---------- data tampilan
$sess = iso14_session($id, false) ?? ['audit_id' => $id, 'kind' => 'internal', 'cert_body' => null, 'cert_no' => null, 'cert_scope' => null, 'status' => 'Draft', 'finalized_at' => null, 'finalized_by' => null];
$kind = (string)$sess['kind']; $final = $sess['status'] === 'Final';
$editable = $canW && !$final;
$items = iso14_items($id);
$score = iso14_score($items);
$T = $score['total']; $V = iso14_verdict($T, $kind);
$crit = iso14_criteria();
$nNew = count(array_filter($crit, fn($c) => $c['new']));
$findings = iso14_findings_of($items);
$ncNoFinding = 0;
foreach ($items as $no => $it) {
    if (!isset($crit[$no]) || !in_array((string)$it['result'], ISO14_NC, true)) continue;
    if (!empty($it['finding_id']) && isset($findings[(int)$it['finding_id']])) continue;
    $ncNoFinding++;
}
$secData = iso14_data();
$groups = [];   // bagian => sub => [butir], sesuai filter
foreach ($crit as $no => $c) {
    $r = (string)($items[$no]['result'] ?? '');
    if ($filter === 'belum' && $r !== '') continue;
    if ($filter === 'nc' && !in_array($r, ISO14_NC, true)) continue;
    if ($filter === 'baru' && !$c['new']) continue;
    $groups[$c['sec']][$c['sub']][] = $c;
}
$openSec = $errSec ?: (string)($_GET['s'] ?? '');
if (!isset($secData[$openSec])) $openSec = '';
if ($openSec === '') foreach ($score['sec'] as $sk => $b) if ($b['pending'] > 0) { $openSec = (string)$sk; break; }
if ($openSec === '') $openSec = 'A';
$pillCls = ['Sesuai' => 'ok', 'OFI' => 'info', 'Minor NC' => 'warn', 'Mayor NC' => 'bad', 'Tidak Berlaku' => 'na', 'Tidak Diaudit' => 'skip'];

layout_top('Audit ISO 14001 ' . ($audit['code'] ?? ''), 'audits');
$fl = flash();
if ($fl): ?><div class="alert <?= $fl[1] === 'ok' ? 'green' : 'red' ?>"><?= e($fl[0]) ?></div><?php endif ?>
<div class="page-head">
  <div><p class="mono eyebrow"><?= e($audit['code']) ?> · AUDIT ISO 14001:2026 · SISTEM MANAJEMEN LINGKUNGAN</p>
    <h1><?= e($audit['title']) ?> <?= $final ? '<span class="badge b-green">Final</span>' : '<span class="badge b-amber">Draft</span>' ?></h1>
    <p class="muted"><?= e($audit['audit_type'] ?: '—') ?> · <?= e(fdate($audit['audit_date'])) ?> · auditor <?= e($audit['auditor'] ?: '—') ?> · <?= e(ISO14_KINDS[$kind]) ?> (<?= (int)$T['total'] ?> butir)</p></div>
  <div class="head-acts">
    <a class="btn" href="module.php?m=audits"><?= icon('back', 15) ?> Daftar Audit</a>
    <?php if ($canW): ?><a class="btn" href="module.php?m=audits&amp;a=edit&amp;id=<?= $id ?>"><?= icon('edit', 15) ?> Ubah Data Audit</a><?php endif ?>
    <a class="btn" href="module.php?m=findings"><?= icon('alert', 15) ?> Temuan Audit</a>
    <a class="btn primary" href="audit_iso14001_laporan.php?id=<?= $id ?>"><?= icon('printer', 15) ?> Laporan</a>
  </div>
</div>

<div class="alert <?= $V['tone'] === 'red' ? 'red' : ($V['tone'] === 'green' ? 'green' : 'amber-note') ?>">
  <b><?= e($V['label']) ?></b><?= $V['provisional'] && $V['tone'] !== 'gray' ? ' (sementara)' : '' ?> · <?= e($V['note']) ?>
</div>

<div class="kpis">
  <div class="kpi t-<?= e(iso14_tone($T['pct10'])) ?>"><p>TINGKAT KESESUAIAN<?= $V['provisional'] ? ' (SEMENTARA)' : '' ?></p><div><b><?= e(iso14_pct_fmt($T['pct10'])) ?></b><small>informatif, bukan nilai sertifikasi</small></div></div>
  <div class="kpi"><p>BUTIR SESUAI</p><div><b><?= (int)$T['sesuai'] ?> / <?= (int)$T['applicable'] ?></b><small><?= (int)$T['na'] ?> tidak berlaku · <?= (int)$T['skip'] ?> tidak diaudit</small></div></div>
  <div class="kpi"><p>KETIDAKSESUAIAN</p><div><b><?= (int)$T['nc'] ?></b><small class="<?= $T['mayor'] > 0 ? 'red' : '' ?>">Mayor <?= (int)$T['mayor'] ?> · Minor <?= (int)$T['minor'] ?> · OFI <?= (int)$T['ofi'] ?></small></div></div>
  <div class="kpi"><p>PROGRES PENILAIAN</p><div><b><?= (int)$T['dinilai'] ?> / <?= (int)$T['total'] ?></b><small><?= (int)$T['pending'] ?> belum dinilai</small></div></div>
</div>

<div class="g2 wide-left">
  <section class="card pad"><p class="mono eyebrow">PER BAGIAN</p><h3>Bagian surveillance dan klausul 4–10</h3>
    <div class="tbl-wrap"><table class="tbl sc-tbl"><thead><tr><th>Bagian</th><th class="r">Butir</th><th class="r">Sesuai</th><th class="r">N/A</th><th class="r">Tdk diaudit</th><th class="r">NC</th><th style="width:130px">Kesesuaian</th></tr></thead><tbody>
    <?php foreach ($score['sec'] as $sk => $b): $tn = iso14_tone($b['pct10']); ?>
      <tr><td><a class="lnk" href="<?= e($selfQ) ?>&amp;s=<?= e((string)$sk) ?>#s<?= e((string)$sk) ?>"><?= e($secData[$sk]['name']) ?></a><?php if ($b['pending'] > 0): ?><small class="muted"><?= (int)$b['pending'] ?> belum dinilai</small><?php endif ?></td>
        <td class="r"><?= (int)$b['total'] ?></td><td class="r"><?= (int)$b['sesuai'] ?></td><td class="r"><?= (int)$b['na'] ?></td><td class="r"><?= (int)$b['skip'] ?></td><td class="r"><?= (int)$b['nc'] ?></td>
        <td><b><?= e(iso14_pct_fmt($b['pct10'])) ?></b><div class="sc-bar t-<?= e($tn) ?>"><u style="width:<?= $b['pct10'] === null ? 0 : min(100, (int)round($b['pct10'] / 10)) ?>%"></u></div></td></tr>
    <?php endforeach ?></tbody></table></div>
  </section>
  <section class="card pad"><p class="mono eyebrow">DATA SERTIFIKASI</p><h3>Jenis audit dan sertifikat</h3>
    <?php if ($editable): ?>
    <form method="post" action="<?= e($selfQ) ?>" class="appr-form"><input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="meta"><input type="hidden" name="id" value="<?= $id ?>">
      <div class="appr-fields">
        <label class="grow"><span>Jenis audit</span><select name="kind"><?php foreach (ISO14_KINDS as $k => $lbl): ?><option value="<?= e($k) ?>"<?= $k === $kind ? ' selected' : '' ?>><?= e($lbl) ?></option><?php endforeach ?></select></label>
        <label class="grow"><span>Lembaga sertifikasi</span><input type="text" name="cert_body" maxlength="190" value="<?= e((string)$sess['cert_body']) ?>"></label>
        <label class="grow"><span>Nomor sertifikat</span><input type="text" name="cert_no" maxlength="120" value="<?= e((string)$sess['cert_no']) ?>"></label>
        <label class="grow"><span>Lingkup sertifikasi</span><textarea name="cert_scope" rows="3" maxlength="2000"><?= e((string)$sess['cert_scope']) ?></textarea></label>
      </div>
      <button class="btn">Simpan data</button></form>
    <?php else: ?>
    <dl class="dl">
      <div><dt>Jenis audit</dt><dd><?= e(ISO14_KINDS[$kind]) ?></dd></div>
      <div><dt>Lembaga sertifikasi</dt><dd><?= e($sess['cert_body'] ?: '—') ?></dd></div>
      <div><dt>Nomor sertifikat</dt><dd><?= e($sess['cert_no'] ?: '—') ?></dd></div>
      <div><dt>Lingkup sertifikasi</dt><dd style="white-space:pre-wrap"><?= e($sess['cert_scope'] ?: '—') ?></dd></div>
    </dl>
    <?php endif ?>
    <p class="muted" style="margin:10px 0 0;font-size:12.5px">Data sertifikasi boleh dikosongkan untuk Audit Internal. Siklus lazim sertifikasi 3 tahun: Surveillance 1 dan 2 pada tahun pertama dan kedua setelah sertifikasi, Sertifikasi Ulang sebelum sertifikat berakhir. Jadwal pasti mengikuti lembaga sertifikasi Anda.</p>
  </section>
</div>

<section class="card pad" style="margin-top:16px">
  <details><summary style="cursor:pointer;font-weight:600;color:var(--teal-d)">Cara penilaian dan arti hasil (ISO/IEC 17021-1)</summary>
    <div class="muted" style="margin-top:10px;font-size:13px;line-height:1.6">
      <p style="margin:0 0 8px"><b>Sesuai</b>: bukti objektif menunjukkan persyaratan dipenuhi dan efektif.<br>
        <b>OFI</b> (peluang perbaikan / observasi): belum menyimpang dari persyaratan, tetapi berpotensi menjadi ketidaksesuaian atau dapat ditingkatkan. Uraian wajib.<br>
        <b>Minor NC</b>: kegagalan memenuhi satu persyaratan yang tidak mengurangi kemampuan SML mencapai hasil yang dimaksud. Uraian wajib.<br>
        <b>Mayor NC</b>: kegagalan yang berdampak pada kemampuan SML mencapai hasil yang dimaksud, mis. persyaratan tidak dijalankan sama sekali, banyak Minor NC pada satu persyaratan, atau pelanggaran hukum yang signifikan. Uraian wajib.<br>
        <b>Tidak Berlaku</b>: persyaratan tidak relevan bagi organisasi (alasan wajib). <b>Tidak Diaudit</b>: di luar sampel kunjungan ini (alasan atau rencana kunjungan berikutnya wajib).</p>
      <p style="margin:0 0 8px">Pada Surveillance, <b>butir wajib</b> (tanda <i>Wajib tiap surveillance</i>) harus diaudit setiap kunjungan; pada Audit Internal semua butir boleh disampel sesuai program audit: tindak lanjut temuan, perubahan, tanda sertifikasi, pengaduan, sasaran dan perbaikan berkelanjutan, kendali operasional, audit internal, tinjauan manajemen. Pada <b>Sertifikasi Ulang</b> semua butir wajib diaudit; pada <b>Audit Transisi</b> butir bertanda <i>Baru / berubah 2026</i> wajib diaudit.</p>
      <p style="margin:0 0 8px"><b>Tingkat kesesuaian</b> = butir <i>Sesuai</i> ÷ (butir − Tidak Berlaku − Tidak Diaudit) × 100%, dibulatkan ke bawah satu desimal. Butir belum dinilai ikut sebagai pembagi, jadi angkanya sementara. Angka ini alat bantu internal; ISO 14001 tidak memakai nilai persen untuk sertifikasi.</p>
      <p style="margin:0">Ada <b>Mayor NC</b>: umumnya sertifikasi tertahan sampai tindakan terverifikasi. Hanya <b>Minor NC</b>: umumnya dapat dipertahankan dengan rencana tindakan korektif. <b>Keputusan akhir ada pada lembaga sertifikasi</b>; halaman ini untuk merekam hasil audit dan mempersiapkan kunjungan.</p>
    </div></details>
</section>

<section class="card pad" id="checklist" style="margin-top:16px">
  <div style="display:flex;gap:12px;flex-wrap:wrap;align-items:center;justify-content:space-between">
    <div><p class="mono eyebrow" style="margin:0">CHECKLIST</p><h3 style="margin:2px 0 0">Penilaian per butir <span class="muted pcount-h"><?= count($crit) ?> butir</span></h3></div>
    <div class="head-acts" style="display:flex;gap:8px;flex-wrap:wrap">
      <a class="btn sm<?= $filter === '' ? ' primary' : '' ?>" href="<?= e($self) ?>">Semua</a>
      <a class="btn sm<?= $filter === 'belum' ? ' primary' : '' ?>" href="<?= e($self) ?>&amp;f=belum">Belum dinilai (<?= (int)$T['pending'] ?>)</a>
      <a class="btn sm<?= $filter === 'nc' ? ' primary' : '' ?>" href="<?= e($self) ?>&amp;f=nc">Ketidaksesuaian (<?= (int)$T['nc'] ?>)</a>
      <a class="btn sm<?= $filter === 'baru' ? ' primary' : '' ?>" href="<?= e($self) ?>&amp;f=baru">Baru / berubah 2026 (<?= (int)$nNew ?>)</a>
    </div>
  </div>
  <?php if ($final): ?><div class="alert amber-note" style="margin-top:12px">Hasil sudah <b>Final</b> dan terkunci<?= $sess['finalized_at'] ? ' sejak ' . e(fdate($sess['finalized_at'])) . ' oleh ' . e(iso14_user_name((int)$sess['finalized_by'])) : '' ?>. Penilaian tidak dapat diubah sampai dibuka kembali.</div><?php endif ?>
  <?php if ($canW && $ncNoFinding > 0): ?>
    <form method="post" action="<?= e($selfQ) ?>" style="margin-top:12px"><input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="make_findings"><input type="hidden" name="id" value="<?= $id ?>">
      <button class="btn" onclick="return confirm('Buat <?= (int)$ncNoFinding ?> temuan di modul Temuan Audit dari ketidaksesuaian yang belum punya temuan?')"><?= icon('alert', 15) ?> Buat temuan untuk <?= (int)$ncNoFinding ?> ketidaksesuaian</button>
      <small class="muted">Minor NC menjadi Minor NC; Mayor NC menjadi Major NC. OFI dibuatkan temuan lewat tombol pada butirnya.</small></form>
  <?php endif ?>
</section>

<?php if (!$groups): ?>
  <section class="card pad" style="margin-top:16px"><p class="muted" style="margin:0">Tidak ada butir yang cocok dengan filter ini.</p></section>
<?php endif ?>
<?php foreach ($groups as $sk => $subs): $sk = (string)$sk; $sb = $score['sec'][$sk]; ?>
<details class="card pad smk-el" id="s<?= e($sk) ?>" style="margin-top:16px"<?= ($sk === $openSec || $filter !== '') ? ' open' : '' ?>>
  <summary style="cursor:pointer;display:flex;gap:10px;flex-wrap:wrap;align-items:center;font-weight:600">
    <span class="mono" style="color:var(--teal)"><?= $sk === 'A' ? 'BAGIAN A' : 'KLAUSUL ' . e(substr($sk, 1)) ?></span><span><?= e(preg_replace('/^Klausul \d+ · /', '', $secData[$sk]['name'])) ?></span>
    <span class="badge b-<?= e(iso14_tone($sb['pct10'])) ?>"><?= e(iso14_pct_fmt($sb['pct10'])) ?></span>
    <span class="muted" style="font-weight:400;font-size:12.5px"><?= (int)$sb['dinilai'] ?>/<?= (int)$sb['total'] ?> dinilai<?= $sb['nc'] ? ' · ' . (int)$sb['nc'] . ' ketidaksesuaian' : '' ?></span>
  </summary>
  <form method="post" action="<?= e($selfQ) ?>#s<?= e($sk) ?>">
    <input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="save"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="sec" value="<?= e($sk) ?>">
    <?php foreach ($subs as $sn => $crits): $sub = $secData[$sk]['subs'][$sn]; ?>
      <h3 class="sub"><?= e($sn) ?> · <?= e($sub['name']) ?></h3>
      <?php if (!empty($sub['hint'])): ?><p class="muted" style="margin:2px 0 0;font-size:12.5px">Bukti yang lazim: <?= e($sub['hint']) ?></p><?php endif ?>
      <div class="ck-list">
      <?php foreach ($crits as $c):
          $no = $c['no']; $it = $items[$no] ?? null;
          $r = array_key_exists($no, $oldRes) ? trim((string)$oldRes[$no]) : (string)($it['result'] ?? '');
          $ev = array_key_exists($no, $oldNote) ? (string)$oldNote[$no] : (string)($it['evidence'] ?? '');
          $cls = $r === 'Sesuai' ? 'pass' : (in_array($r, ISO14_NC, true) ? 'fail' : '');
          $fid = !empty($it['finding_id']) ? (int)$it['finding_id'] : 0; $fd = $fid && isset($findings[$fid]) ? $findings[$fid] : null;
          $canSkip = iso14_can_skip($c, $kind);
          $kid = str_replace('.', '-', $no); ?>
        <div class="ck-row <?= $cls ?>" id="k<?= e($kid) ?>">
          <div class="ck-head">
            <div class="ck-q"><span class="ck-no"><?= e($no) ?></span><?= e($c['text']) ?> <?php if ($c['flag'] === 'W' && !in_array($kind, ['internal', 'transisi'], true)): ?><span class="badge b-blue">Wajib tiap surveillance</span><?php endif ?><?php if ($c['new']): ?><span class="badge b-amber">Baru / berubah 2026</span><?php endif ?></div>
            <?php if (!$editable): ?><div><?= iso14_result_badge($r) ?></div><?php endif ?>
          </div>
          <?php if ($editable): ?>
            <div class="ck-opts">
              <?php foreach (array_merge(ISO14_RESULTS, ['']) as $opt):
                  if ($opt === 'Tidak Diaudit' && !$canSkip) continue;
                  $k = $opt === '' ? 'nil' : $pillCls[$opt]; ?>
                <label class="ck-opt"><input type="radio" name="res[<?= e($no) ?>]" value="<?= e($opt) ?>"<?= $r === $opt ? ' checked' : '' ?>><span class="<?= $k ?>"><?= e($opt === '' ? 'Belum dinilai' : $opt) ?></span></label>
              <?php endforeach ?>
            </div>
            <input type="text" class="ck-note" name="note[<?= e($no) ?>]" value="<?= e($ev) ?>" maxlength="2000" placeholder="Bukti objektif / uraian temuan (wajib untuk OFI, Minor NC, Mayor NC, Tidak Berlaku, dan Tidak Diaudit)">
            <?php if (isset($errs[$no])): ?><small class="err" style="display:block;margin-top:6px"><?= e($errs[$no]) ?></small><?php endif ?>
          <?php elseif ($ev !== ''): ?>
            <p class="muted" style="margin:8px 0 0;white-space:pre-wrap"><?= e($ev) ?></p>
          <?php endif ?>
          <?php if ($fd): ?>
            <p class="ck-capa"><?= icon('alert', 14) ?> Temuan <a class="lnk" href="module.php?m=findings&amp;a=edit&amp;id=<?= $fid ?>"><?= e($fd['code']) ?></a> <?= badge($fd['grade']) ?> <?= badge($fd['status']) ?><?= $fd['due_date'] ? ' · target ' . e(fdate($fd['due_date'])) : '' ?></p>
          <?php elseif ($editable && $it && in_array((string)$it['result'], ISO14_FINDING, true)): ?>
            <p class="ck-capa"><button class="btn sm" name="finding" value="<?= e($no) ?>"><?= icon('alert', 13) ?> Simpan &amp; buat temuan</button></p>
          <?php endif ?>
        </div>
      <?php endforeach ?>
      </div>
    <?php endforeach ?>
    <?php if ($editable): ?><div class="form-foot"><button class="btn primary">Simpan <?= $sk === 'A' ? 'Bagian A' : 'Klausul ' . e(substr($sk, 1)) ?></button></div><?php endif ?>
  </form>
</details>
<?php endforeach ?>

<section class="card pad no-print" style="margin-top:16px">
  <p class="mono eyebrow">HASIL AKHIR</p><h3>Finalkan hasil audit</h3>
  <?php if ($final): ?>
    <p class="muted" style="margin:0 0 12px">Final: <b><?= e($V['label']) ?></b>. Dikunci <?= $sess['finalized_at'] ? e(fdate($sess['finalized_at'])) : '' ?> oleh <?= e(iso14_user_name((int)$sess['finalized_by'])) ?>.</p>
    <?php if ($canReopen): ?>
    <form method="post" action="<?= e($selfQ) ?>" class="appr-form"><input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="reopen"><input type="hidden" name="id" value="<?= $id ?>">
      <div class="appr-fields"><label class="grow"><span>Alasan membuka kembali (tercatat di Jejak Audit)</span><input type="text" name="reason" maxlength="300" required></label></div>
      <button class="btn" onclick="return confirm('Buka kembali hasil Final menjadi Draft?')">Buka kembali</button></form>
    <?php else: ?><p class="muted" style="margin:0">Hanya Admin / HSE Manager yang dapat membuka kembali hasil Final.</p><?php endif ?>
  <?php elseif ($canW): ?>
    <p class="muted" style="margin:0 0 12px">Final mengunci penilaian agar hasil tidak berubah diam-diam. Semua <?= (int)$T['total'] ?> butir harus sudah dinilai<?= $T['pending'] > 0 ? ' (masih ' . (int)$T['pending'] . ' belum dinilai)' : '' ?>; butir di luar sampel ditandai Tidak Diaudit dengan alasan.</p>
    <form method="post" action="<?= e($selfQ) ?>"><input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="finalize"><input type="hidden" name="id" value="<?= $id ?>">
      <button class="btn primary"<?= $T['pending'] > 0 ? ' disabled' : '' ?> onclick="return confirm('Finalkan hasil audit? Penilaian akan terkunci.')">Finalkan hasil</button></form>
  <?php else: ?><p class="muted" style="margin:0">Hasil masih Draft.</p><?php endif ?>
</section>

<script>
(function () {   // buka bagian yang dituju tautan #sX
  function openHash() {
    var h = location.hash;
    if (/^#s[A-Z0-9]+$/.test(h)) { var d = document.querySelector(h); if (d && d.tagName === 'DETAILS') { d.open = true; d.scrollIntoView(); } }
  }
  window.addEventListener('hashchange', openHash); openHash();
})();
</script>
<?php layout_bottom();
