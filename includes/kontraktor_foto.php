<?php
/**
 * Foto Pekerja Kontraktor untuk kartu QR dan verifikasi di portal.
 *
 * - Kolom contractor_workers.photo_file (nama berkas acak 32 hex + .jpg di uploads/kpekerja; dibuat otomatis, atau migrate_kontraktor_foto.sql).
 * - Unggah / ganti / lepas oleh staf (pekerja_foto.php). Gambar dibersihkan EXIF-nya dan disimpan sebagai JPEG. Berkas lama tidak dihapus dari server.
 * - Foto wajib (KONT_FOTO_WAJIB=1, bawaan): tanpa foto pekerja berstatus Tidak Boleh Masuk, kartu tidak dicetak, check-in gerbang ditolak.
 *   Isi KONT_FOTO_WAJIB=0 di .env untuk melonggarkan sementara.
 * - Foto = data pribadi (UU PDP). Di dalam aplikasi (pekerja_foto.php) hanya untuk pengguna login yang berwenang. Di halaman Verifikasi Akses
 *   (verify_akses.php) foto tampil untuk pemindai QR kartu; nama tetap disamarkan untuk yang belum login. KONT_FOTO_PUBLIK=0 untuk membatasi ke petugas login.
 */

function kfoto_required(): bool { return (string)env('KONT_FOTO_WAJIB', '1') !== '0'; }

function kfoto_ensure_column(): bool
{
    static $ok = null;
    if ($ok !== null) return $ok;
    try {
        $has = db()->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'contractor_workers' AND COLUMN_NAME = 'photo_file'")->fetchColumn();
        if (!(int)$has) db()->exec('ALTER TABLE `contractor_workers` ADD COLUMN `photo_file` VARCHAR(40) NULL');
        return $ok = true;
    } catch (Throwable $e) {
        if (stripos($e->getMessage(), 'Duplicate') !== false) return $ok = true;
        error_log('QHSES kfoto column: ' . $e->getMessage());
        return $ok = false;
    }
}

function kfoto_dir(): string { return dirname(__DIR__) . '/uploads/kpekerja'; }
function kfoto_path(?string $fn): ?string { return $fn && preg_match('/^[a-f0-9]{32}\.jpg$/', $fn) ? kfoto_dir() . '/' . $fn : null; }

/** Pekerja punya foto dan berkasnya ada di server? */
function kfoto_has(array $w): bool
{
    $p = kfoto_path((string)($w['photo_file'] ?? ''));
    return $p !== null && is_file($p);
}

/** Boleh melihat foto pekerja: staf yang bisa menulis, petugas gerbang, atau pemegang menu Pekerja Kontraktor */
function kfoto_can_view(): bool
{
    return user() && (can_write() || kont_gate_can_operate() || menu_can('contractor_workers'));
}

/**
 * Foto tampil di halaman Verifikasi Akses (verify_akses.php) bagi siapa pun yang memindai QR kartu, termasuk tanpa login
 * (mis. dipindai dengan kamera bawaan HP). Cukup "tahu token QR" (32 hex acak, sama dengan yang tercetak di kartu fisik
 * yang memang memuat foto). KONT_FOTO_PUBLIK=0 di .env mengembalikan aturan lama: foto hanya untuk petugas yang login.
 */
function kfoto_public_enabled(): bool { return (string)env('KONT_FOTO_PUBLIK', '1') !== '0'; }
/** URL gambar untuk halaman verifikasi (berbasis token QR, tidak butuh login) */
function kfoto_verify_url(string $token, array $w): string { return 'verify_akses.php?t=' . $token . '&img=1&v=' . substr((string)($w['photo_file'] ?? ''), 0, 8); }

/** Simpan / ganti / lepas foto. $f = ['name','tmp','error']. Mengembalikan pesan kesalahan atau null. */
function kfoto_set(int $id, ?array $f, bool $delete = false): ?string
{
    if (!kfoto_ensure_column()) return 'Kolom foto belum dapat dibuat. Jalankan migrate_kontraktor_foto.sql.';
    $s = db()->prepare('SELECT * FROM contractor_workers WHERE id = ? AND deleted_at IS NULL'); $s->execute([$id]);
    $w = $s->fetch(); if (!$w) return 'Pekerja tidak ditemukan.';
    $old = (string)($w['photo_file'] ?? '');
    if ($delete) {
        db()->prepare('UPDATE contractor_workers SET photo_file = NULL WHERE id = ?')->execute([$id]);
        audit_log('photo_delete', 'contractor_workers', $id, (string)$w['code'], 'Foto pekerja kontraktor dilepas (berkas tetap tersimpan di server): ' . $w['name']);
    } else {
        if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return 'Pilih foto terlebih dahulu.';
        if ($f['error'] !== UPLOAD_ERR_OK) return capa_upload_error($f['error']);
        if (!is_uploaded_file((string)$f['tmp'])) return 'Bukan file unggahan yang sah.';
        [$data, $err] = capa_process_image((string)$f['tmp']); if ($err) return ucfirst($err) . '.';
        $dir = kfoto_dir();
        if (!is_dir($dir) && !@mkdir($dir, 0755, true)) return 'Folder uploads/kpekerja tidak dapat dibuat. Periksa izin tulis folder uploads.';
        $fn = bin2hex(random_bytes(16)) . '.jpg';
        if (@file_put_contents($dir . '/' . $fn, $data) === false) return 'Foto gagal disimpan.';
        db()->prepare('UPDATE contractor_workers SET photo_file = ? WHERE id = ?')->execute([$fn, $id]);
        audit_log('photo_add', 'contractor_workers', $id, (string)$w['code'], ($old !== '' ? 'Foto pekerja kontraktor diganti: ' : 'Foto pekerja kontraktor diunggah: ') . $w['name'],
            ['photo_file' => ['label' => 'Berkas foto', 'old' => $old ?: null, 'new' => $fn]]);
    }
    kont_sync_worker($id);   // status masuk bergantung pada foto
    return null;
}

function kfoto_send(?string $fn): void
{
    $p = kfoto_path($fn);
    if (!$p || !is_file($p)) { http_response_code(404); exit('Foto tidak ditemukan.'); }
    while (ob_get_level()) ob_end_clean();
    header('Content-Type: image/jpeg'); header('Content-Length: ' . filesize($p));
    header('Cache-Control: private, max-age=3600'); header('X-Content-Type-Options: nosniff');
    readfile($p); exit;
}

/** URL gambar untuk halaman internal (butuh login) */
function kfoto_url(array $w): string { return 'pekerja_foto.php?id=' . (int)$w['id'] . '&img=1&v=' . substr((string)($w['photo_file'] ?? ''), 0, 8); }
