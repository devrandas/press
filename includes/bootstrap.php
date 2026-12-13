<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/headers.php';
sec_send_headers();   // header keamanan (CSP, anti-iframe, nosniff, HSTS); lihat includes/headers.php
session_name('qhses_sess');
ini_set('session.use_strict_mode', '1');
session_set_cookie_params([
    'lifetime' => 0, 'path' => '/',
    'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    'httponly' => true, 'samesite' => 'Lax',
]);
session_start();

function db(): PDO {
    static $pdo = null;
    if (!$pdo) {
        try {
            $pdo = new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
        } catch (PDOException $e) {
            http_response_code(500);
            error_log('QHSES koneksi database gagal: ' . $e->getMessage());
            exit('<h3>Koneksi database gagal</h3><p>Periksa DB_* di file .env dan pastikan database.sql sudah diimpor.</p>'
                . (APP_DEBUG ? '<pre>' . htmlspecialchars($e->getMessage()) . '</pre>' : ''));
        }
    }
    return $pdo;
}
function e($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function csrf(): string { if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16)); return $_SESSION['csrf']; }
function csrf_check(): void { if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['_csrf'] ?? '')) { http_response_code(419); exit('Token keamanan tidak valid. Muat ulang halaman.'); } }
/** Tujuan redirect setelah login: hanya halaman PHP internal (cegah open redirect) */
function safe_next($n): string {
    $n = (string)$n;
    return preg_match('/^[A-Za-z0-9_]+\.php(\?[A-Za-z0-9_=&%.\-]*)?$/', $n) ? $n : 'index.php';
}
function user() { return $_SESSION['user'] ?? null; }
function require_login(bool $gate = true): void {
    if (!user()) { header('Location: login.php'); exit; }
    sec_enforce($gate);   // segarkan akun dari DB; paksa ganti password / aktivasi 2FA bila diwajibkan
    if ($gate && !doc_ensure_schema()) {   // tabel Pengendalian Dokumen (dibuat otomatis, atau migrate_dokumen.sql)
        http_response_code(500);
        exit('<h3>Pembaruan database diperlukan</h3><p>Modul Pengendalian Dokumen membutuhkan tabel <code>documents</code>, <code>document_revisions</code>, dan <code>document_reviews</code>. '
            . 'Aplikasi tidak dapat membuatnya otomatis (user MySQL tanpa hak CREATE). Jalankan <code>migrate_dokumen.sql</code> di phpMyAdmin, lalu muat ulang halaman ini.</p>');
    }
    if ($gate) ptw_hse_ensure_schema();   // kolom delegasi tanda tangan HSE (employees.ptw_hse_*); kegagalan tidak memblokir aplikasi
    if ($gate) sso_ensure_schema();   // tabel sso_identities + kolom employees.email / users.pw_local (dibuat otomatis, atau migrate_sso.sql); kegagalan tidak memblokir aplikasi
    if ($gate) kont_ensure_schema();   // tabel Kontraktor, Tamu & Induksi (dibuat otomatis, atau migrate_kontraktor.sql); kegagalan tidak memblokir aplikasi
    if ($gate) sasaran_ensure_schema();   // tabel Sasaran & Tinjauan Manajemen (dibuat otomatis, atau migrate_sasaran.sql); kegagalan tidak memblokir aplikasi
    if ($gate) p2k3_ensure_schema();   // tabel P2K3 / Komite K3 (dibuat otomatis, atau migrate_p2k3.sql); kegagalan tidak memblokir aplikasi
    if ($gate) csms_ensure_schema();   // tabel CSMS (pelanggaran, evaluasi kinerja, penutupan kontrak) + kolom contractor_id (dibuat otomatis, atau migrate_csms.sql); kegagalan tidak memblokir aplikasi
    if ($gate) cft_ensure_schema();   // kolom capa.finding_id: tautan Temuan Audit -> CAPA (dibuat otomatis, atau migrate_temuan_capa.sql); kegagalan tidak memblokir aplikasi
    if ($gate) hira_ensure_schema();   // kolom risiko residual HIRA (dibuat otomatis, atau migrate_hira.sql)
    if ($gate) uu27_ensure_schema();   // tabel checklist Audit Kepatuhan UU 27/2026 (dibuat otomatis, atau migrate_uu27.sql)
    if ($gate) iso31_ensure_schema();   // tabel checklist Audit ISO 31000:2018 (dibuat otomatis, atau migrate_iso31000.sql)
    if ($gate) iso55_ensure_schema();   // tabel checklist Audit ISO 55001:2024 (dibuat otomatis, atau migrate_iso55001.sql)
    if ($gate) iso9_ensure_schema();   // tabel checklist Audit ISO 9001:2026 (dibuat otomatis, atau migrate_iso9001.sql)
    if ($gate) iso14_ensure_schema();   // tabel checklist Audit ISO 14001 (dibuat otomatis, atau migrate_iso14001.sql)
    if ($gate) iso45_ensure_schema();   // tabel checklist Audit Surveillance ISO 45001 (dibuat otomatis, atau migrate_iso45001.sql); kegagalan tidak memblokir aplikasi
    if ($gate) smk3_ensure_schema();   // tabel checklist Audit SMK3 PP 50/2012 (dibuat otomatis, atau migrate_smk3.sql); kegagalan tidak memblokir aplikasi
    if ($gate) ext_ensure_schema();   // kolom data korban pada incidents + tabel incident_ext_reports (dibuat otomatis, atau migrate_lapor_eksternal.sql)
    if ($gate) ptw_cs_ensure_schema();   // kolom permits.standby_man + tabel ptw_gas_tests (PTW Ruang Terbatas; dibuat otomatis, atau migrate_ptw_cs.sql)
    if ($gate) hse_mandat_ensure_schema();   // site + mandat HSE Officer + formulir HSE harian + kolom site_id pada modul (dibuat otomatis, atau migrate_hse_mandat.sql); kegagalan tidak memblokir aplikasi
    if ($gate) menu_ensure_schema();   // kolom users.menu_mode / menu_extra (Akses Menu User; dibuat otomatis, atau migrate_menu_akses.sql); kegagalan tidak memblokir aplikasi
    if ($gate) pdp_ensure_schema();   // tabel Perlindungan Data Pribadi / UU PDP (dibuat otomatis, atau migrate_pdp.sql); kegagalan tidak memblokir aplikasi
    if ($gate) moc_ensure_schema();   // tabel Management of Change (dibuat otomatis, atau migrate_moc.sql); kegagalan tidak memblokir aplikasi
    if ($gate) mutu_ensure_schema();   // tabel modul Mutu (dibuat otomatis, atau migrate_mutu.sql); kegagalan tidak memblokir aplikasi
    if ($gate) kim_ensure_schema();   // tabel Bahan Kimia & SDS (dibuat otomatis, atau migrate_kimia.sql; butuh tabel suppliers dari modul Mutu); kegagalan tidak memblokir aplikasi
    if ($gate) lb3_ensure_schema();   // tabel Limbah B3 (dibuat otomatis, atau migrate_limbah.sql); kegagalan tidak memblokir aplikasi
    if ($gate) pjk_ensure_schema();   // tabel Pesawat & Instalasi PJK3 (dibuat otomatis, atau migrate_pjk3.sql); kegagalan tidak memblokir aplikasi
    if ($gate) izn_ensure_schema();   // tabel Perizinan & Sertifikasi (dibuat otomatis, atau migrate_perizinan.sql); kegagalan tidak memblokir aplikasi
    if ($gate) rg_ensure_schema();   // Kepatuhan Hukum: kolom baru regulations + tabel kewajiban & evaluasi (dibuat otomatis, atau migrate_regulasi.sql); kegagalan tidak memblokir aplikasi
    if (!audit_ensure_schema() && $gate) {   // tabel audit_log + kolom deleted_at wajib ada (dibuat otomatis, atau migrate_audit.sql)
        http_response_code(500);
        exit('<h3>Pembaruan database diperlukan</h3><p>Jejak audit dan hapus lunak membutuhkan tabel <code>audit_log</code> serta kolom <code>deleted_at</code>. '
            . 'Aplikasi tidak dapat membuatnya otomatis (user MySQL tanpa hak CREATE / ALTER). Jalankan <code>migrate_audit.sql</code> di phpMyAdmin, lalu muat ulang halaman ini.</p>');
    }
}
function can_write(): bool { return in_array(user()['role'] ?? '', ['admin', 'hse_manager', 'supervisor'], true); }
function can_delete(): bool { return in_array(user()['role'] ?? '', ['admin', 'hse_manager'], true); }
function flash($msg = null, $type = 'ok') {
    if ($msg !== null) { $_SESSION['flash'] = [$msg, $type]; return null; }
    $f = $_SESSION['flash'] ?? null; unset($_SESSION['flash']); return $f;
}
function cfg(): array { static $c = null; if (!$c) $c = json_decode(file_get_contents(__DIR__ . '/modules.json'), true); return $c; }

const BULAN = ['', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
const BULAN_PANJANG = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
const HARI = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
function fdate($d): string { if (!$d) return '—'; $t = strtotime($d); return date('d', $t) . ' ' . BULAN[(int)date('n', $t)] . ' ' . date('Y', $t); }
function rp($n): string { return 'Rp ' . number_format((float)$n, 0, ',', '.'); }

function badge_class(string $v): string {
    static $map = null;
    if (!$map) $map = [
        'green' => ['Selesai','Ditutup','Aman','Memenuhi','Patuh','Fit','Lulus','Baik','Aktif','Disetujui','Rendah','Sudah','Dikendalikan','Dimanfaatkan','Diangkut','Ya','Sudah Dikelola','Terkirim','Pulih','Internal','Non-B3','OFI','Normal','Sesuai','Berlaku','A','B','Terkalibrasi','Puas','Diizinkan','Boleh Masuk','Siap Masuk','Lengkap','Tercapai','Disahkan','Hadir','Layak Operasi','Beroperasi','Operator Valid','Sesuai Jadwal','Final','Direkomendasikan','Ringan'],
        'amber' => ['Restricted Work','Dangerous Occurrence','Sedang','Progress','Berjalan','Diajukan','Investigasi','Sebagian','Terjadwal','Draft','Dalam Evaluasi','Perlu Tindak Lanjut','Cukup','Fit dengan Catatan','Direvisi','CAPA','Pemantauan','Berobat','Minor NC','Observasi','Disimpan di TPS','Medical Treatment','First Aid','Dampak Lingkungan','manager','Dalam Review','C','Bersyarat','Lulus Bersyarat','Segera Jatuh Tempo','Segera Kedaluwarsa','Layak Bersyarat','Tindakan Perbaikan','Verifikasi','Dalam Penanganan','Menunggu Pelanggan','Cukup Puas','Minor','Segera Berakhir','Menunggu Induksi','Belum Prakualifikasi','Tidak Lengkap','Belum Induksi','Belum Ada Sertifikat','Perlu Perhatian','Direncanakan','Izin','Dijadwalkan','Mendekati Batas','Belum Dikirim','Penilaian Risiko','Menunggu Persetujuan','Implementasi','Diubah','Dalam Kajian','Belum Dievaluasi','Segera Dievaluasi','Sedang Diproses','Dilaporkan','Sanksi Dijatuhkan','Direkomendasikan dengan Catatan'],
        'red'   => ['Tinggi','Ekstrem','Kritis','Terlambat','Tidak Patuh','Unfit','Rusak','Stok Menipis','Melebihi NAB','Melebihi','Major NC','Perlu Perbaikan','Ditolak','Tidak Lulus','Lost Time Injury','Fatality','Kebakaran','Kedaluwarsa','Nonaktif','Tidak Sesuai','Perlu Ditinjau','D','Dicoret','Tidak Layak Pakai','Major','Tidak Puas','Ditangguhkan','Blacklist','Tidak Boleh Masuk','Dibatalkan','Ada yang Kedaluwarsa','Belum Ada SDS','Jatuh Tempo','Belum Pernah Diuji','Tidak Layak','Tidak Ada Operator Valid','Tidak Tercapai','Tidak Hadir','Melebihi Batas','Belum Ada Izin','Dicabut','Kurang','Berat','Tidak Direkomendasikan'],
        'blue'  => ['Open','Dilaporkan','Eksternal','B3','Near Miss','Kerusakan Properti','admin','hse_manager','supervisor','foreman','viewer','Tidak','Diterima','Di Lokasi','Dalam Jalur','Dilaksanakan','Ketua','Sekretaris'],
    ];
    foreach ($map as $c => $list) if (in_array($v, $list, true)) return $c;
    return 'gray';
}
function badge($v): string { if ($v === null || $v === '') return '<span class="muted">—</span>'; return '<span class="badge b-' . badge_class((string)$v) . '">' . e($v) . '</span>'; }

/** Isi SVG (tanpa tag <svg>) sebuah ikon, viewBox 24x24 - dipakai juga untuk menggambar ikon pada PDF. */
function icon_markup(string $n): string {
    static $p = [
     'grid'=>'<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/>',
     'chart'=>'<line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/>',
     'building'=>'<rect x="4" y="2" width="16" height="20" rx="2"/><path d="M9 22v-4h6v4M8 6h.01M12 6h.01M16 6h.01M8 10h.01M12 10h.01M16 10h.01M8 14h.01M12 14h.01M16 14h.01"/>',
     'user'=>'<path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
     'users'=>'<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>',
     'alert'=>'<path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/>',
     'clipboard'=>'<path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/><rect x="8" y="2" width="8" height="4" rx="1"/><path d="M9 14l2 2 4-4"/>',
     'shield'=>'<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>',
     'siren'=>'<path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/>',
     'search'=>'<circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>',
     'check'=>'<path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/>',
     'heart'=>'<path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/>',
     'activity'=>'<polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/>',
     'leaf'=>'<path d="M11 20A7 7 0 0 1 9.8 6.1C15.5 5 17 4.48 19 2c1 2 2 4.18 2 8 0 5.5-4.78 10-10 10z"/><path d="M2 21c0-3 1.85-5.36 5.08-6C9.5 14.52 12 13 13 12"/>',
     'droplet'=>'<path d="M12 2.69l5.66 5.66a8 8 0 1 1-11.31 0z"/>',
     'trash'=>'<polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6m5 0V4a1 1 0 0 1 1-1h2a1 1 0 0 1 1 1v2"/>',
     'flame'=>'<path d="M8.5 14.5A2.5 2.5 0 0 0 11 12c0-1.38-.5-2-1-3-1.07-2.14-.22-4.05 2-6 .5 2.5 2 4.9 4 6.5 2 1.6 3 3.5 3 5.5a7 7 0 1 1-14 0c0-1.15.43-2.29 1-3a2.5 2.5 0 0 0 2.5 2.5z"/>',
     'calendar'=>'<rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/>',
     'phone'=>'<path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.13.96.36 1.9.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.91.34 1.85.57 2.81.7A2 2 0 0 1 22 16.92z"/>',
     'book'=>'<path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/>',
     'package'=>'<path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><polyline points="3.27 6.96 12 12.01 20.73 6.96"/><line x1="12" y1="22.08" x2="12" y2="12"/>',
     'tool'=>'<path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"/>',
     'award'=>'<circle cx="12" cy="8" r="7"/><polyline points="8.21 13.89 7 23 12 20 17 23 15.79 13.88"/>',
     'target'=>'<circle cx="12" cy="12" r="10"/><circle cx="12" cy="12" r="6"/><circle cx="12" cy="12" r="2"/>',
     'plus'=>'<line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/>',
     'edit'=>'<path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.12 2.12 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/>',
     'logout'=>'<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/>',
     'menu'=>'<line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/>',
     'arrow'=>'<line x1="7" y1="17" x2="17" y2="7"/><polyline points="7 7 17 7 17 17"/>',
     'chev'=>'<polyline points="9 18 15 12 9 6"/>',
     'download'=>'<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/>',
     'file'=>'<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/>',
     'shieldcheck'=>'<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><polyline points="9 12 11 14 15 10"/>',
     'shieldx'=>'<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><line x1="9.5" y1="9.5" x2="14.5" y2="14.5"/><line x1="14.5" y1="9.5" x2="9.5" y2="14.5"/>',
     'shieldalert'=>'<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/>',
     'login'=>'<path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/><polyline points="10 17 15 12 10 7"/><line x1="15" y1="12" x2="3" y2="12"/>',
     'external'=>'<path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/>',
     'copy'=>'<rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/>',
     'qr'=>'<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><path d="M14 14h3v3h-3zM20 14v3M14 20h3M20 20h1"/>',
     'camera'=>'<path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/><circle cx="12" cy="13" r="4"/>',
     'printer'=>'<polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/>',
     'upload'=>'<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/>',
     'back'=>'<line x1="19" y1="12" x2="5" y2="12"/><polyline points="12 19 5 12 12 5"/>',
     'settings'=>'<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"/>',
     'image'=>'<rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/>',
     'zap'=>'<polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/>',
     'star'=>'<polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/>',
     'globe'=>'<circle cx="12" cy="12" r="10"/><line x1="2" y1="12" x2="22" y2="12"/><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/>',
     'anchor'=>'<circle cx="12" cy="5" r="3"/><line x1="12" y1="22" x2="12" y2="8"/><path d="M5 12H2a10 10 0 0 0 20 0h-3"/>',
     'sun'=>'<circle cx="12" cy="12" r="5"/><line x1="12" y1="1" x2="12" y2="3"/><line x1="12" y1="21" x2="12" y2="23"/><line x1="4.22" y1="4.22" x2="5.64" y2="5.64"/><line x1="18.36" y1="18.36" x2="19.78" y2="19.78"/><line x1="1" y1="12" x2="3" y2="12"/><line x1="21" y1="12" x2="23" y2="12"/><line x1="4.22" y1="19.78" x2="5.64" y2="18.36"/><line x1="18.36" y1="5.64" x2="19.78" y2="4.22"/>',
     'moon'=>'<path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/>',
     'history'=>'<circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>',
     'layers'=>'<polygon points="12 2 2 7 12 12 22 7 12 2"/><polyline points="2 17 12 22 22 17"/><polyline points="2 12 12 17 22 12"/>',
    ];
    return $p[$n] ?? $p['target'];
}
function icon(string $n, int $s = 18): string {
    return '<svg width="' . $s . '" height="' . $s . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . icon_markup($n) . '</svg>';
}

/** Jumlah baris tiap modul (untuk badge menu) */
function menu_counts(): array {
    static $c = null;
    if ($c !== null) return $c;
    $parts = [];
    foreach (cfg()['modules'] as $k => $m) $parts[] = "SELECT '" . $k . "' k, COUNT(*) n FROM `" . $m['table'] . "` WHERE deleted_at IS NULL";
    $c = [];
    try { foreach (db()->query(implode(' UNION ALL ', $parts)) as $r) $c[$r['k']] = (int)$r['n']; } catch (Throwable $e) {}
    return $c;
}

/** Pengingat jatuh tempo lintas modul */
function reminders(int $limit = 12): array {
    $pdo = db(); $out = []; $today = date('Y-m-d'); $soon = date('Y-m-d', strtotime('+30 days'));
    $q = function ($sql, $p = []) use ($pdo) { $s = $pdo->prepare($sql); $s->execute($p); return $s->fetchAll(); };
    foreach ($q("SELECT code, action, due_date FROM capa WHERE deleted_at IS NULL AND status<>'Selesai' AND due_date<?", [$today]) as $r)
        $out[] = ['lvl' => 'red', 'title' => 'CAPA terlambat · ' . $r['code'], 'sub' => mb_strimwidth($r['action'], 0, 60, '…'), 'date' => $r['due_date'], 'href' => 'module.php?m=capa'];
    foreach ($q("SELECT id, name, next_inspection FROM equipment WHERE deleted_at IS NULL AND next_inspection<=?", [$soon]) as $r)
        $out[] = ['lvl' => $r['next_inspection'] < $today ? 'red' : 'amber', 'title' => 'Inspeksi aset · ' . $r['name'], 'sub' => $r['next_inspection'] < $today ? 'Sudah lewat jadwal' : 'Jatuh tempo ≤ 30 hari', 'date' => $r['next_inspection'], 'href' => 'inspeksi_aset.php?equipment=' . (int)$r['id'] . '#riwayat'];
    foreach ($q("SELECT id, name, `condition` AS cond FROM equipment WHERE deleted_at IS NULL AND `condition` IN ('Rusak','Perlu Perbaikan')") as $r)
        $out[] = ['lvl' => $r['cond'] === 'Rusak' ? 'red' : 'amber', 'title' => 'Aset tidak laik · ' . $r['name'], 'sub' => 'Kondisi: ' . $r['cond'] . ' - tangani CAPA dan inspeksi ulang', 'date' => null, 'href' => 'inspeksi_aset.php?equipment=' . (int)$r['id'] . '#riwayat'];
    if (menu_can('mcu')) foreach ($q("SELECT e.name, m.next_date FROM mcu m JOIN employees e ON e.id=m.employee_id WHERE m.deleted_at IS NULL AND e.deleted_at IS NULL AND m.next_date<=?", [$soon]) as $r)
        $out[] = ['lvl' => $r['next_date'] < $today ? 'red' : 'amber', 'title' => 'MCU berkala · ' . $r['name'], 'sub' => 'Jadwal MCU berikutnya', 'date' => $r['next_date'], 'href' => 'module.php?m=mcu'];
    foreach ($q("SELECT e.name, t.title, r.expiry_date FROM training_records r JOIN employees e ON e.id=r.employee_id JOIN trainings t ON t.id=r.training_id WHERE r.deleted_at IS NULL AND e.deleted_at IS NULL AND r.expiry_date<=?", [$soon]) as $r)
        $out[] = ['lvl' => $r['expiry_date'] < $today ? 'red' : 'amber', 'title' => 'Sertifikasi · ' . $r['name'], 'sub' => $r['title'], 'date' => $r['expiry_date'], 'href' => 'module.php?m=training_records'];
    foreach ($q("SELECT name, stock, min_stock FROM ppe_items WHERE deleted_at IS NULL AND stock<=min_stock") as $r)
        $out[] = ['lvl' => 'amber', 'title' => 'Stok APD menipis · ' . $r['name'], 'sub' => 'Stok ' . $r['stock'] . ' / minimum ' . $r['min_stock'], 'date' => null, 'href' => 'module.php?m=ppe_items'];
    foreach (approval_inbox() as $it)   // dokumen yang menunggu tanda tangan pengguna ini
        $out[] = ['lvl' => 'amber', 'title' => 'Menunggu tanda tangan Anda · ' . $it['code'], 'sub' => $it['entity_label'] . ' · tahap ' . $it['step_label'], 'date' => null, 'href' => $it['href']];
    foreach (ptw2_reminders() as $it) $out[] = $it;   // PTW Kontraktor (Tipe 2) menunggu tanda tangan HSE Officer / penyetuju akhir
    if (menu_can('pdp_breaches')) foreach (pdp_reminders() as $it) $out[] = $it;   // UU PDP: batas 3x24 jam kebocoran data, DPIA, retensi (hanya untuk pemegang menu PDP)
    foreach (moc_reminders() as $it) $out[] = $it;   // MOC: perubahan sementara melewati batas, tindak lanjut terlambat, MOC Darurat belum disetujui
    foreach (mutu_reminders() as $it) $out[] = $it;   // NCR terlambat, kalibrasi jatuh tempo, keluhan belum ditanggapi, evaluasi ulang pemasok
    foreach (kont_reminders() as $it) $out[] = $it;
    foreach (overstay_reminders() as $it) $out[] = $it;   // pekerja di site > 8 jam (keterangan overtime) / > 24 jam
    foreach (csms_reminders() as $it) $out[] = $it;   // CSMS: evaluasi kinerja terlambat, sanksi aktif   // dokumen / sertifikat kontraktor, prakualifikasi ulang, belum check-out
    foreach (sasaran_reminders() as $it) $out[] = $it;   // tindak lanjut tinjauan terlambat, tinjauan segera / menunggu pengesahan
    foreach (p2k3_reminders() as $it) $out[] = $it;   // P2K3: rapat bulanan, notulen, susunan, pengesahan Disnaker, tindak lanjut terlambat
    foreach (kim_reminders() as $it) $out[] = $it;   // Bahan kimia: tanpa SDS, SDS kedaluwarsa, penyimpanan tidak sesuai, fasilitas kurang, bahan kedaluwarsa
    foreach (lb3_reminders() as $it) $out[] = $it;   // Limbah B3: batas simpan, izin pihak ketiga, laporan SIMPEL, penyerahan melebihi stok
    foreach (pjk_reminders() as $it) $out[] = $it;   // Pesawat & instalasi PJK3: uji berkala, hasil Tidak Layak, operator tanpa SIO valid, SIO kedaluwarsa
    foreach (izn_reminders() as $it) $out[] = $it;   // Perizinan & sertifikasi: izin kedaluwarsa / segera berakhir, audit surveilans, tanpa berkas
    foreach (rg_reminders() as $it) $out[] = $it;   // Kepatuhan hukum: evaluasi terlambat / segera, Tidak Patuh, tindak lanjut terlambat, regulasi perlu dikaji / dicek pembaruannya
    foreach (doc_reminders() as $it) $out[] = $it;   // tinjau ulang dokumen jatuh tempo & revisi menunggu persetujuan
    usort($out, fn($a, $b) => [$a['lvl'] === 'red' ? 0 : 1, $a['date'] ?? '9999'] <=> [$b['lvl'] === 'red' ? 0 : 1, $b['date'] ?? '9999']);
    return array_slice($out, 0, $limit);
}

require_once __DIR__ . '/theme.php';
require_once __DIR__ . '/branding.php';
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/sso.php';
require_once __DIR__ . '/audit.php';
require_once __DIR__ . '/k3.php';
require_once __DIR__ . '/approval.php';
require_once __DIR__ . '/dokumen.php';
require_once __DIR__ . '/mutu.php';
require_once __DIR__ . '/moc.php';
require_once __DIR__ . '/pdp.php';
require_once __DIR__ . '/kimia.php';
require_once __DIR__ . '/pjk3.php';
require_once __DIR__ . '/regulasi.php';
require_once __DIR__ . '/perizinan.php';
require_once __DIR__ . '/limbah.php';
require_once __DIR__ . '/sasaran.php';
require_once __DIR__ . '/tinjauan.php';
require_once __DIR__ . '/p2k3.php';
require_once __DIR__ . '/smk3.php';
require_once __DIR__ . '/iso45001.php';
require_once __DIR__ . '/iso14001.php';
require_once __DIR__ . '/iso9001.php';
require_once __DIR__ . '/iso55001.php';
require_once __DIR__ . '/iso31000.php';
require_once __DIR__ . '/uu27.php';
require_once __DIR__ . '/ptw2.php';
require_once __DIR__ . '/ptw_popup.php';
require_once __DIR__ . '/hazard.php';
require_once __DIR__ . '/kontraktor_manpower.php';
require_once __DIR__ . '/kontraktor_foto.php';
require_once __DIR__ . '/gate_dup.php';
require_once __DIR__ . '/gate_auto.php';
require_once __DIR__ . '/overstay.php';
require_once __DIR__ . '/hira.php';
require_once __DIR__ . '/capa_temuan.php';
require_once __DIR__ . '/csms.php';
require_once __DIR__ . '/kontraktor.php';
require_once __DIR__ . '/access.php';
require_once __DIR__ . '/ptw_cs.php';
require_once __DIR__ . '/lapor_eksternal.php';
require_once __DIR__ . '/menu_akses.php';
require_once __DIR__ . '/hse_report.php';
require_once __DIR__ . '/hse_mandat.php';
require_once __DIR__ . '/hse_daily.php';
require_once __DIR__ . '/mobile.php';
