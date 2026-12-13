<?php
/**
 * Definisi indikator kinerja K3 (satu sumber untuk Analitik, Sasaran, Tinjauan Manajemen, dan Laporan).
 *
 * Semua rasio memakai SATU basis: per 1.000.000 jam kerja (LTIFR, TRIR, Severity Rate).
 * Untuk membandingkan dengan standar OSHA (basis 200.000 jam), bagi nilai TRIR dengan 5.
 *
 * Kategori insiden dan perannya:
 *   Fatality              : kematian akibat kerja. Dihitung sebagai LTI dan recordable.
 *   Lost Time Injury      : cedera yang membuat korban tidak dapat bekerja pada hari kerja berikutnya. LTI.
 *   Restricted Work       : cedera yang membuat korban hanya dapat melakukan pekerjaan terbatas / dipindahtugaskan. Recordable, bukan LTI.
 *   Medical Treatment     : perawatan medis di luar P3K oleh tenaga medis. Recordable, bukan LTI.
 *   First Aid             : P3K saja. Tidak dihitung dalam rasio.
 *   Dangerous Occurrence  : kejadian berbahaya tanpa cedera (mis. runtuhan, kebocoran gas, sambaran listrik) yang wajib dilaporkan.
 *                           Tidak dihitung dalam rasio; dihitung terpisah.
 *   Near Miss             : nyaris celaka. Tidak dihitung dalam rasio.
 */

const K3_RATE_BASE = 1000000;

function k3_lti_categories(): array { return ['Fatality', 'Lost Time Injury']; }
function k3_recordable_categories(): array { return ['Fatality', 'Lost Time Injury', 'Restricted Work', 'Medical Treatment']; }
function k3_in(array $cats, string $col = 'category'): string { return "$col IN ('" . implode("','", array_map(fn($c) => str_replace("'", '', $c), $cats)) . "')"; }
function k3_lti_sql(string $col = 'category'): string { return k3_in(k3_lti_categories(), $col); }
function k3_recordable_sql(string $col = 'category'): string { return k3_in(k3_recordable_categories(), $col); }

/** Rumus satu rasio: jumlah kasus x basis / jam kerja. null bila jam kerja belum diisi. */
function k3_rate(float $cases, float $manhours, int $dec = 2): ?float { return $manhours > 0 ? round($cases * K3_RATE_BASE / $manhours, $dec) : null; }

/** Definisi yang dicetak di laporan: [istilah, uraian] */
function k3_definitions(): array
{
    return [
        ['Basis', 'Semua rasio dinyatakan per 1.000.000 jam kerja (bukan 200.000). Jam kerja dari menu Jam Kerja. Nilai TRIR dapat dibagi 5 untuk dibandingkan dengan basis OSHA 200.000 jam.'],
        ['LTI', 'Kasus Fatality + Lost Time Injury (cedera yang membuat korban tidak dapat bekerja pada hari kerja berikutnya).'],
        ['LTIFR', 'Jumlah LTI x 1.000.000 / jam kerja.'],
        ['Recordable', 'Fatality + Lost Time Injury + Restricted Work + Medical Treatment. First Aid, Dangerous Occurrence, dan Near Miss tidak termasuk.'],
        ['TRIR', 'Jumlah Recordable x 1.000.000 / jam kerja.'],
        ['Severity Rate', 'Total hari hilang x 1.000.000 / jam kerja.'],
        ['Dangerous Occurrence', 'Kejadian berbahaya tanpa cedera yang wajib dilaporkan; dihitung terpisah dan tidak masuk LTIFR / TRIR.'],
    ];
}
