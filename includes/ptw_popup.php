<?php
/**
 * Pop-up pengingat tanda tangan PTW untuk HSE Officer dan Ship Repair Manager / Project Superintendent.
 *
 * Muncul di halaman aplikasi (desktop: layout_bottom, HP: mobile_bottom) bila pengguna yang login punya PTW yang
 * SEKARANG menunggu tanda tangannya:
 *   - PTW Kontraktor (Tipe 2): tahap HSE Officer (mandat HSE per site) dan tahap akhir (mandat SRM / PS per site), dari ptw2_reminders().
 *   - PTW Standar: dokumen di kotak masuk Persetujuan (approval_inbox) yang tahapnya giliran pengguna ini.
 * Daftar dihitung ulang di server tiap halaman, jadi hilang sendiri begitu PTW ditandatangani. Tombol "Nanti" menyembunyikan
 * pop-up sampai login berikutnya atau sampai ada PTW baru yang menunggu (disimpan di sessionStorage, dikunci nonce login).
 * Matikan dengan PTW_POPUP=0 di .env.
 */

function ptw_popup_enabled(): bool { return (string)env('PTW_POPUP', '1') !== '0'; }

/** Pengguna ini HSE Officer atau Ship Repair Manager / Project Superintendent (jabatan, delegasi, atau mandat aktif)? */
function ptw_popup_audience(?array $u = null): bool
{
    $u = $u ?? user();
    if (!$u || ($u['role'] ?? '') === 'foreman') return false;
    try {
        $e = user_employee($u);
        if (!$e || !access_employee_active($e)) return false;
        if (ptw_hse_eligible($e)) return true;                                       // HSE Officer (departemen HSE & Kualitas)
        $pos = ptw2_norm($e['position'] ?? '');
        if ($pos !== '' && (mb_strpos($pos, 'ship repair manager') !== false || mb_strpos($pos, 'project superintendent') !== false)) return true;
        if (ptw2_ready()) {                                                           // mandat aktif per site
            $today = date('Y-m-d');
            if (ptw2_q("SELECT 1 FROM ptw2_mandates WHERE employee_id = ? AND status = 'Aktif' AND start_date <= ? AND (end_date IS NULL OR end_date >= ?) LIMIT 1", [(int)$e['id'], $today, $today])) return true;
            if (ptw2_q("SELECT 1 FROM hse_mandates WHERE employee_id = ? AND status = 'Aktif' AND start_date <= ? AND (end_date IS NULL OR end_date >= ?) LIMIT 1", [(int)$e['id'], $today, $today])) return true;
        }
    } catch (Throwable $ex) { error_log('QHSES ptw_popup audience: ' . $ex->getMessage()); }
    return false;
}

/** PTW yang menunggu tanda tangan pengguna ini: [['key','code','title','sub','href'], ...] */
function ptw_popup_items(): array
{
    if (!ptw_popup_enabled() || !ptw_popup_audience()) return [];
    $out = [];
    try {
        foreach (ptw2_reminders() as $it) {
            $out[] = ['key' => 'p2:' . $it['href'], 'tag' => 'PTW Kontraktor', 'title' => trim(explode('·', (string)$it['title'])[1] ?? $it['title']), 'sub' => (string)$it['sub'], 'href' => (string)$it['href']];
        }
    } catch (Throwable $ex) { error_log('QHSES ptw_popup p2: ' . $ex->getMessage()); }
    try {
        foreach (approval_inbox() as $it) {
            if (($it['entity'] ?? '') !== 'permit') continue;
            $out[] = ['key' => 'p1:' . $it['href'], 'tag' => 'PTW Standar', 'title' => (string)$it['code'], 'sub' => 'Tahap ' . $it['step_label'] . ($it['by'] !== '' ? ' · terakhir ditandatangani ' . $it['by'] : ''), 'href' => (string)$it['href']];
        }
    } catch (Throwable $ex) { error_log('QHSES ptw_popup p1: ' . $ex->getMessage()); }
    return $out;
}

/** Cetak pop-up (dipanggil dari layout_bottom dan mobile_bottom). Tidak mencetak apa pun bila tidak ada yang perlu ditandatangani. */
function ptw_popup_render(): void
{
    if (!user() || PHP_SAPI === 'cli') return;
    $items = ptw_popup_items();
    if (!$items) return;
    $cur = basename((string)($_SERVER['SCRIPT_NAME'] ?? '')) . ($_SERVER['QUERY_STRING'] ?? '' ? '?' . $_SERVER['QUERY_STRING'] : '');
    foreach ($items as $it) if ($it['href'] === $cur) return;   // sedang membuka salah satu PTW itu: tidak perlu diingatkan
    if (empty($_SESSION['_ptwpop'])) $_SESSION['_ptwpop'] = bin2hex(random_bytes(6));   // nonce login (sesi dibersihkan saat logout)
    $keys = array_column($items, 'key'); $n = count($items);
    ?>
<style>
#ptwpop{position:fixed;inset:0;z-index:9999;display:flex;align-items:center;justify-content:center;padding:16px;background:rgba(10,24,22,.55);font-family:var(--f,system-ui,sans-serif)}
#ptwpop[hidden]{display:none}
#ptwpop .pp-box{width:100%;max-width:460px;max-height:86vh;display:flex;flex-direction:column;background:var(--card,#fff);color:var(--ink,#10302c);border:1px solid var(--line,#e3eae8);border-top:5px solid var(--amber,#c98324);border-radius:14px;box-shadow:0 30px 70px -20px rgba(0,0,0,.5)}
#ptwpop .pp-h{padding:16px 18px 6px}#ptwpop .pp-h b{display:block;font-size:17px}#ptwpop .pp-h span{font-size:13px;color:var(--mut,#6b7f7b)}
#ptwpop .pp-l{overflow:auto;padding:6px 18px;display:flex;flex-direction:column;gap:8px}
#ptwpop .pp-i{display:block;text-decoration:none;color:inherit;border:1px solid var(--line,#e3eae8);border-radius:10px;padding:10px 12px;background:var(--raised,#f7faf9)}
#ptwpop .pp-i:hover{border-color:var(--amber,#c98324)}
#ptwpop .pp-i em{font-style:normal;font-size:10.5px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:var(--amber,#b7791f)}
#ptwpop .pp-i b{display:block;font-size:14px;margin:2px 0}#ptwpop .pp-i small{display:block;font-size:12px;color:var(--mut,#6b7f7b)}
#ptwpop .pp-f{display:flex;gap:8px;padding:12px 18px 16px;flex-wrap:wrap}
#ptwpop .pp-f a,#ptwpop .pp-f button{flex:1;min-width:130px;text-align:center;padding:11px 14px;border-radius:9px;border:1px solid var(--line,#d5e0dd);background:transparent;color:inherit;font:600 14px var(--f,system-ui);cursor:pointer;text-decoration:none}
#ptwpop .pp-f a{background:var(--teal,#0f766e);border-color:var(--teal,#0f766e);color:#fff}
</style>
<div id="ptwpop" role="alertdialog" aria-modal="true" aria-labelledby="ptwpop-t" hidden>
  <div class="pp-box">
    <div class="pp-h"><b id="ptwpop-t">Ada <?= (int)$n ?> PTW menunggu tanda tangan Anda</b><span>Segera tandatangani agar pekerjaan di lapangan tidak tertahan.</span></div>
    <div class="pp-l"><?php foreach (array_slice($items, 0, 6) as $it): ?>
      <a class="pp-i" href="<?= e($it['href']) ?>"><em><?= e($it['tag']) ?></em><b><?= e($it['title']) ?></b><small><?= e($it['sub']) ?></small></a>
    <?php endforeach ?><?php if ($n > 6): ?><small style="color:var(--mut,#6b7f7b)">dan <?= $n - 6 ?> PTW lainnya…</small><?php endif ?></div>
    <div class="pp-f"><a href="<?= e($items[0]['href']) ?>">Tandatangani sekarang</a><button type="button" id="ptwpop-x">Nanti</button></div>
  </div>
</div>
<script>
(function () {
  var box = document.getElementById('ptwpop'); if (!box) return;
  var K = 'ptwpop:<?= e($_SESSION['_ptwpop']) ?>:<?= (int)user()['id'] ?>', keys = <?= json_encode($keys) ?>, seen = [];
  try { seen = JSON.parse(sessionStorage.getItem(K) || '[]'); } catch (e) {}
  if (keys.every(function (k) { return seen.indexOf(k) >= 0; })) return;   // sudah ditutup dan tidak ada PTW baru
  box.hidden = false;
  function close() { box.hidden = true; try { sessionStorage.setItem(K, JSON.stringify(keys)); } catch (e) {} }
  document.getElementById('ptwpop-x').addEventListener('click', close);
  box.addEventListener('click', function (ev) { if (ev.target === box) close(); });
  document.addEventListener('keydown', function (ev) { if (ev.key === 'Escape') close(); });
  var go = box.querySelector('.pp-f a'); if (go) go.focus();
})();
</script>
<?php }
