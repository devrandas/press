<?php
/**
 * Ekspor Excel dari daftar modul (ekspor.php). Aturan akses ada di satu tempat agar tombol di daftar dan halaman ekspor selalu sama.
 *  - Hanya peran yang boleh menulis (Admin, HSE Manager, Supervisor); peran viewer hanya bila EXPORT_ALLOW_VIEWER=1 di .env.
 *  - Tidak berlaku untuk data medis (MCU, penyakit akibat kerja) dan akun pengguna.
 *  - Setiap ekspor tercatat di Jejak Audit (aksi "export") beserta jumlah baris dan filternya.
 */
const EXP_MAX_ROWS = 20000;

function exp_allowed(string $table, array $module): bool
{
    if (in_array($table, pdp_medical_modules(), true) || $table === 'users') return false;
    foreach ($module['fields'] as $f) if (($f['type'] ?? '') === 'password') return false;
    if (!empty($module['admin_only']) && (user()['role'] ?? '') !== 'admin') return false;
    return can_write() || (string)env('EXPORT_ALLOW_VIEWER', '0') === '1';
}
