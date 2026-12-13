<?php
/**
 * Tautan Temuan Audit <-> CAPA (ISO 9001 / 14001 / 45001 klausul 10.2: temuan ketidaksesuaian -> tindakan korektif).
 *
 * - Kolom capa.finding_id (nullable, FK ke findings) dibuat otomatis (cft_ensure_schema), atau jalankan migrate_temuan_capa.sql
 *   bila user MySQL tanpa hak ALTER. Satu temuan boleh punya banyak CAPA.
 * - CAPA yang tertaut ke temuan wajib bersumber "Audit" (kosong -> diisi otomatis).
 * - Temuan Major NC / Minor NC hanya dapat ditutup (status BERUBAH ke Selesai) bila punya minimal satu CAPA dan semua CAPA-nya Selesai.
 *   Penutupan temuan TIDAK otomatis: auditor memverifikasi efektivitas tindakan lebih dulu, lalu menutupnya sendiri.
 * - Temuan yang masih punya CAPA tidak dapat dihapus (jejak penelusuran).
 * - Semua pemeriksaan di sini aman bila kolom belum ada (cft_ready() false -> dilewati, fitur tersembunyi).
 */

const CFT_CLOSE_GRADES = ['Major NC', 'Minor NC'];

function cft_ensure_schema(): bool
{
    static $ok = null;
    if ($ok !== null) return $ok;
    if (!empty($_SESSION['_cft_schema'])) return $ok = true;
    try {
        $pdo = db();
        $has = (int)$pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'capa' AND COLUMN_NAME = 'finding_id'")->fetchColumn();
        if (!$has) {
            try {
                $pdo->exec('ALTER TABLE `capa` ADD COLUMN `finding_id` INT NULL, ADD KEY `idx_capa_finding` (`finding_id`)');
            } catch (PDOException $e) { if (stripos($e->getMessage(), 'Duplicate') === false) throw $e; }   // dibuat permintaan lain bersamaan
            try {
                $pdo->exec('ALTER TABLE `capa` ADD CONSTRAINT `fk_capa_finding` FOREIGN KEY (`finding_id`) REFERENCES `findings`(id) ON DELETE SET NULL');
            } catch (PDOException $e) { error_log('QHSES capa.finding_id tanpa FK: ' . $e->getMessage()); }   // kolom tetap berfungsi tanpa FK
        }
        $_SESSION['_cft_schema'] = 1;
        return $ok = true;
    } catch (Throwable $e) {
        error_log('QHSES capa finding schema: ' . $e->getMessage());
        return $ok = false;
    }
}
function cft_ready(): bool { return cft_ensure_schema(); }

/** Jumlah CAPA per temuan: [finding_id => ['n' => total, 'open' => belum Selesai]] */
function cft_counts(array $findingIds): array
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $findingIds))));
    if (!$ids || !cft_ready()) return [];
    $in = implode(',', array_fill(0, count($ids), '?'));
    $s = db()->prepare("SELECT finding_id, COUNT(*) n, COALESCE(SUM(status <> 'Selesai'), 0) open_n FROM capa WHERE deleted_at IS NULL AND finding_id IN ($in) GROUP BY finding_id");
    $s->execute($ids);
    $o = [];
    foreach ($s->fetchAll() as $r) $o[(int)$r['finding_id']] = ['n' => (int)$r['n'], 'open' => (int)$r['open_n']];
    return $o;
}

function cft_finding(int $id): ?array
{
    $s = db()->prepare('SELECT * FROM findings WHERE id = ? AND deleted_at IS NULL');
    $s->execute([$id]);
    return $s->fetch() ?: null;
}

/** Validasi CAPA: temuan harus ada; sumber otomatis / wajib "Audit". Mengubah $d['source']. @return array errors */
function cft_validate_capa(array &$d): array
{
    if (!cft_ready()) return [];
    $fid = (int)($d['finding_id'] ?? 0);
    if ($fid <= 0) { $d['finding_id'] = null; return []; }
    if (!cft_finding($fid)) return ['finding_id' => 'Temuan audit tidak ditemukan atau sudah dihapus.'];
    $src = (string)($d['source'] ?? '');
    if ($src === '') { $d['source'] = 'Audit'; return []; }
    if ($src !== 'Audit') return ['source' => 'Sumber harus "Audit" bila CAPA tertaut ke temuan audit (atau kosongkan Temuan Audit Terkait).'];
    return [];
}

/** Validasi Temuan Audit: syarat penutupan (hanya saat status BERUBAH ke Selesai). @return array errors */
function cft_validate_finding(array $d, ?array $before, int $id): array
{
    if (!cft_ready() || ($d['status'] ?? '') !== 'Selesai') return [];
    if ($before && ($before['status'] ?? '') === 'Selesai') return [];   // sudah Selesai sebelumnya: data lama tidak dipersoalkan
    $c = $id ? (cft_counts([$id])[$id] ?? ['n' => 0, 'open' => 0]) : ['n' => 0, 'open' => 0];
    $grade = (string)($d['grade'] ?? ($before['grade'] ?? ''));
    if ($c['open'] > 0) {
        $s = db()->prepare("SELECT code FROM capa WHERE deleted_at IS NULL AND finding_id = ? AND status <> 'Selesai' ORDER BY id LIMIT 5");
        $s->execute([$id]);
        return ['status' => 'Temuan belum dapat ditutup: masih ada ' . $c['open'] . ' CAPA yang belum Selesai (' . implode(', ', array_column($s->fetchAll(), 'code')) . ').'];
    }
    if ($c['n'] === 0 && in_array($grade, CFT_CLOSE_GRADES, true))
        return ['status' => 'Temuan ' . $grade . ' wajib memiliki tindakan korektif (CAPA) yang Selesai sebelum ditutup. Gunakan tombol Buat CAPA pada daftar Temuan Audit.'];
    return [];
}

/** Temuan dengan CAPA terkait tidak boleh dihapus */
function cft_delete_block(string $table, int $id): ?string
{
    if ($table !== 'findings' || !cft_ready()) return null;
    $n = cft_counts([$id])[$id]['n'] ?? 0;
    return $n > 0 ? 'Temuan ini memiliki ' . $n . ' CAPA terkait sehingga tidak dapat dihapus. Lepaskan / hapus CAPA-nya lebih dulu (jejak penelusuran temuan → tindakan korektif).' : null;
}

/** Catatan setelah CAPA tersimpan: arahkan penutupan temuan, atau ingatkan bila CAPA dibuka lagi. @return ?string */
function cft_after_capa_note(int $capaId): ?string
{
    if (!cft_ready()) return null;
    $s = db()->prepare('SELECT finding_id, status FROM capa WHERE id = ? AND deleted_at IS NULL');
    $s->execute([$capaId]);
    $c = $s->fetch();
    if (!$c || !(int)$c['finding_id'] || !($f = cft_finding((int)$c['finding_id']))) return null;
    $cnt = cft_counts([(int)$f['id']])[(int)$f['id']] ?? ['n' => 0, 'open' => 0];
    if ($c['status'] === 'Selesai') {
        if ($f['status'] === 'Selesai') return null;
        return $cnt['open'] > 0
            ? 'Temuan ' . $f['code'] . ' masih punya ' . $cnt['open'] . ' CAPA lain yang belum Selesai.'
            : 'Semua CAPA untuk temuan ' . $f['code'] . ' sudah Selesai. Setelah efektivitas tindakan diverifikasi auditor, ubah status temuan menjadi Selesai di Temuan Audit.';
    }
    return $f['status'] === 'Selesai' ? 'Perhatian: temuan ' . $f['code'] . ' berstatus Selesai padahal CAPA-nya dibuka kembali. Tinjau ulang status temuan.' : null;
}
