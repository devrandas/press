<?php
/**
 * HIRA: risiko residual dan hierarki pengendalian (ISO 45001 klausul 8.1.2).
 *
 * - Hierarki pengendalian: tiap kelompok bahaya (groups_json, lihat grup.php) memuat lima kolom pengendalian dari yang paling efektif:
 *   Eliminasi, Substitusi, Rekayasa Teknik, Administratif, APD. Kolom `controls` lama tetap diisi otomatis dari kelompok (berlabel).
 *   Data lama yang hanya berisi satu teks pengendalian tampil sebagai "Belum dipilah" sampai dipindahkan ke tingkat yang sesuai.
 * - Risiko residual: Kemungkinan dan Keparahan SETELAH pengendalian (berlaku untuk risiko tertinggi pada register, sama seperti risiko awal).
 *   Kolom hira.residual_likelihood / residual_severity / residual_score / residual_level dibuat otomatis (hira_ensure_schema);
 *   bila user MySQL tanpa hak ALTER jalankan migrate_hira.sql.
 * - Aturan: residual tidak boleh lebih tinggi dari risiko awal (per dimensi). Status Dikendalikan / Ditutup (saat status BERUBAH ke sana)
 *   mensyaratkan minimal satu pengendalian dan penilaian residual; Ditutup ditolak bila residual masih Tinggi / Ekstrem.
 * - Dasbor "risiko aktif" memakai level SAAT INI = residual bila sudah dinilai, selain itu risiko awal (hira_cur_*_sql).
 */

const HIRA_TIERS = [
    'c_elim'  => ['label' => 'Eliminasi',       'hint' => 'Paling efektif: hilangkan bahayanya',        'ph' => 'mis. Ubah desain agar pekerjaan dirakit di bawah, tanpa bekerja di ketinggian'],
    'c_subst' => ['label' => 'Substitusi',      'hint' => 'Ganti dengan yang kurang berbahaya',         'ph' => 'mis. Ganti pelarut berbahaya dengan yang berbasis air'],
    'c_eng'   => ['label' => 'Rekayasa Teknik', 'hint' => 'Isolasi orang dari bahaya',                  'ph' => 'mis. Guard rail, ventilasi lokal, interlock, pelindung mesin'],
    'c_admin' => ['label' => 'Administratif',   'hint' => 'Ubah cara orang bekerja',                    'ph' => 'mis. SOP, izin kerja, rambu, pelatihan, rotasi kerja'],
    'c_ppe'   => ['label' => 'APD',             'hint' => 'Pilihan terakhir: lindungi pekerja',         'ph' => 'mis. Full body harness, helm, sarung tangan'],
];
const HIRA_HIGH_TIERS = ['c_elim', 'c_subst', 'c_eng'];   // tingkat yang diutamakan untuk risiko Tinggi / Ekstrem
const HIRA_LEGACY_KEY = 'control';                        // teks pengendalian lama yang belum dipilah

/** Daftar tingkat sebagai list [['k' => 'c_elim', 'label' => ..., 'hint' => ..., 'ph' => ...], ...] */
function hira_parts(): array
{
    $o = [];
    foreach (HIRA_TIERS as $k => $t) $o[] = ['k' => $k] + $t;
    return $o;
}

/** Level dari skor 1-25 (sama dengan hook_before_save) */
function hira_level(int $score): string
{
    return $score <= 4 ? 'Rendah' : ($score <= 9 ? 'Sedang' : ($score <= 16 ? 'Tinggi' : 'Ekstrem'));
}

// ---------------------------------------------------------------- skema

function hira_columns(): array
{
    return [
        'residual_likelihood' => 'VARCHAR(60) NULL',
        'residual_severity'   => 'VARCHAR(60) NULL',
        'residual_score'      => 'INT NULL',
        'residual_level'      => 'VARCHAR(60) NULL',
    ];
}

/** Pastikan kolom residual ada pada tabel hira. Kegagalan tidak memblokir aplikasi (lihat migrate_hira.sql). */
function hira_ensure_schema(): bool
{
    static $ok = null;
    if ($ok !== null) return $ok;
    if (!empty($_SESSION['_hira_schema'])) return $ok = true;
    try {
        $pdo = db();
        $have = $pdo->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'hira'")->fetchAll(PDO::FETCH_COLUMN);
        foreach (hira_columns() as $col => $def) {
            if (in_array($col, $have, true)) continue;
            try { $pdo->exec('ALTER TABLE `hira` ADD COLUMN `' . $col . '` ' . $def); }
            catch (PDOException $e) { if (stripos($e->getMessage(), 'Duplicate') === false) throw $e; }   // dibuat permintaan lain bersamaan
        }
        $_SESSION['_hira_schema'] = 1;
        return $ok = true;
    } catch (Throwable $e) {
        error_log('QHSES hira schema: ' . $e->getMessage());
        return $ok = false;
    }
}
function hira_ready(): bool { return hira_ensure_schema(); }

// ---------------------------------------------------------------- ekspresi SQL "level saat ini" untuk dasbor

/** Level / skor / L / S saat ini: residual bila sudah dinilai, selain itu risiko awal. Aman bila kolom residual belum ada. */
function hira_cur_level_sql(): string { return hira_ready() ? 'COALESCE(residual_level, risk_level)' : 'risk_level'; }
function hira_cur_score_sql(): string { return hira_ready() ? 'COALESCE(residual_score, risk_score)' : 'risk_score'; }
function hira_cur_l_sql(): string { return hira_ready() ? 'COALESCE(residual_likelihood, likelihood)' : 'likelihood'; }
function hira_cur_s_sql(): string { return hira_ready() ? 'COALESCE(residual_severity, severity)' : 'severity'; }

// ---------------------------------------------------------------- hierarki pengendalian

/** Apakah satu kelompok punya isi pengendalian (tingkat mana pun, atau teks lama) */
function hira_group_has_control(array $g): bool
{
    foreach (array_keys(HIRA_TIERS) as $k) if (trim((string)($g[$k] ?? '')) !== '') return true;
    return trim((string)($g[HIRA_LEGACY_KEY] ?? '')) !== '';
}

/** Jumlah kelompok yang memakai tiap tingkat: [c_elim => n, ..., 'control' => n (belum dipilah)] */
function hira_tier_counts(array $groups): array
{
    $c = array_fill_keys(array_merge(array_keys(HIRA_TIERS), [HIRA_LEGACY_KEY]), 0);
    foreach ($groups as $g) foreach ($c as $k => $_) if (trim((string)($g[$k] ?? '')) !== '') $c[$k]++;
    return $c;
}

function hira_tier_summary(array $groups): string
{
    $c = hira_tier_counts($groups); $o = [];
    foreach (HIRA_TIERS as $k => $t) $o[] = $t['label'] . ' ' . $c[$k];
    if ($c[HIRA_LEGACY_KEY] > 0) $o[] = 'Belum dipilah ' . $c[HIRA_LEGACY_KEY];
    return implode(' · ', $o);
}

/** Persen penurunan risiko dari skor awal ke residual; null bila belum dinilai */
function hira_reduction(array $r): ?array
{
    $rl = (string)($r['residual_likelihood'] ?? ''); $rs = (string)($r['residual_severity'] ?? '');
    if ($rl === '' || $rs === '') return null;
    $init = (int)($r['risk_score'] ?? 0) ?: ((int)($r['likelihood'] ?? 0) * (int)($r['severity'] ?? 0));
    $res = (int)($r['residual_score'] ?? 0) ?: ((int)$rl * (int)$rs);
    return ['init' => $init, 'res' => $res, 'pct' => $init > 0 ? (int)max(0, round(($init - $res) / $init * 100)) : 0];
}

/** Baris informasi [label, nilai] tentang risiko awal, residual, dan hierarki (dipakai layar, cetak, PDF, Word, Excel) */
function hira_info_rows(array $r, array $groups): array
{
    $v = fn($k) => (string)(($r[$k] ?? '') ?: '—');
    $rows = [
        ['Kemungkinan Awal (1-5)', $v('likelihood')], ['Keparahan Awal (1-5)', $v('severity')],
        ['Skor / Level Risiko Awal', ($r['risk_score'] ?? '—') . ' · ' . $v('risk_level')],
    ];
    $red = hira_reduction($r);
    if ($red) {
        $rows[] = ['Kemungkinan Residual (1-5)', $v('residual_likelihood')];
        $rows[] = ['Keparahan Residual (1-5)', $v('residual_severity')];
        $rows[] = ['Skor / Level Risiko Residual', $red['res'] . ' · ' . ($v('residual_level') !== '—' ? $v('residual_level') : hira_level($red['res']))];
        $rows[] = ['Penurunan Risiko', $red['pct'] . '% (skor ' . $red['init'] . ' menjadi ' . $red['res'] . ')'];
    } else {
        $rows[] = ['Risiko Residual', 'Belum dinilai'];
    }
    $rows[] = ['Hierarki Pengendalian Dipakai', hira_tier_summary($groups)];
    return $rows;
}

/** Catatan peringatan (bukan penghalang) untuk detail HIRA */
function hira_advice(array $r, array $groups): array
{
    $a = []; $lv = (string)($r['risk_level'] ?? ''); $hi = in_array($lv, ['Tinggi', 'Ekstrem'], true);
    $any = false; $high = false;
    foreach ($groups as $g) {
        if (hira_group_has_control($g)) $any = true;
        foreach (HIRA_HIGH_TIERS as $k) if (trim((string)($g[$k] ?? '')) !== '') $high = true;
    }
    if ($hi && !$any) $a[] = 'Risiko awal ' . $lv . ' belum memiliki pengendalian tercatat.';
    elseif ($hi && !$high) $a[] = 'Risiko awal ' . $lv . ' hanya dikendalikan dengan administratif / APD atau teks yang belum dipilah. ISO 45001 8.1.2 mendahulukan hierarki dari yang paling efektif: pertimbangkan eliminasi, substitusi, atau rekayasa teknik.';
    if (!hira_reduction($r)) { if ($any) $a[] = 'Pengendalian sudah dicatat tetapi risiko residual belum dinilai.'; }
    elseif (in_array((string)($r['residual_level'] ?? ''), ['Tinggi', 'Ekstrem'], true)) $a[] = 'Risiko residual masih ' . $r['residual_level'] . ': tambah pengendalian atau tinjau ulang penilaiannya.';
    if (array_sum(array_map(fn($g) => trim((string)($g[HIRA_LEGACY_KEY] ?? '')) !== '' ? 1 : 0, $groups)) > 0)
        $a[] = 'Ada pengendalian lama yang belum dipilah ke tingkat hierarki. Buka Ubah lalu pindahkan ke tingkat yang sesuai.';
    return $a;
}

// ---------------------------------------------------------------- simpan & validasi

/**
 * Baca risiko residual dari POST ke $d dan validasi aturan HIRA. Dipanggil dari grp_apply() untuk tabel hira.
 * Mengembalikan galat: '_r' (panel residual) dan '_g' (kelompok pengendalian).
 */
function hira_apply_residual(array &$d, array $groups, ?array $before): array
{
    $errs = [];
    if (!hira_ready()) return $errs;
    $rl = trim((string)($_POST['residual_likelihood'] ?? '')); $rs = trim((string)($_POST['residual_severity'] ?? ''));
    $d['residual_likelihood'] = null; $d['residual_severity'] = null;
    if ($rl !== '' || $rs !== '') {
        if ($rl === '' || $rs === '') {
            $errs['_r'] = 'Isi Kemungkinan dan Keparahan residual sekaligus, atau kosongkan keduanya.';
        } elseif (!preg_match('/^[1-5]$/', $rl) || !preg_match('/^[1-5]$/', $rs)) {
            $errs['_r'] = 'Kemungkinan dan Keparahan residual harus bernilai 1 sampai 5.';
        } else {
            $l = (int)($d['likelihood'] ?? 0); $s = (int)($d['severity'] ?? 0);
            if (($l > 0 && (int)$rl > $l) || ($s > 0 && (int)$rs > $s)) {
                $errs['_r'] = 'Risiko residual tidak boleh lebih tinggi dari risiko awal (awal: Kemungkinan ' . $l . ', Keparahan ' . $s . '). Pengendalian menurunkan risiko, bukan menaikkannya.';
            } else {
                $d['residual_likelihood'] = $rl; $d['residual_severity'] = $rs;
            }
        }
    }
    // status Dikendalikan / Ditutup: hanya diperiksa saat status berubah ke sana, agar data lama tetap bisa diedit tanpa dipaksa melengkapi
    $new = (string)($d['status'] ?? ''); $old = $before ? (string)($before['status'] ?? '') : '';
    if (!$errs && in_array($new, ['Dikendalikan', 'Ditutup'], true) && $new !== $old) {
        $has = false; foreach ($groups as $g) if (hira_group_has_control($g)) { $has = true; break; }
        if (!$has) {
            $errs['_g'] = 'Status ' . $new . ' mensyaratkan minimal satu pengendalian pada hierarki (eliminasi, substitusi, rekayasa teknik, administratif, atau APD).';
        } elseif ($d['residual_likelihood'] === null) {
            $errs['_r'] = 'Status ' . $new . ' mensyaratkan penilaian risiko residual (Kemungkinan dan Keparahan setelah pengendalian).';
        } elseif ($new === 'Ditutup' && (int)$d['residual_likelihood'] * (int)$d['residual_severity'] >= 10) {
            $sc = (int)$d['residual_likelihood'] * (int)$d['residual_severity'];
            $errs['_r'] = 'Risiko residual masih ' . hira_level($sc) . ' (skor ' . $sc . '), sehingga belum dapat Ditutup. Tambah pengendalian, atau gunakan status Dikendalikan sambil menunggu penurunan risiko.';
        }
    }
    return $errs;
}

// ---------------------------------------------------------------- panel residual pada form

/** Panel "Risiko Residual" di bawah editor kelompok; pratinjau skor awal dan residual dihitung di browser */
function hira_residual_panel(array $vals, ?string $err = null): void
{
    $rl = (string)($vals['residual_likelihood'] ?? ''); $rs = (string)($vals['residual_severity'] ?? ''); ?>
    <section class="hira-res" data-hira-res>
      <h3 class="sub" style="margin:0 0 4px">Risiko Residual (setelah pengendalian)</h3>
      <small class="muted">Nilai ulang Kemungkinan dan Keparahan dengan mengasumsikan pengendalian di atas berjalan efektif. Berlaku untuk risiko tertinggi pada register ini dan tidak boleh lebih tinggi dari risiko awal.</small>
      <?php if ($err): ?><small class="err" style="display:block;margin-top:6px"><?= e($err) ?></small><?php endif ?>
      <div class="hira-res-grid">
        <label><span>Kemungkinan Residual (1-5)</span><select name="residual_likelihood"><option value="">— belum dinilai —</option><?php for ($i = 1; $i <= 5; $i++): ?><option value="<?= $i ?>"<?= $rl === (string)$i ? ' selected' : '' ?>><?= $i ?></option><?php endfor ?></select></label>
        <label><span>Keparahan Residual (1-5)</span><select name="residual_severity"><option value="">— belum dinilai —</option><?php for ($i = 1; $i <= 5; $i++): ?><option value="<?= $i ?>"<?= $rs === (string)$i ? ' selected' : '' ?>><?= $i ?></option><?php endfor ?></select></label>
        <div class="hira-res-out" aria-live="polite"></div>
      </div>
      <script>
      (function () {
        var box = document.currentScript.parentNode, out = box.querySelector('.hira-res-out');
        function lv(s) { return s <= 4 ? 'Rendah' : (s <= 9 ? 'Sedang' : (s <= 16 ? 'Tinggi' : 'Ekstrem')); }
        function val(n) { var e = document.querySelector('[name="' + n + '"]'); return e ? (parseInt(e.value, 10) || 0) : 0; }
        function upd() {
          var a = val('likelihood') * val('severity'), rl = val('residual_likelihood'), rs = val('residual_severity'), r = rl * rs, t = '';
          if (a) t += 'Awal: ' + a + ' (' + lv(a) + ')';
          if (rl && rs) {
            t += (t ? ' → ' : '') + 'Residual: ' + r + ' (' + lv(r) + ')';
            if (a) t += r <= a ? ' · turun ' + Math.round((a - r) / a * 100) + '%' : ' · LEBIH TINGGI dari risiko awal';
          }
          out.textContent = t || 'Pilih Kemungkinan dan Keparahan residual untuk melihat hasilnya.';
        }
        document.addEventListener('change', function (ev) { if (ev.target && ev.target.tagName === 'SELECT') upd(); });
        upd();
      })();
      </script>
    </section>
<?php }
