<?php
// Pendaftaran tamu PUBLIK (tanpa login): QR pada poster di gerbang membuka halaman ini.
// Alur: isi data -> induksi keselamatan (induksi.php) -> QR pass untuk petugas keamanan.
require_once __DIR__ . '/includes/bootstrap.php';
kont_pub_headers();

$lang = kont_lang((string)($_GET['lang'] ?? $_POST['lang'] ?? 'id'));
$L = fn(string $k, array $r = []): string => kont_t($k, $lang, $r);
$ready = kont_ready();
$open = $ready && kont_self_register();
$err = ''; $old = [];
$fields = ['visitor_name', 'company', 'phone', 'id_last4', 'host_name', 'purpose', 'area_risk', 'vehicle_no'];

if ($open && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    foreach ($fields as $f) $old[$f] = trim((string)($_POST[$f] ?? ''));
    $ip = sec_ip();
    if (trim((string)($_POST['website'] ?? '')) !== '') { http_response_code(400); exit; }   // kolom jebakan untuk bot
    if (sec_lock_remaining('tamu_reg', $ip) > 0) $err = $L('err_rate');
    else {
        sec_fail('tamu_reg', $ip, 12);   // setiap pengiriman dihitung: maks. 12 per 15 menit per alamat IP
        $cap = db()->query("SELECT COUNT(*) FROM visits WHERE source = 'Mandiri' AND DATE(created_at) = CURDATE()")->fetchColumn();
        if ((int)$cap >= kont_daily_cap()) $err = $L('err_cap');
        elseif ($old['visitor_name'] === '' || $old['company'] === '' || $old['phone'] === '' || $old['host_name'] === '' || empty($_POST['consent'])
            || !isset(KONT_PURPOSES[$old['purpose']]) || !isset(KONT_AREAS[$old['area_risk']])) $err = $L('err_required');
        elseif (mb_strlen($old['id_last4']) !== 4) $err = $L('err_id4');
        else {
            $tok = bin2hex(random_bytes(16)); $today = date('Y-m-d'); $pdo = db();
            $pdo->prepare("INSERT INTO visits (visitor_name, company, id_last4, phone, purpose, host_name, area_risk, visit_date, valid_until, vehicle_no, source, status, induction_status, lang, consent_at, reg_ip, token)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)")
                ->execute([mb_substr($old['visitor_name'], 0, 190), mb_substr($old['company'], 0, 190), $old['id_last4'], mb_substr($old['phone'], 0, 60),
                    $old['purpose'], mb_substr($old['host_name'], 0, 190), $old['area_risk'], $today, $today, mb_substr($old['vehicle_no'], 0, 30) ?: null,
                    'Mandiri', 'Menunggu Induksi', 'Belum', $lang, date('Y-m-d H:i:s'), $ip, $tok]);
            $id = (int)$pdo->lastInsertId();
            $code = sprintf('TMU-%s-%04d', date('Y'), $id);
            $pdo->prepare('UPDATE visits SET code = ? WHERE id = ?')->execute([$code, $id]);
            audit_log('create', 'visits', $id, $code, 'Tamu mendaftar sendiri lewat QR: ' . $old['visitor_name'] . ' (' . $old['company'] . ')', null,
                ['id' => null, 'name' => 'Tamu (pendaftaran mandiri)', 'role' => null]);
            header('Location: induksi.php?t=' . $tok . '&lang=' . $lang); exit;
        }
    }
}

kont_pub_top($L('reg_title'), $lang);
$other = $lang === 'en' ? 'id' : 'en';
?>
  <p class="pub-lang"><a href="tamu.php?lang=<?= $other ?>"><?= e($L('lang_switch')) ?></a></p>
  <h1><?= e($L('reg_title')) ?></h1>
<?php if (!$ready): ?>
  <p class="vf-note">Layanan belum siap. Hubungi administrator. / Service not ready. Please contact the administrator.</p>
<?php elseif (!$open): ?>
  <p class="vf-note"><?= e($L('closed')) ?></p>
<?php else: ?>
  <p class="vf-note"><?= e($L('reg_intro')) ?></p>
  <?php if ($err): ?><div class="alert red" style="text-align:left"><?= e($err) ?></div><?php endif ?>
  <form method="post" class="pub-form" autocomplete="off">
    <input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="lang" value="<?= e($lang) ?>">
    <div style="position:absolute;left:-9999px" aria-hidden="true"><input type="text" name="website" tabindex="-1" autocomplete="off"></div>
    <label><span><?= e($L('f_name')) ?> *</span><input type="text" name="visitor_name" maxlength="190" required value="<?= e($old['visitor_name'] ?? '') ?>"></label>
    <label><span><?= e($L('f_company')) ?> *</span><input type="text" name="company" maxlength="190" required value="<?= e($old['company'] ?? '') ?>"></label>
    <label><span><?= e($L('f_phone')) ?> *</span><input type="tel" name="phone" maxlength="60" required value="<?= e($old['phone'] ?? '') ?>"></label>
    <label><span><?= e($L('f_id4')) ?> *</span><input type="text" name="id_last4" maxlength="4" minlength="4" required value="<?= e($old['id_last4'] ?? '') ?>"></label>
    <label><span><?= e($L('f_host')) ?> *</span><input type="text" name="host_name" maxlength="190" required value="<?= e($old['host_name'] ?? '') ?>"></label>
    <label><span><?= e($L('f_purpose')) ?> *</span><select name="purpose" required>
      <?php foreach (KONT_PURPOSES as $v => $en): ?><option value="<?= e($v) ?>"<?= ($old['purpose'] ?? '') === $v ? ' selected' : '' ?>><?= e($lang === 'en' ? $en : $v) ?></option><?php endforeach ?></select></label>
    <label><span><?= e($L('f_area')) ?> *</span><select name="area_risk" required>
      <?php foreach (KONT_AREAS as $v => $en): ?><option value="<?= e($v) ?>"<?= ($old['area_risk'] ?? '') === $v ? ' selected' : '' ?>><?= e($lang === 'en' ? $en : $v) ?></option><?php endforeach ?></select></label>
    <label><span><?= e($L('f_vehicle')) ?></span><input type="text" name="vehicle_no" maxlength="30" value="<?= e($old['vehicle_no'] ?? '') ?>"></label>
    <label class="pub-check"><input type="checkbox" name="consent" value="1" required> <span><?= e($L('f_consent')) ?></span></label>
    <button class="btn primary wide" type="submit"><?= e($L('btn_register')) ?></button>
  </form>
<?php endif;
kont_pub_bottom();
