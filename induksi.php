<?php
// Induksi keselamatan PUBLIK (tanpa login) untuk tamu dan pekerja kontraktor. Dibuka lewat tautan / QR berisi kode acak 32 karakter.
// Alur: baca materi -> kuis (soal diacak) -> bila lulus, tamu mendapat QR pass dan pekerja tercatat induksinya (berlaku 12 bulan).
require_once __DIR__ . '/includes/bootstrap.php';
kont_pub_headers();

$t = strtolower(trim((string)($_GET['t'] ?? $_POST['t'] ?? '')));
$hit = kont_ready() ? kont_find_by_token($t) : null;
$lang = kont_lang((string)($_GET['lang'] ?? $_POST['lang'] ?? ($hit['row']['lang'] ?? 'id')));
$L = fn(string $k, array $r = []): string => kont_t($k, $lang, $r);

if (!$hit) {
    http_response_code(404);
    kont_pub_top($L('unknown'), $lang); ?>
  <div class="vf-ico red"><?= icon('shieldx', 38) ?></div>
  <h1><?= e($L('unknown')) ?></h1><p class="vf-note"><?= e($L('unknown_sub')) ?></p>
<?php kont_pub_bottom(); exit;
}

$type = $hit['type']; $row = $hit['row']; $aud = kont_audience($type);
$name = (string)($type === 'visit' ? $row['visitor_name'] : $row['name']);
$self = 'induksi.php?t=' . $t . '&lang=' . $lang;
$cancelled = $type === 'visit' && ($row['status'] ?? '') === 'Dibatalkan';
$done = $type === 'visit' ? ($row['induction_status'] ?? '') === 'Lulus' : (!empty($row['induction_expiry']) && $row['induction_expiry'] >= date('Y-m-d'));
$locked = sec_lock_remaining('induksi', $t) > 0;
$msg = ''; $msgTone = 'red'; $wrong = []; $mark = kont_pass_pct();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$done && !$cancelled && !$locked) {
    csrf_check();
    $ids = (array)($_SESSION['_ind_q'][$t] ?? []);
    $ans = (array)($_POST['a'] ?? []);
    $answered = count(array_filter($ans, fn($v) => in_array($v, ['A', 'B', 'C', 'D'], true)));
    if (!$ids || empty($_POST['decl']) || $answered < count($ids)) $msg = $L('ind_answerall');
    else {
        [$pct, $okN, $tot, $wrong] = kont_grade($ids, $ans);
        $pass = $pct >= $mark;
        unset($_SESSION['_ind_q'][$t]);
        kont_attempt_log($type, (int)$row['id'], $lang, $pct, $tot, $pass);
        if ($pass) {
            kont_induction_complete($type, $row, $pct, $lang);
            header('Location: ' . $self); exit;
        }
        sec_fail('induksi', $t, 3);   // 3 kegagalan dalam 15 menit: kunci, arahkan ke induksi tatap muka
        $msg = $L('ind_failed', ['s' => $pct, 'n' => $mark]);
        $locked = sec_lock_remaining('induksi', $t) > 0;
    }
}

$other = $lang === 'en' ? 'id' : 'en';
kont_pub_top($L('ind_title'), $lang, !$done);
?>
  <p class="pub-lang"><a href="induksi.php?t=<?= e($t) ?>&lang=<?= $other ?>"><?= e($L('lang_switch')) ?></a></p>
<?php if ($cancelled): ?>
  <div class="vf-ico red"><?= icon('shieldx', 38) ?></div>
  <h1><?= e($name) ?></h1><p class="vf-note"><?= e($L('cancelled')) ?></p>

<?php elseif ($done): ?>
  <div class="vf-ico"><?= icon('shieldcheck', 38) ?></div>
  <p class="vf-eyebrow"><?= e(mb_strtoupper($L('ind_passed'))) ?></p>
  <h1><?= e($name) ?></h1>
  <?php if ($type === 'visit'):
      $dec = kont_visit_decision($row); $to = (string)(($row['valid_until'] ?? '') ?: $row['visit_date']); $area = (string)($row['area_risk'] ?: 'Area Umum (Kantor)'); ?>
    <p class="vf-note"><?= e($L('pass_show')) ?></p>
    <div class="qr-box"><?= QrCode::svg(kont_pass_url($t), 220) ?></div>
    <dl class="vf-rows" style="margin-top:18px">
      <div class="vf-row"><dt><?= e($L('f_company')) ?></dt><dd><?= e($row['company'] ?: '—') ?></dd></div>
      <div class="vf-row"><dt><?= e($L('pass_host')) ?></dt><dd><?= e($row['host_name'] ?: '—') ?></dd></div>
      <div class="vf-row"><dt><?= e($L('pass_valid')) ?></dt><dd><?= e(fdate($row['visit_date'])) ?><?= $to !== (string)$row['visit_date'] ? ' – ' . e(fdate($to)) : '' ?></dd></div>
      <div class="vf-row"><dt><?= e($L('pass_area')) ?></dt><dd><?= e(kont_label(KONT_AREAS, $area, $lang)) ?></dd></div>
      <div class="vf-row"><dt><?= e($L('pass_ppe')) ?></dt><dd><?= e(kont_ppe_text($area, $lang)) ?></dd></div>
      <div class="vf-row"><dt><?= e($L('ind_score')) ?></dt><dd><?= $row['induction_score'] !== null ? (int)$row['induction_score'] . '%' : '—' ?></dd></div>
    </dl>
    <?php if (!$dec['ok']): ?><p class="vf-state"><?= e(implode(' ', $dec['reasons'])) ?></p><?php endif ?>
    <p class="vf-note"><?= e($L('pass_note')) ?></p>
  <?php else: ?>
    <p class="vf-note"><?= e($L('worker_done')) ?></p>
    <dl class="vf-rows">
      <div class="vf-row"><dt><?= e($L('pass_valid')) ?></dt><dd><?= e(fdate($row['induction_expiry'])) ?></dd></div>
      <div class="vf-row"><dt><?= e($L('ind_score')) ?></dt><dd><?= $row['induction_score'] !== null ? (int)$row['induction_score'] . '%' : '—' ?></dd></div>
    </dl>
    <div class="qr-box"><?= QrCode::svg(kont_pass_url($t), 200) ?></div>
  <?php endif ?>

<?php elseif ($locked): ?>
  <div class="vf-ico amber"><?= icon('shieldalert', 38) ?></div>
  <h1><?= e($name) ?></h1>
  <?php if ($msg): ?><div class="alert red" style="text-align:left"><?= e($msg) ?></div><?php endif ?>
  <p class="vf-note"><?= e($L('ind_locked')) ?></p>

<?php else:
  $topics = kont_topics($aud, $lang);
  $qs = kont_questions($aud, $lang, kont_question_count());
  $_SESSION['_ind_q'][$t] = array_map('intval', array_column($qs, 'id'));
  ?>
  <h1><?= e($L('ind_title')) ?></h1>
  <p class="vf-note"><?= e($name) ?> · <?= e($L('ind_read')) ?></p>
  <?php if (!$topics || count($qs) < 1): ?>
    <p class="vf-state"><?= e($L('ind_none')) ?></p>
  <?php else: ?>
  <?php if ($msg): ?><div class="alert red" style="text-align:left"><?= e($msg) ?></div><?php endif ?>
  <?php if ($wrong): ?>
    <div class="pub-review"><b><?= e($L('ind_review')) ?></b>
      <?php foreach ($wrong as $w): $k = 'opt_' . strtolower($w['correct']); $g = $w['given'] !== '' ? $w['opt_' . strtolower($w['given'])] : '—'; ?>
        <div><p><?= e($w['question']) ?></p>
        <small><?= e($L('ind_yours')) ?>: <?= e($g) ?> · <?= e($L('ind_correct')) ?>: <b><?= e($w[$k]) ?></b></small>
        <?php if (!empty($w['explanation'])): ?><small><?= e($w['explanation']) ?></small><?php endif ?></div>
      <?php endforeach ?></div>
  <?php endif ?>
  <?php foreach ($topics as $tp): ?>
    <section class="pub-topic"><h2><?= e($tp['title']) ?></h2><?= kont_render_body((string)$tp['body']) ?></section>
  <?php endforeach ?>
  <form method="post" class="pub-form" autocomplete="off">
    <input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="t" value="<?= e($t) ?>"><input type="hidden" name="lang" value="<?= e($lang) ?>">
    <h2 class="pub-h2"><?= e($L('ind_quiz')) ?> <small><?= e($L('ind_mark', ['n' => $mark])) ?></small></h2>
    <?php $n = 0; foreach ($qs as $q): $n++; ?>
      <fieldset class="pub-q"><legend><?= $n ?>. <?= e($q['question']) ?></legend>
        <?php foreach (['A' => 'opt_a', 'B' => 'opt_b', 'C' => 'opt_c', 'D' => 'opt_d'] as $letter => $col): if (trim((string)$q[$col]) === '') continue; ?>
          <label class="pub-opt"><input type="radio" name="a[<?= (int)$q['id'] ?>]" value="<?= $letter ?>" required> <span><b><?= $letter ?>.</b> <?= e($q[$col]) ?></span></label>
        <?php endforeach ?>
      </fieldset>
    <?php endforeach ?>
    <label class="pub-check"><input type="checkbox" name="decl" value="1" required> <span><?= e($L('ind_declare')) ?></span></label>
    <button class="btn primary wide" type="submit"><?= e($L('ind_submit')) ?></button>
  </form>
  <?php endif ?>
<?php endif;
kont_pub_bottom();
