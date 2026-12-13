<?php
/** Tampilan HTML alur persetujuan: panel di halaman detail, badge daftar, dan kotak tanda tangan cetak. */
require_once __DIR__ . '/approval.php';

function approval_badge(array $st): string
{
    if (empty($st['enabled']) || $st['status'] === 'off') return '<span class="muted">—</span>';
    return '<span class="badge b-' . e($st['tone']) . '">' . e($st['label']) . '</span>';
}

/** Isi stempel teks (dipakai panel & cetak) */
function approval_stamp_html(array $r, string $kind): string
{
    [$d, $t] = approval_fmt_dt((string)$r['signed_at']);
    $step = approval_step(max(1, (int)$r['step']));
    $head = $kind === 'reject' ? 'DITOLAK' : 'TTD DIGITAL';
    return '<div class="stamp ' . ($kind === 'reject' ? 'rej' : 'ok') . '"><span class="st-h">' . e($head) . '</span>'
        . '<b class="st-n">' . e($r['user_name']) . '</b><span class="st-r">' . e($step['desc']) . '</span>'
        . '<span class="st-t">' . e($d) . ' · ' . e($t) . '</span>'
        . ($kind === 'reject' && $r['note'] ? '<span class="st-note">Alasan: ' . e($r['note']) . '</span>' : '')
        . '<span class="st-c">Kode <b class="mono">' . e($r['verify_code']) . '</b></span></div>';
}

/** Panel lengkap: alur 4 tahap, formulir tanda tangan, riwayat */
function approval_panel(string $entity, array $doc): void
{
    $def = approval_entities()[$entity]; $id = (int)$doc['id'];
    ?>
<section class="card pad appr no-print" id="persetujuan">
  <h3>Persetujuan &amp; tanda tangan digital</h3>
<?php if ($why = approval_reason()): ?>
  <div class="alert amber-note">Alur persetujuan digital belum aktif: <?= e($why) ?></div>
</section>
<?php return; endif;
    $st = approval_state_for($entity, $id, $doc);
    $u = user(); $can = approval_can($st, $entity, $u, $doc);
    $hash = approval_content_hash($entity, $doc);
    ?>
  <div class="appr-head"><?= approval_badge($st) ?>
    <?php if ($st['status'] === 'legacy'): ?><span class="muted">Izin ini disetujui sebelum alur tanda tangan digital ada. Untuk memakai alur digital, HSE Manager / Admin dapat menarik persetujuan lalu mengajukan ulang.</span><?php endif ?>
    <span class="muted mono fp" title="Sidik isi dokumen (SHA-256, 12 karakter pertama)">Sidik isi <?= e(substr($hash, 0, 12)) ?></span></div>

<?php if ($st['chain_break'] !== null): ?>
  <div class="alert red">Rantai tanda tangan dokumen ini <b>tidak utuh</b>: data persetujuan diubah di luar aplikasi. Dokumen tidak dapat dianggap sah; hubungi administrator.</div>
<?php elseif ($st['changed']): ?>
  <div class="alert red">Isi dokumen <b>berubah sejak ditandatangani</b>. Tanda tangan di bawah tidak mencerminkan isi saat ini. Tarik persetujuan lalu ajukan ulang.</div>
<?php endif ?>

  <ol class="appr-steps">
<?php for ($s = 1; $s <= APPROVAL_TOTAL; $s++):
        $step = approval_step($s); $sig = $st['sigs'][$s] ?? null;
        $rej = ($st['reject'] && (int)$st['reject']['step'] === $s) ? $st['reject'] : null;
        $isNext = in_array($st['status'], ['pending', 'draft', 'rejected'], true) && ($st['status'] === 'pending' ? $st['n'] + 1 : 1) === $s;
        $cls = $sig ? 'done' : ($rej ? 'rej' : ($isNext ? 'cur' : '')); ?>
    <li class="appr-step <?= $cls ?>">
      <span class="no"><?= $s ?></span><b><?= e($step['label']) ?></b>
      <?php if ($sig) echo approval_stamp_html($sig, 'sign');
            elseif ($rej) echo approval_stamp_html($rej, 'reject');
            elseif ($isNext && $st['status'] === 'pending') echo '<span class="muted">Menunggu tanda tangan</span>';
            elseif ($isNext) echo '<span class="muted">' . ($st['status'] === 'rejected' ? 'Siap diajukan ulang' : 'Belum diajukan') . '</span>';
            else echo '<span class="muted">' . ($st['status'] === 'rejected' ? 'Tidak dilanjutkan' : 'Belum waktunya') . '</span>' ?>
    </li>
<?php endfor ?>
  </ol>

<?php if ($st['status'] === 'draft' && !empty($st['last_end']) && $st['last_end']['action'] === 'withdraw'):
        [$d, $t] = approval_fmt_dt((string)$st['last_end']['signed_at']); ?>
  <p class="muted appr-note">Persetujuan sebelumnya ditarik oleh <b><?= e($st['last_end']['user_name']) ?></b> (<?= e($d . ' ' . $t) ?>): <?= e($st['last_end']['note']) ?></p>
<?php endif ?>

<?php $anyAction = $can['submit'] || $can['sign'] || $can['withdraw'];
      if ($anyAction): $tot = !empty($_SESSION['sec']['totp']); ?>
  <form method="post" action="approval_action.php" class="appr-form no-print" autocomplete="off">
    <input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="entity" value="<?= e($entity) ?>"><input type="hidden" name="id" value="<?= $id ?>">
    <p class="muted" style="margin:0 0 10px">Anda menandatangani <b><?= e($def['label']) ?> <?= e($doc['code']) ?></b>. Konfirmasi dengan password akun<?= $tot ? ' dan kode 2FA' : '' ?> Anda. Nama, waktu, dan kode verifikasi akan tercetak di PDF.</p>
    <div class="appr-fields">
      <label><span>Password Anda</span><input type="password" name="sign_password" autocomplete="current-password" required></label>
      <?php if ($tot): ?><label><span>Kode 2FA (6 digit)</span><input type="text" name="sign_totp" inputmode="numeric" maxlength="7" autocomplete="one-time-code" placeholder="123 456"></label><?php endif ?>
      <label class="grow"><span>Catatan <?= ($can['reject'] || $can['withdraw']) ? '(wajib untuk Tolak / Tarik)' : '(opsional)' ?></span><input type="text" name="note" maxlength="500" placeholder="mis. Area sudah dicek, APD lengkap"></label>
    </div>
    <div class="appr-btns">
      <?php if ($can['submit']): ?><button class="btn primary" name="do" value="submit"><?= icon('shieldcheck', 15) ?> <?= $st['status'] === 'rejected' ? 'Ajukan ulang &amp; tanda tangani (tahap 1)' : 'Ajukan &amp; tanda tangani (tahap 1)' ?></button><?php endif ?>
      <?php if ($can['sign']): ?><button class="btn primary" name="do" value="sign"><?= icon('shieldcheck', 15) ?> Tanda tangani sebagai <?= e(approval_step($can['sign'])['label']) ?> (tahap <?= $can['sign'] ?>)</button><?php endif ?>
      <?php if ($can['reject']): ?><button class="btn danger-o" name="do" value="reject" onclick="return confirm('Tolak dokumen ini? Alasan wajib diisi pada kolom Catatan.')"><?= icon('shieldx', 15) ?> Tolak</button><?php endif ?>
      <?php if ($can['withdraw']): ?><button class="btn" name="do" value="withdraw" onclick="return confirm('Tarik persetujuan? Seluruh tanda tangan siklus ini dibatalkan (tetap tercatat) dan dokumen harus diajukan ulang. Alasan wajib diisi pada kolom Catatan.')">Tarik persetujuan</button><?php endif ?>
    </div>
  </form>
<?php elseif ($can['why']): ?>
  <p class="muted appr-note"><?= e($can['why']) ?></p>
<?php endif ?>

<?php $hist = array_reverse($st['rows']); if ($hist): ?>
  <details class="appr-hist no-print"><summary>Riwayat tanda tangan (<?= count($hist) ?>)</summary>
    <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Waktu</th><th>Siklus</th><th>Tahap</th><th>Aksi</th><th>Oleh</th><th>Catatan</th><th>Kode</th></tr></thead><tbody>
    <?php foreach ($hist as $r): [$d, $t] = approval_fmt_dt((string)$r['signed_at']); ?>
      <tr><td><?= e($d) ?> <span class="muted"><?= e($t) ?></span></td><td><?= (int)$r['cycle'] ?></td>
        <td><?= (int)$r['step'] ? e(approval_step((int)$r['step'])['label']) : '—' ?></td>
        <td><?= ['sign' => 'Tanda tangan', 'reject' => 'Tolak', 'withdraw' => 'Tarik'][$r['action']] ?? e($r['action']) ?></td>
        <td><?= e($r['user_name']) ?> <span class="muted"><?= e($r['user_role']) ?></span></td>
        <td><?= e($r['note'] ?: '—') ?></td><td class="mono code"><?= e($r['verify_code']) ?></td></tr>
    <?php endforeach ?></tbody></table></div>
  </details>
<?php endif ?>
  <p class="muted appr-note no-print">Periksa keaslian kode di <a class="lnk" href="verify_sign.php" target="_blank" rel="noopener">halaman verifikasi tanda tangan</a> (terbuka untuk umum).</p>
</section>
<?php }

/** Kotak tanda tangan untuk cetak browser (menggantikan kotak kosong) */
function approval_print_sign(string $entity, array $doc, array $blank = []): void
{
    $st = approval_state_for($entity, (int)$doc['id'], $doc, false);
    $digital = !empty($st['enabled']) && !in_array($st['status'], ['legacy', 'off'], true);
    ?>
<div class="print-only print-sign cols4">
<?php for ($s = 1; $s <= APPROVAL_TOTAL; $s++):
        $step = approval_step($s); $sig = $st['sigs'][$s] ?? null;
        $rej = ($st['reject'] && (int)$st['reject']['step'] === $s) ? $st['reject'] : null; ?>
  <div class="<?= $digital ? 'dg' : '' ?>"><b><?= $s ?> · <?= e(mb_strtoupper($step['label'])) ?></b>
  <?php if ($sig) echo approval_stamp_html($sig, 'sign');
        elseif ($rej) echo approval_stamp_html($rej, 'reject');
        elseif ($digital) echo '<span class="st-wait">' . ($st['status'] === 'rejected' ? 'Tidak dilanjutkan' : 'Belum ditandatangani') . '</span>';
        else { $nm = (string)($blank[$s] ?? ''); echo '<span>Tanggal : ...... / ...... / ......</span><i></i><em>' . e($nm !== '' ? $nm : '(......................)') . '</em>'; } ?>
  </div>
<?php endfor ?>
</div>
<?php if ($digital): ?><p class="print-only print-foot">Status persetujuan: <b><?= e($st['label']) ?></b>. Tanda tangan digital berupa stempel nama, waktu, dan kode verifikasi. Periksa keaslian kode di <?= e(approval_verify_url()) ?>.</p><?php endif;
}
