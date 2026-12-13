<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';
require_login();
menu_require('regulasi_2026');   // Akses Menu User

$canW = can_write();
$ready = rg_ready();
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['do'] ?? '') === 'apply') {
    csrf_check(); if (!$canW) { http_response_code(403); exit('Akses ditolak'); }
    if (!$ready) { flash('Tabel modul Kepatuhan Hukum belum ada. Jalankan migrate_regulasi.sql.', 'red'); header('Location: regulasi_2026.php'); exit; }
    try {
        $x = rg_apply_2026();
        audit_log('update', 'regulations', null, null, 'Register regulasi diperbarui ke UU 27/2026: ' . $x['regs'] . ' peraturan baru, ' . $x['obl'] . ' kewajiban baru, ' . $x['updated'] . ' peraturan lama diperbarui statusnya / catatannya');
        flash('Register diperbarui: ' . $x['regs'] . ' peraturan baru, ' . $x['obl'] . ' kewajiban baru, ' . $x['updated'] . ' peraturan lama diperbarui. Semua masih USULAN: verifikasi ke JDIH, tetapkan keberlakuan, penanggung jawab, dan siklus evaluasi.');
    } catch (Throwable $e) { flash('Pembaruan register gagal.' . (APP_DEBUG ? ' ' . $e->getMessage() : ''), 'red'); }
    header('Location: regulasi_2026.php'); exit;
}
$stt = $ready ? rg_2026_status() : [];
$todo = 0; foreach ($stt as $r) if (!$r['ok']) $todo++;

$status = [
    ['UU No. 13 Tahun 2003 tentang Ketenagakerjaan', 'Dicabut seluruhnya', 'Pasal 310-313 UU 27/2026. Kewajiban K3 yang dulu bertumpu pada Pasal 86-87 kini ada di Pasal 126-133.'],
    ['UU No. 6 Tahun 2023 (Cipta Kerja)', 'Ketentuan klaster ketenagakerjaan yang disebut Pasal 311 dicabut', 'Periksa pasal ketenagakerjaan yang selama ini dirujuk di dokumen perusahaan.'],
    ['UU No. 1 Tahun 1970 tentang Keselamatan Kerja', 'Tidak dicabut', 'Tetap menjadi dasar K3 (mis. pelaporan kecelakaan, APD, pemeriksaan kesehatan).'],
    ['PP No. 50 Tahun 2012 (SMK3)', 'Tetap berlaku sepanjang tidak bertentangan dengan UU baru', 'Termasuk 166 kriteria audit SMK3, sampai ada peraturan pelaksana pengganti.'],
    ['Permenaker No. 13 Tahun 2025 (P2K3)', 'Tetap menjadi rujukan sepanjang tidak bertentangan', 'Berlaku sejak 19 November 2025 dan menggantikan PER.04/MEN/1987. UU baru memakai istilah Komite K3.'],
    ['Peraturan pelaksana lain (permenaker, kepmenaker, SNI K3)', 'Tetap berlaku sepanjang tidak bertentangan', 'Pasal 310.'],
    ['Peraturan pelaksana UU 27/2026', 'Harus ditetapkan paling lambat 28 Oktober 2027', 'Ini tenggat penyusunan peraturan, bukan masa tenggang bagi perusahaan untuk memenuhi kewajiban K3.'],
];
$utama = [
    ['Kewajiban menerapkan K3', 'Pasal 128', 'Pemberi kerja wajib menerapkan K3 untuk mencegah kecelakaan kerja dan penyakit akibat kerja, mengacu pada peraturan dan standar K3.', 'Ditegaskan di tingkat undang-undang ketenagakerjaan.'],
    ['Kesehatan fisik dan mental', 'Pasal 129 (terkait Pasal 46 ayat 8)', 'Upaya K3 melindungi kesehatan fisik dan mental; terkait pencegahan perundungan, pengelolaan beban kerja, konseling, dan pengaduan internal.', 'Penguatan eksplisit; aspek psikologis sebenarnya sudah dikenal (UU 1/1970, Permenaker 5/2018).'],
    ['SMK3', 'Pasal 130 ayat (1)-(5)', 'Setiap perusahaan wajib menerapkan SMK3 yang terintegrasi dengan sistem manajemen perusahaan; berlaku bagi yang mempekerjakan paling sedikit 100 pekerja atau berisiko tinggi; paling sedikit lima elemen: kebijakan, perencanaan, pelaksanaan, pemantauan dan evaluasi, peninjauan dan peningkatan kinerja.', 'Ambang tidak berubah (sama dengan PP 50/2012); yang naik adalah bobot hukumnya.'],
    ['Kegiatan minimal penerapan SMK3', 'Pasal 130 ayat (6) huruf a-g', 'Tempat kerja standar K3; identifikasi bahaya dan penilaian risiko berkala; APD atas biaya perusahaan; fasilitas P3K, ruang kesehatan, dan transportasi darurat; pelatihan K3 rutin; pemeriksaan kesehatan paling sedikit setahun sekali; pelaporan kecelakaan, penyakit akibat kerja, dan situasi berbahaya.', 'Sebagian besar sudah ada di aturan lama (mis. pemeriksaan kesehatan berkala sudah dikenal sejak PER-02/MEN/1980); kini ditegaskan di UU.'],
    ['Program pencegahan', 'Pasal 130 ayat (7)', 'Setiap perusahaan wajib memiliki program pencegahan kecelakaan kerja dan penyakit akibat kerja.', 'Berlaku juga bagi perusahaan di bawah ambang SMK3.'],
    ['Komite K3', 'Pasal 131 dan 307', 'Perusahaan wajib membentuk Komite K3 dari unsur pengusaha dan pekerja; tugasnya mencakup perumusan kebijakan, pengawasan, koordinasi pelatihan, dan tindak lanjut laporan bahaya dan risiko. P2K3 yang sudah ada disebut Komite K3.', 'Perubahan penting: istilah dan redaksi kewajiban. Ambang pembentukan tidak disebut eksplisit.'],
    ['Sanksi administratif', 'Pasal 132', 'Atas kegagalan menerapkan SMK3: peringatan tertulis, pembatasan atau pembekuan kegiatan usaha, penghentian sementara alat produksi, denda administratif, sampai pencabutan perizinan berusaha.', 'Sanksi administratif sudah dikenal; kini diatur langsung dan memuat denda administratif.'],
    ['Pidana', 'Pasal 286', 'Pemberi kerja yang tidak menerapkan kewajiban K3 (Pasal 128 ayat 1) dengan akibat disabilitas total tetap atau kematian dapat dipidana penjara paling lama enam tahun dan/atau denda kategori V (maksimum Rp500 juta menurut KUHP).', 'Perubahan signifikan. Kecelakaan fatal tidak otomatis pidana: unsur pelanggaran dan hubungan sebabnya harus dibuktikan.'],
    ['Pengawasan', 'Pasal 257-264, 302-303', 'Pengawasan ketenagakerjaan diperkuat, termasuk akses dan data bagi pengawas dan tindak lanjut rekomendasi.', 'Kewenangan pengawasan bergeser ke pemerintah pusat.'],
    ['Kelompok pekerja tertentu', 'Pasal 37, 102, 104, 106-118', 'Perlindungan K3 bagi peserta magang, pekerja dalam hubungan kerja tertentu, penyandang disabilitas, pekerja anak (dan audit rantai pasok bagi perusahaan menengah dan besar), pekerja perempuan, serta pengaturan waktu kerja dan kelelahan.', 'Masukkan ke Register Regulasi dan tinjau prosedur terkait.'],
];
$hati = [
    'Peraturan pelaksana belum terbit. Sampai terbit, PP 50/2012 (termasuk 166 kriteria) dan Permenaker 13/2025 tetap menjadi rujukan teknis, sepanjang tidak bertentangan dengan UU baru.',
    'Komite K3: Pasal 131 menyebut kewajiban tanpa ambang eksplisit, sedangkan Permenaker 13/2025 memakai ambang 100 pekerja atau risiko tinggi. Kemnaker pada pernyataan 18-19 November 2026 menekankan perusahaan berisiko tinggi dan penyelarasan aturan pelaksana. Perusahaan yang sudah punya P2K3 cukup memperbarui nomenklatur dan uraian tugas; yang belum punya sebaiknya mengkaji kewajibannya sambil memantau peraturan pelaksana.',
    'Pemeriksaan kesehatan tahunan, APD cuma-cuma, dan pelaporan kecelakaan bukan kewajiban yang benar-benar baru; yang menguat adalah kedudukannya di undang-undang.',
    'ISO 45001 tidak otomatis menggantikan kewajiban SMK3 menurut peraturan Indonesia. Keduanya perlu dibedakan.',
    'Pasal, ayat, dan angka pada halaman ini disusun dari teks undang-undang yang dipublikasikan dan ringkasan analisis publik. Verifikasi ke salinan resmi (JDIH Kemnaker / BPK) dan konsultasikan penafsiran dengan ahli hukum atau ahli K3.',
];
$prio = [
    ['P1', 'Menilai kesesuaian penerapan K3 dan SMK3 terhadap Pasal 128-130', 'Audit Kepatuhan UU 27/2026 (menu Audit)', 'module.php?m=audits'],
    ['P1', 'Mengidentifikasi risiko kecelakaan fatal dan memverifikasi pengendalian kritisnya', 'Modul HIRA', 'module.php?m=hira'],
    ['P1', 'Meninjau kewajiban dan kesiapan Komite K3', 'Papan P2K3 / Komite K3', 'p2k3.php'],
    ['P1', 'Memastikan prosedur pelaporan kecelakaan, penyakit akibat kerja, dan situasi berbahaya berjalan', 'Modul Insiden dan Lapor Eksternal', 'module.php?m=incidents'],
    ['P2', 'Mengevaluasi pemeriksaan kesehatan tahunan dan tindak lanjutnya', 'Modul MCU', 'module.php?m=mcu'],
    ['P2', 'Memastikan fasilitas P3K dan transportasi darurat sesuai kebutuhan', 'Inspeksi Aset dan Tanggap Darurat', 'inspeksi_aset.php'],
    ['P2', 'Memperbarui identifikasi bahaya dan penilaian risiko secara berkala', 'Modul HIRA', 'module.php?m=hira'],
    ['P2', 'Mengevaluasi risiko psikososial, konseling, dan beban kerja', 'Program bersama HSE dan HR', null],
    ['P2', 'Mengevaluasi perlindungan peserta magang dan kelompok pekerja rentan', 'Program bersama HSE dan HR', null],
    ['P3', 'Memutakhirkan register regulasi (legal register) revisi 2026', 'Register Regulasi (tombol di bawah)', 'module.php?m=regulations'],
    ['P3', 'Memberi briefing perubahan regulasi kepada pimpinan dan menyusun rencana tindak', 'Tinjauan Manajemen', 'module.php?m=management_reviews'],
    ['P3', 'Memasukkan ketentuan baru ke audit internal SMK3', 'Audit SMK3 dan Audit Kepatuhan UU 27/2026', 'module.php?m=audits'],
];

layout_top('Perubahan & Ketentuan Utama K3 dan SMK3 2026', 'regulasi_2026');
$fl = flash();
if ($fl): ?><div class="alert <?= $fl[1] === 'ok' ? 'green' : 'red' ?>"><?= e($fl[0]) ?></div><?php endif ?>
<div class="page-head">
  <div><p class="mono eyebrow">KEPATUHAN HUKUM · UU NO. 27 TAHUN 2026</p><h1>Perubahan &amp; Ketentuan Utama K3 dan SMK3 2026</h1>
    <p class="muted">Ringkasan UU No. 27 Tahun 2026 tentang Pelindungan Ketenagakerjaan (diundangkan 28 Oktober 2026; ketentuan utama K3 pada Pasal 126-133): status peraturan lama, kewajiban baru, hal yang belum final, dan tindakan yang disarankan. Rujukan kerja, bukan nasihat hukum.</p></div>
  <div class="head-acts">
    <a class="btn" href="regulasi.php"><?= icon('shieldcheck', 15) ?> Papan Kepatuhan Hukum</a>
    <a class="btn primary" href="module.php?m=audits&amp;a=new"><?= icon('plus', 16) ?> Audit Kepatuhan UU 27/2026</a>
  </div>
</div>

<div class="alert amber-note"><b>Status penting.</b> SMK3 tetap wajib bagi perusahaan dengan paling sedikit 100 pekerja atau berisiko tinggi, sama seperti PP 50/2012. <b>166 kriteria audit SMK3 tidak dihapus</b> dan tetap dipakai sampai peraturan pelaksana baru terbit (paling lambat 28 Oktober 2027). Tenggat itu bukan masa tenggang bagi perusahaan.</div>

<section class="card pad" style="margin-top:16px"><p class="mono eyebrow">STATUS PERATURAN</p><h3 style="margin-top:2px">Apa yang dicabut, tetap berlaku, dan menunggu</h3>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Peraturan</th><th>Status setelah UU 27/2026</th><th>Catatan</th></tr></thead><tbody>
  <?php foreach ($status as $r): ?><tr><td><?= e($r[0]) ?></td><td><b><?= e($r[1]) ?></b></td><td><?= e($r[2]) ?></td></tr><?php endforeach ?></tbody></table></div>
</section>

<section class="card pad" style="margin-top:16px"><p class="mono eyebrow">KETENTUAN UTAMA</p><h3 style="margin-top:2px">K3 dan SMK3 menurut UU 27/2026</h3>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Aspek</th><th>Dasar</th><th>Isi ringkas</th><th>Dibanding aturan lama</th></tr></thead><tbody>
  <?php foreach ($utama as $r): ?><tr><td><b><?= e($r[0]) ?></b></td><td class="mono"><?= e($r[1]) ?></td><td><?= e($r[2]) ?></td><td><?= e($r[3]) ?></td></tr><?php endforeach ?></tbody></table></div>
</section>

<section class="card pad" style="margin-top:16px"><p class="mono eyebrow">PERLU DIHATI-HATI</p><h3 style="margin-top:2px">Belum final atau mudah salah tafsir</h3>
  <ul style="margin:8px 0 0;padding-left:20px;line-height:1.7"><?php foreach ($hati as $h): ?><li><?= e($h) ?></li><?php endforeach ?></ul>
</section>

<section class="card pad" style="margin-top:16px"><p class="mono eyebrow">PEMBARUAN DI APLIKASI INI</p><h3 style="margin-top:2px">Register regulasi dan modul terkait</h3>
  <?php if (!$ready): ?><p class="muted" style="margin:0">Tabel modul Kepatuhan Hukum belum ada. Jalankan <code>migrate_regulasi.sql</code> agar register dapat diperbarui.</p><?php else: ?>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Pemeriksaan register</th><th>Status</th></tr></thead><tbody>
  <?php foreach ($stt as $r): ?><tr><td><?= e($r['label']) ?></td><td><span class="badge b-<?= $r['ok'] ? 'green' : 'amber' ?>"><?= $r['ok'] ? 'Sesuai' : 'Perlu diperbarui' ?></span> <small class="muted"><?= e($r['note']) ?></small></td></tr><?php endforeach ?></tbody></table></div>
  <?php if ($canW): ?>
  <form method="post" action="regulasi_2026.php" style="margin-top:12px"><input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="apply">
    <button class="btn primary"<?= $todo === 0 ? ' disabled' : '' ?> onclick="return confirm('Perbarui register regulasi ke UU 27/2026? Peraturan baru ditambahkan, UU 13/2003 dan Permenaker 4/1987 ditandai Dicabut, dan PP 50/2012 diberi catatan. Tidak ada data yang dihapus.')"><?= icon('book', 15) ?> Perbarui Register Regulasi</button>
    <small class="muted"><?= $todo === 0 ? 'Register sudah sesuai.' : $todo . ' pemeriksaan perlu diperbarui. Peraturan baru masuk berstatus Dalam Kajian sampai Anda memverifikasi dan menetapkan keberlakuannya.' ?></small></form>
  <?php endif ?>
  <?php endif ?>
  <ul style="margin:14px 0 0;padding-left:20px;line-height:1.7">
    <li><b>Audit Kepatuhan UU 27/2026</b>: checklist <?= count(uu27_criteria()) ?> butir per kelompok pasal di menu <a class="lnk" href="module.php?m=audits">Audit</a> (pilih Standar <i>UU 27/2026 (K3)</i>). Melengkapi, tidak menggantikan, audit SMK3 PP 50/2012.</li>
    <li><b>Audit SMK3</b>: 166 kriteria dan cara penghitungan tidak berubah; ada catatan status 2026 di halaman audit.</li>
    <li><b>P2K3 / Komite K3</b>: nama dan dasar hukum diperbarui. <b>Aturan di dalam modul</b> (pengesahan susunan oleh Disnaker, rapat minimal sebulan sekali) dirancang berdasarkan PER.04/MEN/1987 dan <b>belum diubah</b>, karena ketentuan teknis Permenaker 13/2025 dan peraturan pelaksana UU 27/2026 belum saya verifikasi pada teks resminya. Periksa sebelum dijadikan dasar pelaporan.</li>
  </ul>
</section>

<section class="card pad" style="margin-top:16px"><p class="mono eyebrow">TINDAKAN YANG DISARANKAN</p><h3 style="margin-top:2px">Prioritas implementasi</h3>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Prioritas</th><th>Tindakan</th><th>Di aplikasi</th></tr></thead><tbody>
  <?php foreach ($prio as $r): ?><tr><td><span class="badge b-<?= $r[0] === 'P1' ? 'red' : ($r[0] === 'P2' ? 'amber' : 'gray') ?>"><?= e($r[0]) ?></span></td><td><?= e($r[1]) ?></td><td><?= $r[3] ? '<a class="lnk" href="' . e($r[3]) . '">' . e($r[2]) . '</a>' : e($r[2]) ?></td></tr><?php endforeach ?></tbody></table></div>
  <p class="muted" style="margin:10px 0 0;font-size:12.5px">P1 sampai P3 adalah urutan prioritas implementasi yang disarankan, bukan klasifikasi sanksi menurut undang-undang.</p>
</section>

<section class="card pad" style="margin-top:16px"><p class="mono eyebrow">SUMBER</p><h3 style="margin-top:2px">Rujukan dan verifikasi</h3>
  <ul style="margin:8px 0 0;padding-left:20px;line-height:1.7">
    <li>Teks UU No. 27 Tahun 2026: <a class="lnk" href="https://www.datahukum.com/peraturan/UU_27_Tahun_2026.html" target="_blank" rel="noopener noreferrer">datahukum.com</a> dan <a class="lnk" href="https://perpajakan.ddtc.co.id/id/sumber-hukum/peraturan-pusat/undang-undang-27-tahun-2026" target="_blank" rel="noopener noreferrer">DDTC</a> (salinan publik; bandingkan dengan JDIH Kemnaker / BPK).</li>
    <li>Analisis perbandingan ketentuan K3 lama dan baru: <a class="lnk" href="https://synergysolusi.com/artikel-qhse/ketentuan-pemenuhan-aspek-k3-uu-27-2026/" target="_blank" rel="noopener noreferrer">Synergy Solusi</a> (sumber sekunder; dasar tabel pasal lain di luar Pasal 126-133).</li>
    <li>Permenaker No. 13 Tahun 2025: <a class="lnk" href="https://jdih.kemnaker.go.id/peraturan/detail/2788/peraturan-menteri-ketenagakerjaan-nomor-13-tahun-2025" target="_blank" rel="noopener noreferrer">JDIH Kemnaker</a>.</li>
    <li>Kepdirjen PPK dan K3 No. 5/94/2026 (pembinaan Ahli K3; ditetapkan 20 Mei 2026): <a class="lnk" href="https://www.arthasafetyindonesia.co.id/tentang-k3/kepdirjen-k3-terbaru-2026-perubahan-aturan-pembinaan-yang-wajib-anda-tahu" target="_blank" rel="noopener noreferrer">ringkasan publik</a>; verifikasi ke JDIH.</li>
  </ul>
</section>
<?php layout_bottom();
