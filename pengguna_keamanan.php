<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';
require_login();
if (user()['role'] !== 'admin') { http_response_code(403); exit('Akses ditolak'); }
$me = user(); $pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $id = (int)($_POST['id'] ?? 0); $act = $_POST['action'] ?? '';
    $s = $pdo->prepare('SELECT id, name, email FROM users WHERE id=? AND deleted_at IS NULL'); $s->execute([$id]); $t = $s->fetch();
    if (!$t) { flash('Pengguna tidak ditemukan.', 'red'); }
    elseif ($act === 'unlock') {
        sec_clear('login', $t['email']); sec_clear('pw', 'u' . $t['id']); sec_clear('2fa', 'u' . $t['id']);
        audit_log('security', 'users', (int)$t['id'], (string)$t['email'], 'Penguncian login dibuka oleh admin');
        flash('Penguncian ' . $t['email'] . ' dibuka.');
    }
    elseif ($act === 'link') {
        $raw = sec_reset_token((int)$t['id'], 60);
        audit_log('security', 'users', (int)$t['id'], (string)$t['email'], 'Tautan reset password (60 menit) dibuat oleh admin');
        flash('Tautan reset untuk ' . $t['email'] . ' (berlaku 60 menit, sekali pakai, hanya tampil sekarang - kirim langsung ke yang bersangkutan): ' . sec_base_url() . '/reset_password.php?t=' . $raw);
    }
    elseif ($act === 'force') {
        $pdo->prepare('UPDATE users SET must_change_password=1 WHERE id=?')->execute([$t['id']]);
        audit_log('security', 'users', (int)$t['id'], (string)$t['email'], 'Wajib ganti password ditetapkan oleh admin');
        flash($t['email'] . ' wajib mengganti password pada login berikutnya.');
    }
    elseif ($act === 'reset2fa') {
        if ((int)$t['id'] === (int)$me['id']) flash('Atur 2FA akun sendiri lewat menu Keamanan Akun.', 'red');
        else {
            $pdo->prepare('UPDATE users SET totp_enabled=0, totp_secret=NULL, totp_last_step=NULL, recovery_codes=NULL WHERE id=?')->execute([$t['id']]);
            audit_log('security', 'users', (int)$t['id'], (string)$t['email'], '2FA direset oleh admin');
            flash('2FA ' . $t['email'] . ' direset. Admin tersebut harus mengaturnya ulang saat login berikutnya.');
        }
    }
    header('Location: pengguna_keamanan.php'); exit;
}
$users = $pdo->query('SELECT id, name, email, role, is_active, totp_enabled, last_login_at, last_login_ip, must_change_password FROM users WHERE deleted_at IS NULL ORDER BY name')->fetchAll();
$fl = flash();
layout_top('Keamanan Pengguna', 'pengguna_keamanan');
?>
<div class="page-head"><div><p class="mono eyebrow">PENGATURAN · ADMIN</p><h1>Keamanan Pengguna</h1>
  <p class="muted">Buka kunci akun, buat tautan reset password, wajibkan ganti password, dan reset 2FA. Akun terkunci otomatis <?= SEC_LOCK_SECONDS / 60 ?> menit setelah <?= SEC_MAX_FAILS ?> kali gagal login.</p></div></div>
<?php if ($fl): ?><div class="alert <?= $fl[1] === 'ok' ? 'green' : 'red' ?>" style="word-break:break-all"><?= e($fl[0]) ?></div><?php endif ?>
<div class="card"><div class="tbl-wrap"><table class="tbl">
  <thead><tr><th>Nama</th><th>Email</th><th>Hak akses</th><th>Status</th><th>2FA</th><th>Login terakhir</th><th>Aksi</th></tr></thead>
  <tbody>
  <?php foreach ($users as $u): $lock = sec_lock_remaining('login', $u['email']); ?>
    <tr>
      <td><b><?= e($u['name']) ?></b></td><td><?= e($u['email']) ?></td><td><?= badge($u['role']) ?></td>
      <td><?= badge($u['is_active']) ?><?php if ($lock > 0): ?> <span class="badge b-red">Terkunci <?= (int)ceil($lock / 60) ?> mnt</span><?php endif ?><?php if ($u['must_change_password']): ?> <span class="badge b-amber">Wajib ganti password</span><?php endif ?></td>
      <td><?= $u['totp_enabled'] ? '<span class="badge b-green">Aktif</span>' : '<span class="badge b-gray">Tidak</span>' ?></td>
      <td><?= $u['last_login_at'] ? e(fdate($u['last_login_at'])) . ' <small class="muted">' . e(date('H:i', strtotime($u['last_login_at']))) . ' · ' . e((string)$u['last_login_ip']) . '</small>' : '<span class="muted">belum pernah</span>' ?></td>
      <td><div class="sec-act">
        <?php foreach ([['unlock', 'Buka kunci', ''], ['link', 'Tautan reset', ''], ['force', 'Wajib ganti', ''], ['reset2fa', 'Reset 2FA', 'Reset 2FA pengguna ini?']] as [$a, $l, $c]):
            if ($a === 'reset2fa' && !$u['totp_enabled']) continue; ?>
          <form method="post"<?= $c ? ' onsubmit="return confirm(\'' . e($c) . '\')"' : '' ?>><input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>"><button class="btn sm" name="action" value="<?= $a ?>"><?= e($l) ?></button></form>
        <?php endforeach ?>
      </div></td>
    </tr>
  <?php endforeach ?>
  </tbody></table></div></div>
<?php layout_bottom();
