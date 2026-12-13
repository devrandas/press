<?php
/**
 * Tampilan mobile / PWA untuk pengguna lapangan: tag PWA, kerangka halaman mobile, navigasi bawah,
 * token QR aset, dan skema database pendukung (dibuat otomatis; atau jalankan migrate_mobile.sql).
 * File ini ringan dan dimuat bootstrap. Logika berat (laporan, inspeksi) ada di mobile_report.php / inspeksi.php.
 */

/** Tag <head> PWA: manifest, warna tema, ikon layar utama iOS */
function pwa_head(): string
{
    return '<link rel="manifest" href="manifest.php">'
        . '<meta name="theme-color" content="#0f766e">'
        . '<meta name="mobile-web-app-capable" content="yes"><meta name="apple-mobile-web-app-capable" content="yes">'
        . '<meta name="apple-mobile-web-app-status-bar-style" content="default">'
        . '<meta name="apple-mobile-web-app-title" content="' . e(mb_substr(trim((string)(brand()['name'] ?? 'QHSES')), 0, 12)) . '">'
        . '<link rel="apple-touch-icon" href="assets/icons/apple-touch-icon.png">';
}
/** Skrip PWA: pendaftaran service worker, status jaringan, tombol pasang, sinkron antrean */
function pwa_scripts(): string { return '<script src="assets/pwa.js" defer></script>'; }

// ---------------------------------------------------------------- mode lapangan publik (tanpa login)

/** Menu Lapangan (HP) dapat dipakai tanpa login: beranda, lapor near miss, dan info aset dari QR. FIELD_PUBLIC=0 di .env mengembalikan wajib login. */
function field_public(): bool { return (string)env('FIELD_PUBLIC', '1') !== '0'; }

function mobile_is_phone(): bool
{
    return (bool)preg_match('/Android.+Mobile|iPhone|iPod|Windows Phone|Opera Mini|BlackBerry|webOS/i', (string)($_SERVER['HTTP_USER_AGENT'] ?? ''));
}

/**
 * Di HP, halaman awal (login / dashboard) otomatis membuka beranda lapangan (m.php).
 * ?desktop=1 -> tetap di versi lengkap (diingat 12 jam lewat cookie); ?lapangan=1 -> kembali ke beranda lapangan.
 */
function mobile_autoland(): void
{
    if (PHP_SAPI === 'cli' || headers_sent()) return;
    $ck = ['path' => '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'];
    if (!empty($_GET['desktop'])) { setcookie('qhses_view', 'desktop', $ck + ['expires' => time() + 43200]); return; }
    if (!empty($_GET['lapangan'])) { setcookie('qhses_view', '', $ck + ['expires' => time() - 3600]); header('Location: m.php'); exit; }
    if (($_COOKIE['qhses_view'] ?? '') === 'desktop' || ($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET' || !empty($_GET['next']) || !mobile_is_phone()) return;
    header('Location: m.php'); exit;
}

/** Pembatas laju untuk pengiriman tanpa login: maksimal $max kiriman per IP dalam $window detik. true = boleh; kiriman dicatat. */
function field_rate_ok(string $kind, int $max, int $window = 3600): bool
{
    try {
        $pdo = db();
        $pdo->exec("CREATE TABLE IF NOT EXISTS `public_field_log` (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, kind VARCHAR(20) NOT NULL, ip VARCHAR(45) NOT NULL, created_at DATETIME NOT NULL,
            KEY k_pf (kind, ip, created_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        if (mt_rand(1, 50) === 1) $pdo->exec('DELETE FROM public_field_log WHERE created_at < (NOW() - INTERVAL 2 DAY)');
        $s = $pdo->prepare('SELECT COUNT(*) FROM public_field_log WHERE kind = ? AND ip = ? AND created_at > ?');
        $s->execute([$kind, sec_ip(), date('Y-m-d H:i:s', time() - $window)]);
        if ((int)$s->fetchColumn() >= $max) return false;
        $pdo->prepare('INSERT INTO public_field_log (kind, ip, created_at) VALUES (?,?,NOW())')->execute([$kind, sec_ip()]);
        return true;
    } catch (Throwable $e) { error_log('QHSES field_rate_ok: ' . $e->getMessage()); return false; }   // gagal mencatat: tolak (aman)
}

/** Navigasi bawah (hanya tampil di layar sempit lewat CSS) */
function mobile_nav(string $active = ''): void
{
    $items = user()
        ? [['m.php', 'Beranda', 'grid', 'home'], ['lapor.php', 'Lapor', 'siren', 'lapor'], ['scan.php', 'Scan QR', 'qr', 'scan'],
           ['inspeksi_aset.php', 'Inspeksi', 'clipboard', 'inspeksi'], ['index.php?desktop=1', 'Menu', 'menu', 'dashboard']]
        : [['m.php', 'Beranda', 'grid', 'home'], ['lapor.php', 'Lapor', 'siren', 'lapor'], ['scan.php', 'Scan QR', 'qr', 'scan'],
           ['login.php?next=m.php', 'Masuk', 'login', 'masuk']];
    echo '<nav class="m-nav" aria-label="Navigasi lapangan">';
    foreach ($items as [$href, $label, $ic, $id]) {
        echo '<a href="' . e($href) . '" class="' . ($active === $id ? 'on ' : '') . ($id === 'scan' ? 'hero' : '') . '"' . ($active === $id ? ' aria-current="page"' : '') . '>' . icon($ic, 22) . '<span>' . e($label) . '</span></a>';
    }
    echo '</nav>';
}

/** Kerangka halaman mobile ramping (tanpa sidebar). $o: back (url) */
function mobile_top(string $title, string $active = '', array $o = []): void
{
    $u = user(); ?><!doctype html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<meta name="referrer" content="no-referrer"><meta name="robots" content="noindex">
<title><?= e($title) ?> · <?= e(brand_title()) ?></title>
<?= brand_favicon() ?><?= pwa_head() ?>
<link rel="stylesheet" href="assets/style.css"><link rel="stylesheet" href="assets/mobile.css"><?= theme_head() ?></head>
<body class="m-body">
<header class="m-top">
  <?php if (!empty($o['back'])): ?><a class="m-back" href="<?= e($o['back']) ?>" aria-label="Kembali"><?= icon('back', 22) ?></a>
  <?php else: ?><span class="m-logo"><?= brand_logo_html() ?></span><?php endif ?>
  <h1><?= e($title) ?></h1>
  <a href="m.php#antrean" class="m-pill" id="net-pill" data-state="online" aria-live="polite"><i></i><span>Online</span></a>
  <?= theme_toggle('m') ?>
</header>
<div class="m-bar" id="net-bar" hidden role="status"></div>
<main class="m-main">
<?php }
function mobile_bottom(string $active = ''): void { ?>
</main>
<?php mobile_nav($active) ?>
<div class="m-install" id="install" hidden>
  <span id="install-txt">Pasang aplikasi di layar HP</span>
  <button type="button" id="install-btn" class="btn primary">Pasang</button><button type="button" id="install-x" class="m-x" aria-label="Tutup">×</button>
</div>
<?= pwa_scripts() ?>
<?php ptw_popup_render() ?>
<?php overstay_popup_render() ?>
</body></html>
<?php }

// ---------------------------------------------------------------- skema & token QR aset

/** Pastikan tabel mobile_submissions + kolom equipment.qr_token ada, dan semua aset punya token. */
function mobile_ensure_schema(): bool
{
    if (!empty($_SESSION['_mobile_schema'])) return true;
    try {
        $pdo = db();
        $pdo->exec("CREATE TABLE IF NOT EXISTS `mobile_submissions` (
            uuid CHAR(36) NOT NULL PRIMARY KEY,
            user_id INT NOT NULL,
            entity VARCHAR(20) NOT NULL,
            record_id INT NOT NULL DEFAULT 0,
            code VARCHAR(60) NULL,
            created_at DATETIME NOT NULL,
            KEY k_ms_user (user_id, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $has = (int)$pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='equipment' AND COLUMN_NAME='qr_token'")->fetchColumn();
        if (!$has) $pdo->exec('ALTER TABLE `equipment` ADD COLUMN `qr_token` CHAR(32) NULL, ADD UNIQUE KEY `uq_equipment_qr` (`qr_token`)');
        $ids = $pdo->query('SELECT id FROM equipment WHERE qr_token IS NULL')->fetchAll(PDO::FETCH_COLUMN);
        if ($ids) {
            $up = $pdo->prepare('UPDATE equipment SET qr_token = ? WHERE id = ? AND qr_token IS NULL');
            foreach ($ids as $id) $up->execute([bin2hex(random_bytes(16)), $id]);
        }
        $_SESSION['_mobile_schema'] = 1;
        return true;
    } catch (Throwable $e) {
        error_log('QHSES mobile schema: ' . $e->getMessage());
        return false;
    }
}
function mobile_require_schema(): void
{
    if (!mobile_ensure_schema()) {
        http_response_code(500);
        exit('Database belum dimigrasi untuk fitur mobile. Jalankan migrate_mobile.sql di phpMyAdmin (lihat README).');
    }
}

function asset_qr_valid(string $t): bool { return (bool)preg_match('/^[a-f0-9]{32}$/', $t); }
function asset_by_token(string $t): ?array
{
    if (!asset_qr_valid($t)) return null;
    $s = db()->prepare('SELECT * FROM equipment WHERE qr_token = ? AND deleted_at IS NULL');
    $s->execute([$t]);
    return $s->fetch() ?: null;
}
/** Token QR aset; dibuat bila belum ada */
function asset_qr_token(array $eq): string
{
    if (!empty($eq['qr_token'])) return (string)$eq['qr_token'];
    $t = bin2hex(random_bytes(16));
    db()->prepare('UPDATE equipment SET qr_token = ? WHERE id = ? AND qr_token IS NULL')->execute([$t, (int)$eq['id']]);
    $s = db()->prepare('SELECT qr_token FROM equipment WHERE id = ?'); $s->execute([(int)$eq['id']]);
    return (string)$s->fetchColumn();
}
function asset_qr_url(string $token): string { return ptw_base_url() . '/scan.php?t=' . $token; }
