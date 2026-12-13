<?php
/**
 * Laporan near miss dari HP. Dipakai lapor_submit.php (dikirim langsung atau dari antrean offline).
 * - Siapa pun yang login boleh melapor near miss (termasuk peran viewer); hanya kategori Near Miss yang dibuat di sini.
 * - Idempoten: tiap laporan membawa UUID dari HP; kirim ulang (sinyal putus saat balasan) tidak menggandakan laporan.
 * - Foto minimal 1 (sama dengan aturan Laporan Insiden di desktop). Gagal semua foto = laporan dibatalkan.
 */
require_once __DIR__ . '/records.php';
require_once __DIR__ . '/hooks.php';

const LAPOR_MAX_PHOTOS = 10;      // per laporan dari HP
const LAPOR_MAX_PER_HOUR = 30;    // per pengguna
const LAPOR_SEVERITY = ['Rendah', 'Sedang', 'Tinggi', 'Kritis'];

/** Validasi & rapikan masukan (fungsi murni). Mengembalikan [bersih, galat per field]. */
function lapor_validate(array $in, ?DateTimeImmutable $now = null): array
{
    $now = $now ?? new DateTimeImmutable('now');
    $c = []; $err = [];
    $t = fn($k) => trim((string)($in[$k] ?? ''));

    $c['uuid'] = strtolower($t('uuid'));
    if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $c['uuid'])) $err['uuid'] = 'Kode laporan tidak valid. Muat ulang halaman.';

    $c['location'] = preg_replace('/\s+/u', ' ', $t('location'));
    if ($c['location'] === '') $err['location'] = 'Lokasi wajib diisi.';
    elseif (mb_strlen($c['location']) > 190) $err['location'] = 'Lokasi maksimal 190 karakter.';

    $c['description'] = $t('description');
    if (mb_strlen($c['description']) < 10) $err['description'] = 'Ceritakan apa yang hampir terjadi (minimal 10 karakter).';
    elseif (mb_strlen($c['description']) > 4000) $err['description'] = 'Uraian maksimal 4000 karakter.';

    $c['immediate_action'] = $t('immediate_action');
    if (mb_strlen($c['immediate_action']) > 2000) $err['immediate_action'] = 'Tindakan segera maksimal 2000 karakter.';

    $c['severity'] = $t('severity') ?: 'Rendah';
    if (!in_array($c['severity'], LAPOR_SEVERITY, true)) $err['severity'] = 'Potensi keparahan tidak valid.';

    $d = $t('date') ?: $now->format('Y-m-d');
    $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $d);
    if (!$dt || $dt->format('Y-m-d') !== $d || $d < '2000-01-01') $err['date'] = 'Tanggal tidak valid.';
    elseif ($dt > $now->modify('+1 day')) $err['date'] = 'Tanggal kejadian tidak boleh di masa depan.';
    $c['date'] = $d;

    $tm = $t('time');
    if ($tm !== '' && !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $tm)) $err['time'] = 'Jam tidak valid.';
    $c['time'] = $tm;

    // koordinat GPS (opsional; nilai tidak valid diabaikan, bukan ditolak, agar laporan antrean offline tidak hilang)
    $c['lat'] = $c['lng'] = $c['acc'] = $c['geo_src'] = null;
    $la = $t('lat'); $lo = $t('lng');
    if (is_numeric($la) && is_numeric($lo) && abs((float)$la) <= 90 && abs((float)$lo) <= 180 && !((float)$la == 0.0 && (float)$lo == 0.0)) {
        $c['lat'] = round((float)$la, 7); $c['lng'] = round((float)$lo, 7);
        $ac = $t('acc'); $c['acc'] = is_numeric($ac) ? (int)min(max((float)$ac, 0), 999999) : null;
        $c['geo_src'] = $t('geo_src') === 'manual' ? 'manual' : 'gps';
    }
    $c['department_id'] = (int)($in['department_id'] ?? 0) ?: null;
    $c['equipment_id'] = (int)($in['equipment_id'] ?? 0) ?: null;
    return [$c, $err];
}

/** Teks uraian final: kronologi + jejak pelapor / jam / aset (satu baris penutup) */
function lapor_compose_description(array $c, string $reporter, ?array $asset): string
{
    $tail = ['Dilaporkan via HP oleh ' . $reporter];
    if ($c['time'] !== '') $tail[] = 'jam kejadian ' . str_replace(':', '.', $c['time']) . ' WIB';
    if ($asset) $tail[] = 'aset ' . $asset['code'] . ' - ' . $asset['name'];
    if (isset($c['lat'], $c['lng'])) $tail[] = 'koordinat ' . geo_num((float)$c['lat']) . ', ' . geo_num((float)$c['lng']) . (!empty($c['acc']) ? ' (±' . (int)$c['acc'] . ' m)' : '');
    return $c['description'] . "\n\n— " . implode(' · ', $tail);
}

/**
 * Proses satu kiriman. $files = hasil capa_files('photos'). Mengembalikan [kode HTTP, payload JSON].
 */
function lapor_submit(array $post, array $files, array $user): array
{
    if (!rec_ready()) return [500, ['ok' => false, 'error' => 'Database belum dimigrasi (migrate_records.sql).']];
    if (!mobile_ensure_schema()) return [500, ['ok' => false, 'error' => 'Database belum dimigrasi untuk fitur mobile (migrate_mobile.sql).']];
    [$c, $err] = lapor_validate($post);
    if ($err) return [422, ['ok' => false, 'error' => implode(' ', $err), 'fields' => $err]];

    $pdo = db(); $uid = (int)$user['id'];
    $anon = !empty($user['anon']);   // pelapor tanpa login (menu Lapangan publik)
    $who = (string)$user['name'];
    if ($anon) {
        if (trim((string)($post['website'] ?? '')) !== '') return [200, ['ok' => true, 'id' => 0, 'code' => '-']];   // kolom jebakan terisi: bot, abaikan diam-diam
        $nm = trim(preg_replace('/\s+/u', ' ', (string)($post['reporter_name'] ?? '')));
        $ph = trim((string)($post['reporter_phone'] ?? ''));
        if (mb_strlen($nm) < 3 || mb_strlen($nm) > 100) return [422, ['ok' => false, 'error' => 'Nama pelapor wajib diisi (3-100 karakter).', 'fields' => ['reporter_name' => 'Nama pelapor wajib diisi.']]];
        if ($ph !== '' && !preg_match('/^[0-9+\-\s()]{6,20}$/', $ph)) return [422, ['ok' => false, 'error' => 'No. HP tidak valid.', 'fields' => ['reporter_phone' => 'No. HP tidak valid.']]];
        $who = $nm . ' (tanpa login' . ($ph !== '' ? ', HP ' . $ph : '') . ')';
    }

    // kiriman ulang dengan UUID sama: kembalikan hasil sebelumnya
    $s = $pdo->prepare('SELECT user_id, record_id, code FROM mobile_submissions WHERE uuid = ?'); $s->execute([$c['uuid']]);
    if ($old = $s->fetch()) {
        if ((int)$old['user_id'] !== $uid) return [409, ['ok' => false, 'error' => 'Kode laporan sudah dipakai.']];
        return [200, ['ok' => true, 'duplicate' => true, 'id' => (int)$old['record_id'], 'code' => $old['code']]];
    }
    if ($anon) {   // tanpa login: batas per alamat IP (user_id 0 dipakai bersama sehingga tidak bisa dipakai membatasi)
        if (!field_rate_ok('lapor', 20)) return [429, ['ok' => false, 'retry' => true, 'error' => 'Terlalu banyak laporan dari jaringan ini dalam satu jam. Coba lagi nanti atau masuk dengan akun Anda.']];
    } else {
        $s = $pdo->prepare('SELECT COUNT(*) FROM mobile_submissions WHERE user_id = ? AND created_at > ?'); $s->execute([$uid, date('Y-m-d H:i:s', time() - 3600)]);
        if ((int)$s->fetchColumn() >= LAPOR_MAX_PER_HOUR) return [429, ['ok' => false, 'retry' => true, 'error' => 'Terlalu banyak laporan dalam satu jam. Coba lagi nanti.']];
    }

    $okFiles = array_values(array_filter($files, fn($f) => $f['error'] === UPLOAD_ERR_OK));
    if (count($okFiles) < 1) {
        $why = $files ? 'Foto gagal diunggah (' . capa_upload_error($files[0]['error']) . ').' : 'Foto wajib dilampirkan.';
        return [422, ['ok' => false, 'error' => $why . ' Laporan insiden wajib dilengkapi minimal satu foto.']];
    }
    if (count($files) > LAPOR_MAX_PHOTOS) $files = array_slice($files, 0, LAPOR_MAX_PHOTOS);

    if ($c['department_id']) { $s = $pdo->prepare('SELECT COUNT(*) FROM departments WHERE id = ? AND deleted_at IS NULL'); $s->execute([$c['department_id']]); if (!$s->fetchColumn()) $c['department_id'] = null; }
    $asset = null;
    if ($c['equipment_id']) { $s = $pdo->prepare('SELECT * FROM equipment WHERE id = ? AND deleted_at IS NULL'); $s->execute([$c['equipment_id']]); $asset = $s->fetch() ?: null; }

    // pelapor: cocokkan ke data karyawan bila namanya unik
    $reporterId = !empty($user['employee_id']) ? (int)$user['employee_id'] : null;   // akun tertaut karyawan
    if ($reporterId === null && !$anon) {   // pelapor tanpa login tidak pernah ditautkan otomatis ke data karyawan (nama bisa dipalsukan)   // akun lama tanpa tautan: cocokkan nama bila unik
        $s = $pdo->prepare('SELECT id FROM employees WHERE LOWER(name) = LOWER(?) AND deleted_at IS NULL LIMIT 2'); $s->execute([(string)$user['name']]);
        $m = $s->fetchAll(PDO::FETCH_COLUMN); if (count($m) === 1) $reporterId = (int)$m[0];
    }

    $d = [
        'incident_date' => $c['date'], 'location' => $c['location'], 'department_id' => $c['department_id'], 'category' => 'Near Miss',
        'severity' => $c['severity'], 'person_id' => null, 'lost_days' => 0,
        'description' => lapor_compose_description($c, $who, $asset),
        'immediate_action' => $c['immediate_action'] !== '' ? $c['immediate_action'] : null,
        'reporter_id' => $reporterId, 'status' => 'Dilaporkan',
    ];

    if (isset($c['lat'], $c['lng']) && geo_ensure_schema())   // koordinat tersimpan otomatis di kolom khusus
        $d += ['latitude' => $c['lat'], 'longitude' => $c['lng'], 'geo_accuracy' => $c['acc'], 'geo_source' => $c['geo_src']];

    try {
        $pdo->beginTransaction();
        $pdo->prepare('INSERT INTO mobile_submissions (uuid, user_id, entity, record_id, created_at) VALUES (?,?,?,?,?)')->execute([$c['uuid'], $uid, 'incident', 0, date('Y-m-d H:i:s')]);
        $cols = implode(',', array_map(fn($k) => "`$k`", array_keys($d))); $ph = implode(',', array_fill(0, count($d), '?'));
        $pdo->prepare("INSERT INTO incidents ($cols) VALUES ($ph)")->execute(array_values($d));
        $id = (int)$pdo->lastInsertId();
        $code = sprintf('INC-%s-%04d', date('Y'), $id);
        $pdo->prepare('UPDATE incidents SET code = ? WHERE id = ?')->execute([$code, $id]);
        [$saved, $errs] = rec_save_uploads('incident', $id, 'Lokasi Kejadian', $files, '', $who);
        if ($saved < 1) { $pdo->rollBack(); return [422, ['ok' => false, 'error' => 'Foto tidak dapat diproses (' . implode('; ', $errs) . '). Laporan insiden wajib dilengkapi minimal satu foto.']]; }
        $pdo->prepare('UPDATE mobile_submissions SET record_id = ?, code = ? WHERE uuid = ?')->execute([$id, $code, $c['uuid']]);
        $pdo->commit();
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ((string)$e->getCode() === '23000') {   // kiriman ganda bersamaan: UUID sama
            $s = $pdo->prepare('SELECT record_id, code FROM mobile_submissions WHERE uuid = ? AND user_id = ?'); $s->execute([$c['uuid'], $uid]);
            if ($o = $s->fetch()) return [200, ['ok' => true, 'duplicate' => true, 'id' => (int)$o['record_id'], 'code' => $o['code']]];
        }
        error_log('QHSES lapor_submit: ' . $e->getMessage());
        return [500, ['ok' => false, 'retry' => true, 'error' => 'Gagal menyimpan laporan' . (APP_DEBUG ? ': ' . $e->getMessage() : '. Coba lagi.')]];
    }

    try {
        $M = cfg()['modules']['incidents'];
        if ($anon) audit_log('create', 'incidents', $id, $code, 'Laporan near miss tanpa login (nama pelapor tidak terverifikasi)', audit_changes($M['fields'], null, audit_fetch('incidents', $id) ?? []),
            ['id' => null, 'name' => mb_substr('Pelapor tanpa login: ' . $who, 0, 150), 'role' => null]);
        else audit_after_save($M, 'incidents', $id, null, audit_fetch('incidents', $id));
    }
    catch (Throwable $e) { error_log('QHSES lapor audit: ' . $e->getMessage()); }

    return [200, ['ok' => true, 'id' => $id, 'code' => $code, 'photos' => $saved, 'warn' => $errs]];
}
