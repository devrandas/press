<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/hooks.php';
require_once __DIR__ . '/includes/layout.php';
require_login();
menu_require('audits');   // Akses Menu User
if (!smk3_ready()) { http_response_code(500); exit('Tabel Audit SMK3 belum ada. Jalankan migrate_smk3.sql di phpMyAdmin, lalu muat ulang halaman ini.'); }

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$audit = smk3_audit($id);
if (!$audit) { http_response_code(404); exit('Audit tidak ditemukan.'); }
if (!smk3_is_smk3_audit($audit)) {
    flash('Checklist 166 kriteria hanya tersedia untuk audit berstandar "' . SMK3_STANDARD . '". Ubah Standar pada data audit bila ini audit SMK3.', 'red');
    header('Location: module.php?m=audits'); exit;
}
$canW = module_can_write('audits');
$canReopen = can_delete();
$filter = (string)($_GET['f'] ?? ''); if (!in_array($filter, ['belum', 'nc'], true)) $filter = '';
$self = 'audit_smk3.php?id=' . $id;
$selfQ = $self . ($filter !== '' ? '&f=' . $filter : '');

// ---------- POST: simpan elemen, tingkat, buat temuan, finalkan, buka kembali
$errs = []; $oldRes = []; $oldNote = []; $errEl = 0; $rerender = false; $hash = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (!$canW) { http_response_code(403); exit('Akses ditolak'); }
    switch ((string)($_POST['do'] ?? '')) {
        case 'save':
            $el = (int)($_POST['el'] ?? 0);
            if ($el < 1 || $el > 12) { flash('Elemen tidak dikenal.', 'red'); break; }
            $res = (array)($_POST['res'] ?? []); $note = (array)($_POST['note'] ?? []);
            [$ok, $msg, $errs] = smk3_save_element($id, $el, $res, $note);
            $hash = '#e' . $el;
            if ($ok && trim((string)($_POST['finding'] ?? '')) !== '') {   // tombol "Buat temuan" pada satu kriteria: simpan dulu, lalu buat temuannya
                [$ok2, $msg2] = smk3_make_findings($id, [trim((string)$_POST['finding'])]);
                $msg .= ' ' . $msg2; $ok = $ok && $ok2;
            }
            flash($msg, $ok ? 'ok' : 'red');
            if (!$ok && $errs) { $oldRes = $res; $oldNote = $note; $errEl = $el; $rerender = true; }   // tampilkan ulang dengan isian pengguna
            break;
        case 'level':
            [$ok, $msg] = smk3_set_level($id, (string)($_POST['level'] ?? '')); flash($msg, $ok ? 'ok' : 'red');
            break;
        case 'make_findings':
            [$ok, $msg] = smk3_make_findings($id, null); flash($msg, $ok ? 'ok' : 'red'); $hash = '#temuan';
            break;
        case 'finalize':
            [$ok, $msg] = smk3_finalize($id); flash($msg, $ok ? 'ok' : 'red');
            break;
        case 'reopen':
            if (!$canReopen) { http_response_code(403); exit('Akses ditolak: hanya Admin / HSE Manager yang dapat membuka kembali hasil Final.'); }
            [$ok, $msg] = smk3_reopen($id, (string)($_POST['reason'] ?? '')); flash($msg, $ok ? 'ok' : 'red');
            break;
        default:
            flash('Aksi tidak dikenal.', 'red');
    }
    if (!$rerender) { header('Location: ' . $selfQ . $hash); exit; }
}

// ---------- data tampilan
$sess = smk3_session($id, false) ?? ['audit_id' => $id, 'level' => 'lanjutan', 'status' => 'Draft', 'finalized_at' => null, 'finalized_by' => null];
$level = (string)$sess['level']; $final = $sess['status'] === 'Final';
$editable = $canW && !$final;
$items = smk3_items($id);
$score = smk3_score($level, $items);
$T = $score['total']; $V = smk3_verdict($T);
$scope = smk3_scope($level);
$findings = smk3_findings_of($items);
$ncNoFinding = 0;
foreach ($items as $no => $it) {
    if (!isset($scope[$no]) || !in_array((string)$it['result'], SMK3_NC, true)) continue;
    if (!empty($it['finding_id']) && isset($findings[(int)$it['finding_id']])) continue;
    $ncNoFinding++;
}
$elData = smk3_data();
$groups = [];   // elemen => sub-elemen => [kriteria], sesuai filter
foreach ($scope as $no => $c) {
    $r = (string)($items[$no]['result'] ?? '');
    if ($filter === 'belum' && $r !== '') continue;
    if ($filter === 'nc' && !in_array($r, SMK3_NC, true)) continue;
    $groups[$c['el']][$c['sub']][] = $c;
}
$openEl = $errEl ?: (int)($_GET['e'] ?? 0);
if (!$openEl) foreach ($score['el'] as $en => $b) if ($b['pending'] > 0) { $openEl = (int)$en; break; }
if (!$openEl) $openEl = 1;
$pillCls = ['Sesuai' => 'ok', 'Minor' => 'warn', 'Mayor' => 'bad', 'Kritikal' => 'crit', 'Tidak Berlaku' => 'na'];

layout_top('Audit SMK3 ' . ($audit['code'] ?? ''), 'audits');
$fl = flash();
if ($fl): ?><div class="alert <?= $fl[1] === 'ok' ? 'green' : 'red' ?>"><?= e($fl[0]) ?></div><?php endif ?>
<div class="page-head">
  <div><p class="mono eyebrow"><?= e($audit['code']) ?> · AUDIT SMK3 · PP 50/2012 LAMPIRAN II</p>
    <h1><?= e($audit['title']) ?> <?= $final ? '<span class="badge b-green">Final</span>' : '<span class="badge b-amber">Draft</span>' ?></h1>
    <p class="muted"><?= e($audit['audit_type'] ?: '—') ?> · <?= e(fdate($audit['audit_date'])) ?> · auditor <?= e($audit['auditor'] ?: '—') ?> · <?= e(SMK3_LEVELS[$level]['label']) ?> (<?= (int)SMK3_LEVELS[$level]['total'] ?> kriteria)</p></div>
  <div class="head-acts">
    <a class="btn" href="module.php?m=audits"><?= icon('back', 15) ?> Daftar Audit</a>
    <?php if ($canW): ?><a class="btn" href="module.php?m=audits&amp;a=edit&amp;id=<?= $id ?>"><?= icon('edit', 15) ?> Ubah Data Audit</a><?php endif ?>
    <a class="btn" href="module.php?m=findings"><?= icon('alert', 15) ?> Temuan Audit</a>
    <a class="btn primary" href="audit_smk3_laporan.php?id=<?= $id ?>"><?= icon('printer', 15) ?> Laporan</a>
  </div>
</div>

<div class="alert <?= $V['tone'] === 'red' ? 'red' : ($V['tone'] === 'gray' ? 'amber-note' : 'green') ?>">
  <b><?= e($V['label']) ?></b><?= $V['provisional'] && $V['tone'] !== 'gray' ? ' (sementara)' : '' ?> · <?= e($V['note']) ?>
</div>

<div class="alert amber-note"><b>Status 2026.</b> UU No. 27 Tahun 2026 (Pasal 130) memuat kewajiban SMK3 di tingkat undang-undang dengan ambang yang sama (paling sedikit 100 pekerja atau risiko tinggi). Ke-166 kriteria PP 50/2012 di bawah <b>tidak dihapus</b> dan tetap menjadi rujukan sampai peraturan pelaksana baru terbit (paling lambat 28 Oktober 2027). Untuk ketentuan baru (Komite K3, kesehatan mental, sanksi), pakai <a class="lnk" href="module.php?m=audits">Audit Kepatuhan UU 27/2026</a> sebagai pelengkap; lihat <a class="lnk" href="regulasi_2026.php">Perubahan &amp; Ketentuan Utama K3 dan SMK3 2026</a>.</div>
<div class="kpis">
  <div class="kpi t-<?= e(smk3_tone($T['pct10'])) ?>"><p>TINGKAT PENCAPAIAN<?= $V['provisional'] ? ' (SEMENTARA)' : '' ?></p><div><b><?= e(smk3_pct_fmt($T['pct10'])) ?></b><small><?= e($V['blocked'] ? 'Belum berhasil' : ($V['band'] ?? '—')) ?></small></div></div>
  <div class="kpi"><p>KRITERIA SESUAI</p><div><b><?= (int)$T['sesuai'] ?> / <?= (int)$T['applicable'] ?></b><small><?= (int)$T['na'] ?> tidak berlaku</small></div></div>
  <div class="kpi"><p>KETIDAKSESUAIAN</p><div><b><?= (int)$T['nc'] ?></b><small class="<?= ($T['mayor'] + $T['kritikal']) > 0 ? 'red' : '' ?>">Minor <?= (int)$T['minor'] ?> · Mayor <?= (int)$T['mayor'] ?> · Kritikal <?= (int)$T['kritikal'] ?></small></div></div>
  <div class="kpi"><p>PROGRES PENILAIAN</p><div><b><?= (int)$T['dinilai'] ?> / <?= (int)$T['total'] ?></b><small><?= (int)$T['pending'] ?> belum dinilai</small></div></div>
</div>

<div class="g2 wide-left">
  <section class="card pad"><p class="mono eyebrow">PER ELEMEN</p><h3>12 elemen PP 50/2012</h3>
    <div class="tbl-wrap"><table class="tbl sc-tbl"><thead><tr><th>Elemen</th><th class="r">Kriteria</th><th class="r">Sesuai</th><th class="r">N/A</th><th class="r">NC</th><th style="width:130px">Pencapaian</th></tr></thead><tbody>
    <?php foreach ($score['el'] as $en => $b): if ($b['total'] === 0) continue; $tn = smk3_tone($b['pct10']); ?>
      <tr><td><a class="lnk" href="<?= e($selfQ) ?>&amp;e=<?= (int)$en ?>#e<?= (int)$en ?>"><?= (int)$en ?>. <?= e($elData[$en]['name']) ?></a><?php if ($b['pending'] > 0): ?><small class="muted"><?= (int)$b['pending'] ?> belum dinilai</small><?php endif ?></td>
        <td class="r"><?= (int)$b['total'] ?></td><td class="r"><?= (int)$b['sesuai'] ?></td><td class="r"><?= (int)$b['na'] ?></td><td class="r"><?= (int)$b['nc'] ?></td>
        <td><b><?= e(smk3_pct_fmt($b['pct10'])) ?></b><div class="sc-bar t-<?= e($tn) ?>"><u style="width:<?= $b['pct10'] === null ? 0 : min(100, (int)round($b['pct10'] / 10)) ?>%"></u></div></td></tr>
    <?php endforeach ?></tbody></table></div>
  </section>
  <section class="card pad"><p class="mono eyebrow">PER TINGKAT (TABEL 1)</p><h3>Kriteria menurut tingkat penerapan</h3>
    <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Kolom tingkat</th><th class="r">Kriteria</th><th class="r">Sesuai</th><th class="r">Pencapaian</th></tr></thead><tbody>
    <?php foreach (SMK3_LEVELS[$level]['scope'] as $lv): $b = $score['lv'][$lv]; ?>
      <tr><td><?= e(SMK3_LEVEL_SHORT[$lv]) ?></td><td class="r"><?= (int)$b['total'] ?></td><td class="r"><?= (int)$b['sesuai'] ?> / <?= (int)$b['applicable'] ?></td><td class="r"><b><?= e(smk3_pct_fmt($b['pct10'])) ?></b></td></tr>
    <?php endforeach ?></tbody></table></div>
    <p class="muted" style="margin:10px 0 0;font-size:12.5px">Kriteria Awal 64, ditambah Transisi 58 (jadi 122), ditambah Lanjutan 44 (jadi 166). Angka keseluruhan dihitung dari seluruh kriteria dalam cakupan tingkat audit.</p>
    <?php if ($editable): ?>
    <form method="post" action="<?= e($selfQ) ?>" class="appr-form" style="margin-top:14px"><input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="level"><input type="hidden" name="id" value="<?= $id ?>">
      <div class="appr-fields"><label class="grow"><span>Tingkat audit</span><select name="level"><?php foreach (SMK3_LEVELS as $k => $lvDef): ?><option value="<?= e($k) ?>"<?= $k === $level ? ' selected' : '' ?>><?= e($lvDef['label']) ?> · <?= (int)$lvDef['total'] ?> kriteria</option><?php endforeach ?></select></label></div>
      <button class="btn">Terapkan tingkat</button></form>
    <?php endif ?>
  </section>
</div>

<section class="card pad" style="margin-top:16px">
  <details><summary style="cursor:pointer;font-weight:600;color:var(--teal-d)">Cara penilaian dan kategori ketidaksesuaian (PP 50/2012 Lampiran II)</summary>
    <div class="muted" style="margin-top:10px;font-size:13px;line-height:1.6">
      <p style="margin:0 0 8px"><b>Tingkat pencapaian</b> = kriteria <i>Sesuai</i> ÷ (kriteria dalam cakupan − kriteria <i>Tidak Berlaku</i>) × 100%, dibulatkan ke bawah satu desimal. Kriteria yang belum dinilai ikut sebagai pembagi, jadi angkanya sementara sampai semuanya dinilai.</p>
      <p style="margin:0 0 8px"><b>Pita Tabel 2</b>: 0–59% Kurang · 60–84% Baik · 85–100% Memuaskan.</p>
      <p style="margin:0 0 8px"><b>Kritikal</b>: temuan yang mengakibatkan fatality / kematian.<br>
        <b>Mayor</b>: tidak memenuhi ketentuan peraturan perundang-undangan; tidak melaksanakan salah satu prinsip SMK3; atau ada temuan minor untuk satu kriteria di beberapa lokasi.<br>
        <b>Minor</b>: ketidakkonsistenan dalam pemenuhan persyaratan peraturan perundang-undangan, standar, pedoman, dan acuan lainnya.</p>
      <p style="margin:0">Bila ada temuan <b>Kritikal</b> atau <b>Mayor</b>, perusahaan dinilai <b>belum berhasil menerapkan SMK3</b> dan pita Tabel 2 tidak dipakai. Kriteria Minor, Mayor, Kritikal, dan Tidak Berlaku wajib disertai uraian atau alasan.</p>
    </div></details>
</section>

<section class="card pad" id="temuan" style="margin-top:16px">
  <div style="display:flex;gap:12px;flex-wrap:wrap;align-items:center;justify-content:space-between">
    <div><p class="mono eyebrow" style="margin:0">CHECKLIST</p><h3 style="margin:2px 0 0">Penilaian per kriteria <span class="muted pcount-h"><?= count($scope) ?> kriteria dalam cakupan</span></h3></div>
    <div class="head-acts" style="display:flex;gap:8px;flex-wrap:wrap">
      <a class="btn sm<?= $filter === '' ? ' primary' : '' ?>" href="<?= e($self) ?>">Semua</a>
      <a class="btn sm<?= $filter === 'belum' ? ' primary' : '' ?>" href="<?= e($self) ?>&amp;f=belum">Belum dinilai (<?= (int)$T['pending'] ?>)</a>
      <a class="btn sm<?= $filter === 'nc' ? ' primary' : '' ?>" href="<?= e($self) ?>&amp;f=nc">Ketidaksesuaian (<?= (int)$T['nc'] ?>)</a>
    </div>
  </div>
  <?php if ($final): ?><div class="alert amber-note" style="margin-top:12px">Hasil sudah <b>Final</b> dan terkunci<?= $sess['finalized_at'] ? ' sejak ' . e(fdate($sess['finalized_at'])) . ' oleh ' . e(smk3_user_name((int)$sess['finalized_by'])) : '' ?>. Penilaian tidak dapat diubah sampai dibuka kembali.</div><?php endif ?>
  <?php if ($canW && $ncNoFinding > 0): ?>
    <form method="post" action="<?= e($selfQ) ?>" style="margin-top:12px"><input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="make_findings"><input type="hidden" name="id" value="<?= $id ?>">
      <button class="btn" onclick="return confirm('Buat <?= (int)$ncNoFinding ?> temuan di modul Temuan Audit dari ketidaksesuaian yang belum punya temuan?')"><?= icon('alert', 15) ?> Buat temuan untuk <?= (int)$ncNoFinding ?> ketidaksesuaian</button>
      <small class="muted">Minor menjadi Minor NC; Mayor dan Kritikal menjadi Major NC.</small></form>
  <?php endif ?>
</section>

<?php if (!$groups): ?>
  <section class="card pad" style="margin-top:16px"><p class="muted" style="margin:0">Tidak ada kriteria yang cocok dengan filter ini.</p></section>
<?php endif ?>
<?php foreach ($groups as $en => $subs): $eb = $score['el'][$en]; ?>
<details class="card pad smk-el" id="e<?= (int)$en ?>" style="margin-top:16px"<?= ($en === $openEl || $filter !== '') ? ' open' : '' ?>>
  <summary style="cursor:pointer;display:flex;gap:10px;flex-wrap:wrap;align-items:center;font-weight:600">
    <span class="mono" style="color:var(--teal)">ELEMEN <?= (int)$en ?></span><span><?= e($elData[$en]['name']) ?></span>
    <span class="badge b-<?= e(smk3_tone($eb['pct10'])) ?>"><?= e(smk3_pct_fmt($eb['pct10'])) ?></span>
    <span class="muted" style="font-weight:400;font-size:12.5px"><?= (int)$eb['dinilai'] ?>/<?= (int)$eb['total'] ?> dinilai<?= $eb['nc'] ? ' · ' . (int)$eb['nc'] . ' ketidaksesuaian' : '' ?></span>
  </summary>
  <form method="post" action="<?= e($selfQ) ?>#e<?= (int)$en ?>">
    <input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="save"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="el" value="<?= (int)$en ?>">
    <?php foreach ($subs as $sn => $crits): ?>
      <h3 class="sub"><?= e($sn) ?> · <?= e($elData[$en]['subs'][$sn]['name']) ?></h3>
      <div class="ck-list">
      <?php foreach ($crits as $c):
          $no = $c['no']; $it = $items[$no] ?? null;
          $r = array_key_exists($no, $oldRes) ? trim((string)$oldRes[$no]) : (string)($it['result'] ?? '');
          $ev = array_key_exists($no, $oldNote) ? (string)$oldNote[$no] : (string)($it['evidence'] ?? '');
          $cls = $r === 'Sesuai' ? 'pass' : (in_array($r, SMK3_NC, true) ? 'fail' : '');
          $fid = !empty($it['finding_id']) ? (int)$it['finding_id'] : 0; $fd = $fid && isset($findings[$fid]) ? $findings[$fid] : null;
          $kid = str_replace('.', '-', $no); ?>
        <div class="ck-row <?= $cls ?>" id="k<?= e($kid) ?>">
          <div class="ck-head">
            <div class="ck-q"><span class="ck-no"><?= e($no) ?></span><?= e($c['text']) ?> <span class="badge b-gray"><?= e(SMK3_LEVEL_SHORT[$c['level']]) ?></span></div>
            <?php if (!$editable): ?><div><?= smk3_result_badge($r) ?></div><?php endif ?>
          </div>
          <?php if ($editable): ?>
            <div class="ck-opts">
              <?php foreach (array_merge(SMK3_RESULTS, ['']) as $opt): $k = $opt === '' ? 'nil' : $pillCls[$opt]; ?>
                <label class="ck-opt"><input type="radio" name="res[<?= e($no) ?>]" value="<?= e($opt) ?>"<?= $r === $opt ? ' checked' : '' ?>><span class="<?= $k ?>"><?= e($opt === '' ? 'Belum dinilai' : $opt) ?></span></label>
              <?php endforeach ?>
            </div>
            <input type="text" class="ck-note" name="note[<?= e($no) ?>]" value="<?= e($ev) ?>" maxlength="2000" placeholder="Bukti / uraian temuan / alasan tidak berlaku (wajib untuk Minor, Mayor, Kritikal, dan Tidak Berlaku)">
            <?php if (isset($errs[$no])): ?><small class="err" style="display:block;margin-top:6px"><?= e($errs[$no]) ?></small><?php endif ?>
          <?php elseif ($ev !== ''): ?>
            <p class="muted" style="margin:8px 0 0;white-space:pre-wrap"><?= e($ev) ?></p>
          <?php endif ?>
          <?php if ($fd): ?>
            <p class="ck-capa"><?= icon('alert', 14) ?> Temuan <a class="lnk" href="module.php?m=findings&amp;a=edit&amp;id=<?= $fid ?>"><?= e($fd['code']) ?></a> <?= badge($fd['grade']) ?> <?= badge($fd['status']) ?><?= $fd['due_date'] ? ' · target ' . e(fdate($fd['due_date'])) : '' ?></p>
          <?php elseif ($editable && $it && in_array((string)$it['result'], SMK3_NC, true)): ?>
            <p class="ck-capa"><button class="btn sm" name="finding" value="<?= e($no) ?>"><?= icon('alert', 13) ?> Simpan &amp; buat temuan</button></p>
          <?php endif ?>
        </div>
      <?php endforeach ?>
      </div>
    <?php endforeach ?>
    <?php if ($editable): ?><div class="form-foot"><button class="btn primary">Simpan Elemen <?= (int)$en ?></button></div><?php endif ?>
  </form>
</details>
<?php endforeach ?>

<section class="card pad no-print" style="margin-top:16px">
  <p class="mono eyebrow">HASIL AKHIR</p><h3>Finalkan hasil audit</h3>
  <?php if ($final): ?>
    <p class="muted" style="margin:0 0 12px">Final: <b><?= e(smk3_pct_fmt($T['pct10'])) ?></b> · <?= e($V['label']) ?>. Dikunci <?= $sess['finalized_at'] ? e(fdate($sess['finalized_at'])) : '' ?> oleh <?= e(smk3_user_name((int)$sess['finalized_by'])) ?>.</p>
    <?php if ($canReopen): ?>
    <form method="post" action="<?= e($selfQ) ?>" class="appr-form"><input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="reopen"><input type="hidden" name="id" value="<?= $id ?>">
      <div class="appr-fields"><label class="grow"><span>Alasan membuka kembali (tercatat di Jejak Audit)</span><input type="text" name="reason" maxlength="300" required></label></div>
      <button class="btn" onclick="return confirm('Buka kembali hasil Final menjadi Draft?')">Buka kembali</button></form>
    <?php else: ?><p class="muted" style="margin:0">Hanya Admin / HSE Manager yang dapat membuka kembali hasil Final.</p><?php endif ?>
  <?php elseif ($canW): ?>
    <p class="muted" style="margin:0 0 12px">Final mengunci penilaian agar angka pencapaian tidak berubah diam-diam. Semua <?= (int)$T['total'] ?> kriteria dalam cakupan harus sudah dinilai<?= $T['pending'] > 0 ? ' (masih ' . (int)$T['pending'] . ' belum dinilai)' : '' ?>.</p>
    <form method="post" action="<?= e($selfQ) ?>"><input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="finalize"><input type="hidden" name="id" value="<?= $id ?>">
      <button class="btn primary"<?= $T['pending'] > 0 ? ' disabled' : '' ?> onclick="return confirm('Finalkan hasil audit? Penilaian akan terkunci.')">Finalkan hasil</button></form>
  <?php else: ?><p class="muted" style="margin:0">Hasil masih Draft.</p><?php endif ?>
</section>

<script>
(function () {   // buka elemen yang dituju tautan #eN
  function openHash() {
    var h = location.hash;
    if (/^#e\d+$/.test(h)) { var d = document.querySelector(h); if (d && d.tagName === 'DETAILS') { d.open = true; d.scrollIntoView(); } }
  }
  window.addEventListener('hashchange', openHash); openHash();
})();
</script>
<?php layout_bottom();
