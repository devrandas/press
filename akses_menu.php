<?php
// Admin: atur menu yang boleh dibuka tiap akun. Default role = menu bawaan peran; Atur manual = menu bawaan + menu tambahan (centang).
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';
require_login();
if ((user()['role'] ?? '') !== 'admin') { http_response_code(403); exit('Akses ditolak'); }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $err = menu_save((int)($_POST['user_id'] ?? 0), (string)($_POST['mode'] ?? ''), (array)($_POST['extra'] ?? []));
    flash($err ?? 'Akses menu disimpan.', $err ? 'red' : 'ok');
    header('Location: akses_menu.php'); exit;
}

$users = menu_users_list();
$catalog = menu_catalog();
$fl = flash();
$J = JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
layout_top('Akses Menu User', 'akses_menu');
?>
<style>
.am-chip{display:inline-flex;align-items:center;gap:6px;border:1.5px solid var(--ink);background:#fff;border-radius:8px;padding:5px 10px;font:500 12px var(--f);color:var(--ink);cursor:pointer}
.am-chip:hover{background:var(--teal-l);border-color:var(--teal)}
.am-all{color:var(--mut);font-size:12.5px}
.am-ov{position:fixed;inset:0;background:rgba(16,48,44,.55);z-index:80;display:none;align-items:center;justify-content:center;padding:16px}
.am-ov.on{display:flex}
.am-box{background:#fff;border-radius:16px;width:min(1000px,100%);max-height:calc(100vh - 32px);overflow:auto;padding:26px 28px}
.am-t{margin:0 0 4px;font-size:10.5px;letter-spacing:.16em;color:var(--teal);font-family:var(--m)}
.am-h{margin:0 0 16px;font-size:20px}.am-h small{font-size:12.5px;color:var(--mut);font-weight:400;letter-spacing:0}
.am-modes{display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:18px}
.am-mode{display:flex;align-items:center;gap:8px;border:1.5px solid var(--line);border-radius:10px;background:#fff;padding:10px 14px;font:500 13px var(--f);color:var(--ink);cursor:pointer;text-align:left}
.am-mode b{font-weight:500}.am-mode span{margin-left:auto;font-size:11.5px;color:var(--mut)}
.am-mode.on{border-color:var(--teal);background:var(--teal-l)}
.am-cols{column-count:3;column-gap:22px}
.am-g{break-inside:avoid;margin-bottom:14px}
.am-g h4{margin:0 0 6px;font:500 10.5px var(--m);letter-spacing:.14em;color:var(--mut);text-transform:uppercase}
.am-it{display:flex;align-items:center;gap:9px;padding:6px 8px;border-radius:8px;font-size:13px;cursor:pointer;margin-bottom:2px}
.am-it input{width:auto;margin:0}
.am-it em{margin-left:auto;font:500 9.5px var(--m);letter-spacing:.08em;color:var(--mut);font-style:normal}
.am-it.def{background:var(--teal-l);color:var(--teal-d);cursor:default}
.am-it.off{color:var(--mut);cursor:not-allowed}
.am-it.on{background:#f1faf8}
.am-foot{display:flex;gap:10px;justify-content:flex-end;align-items:center;margin-top:12px;padding-top:14px;border-top:1px solid var(--line)}
.am-foot small{margin-right:auto;color:var(--mut)}
@media(max-width:820px){.am-cols{column-count:2}}@media(max-width:560px){.am-cols{column-count:1}.am-modes{grid-template-columns:1fr}.am-box{padding:20px 16px}}
</style>

<div class="page-head"><div><p class="mono eyebrow">PENGATURAN · ADMIN</p><h1>Akses Menu User</h1>
  <p class="muted">Tentukan menu apa saja yang boleh dibuka tiap akun. <b>Default role</b> memakai menu bawaan peran. <b>Atur manual</b> menambahkan akses di luar menu bawaan dengan tanda centang. Menu bawaan peran tidak dapat dicabut. Setiap perubahan tercatat di Jejak Audit.</p></div></div>
<?php if ($fl): ?><div class="alert <?= $fl[1] === 'ok' ? 'green' : 'red' ?>"><?= e($fl[0]) ?></div><?php endif ?>

<div class="card">
  <div class="toolbar"><span><b><?= count($users) ?></b> <span class="muted">akun pengguna</span></span></div>
  <div class="tbl-wrap"><table class="tbl">
    <thead><tr><th>Nama</th><th>Email</th><th>Hak Akses</th><th>Akses Menu</th><th>Status</th></tr></thead>
    <tbody>
    <?php foreach ($users as $i => $u): ?>
      <tr>
        <td><b><?= e($u['name']) ?></b></td>
        <td><?= e($u['email']) ?></td>
        <td><?= badge($u['role']) ?></td>
        <td>
          <?php if ($u['role'] === 'admin'): ?><span class="am-all">Semua menu</span>
          <?php else: $n = count($u['defaults']) + count($u['extra']); ?>
            <button type="button" class="am-chip" data-i="<?= $i ?>" title="Atur akses menu"><?= icon('settings', 14) ?>
              <?= $n ?> menu (<?= $u['extra'] ? 'default + ' . count($u['extra']) . ' manual' : 'default ' . e($u['role']) ?>)</button>
          <?php endif ?>
        </td>
        <td><?= badge($u['active'] ? 'Aktif' : 'Nonaktif') ?></td>
      </tr>
    <?php endforeach ?>
    <?php if (!$users): ?><tr><td class="empty" colspan="5">Belum ada akun.</td></tr><?php endif ?>
    </tbody>
  </table></div>
</div>

<div class="am-ov" id="am-ov" role="dialog" aria-modal="true" aria-labelledby="am-name">
  <form class="am-box" method="post" id="am-form">
    <input type="hidden" name="_csrf" value="<?= csrf() ?>">
    <input type="hidden" name="user_id" id="am-uid"><input type="hidden" name="mode" id="am-mode">
    <p class="am-t">AKSES MENU</p>
    <h2 class="am-h"><span id="am-name"></span> <small id="am-sub"></small></h2>
    <div class="am-modes">
      <button type="button" class="am-mode" data-m="default"><?= icon('shield', 16) ?><b>Default role</b><span id="am-n-def"></span></button>
      <button type="button" class="am-mode" data-m="manual"><?= icon('settings', 16) ?><b>Atur manual</b><span id="am-n-man"></span></button>
    </div>
    <div class="am-cols" id="am-grid"></div>
    <div class="am-foot">
      <small id="am-hint"></small>
      <button type="button" class="btn" id="am-cancel">Batal</button>
      <button type="submit" class="btn primary"><?= icon('check', 16) ?> Simpan akses</button>
    </div>
  </form>
</div>

<script>
(function () {
  var CAT = <?= json_encode($catalog, $J) ?>, USERS = <?= json_encode($users, $J) ?>;
  var ov = document.getElementById('am-ov'), grid = document.getElementById('am-grid'), cur = null, mode = 'default', extra = {};
  function el(t, c, txt) { var n = document.createElement(t); if (c) n.className = c; if (txt != null) n.textContent = txt; return n; }
  function render() {
    var def = {}; cur.defaults.forEach(function (k) { def[k] = 1; });
    var nExtra = Object.keys(extra).length;
    document.getElementById('am-n-def').textContent = cur.defaults.length + ' menu';
    document.getElementById('am-n-man').textContent = (cur.defaults.length + (mode === 'manual' ? nExtra : 0)) + ' menu';
    [].forEach.call(document.querySelectorAll('.am-mode'), function (b) { b.classList.toggle('on', b.getAttribute('data-m') === mode); });
    document.getElementById('am-mode').value = mode;
    document.getElementById('am-hint').textContent = mode === 'manual'
      ? 'Menu bawaan peran terkunci. Centang menu tambahan yang boleh dibuka akun ini.'
      : 'Akun hanya memakai menu bawaan peran ' + cur.role + '.';
    grid.textContent = '';
    CAT.forEach(function (g) {
      var box = el('div', 'am-g'); box.appendChild(el('h4', '', g.label));
      g.items.forEach(function (it) {
        var isDef = !!def[it.key], lab = el('label', 'am-it');
        var cb = document.createElement('input'); cb.type = 'checkbox';
        if (isDef) { cb.checked = true; cb.disabled = true; lab.classList.add('def'); lab.appendChild(cb); lab.appendChild(el('span', '', it.label)); lab.appendChild(el('em', '', 'DEFAULT')); }
        else {
          cb.name = 'extra[]'; cb.value = it.key; cb.checked = mode === 'manual' && !!extra[it.key]; cb.disabled = mode !== 'manual';
          if (cb.disabled) lab.classList.add('off'); else if (cb.checked) lab.classList.add('on');
          cb.addEventListener('change', function () { if (cb.checked) extra[it.key] = 1; else delete extra[it.key]; render(); });
          lab.appendChild(cb); lab.appendChild(el('span', '', it.label));
        }
        box.appendChild(lab);
      });
      grid.appendChild(box);
    });
  }
  function open(i) {
    cur = USERS[i]; mode = cur.mode; extra = {}; cur.extra.forEach(function (k) { extra[k] = 1; });
    document.getElementById('am-uid').value = cur.id;
    document.getElementById('am-name').textContent = cur.name;
    document.getElementById('am-sub').textContent = '· ' + cur.email + ' · ' + cur.role;
    render(); ov.classList.add('on');
  }
  function close() { ov.classList.remove('on'); }
  [].forEach.call(document.querySelectorAll('.am-chip'), function (b) { b.addEventListener('click', function () { open(+b.getAttribute('data-i')); }); });
  [].forEach.call(document.querySelectorAll('.am-mode'), function (b) { b.addEventListener('click', function () { mode = b.getAttribute('data-m'); render(); }); });
  document.getElementById('am-cancel').addEventListener('click', close);
  ov.addEventListener('click', function (e) { if (e.target === ov) close(); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') close(); });
})();
</script>
<?php layout_bottom();
