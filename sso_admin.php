<?php
// Admin: status & diagnostik Single Sign-On, cakupan Email karyawan, dan tautan identitas SSO -> akun.
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';
require_login();
if ((user()['role'] ?? '') !== 'admin') { http_response_code(403); exit('Akses ditolak'); }
$schemaOk = sso_ensure_schema();
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if ($schemaOk && ($_POST['do'] ?? '') === 'unlink') {
        $s = $pdo->prepare('SELECT i.id, i.email, u.id AS uid, u.name FROM sso_identities i JOIN users u ON u.id = i.user_id WHERE i.id = ?');
        $s->execute([(int)($_POST['id'] ?? 0)]);
        if ($r = $s->fetch()) {
            $pdo->prepare('DELETE FROM sso_identities WHERE id = ?')->execute([(int)$r['id']]);
            audit_log('security', 'users', (int)$r['uid'], (string)$r['email'], 'Tautan identitas SSO diputus oleh admin');
            flash('Tautan SSO ' . $r['name'] . ' diputus. Login SSO berikutnya dipasangkan ulang lewat email karyawan.');
        }
    }
    header('Location: sso_admin.php'); exit;
}

$problem = sso_config_problem();
$enabled = (string)env('SSO_ENABLED', '0') === '1';
$ready = $enabled && $problem === null;
$check = isset($_GET['cek']) && $problem === null;
$disc = $jwks = null;
if ($check) { $disc = sso_discovery(true); if ($disc) $jwks = sso_jwks((string)$disc['jwks_uri'], true); }

$empWhere = "e.deleted_at IS NULL AND COALESCE(e.status,'') <> 'Nonaktif'";
$tot = $withMail = $noMailAcc = 0; $dups = $missing = $ids = [];
if ($schemaOk) {
    $tot = (int)$pdo->query("SELECT COUNT(*) FROM employees e WHERE $empWhere")->fetchColumn();
    $withMail = (int)$pdo->query("SELECT COUNT(*) FROM employees e WHERE $empWhere AND e.email IS NOT NULL AND TRIM(e.email) <> ''")->fetchColumn();
    $dups = $pdo->query("SELECT LOWER(TRIM(e.email)) AS em, COUNT(*) AS n FROM employees e WHERE $empWhere AND e.email IS NOT NULL AND TRIM(e.email) <> ''
        GROUP BY LOWER(TRIM(e.email)) HAVING COUNT(*) > 1 ORDER BY n DESC LIMIT 20")->fetchAll();
    $noMailAcc = (int)$pdo->query("SELECT COUNT(*) FROM employees e JOIN users u ON u.employee_id = e.id AND u.deleted_at IS NULL
        WHERE $empWhere AND (e.email IS NULL OR TRIM(e.email) = '')")->fetchColumn();
    $missing = $pdo->query("SELECT e.id, e.nik, e.name, u.email AS user_email FROM employees e JOIN users u ON u.employee_id = e.id AND u.deleted_at IS NULL
        WHERE $empWhere AND (e.email IS NULL OR TRIM(e.email) = '') ORDER BY e.name LIMIT 20")->fetchAll();
    $ids = $pdo->query('SELECT i.id, i.email, i.issuer, i.created_at, i.last_login_at, u.name, u.role, u.is_active
        FROM sso_identities i JOIN users u ON u.id = i.user_id ORDER BY COALESCE(i.last_login_at, i.created_at) DESC LIMIT 100')->fetchAll();
}
$fl = flash();
$row = function (string $label, string $tone, string $text): string {
    return '<tr><td style="width:230px"><b>' . e($label) . '</b></td><td style="width:110px"><span class="badge b-' . e($tone) . '">'
        . ($tone === 'green' ? 'OK' : ($tone === 'red' ? 'Perlu tindakan' : ($tone === 'amber' ? 'Perhatian' : 'Info'))) . '</span></td><td>' . e($text) . '</td></tr>';
};
layout_top('Single Sign-On', 'sso');
?>
<div class="page-head"><div><p class="mono eyebrow">PENGATURAN · ADMIN</p><h1>Single Sign-On</h1>
  <p class="muted">Login lewat Google Workspace, Microsoft Entra ID (Active Directory) atau penyedia OIDC lain. Akun dipasangkan ke data Karyawan lewat kolom <b>Email</b>, jadi tidak ada akun yang dikelola dobel. Pengaturan ada di file <code>.env</code> (lihat README).</p></div>
  <div class="head-acts"><?php if ($problem === null): ?><a class="btn" href="sso_admin.php?cek=1"><?= icon('activity', 15) ?> Uji koneksi ke penyedia identitas</a><?php endif ?></div></div>
<?php if ($fl): ?><div class="alert <?= $fl[1] === 'ok' ? 'green' : 'red' ?>"><?= e($fl[0]) ?></div><?php endif ?>

<section class="card pad">
  <h3>Status konfigurasi</h3>
  <div class="tbl-wrap"><table class="tbl"><tbody>
    <?= $row('SSO_ENABLED', $ready ? 'green' : ($enabled ? 'red' : 'gray'), $ready ? 'SSO aktif. Tombol masuk tampil di halaman login.' : ($enabled ? 'Diaktifkan, tetapi belum bisa dipakai: ' . (string)$problem : 'SSO belum diaktifkan (SSO_ENABLED=1 di .env).')) ?>
    <?= $row('Penyedia identitas', $problem === null ? 'green' : 'gray', sso_provider() !== '' ? sso_provider() . ' · ' . sso_issuer_url() : 'SSO_PROVIDER belum diisi.') ?>
    <?= $row('Alamat pengalihan (redirect URI)', $problem === null ? 'blue' : 'gray', APP_URL !== '' ? sso_redirect_uri() . '   ← daftarkan persis seperti ini di Google Cloud Console / Entra ID' : 'APP_URL belum diisi.') ?>
    <?= $row('Kebijakan', 'blue', 'Buat akun otomatis (SSO_JIT): ' . (sso_jit() ? 'ya' : 'tidak') . ' · Peran akun baru: ' . sso_default_role() . ' · Wajib SSO (SSO_ENFORCE): ' . (sso_enforced() ? 'ya, kecuali admin' : 'tidak') . ' · MFA diserahkan ke penyedia identitas: ' . (sso_trust_idp_mfa() ? 'ya' : 'tidak, 2FA aplikasi tetap diminta')) ?>
    <?php if ($check): ?>
      <?= $row('Discovery OpenID', $disc ? 'green' : 'red', $disc ? 'Terhubung. Penerbit: ' . $disc['issuer'] : 'Gagal mengambil konfigurasi dari penyedia identitas. Periksa SSO_ISSUER / SSO_TENANT, koneksi keluar server, dan sertifikat TLS.') ?>
      <?php if ($disc): ?><?= $row('Kunci penandatangan (JWKS)', $jwks ? 'green' : 'red', $jwks ? count($jwks['keys']) . ' kunci tersedia.' : 'Gagal mengambil JWKS.') ?><?php endif ?>
    <?php endif ?>
  </tbody></table></div>
</section>

<section class="card pad">
  <h3>Cakupan Email karyawan</h3>
  <?php if (!$schemaOk): ?>
    <div class="alert red">Tabel / kolom SSO belum bisa dibuat otomatis (user MySQL tanpa hak CREATE / ALTER). Jalankan <code>migrate_sso.sql</code> di phpMyAdmin, lalu muat ulang.</div>
  <?php else: ?>
    <p><?= $withMail ?> dari <?= $tot ?> karyawan aktif sudah punya Email. <?= $noMailAcc ? '<b>' . $noMailAcc . ' karyawan yang sudah punya akun belum berEmail</b>, sehingga tidak bisa masuk lewat SSO.' : 'Semua karyawan yang punya akun sudah berEmail.' ?>
      Isi lewat <a href="module.php?m=employees"><u>Master &gt; Karyawan</u></a> atau <a href="import.php?m=employees"><u>Impor Excel</u></a> (kolom <i>Email Kantor</i>).</p>
    <?php if ($dups): ?><div class="alert red">Email dipakai lebih dari satu karyawan (login SSO ditolak sampai dirapikan):
      <?php foreach ($dups as $d): ?><br><span class="mono"><?= e($d['em']) ?></span> (<?= (int)$d['n'] ?> karyawan)<?php endforeach ?></div><?php endif ?>
    <?php if ($missing): ?>
      <div class="tbl-wrap"><table class="tbl"><thead><tr><th>NIK</th><th>Nama</th><th>Akun (Email / User ID)</th><th class="r">Aksi</th></tr></thead><tbody>
        <?php foreach ($missing as $m): ?><tr><td class="mono"><?= e($m['nik']) ?></td><td><?= e($m['name']) ?></td><td><?= e($m['user_email']) ?></td>
          <td class="r"><a class="btn sm" href="module.php?m=employees&amp;a=edit&amp;id=<?= (int)$m['id'] ?>">Isi Email</a></td></tr><?php endforeach ?>
      </tbody></table></div>
      <?php if ($noMailAcc > count($missing)): ?><p class="muted">Menampilkan <?= count($missing) ?> pertama dari <?= $noMailAcc ?>.</p><?php endif ?>
    <?php endif ?>
  <?php endif ?>
</section>

<section class="card pad">
  <h3>Identitas SSO yang tertaut ke akun</h3>
  <div class="tbl-wrap"><table class="tbl">
    <thead><tr><th>Akun</th><th>Email di penyedia identitas</th><th>Hak akses</th><th>Terakhir masuk</th><th class="r">Aksi</th></tr></thead>
    <tbody>
    <?php if (!$ids): ?><tr><td colspan="5" class="empty">Belum ada akun yang masuk lewat SSO.</td></tr><?php endif ?>
    <?php foreach ($ids as $i): ?>
      <tr><td><b><?= e($i['name']) ?></b><?= $i['is_active'] !== 'Aktif' ? ' ' . badge('Nonaktif') : '' ?></td><td><?= e($i['email']) ?></td><td><?= badge($i['role']) ?></td>
        <td><?= $i['last_login_at'] ? e(fdate($i['last_login_at'])) . ' ' . e(date('H.i', strtotime((string)$i['last_login_at']))) : '—' ?></td>
        <td class="r"><form method="post" onsubmit="return confirm('Putuskan tautan SSO akun ini? Login SSO berikutnya dipasangkan ulang lewat email karyawan.')">
          <input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="unlink"><input type="hidden" name="id" value="<?= (int)$i['id'] ?>">
          <button class="btn sm danger-o">Putuskan</button></form></td></tr>
    <?php endforeach ?>
    </tbody></table></div>
  <p class="muted">Memutus tautan berguna bila seseorang berganti akun di penyedia identitas. Akunnya sendiri tidak dihapus.</p>
</section>
<?php layout_bottom();
