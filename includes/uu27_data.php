<?php
/**
 * Data butir checklist Audit Kepatuhan K3 dan SMK3 menurut UU No. 27 Tahun 2026 tentang Pelindungan Ketenagakerjaan
 * (diundangkan 28 Oktober 2026; ketentuan utama K3 pada Pasal 126-133).
 *
 * SUMBER: teks undang-undang yang dipublikasikan (Pasal 128-132, 307, 310) dan ringkasan analisis publik untuk pasal lain
 * (Pasal 37, 46, 102-118, 259-264, 286). Nomor pasal, ayat, dan sanksi HARUS diverifikasi ke salinan resmi (JDIH Kemnaker / JDIH BPK)
 * sebelum dipakai sebagai kriteria audit. Butir disusun ulang dengan kalimat sendiri, bukan salinan teks pasal.
 * Peraturan pelaksana (PP) harus terbit paling lambat 28 Oktober 2027; sampai terbit, PP 50/2012 (termasuk 166 kriteria audit SMK3)
 * dan Permenaker 13/2025 tetap menjadi rujukan teknis sepanjang tidak bertentangan dengan UU baru (Pasal 310). Checklist ini
 * MELENGKAPI, bukan menggantikan, audit SMK3 PP 50/2012 (modul Audit SMK3) dan dihitung terpisah.
 *
 * Nomor butir = nomor pasal + urutan (mis. 130-9). Penanda ketiga selalu 'S'.
 * Struktur: [id bagian => ['name' => ..., 'subs' => [id sub => ['name' => ..., 'hint' => bukti lazim, 'items' => [[no, pertanyaan, 'S'], ...]]]]]
 */
return [
    'A' => ['name' => 'Dasar Hukum & Kesiapan', 'subs' => [
        'A.1' => ['name' => 'Pemetaan peraturan dan rencana tindak', 'hint' => 'Register Regulasi (peraturan UU 27/2026, UU 13/2003 dicabut, PP 50/2012, Permenaker 13/2025), laporan gap assessment, notulen briefing manajemen.', 'items' => [
            ['A.1-1', 'Register regulasi sudah diperbarui: UU 27/2026 tercatat, UU 13/2003 ditandai dicabut, dan status PP 50/2012 serta Permenaker 13/2025 (tetap berlaku sepanjang tidak bertentangan dengan UU baru) ditinjau.', 'S'],
            ['A.1-2', 'Perkembangan peraturan pelaksana UU 27/2026 (batas penetapan 28 Oktober 2027) dipantau oleh penanggung jawab, dan perubahan dibawa ke tinjauan manajemen.', 'S'],
            ['A.1-3', 'Sudah ada gap assessment terhadap Pasal 128-133 dengan rencana tindak, penanggung jawab, dan jadwal yang disetujui manajemen puncak.', 'S'],
        ]],
    ]],

    'K1' => ['name' => 'Pasal 128-129 · Penerapan K3 dan Pelindungan Fisik dan Mental', 'subs' => [
        '128' => ['name' => 'Pasal 128: kewajiban menerapkan K3', 'hint' => 'Program K3 tahunan, SOP, hasil inspeksi, daftar bahaya dan pengendalian (modul HIRA, Inspeksi), rujukan peraturan dan standar K3 yang dipakai.', 'items' => [
            ['128-1', 'Pemberi kerja menerapkan K3 untuk mencegah kecelakaan kerja dan penyakit akibat kerja, dengan mengacu pada peraturan perundang-undangan K3 dan/atau standar K3 yang ditetapkan.', 'S'],
            ['128-2', 'Risiko yang dapat berakibat disabilitas total tetap atau kematian sudah diidentifikasi (risiko kritis), dan efektivitas pengendalian kritisnya diverifikasi secara berkala.', 'S'],
        ]],
        '129' => ['name' => 'Pasal 129 dan Pasal 46 ayat (8): kesehatan fisik dan mental', 'hint' => 'Penilaian risiko psikososial dan beban kerja, prosedur penanganan perundungan, layanan konseling, kanal pengaduan internal dan tindak lanjutnya (HSE dan HR).', 'items' => [
            ['129-1', 'Upaya K3 melindungi kesehatan fisik dan mental pekerja, dan perlindungan mental tercantum dalam program K3, bukan hanya program kesejahteraan.', 'S'],
            ['129-2', 'Risiko psikososial (beban kerja, stres kerja, konflik peran, kekerasan atau pelecehan) dinilai dan dikendalikan, dengan pengukuran sesuai Permenaker 5/2018 bila relevan.', 'S'],
            ['129-3', 'Pelindungan pekerja mencakup pencegahan perundungan, pengelolaan beban kerja, layanan konseling, dan mekanisme pengaduan internal yang ditindaklanjuti (Pasal 46 ayat 8).', 'S'],
        ]],
    ]],

    'K2' => ['name' => 'Pasal 130 · Sistem Manajemen K3 (SMK3)', 'subs' => [
        '130.a' => ['name' => 'Pasal 130 ayat (1) sampai (5): kewajiban dan elemen SMK3', 'hint' => 'Dokumen penetapan kewajiban SMK3 (jumlah pekerja, tingkat risiko), manual SMK3, hasil audit SMK3 PP 50/2012 (modul Audit SMK3), tinjauan manajemen.', 'items' => [
            ['130-1', 'Perusahaan sudah menetapkan apakah wajib menerapkan SMK3 (paling sedikit 100 pekerja atau tingkat risiko tinggi) dan alasannya terdokumentasi; SMK3 terintegrasi dengan sistem manajemen perusahaan.', 'S'],
            ['130-2', 'SMK3 dijalankan dengan tujuan mencegah dan mengurangi kecelakaan kerja dan penyakit akibat kerja serta menciptakan tempat kerja yang aman, nyaman, dan efisien.', 'S'],
            ['130-3', 'Elemen kebijakan K3 terpenuhi: kebijakan ditetapkan manajemen puncak, dikomunikasikan, dan ditinjau.', 'S'],
            ['130-4', 'Elemen perencanaan terpenuhi: identifikasi bahaya, penilaian risiko, persyaratan hukum, sasaran, dan program K3 direncanakan.', 'S'],
            ['130-5', 'Elemen pelaksanaan terpenuhi: sumber daya, kompetensi, komunikasi, pengendalian operasi, dan tanggap darurat dijalankan.', 'S'],
            ['130-6', 'Elemen pemantauan dan evaluasi terpenuhi: pemantauan kinerja, investigasi insiden, audit internal, dan evaluasi kepatuhan dijalankan.', 'S'],
            ['130-7', 'Elemen peninjauan dan peningkatan kinerja terpenuhi: tinjauan manajemen menghasilkan keputusan dan perbaikan yang ditindaklanjuti.', 'S'],
            ['130-8', 'Penilaian penerapan SMK3 (audit) dilakukan sesuai kewajiban PP 50/2012 untuk perusahaan berpotensi bahaya tinggi, dengan 166 kriteria PP 50/2012 sebagai rujukan sampai peraturan pelaksana UU 27/2026 terbit.', 'S'],
        ]],
        '130.b' => ['name' => 'Pasal 130 ayat (6): kegiatan minimal peningkatan penerapan SMK3', 'hint' => 'Hasil inspeksi tempat kerja dan uji peralatan, pengukuran lingkungan kerja, daftar HIRA terbaru, matriks dan catatan APD, fasilitas P3K, jadwal dan daftar hadir pelatihan, hasil MCU, bukti lapor ke Disnaker / BPJS.', 'items' => [
            ['130-9', 'Tempat kerja memenuhi standar K3: inspeksi tempat kerja, pengujian peralatan, pengukuran lingkungan kerja, dan sertifikasi peralatan yang dipersyaratkan tersedia dan terkini.', 'S'],
            ['130-10', 'Identifikasi bahaya dan penilaian manajemen risiko dilaksanakan secara berkala (bukan hanya saat awal), dan diperbarui saat ada perubahan atau kejadian.', 'S'],
            ['130-11', 'Alat pelindung diri disediakan atas biaya perusahaan sesuai bahaya, dengan matriks kebutuhan, catatan distribusi, dan pemeriksaan kelayakan.', 'S'],
            ['130-12', 'Fasilitas pertolongan pertama, ruang kesehatan kerja, dan sarana transportasi darurat tersedia sesuai kebutuhan tempat kerja.', 'S'],
            ['130-13', 'Pelatihan K3 diberikan secara rutin berdasarkan analisis kebutuhan, dengan matriks kompetensi, daftar hadir, dan evaluasi.', 'S'],
            ['130-14', 'Pemeriksaan kesehatan pekerja dilakukan berkala paling sedikit satu kali setahun, sesuai risiko pekerjaan, dan hasil yang perlu tindak lanjut ditangani.', 'S'],
            ['130-15', 'Kecelakaan kerja, penyakit akibat kerja, dan situasi berbahaya dilaporkan kepada instansi terkait, dengan bukti lapor dan tindak lanjut tercatat.', 'S'],
        ]],
        '130.c' => ['name' => 'Pasal 130 ayat (7): program pencegahan untuk setiap perusahaan', 'hint' => 'Program pencegahan tahunan, jadwal inspeksi, kampanye keselamatan, program kesehatan kerja. Berlaku juga bagi perusahaan di bawah ambang SMK3.', 'items' => [
            ['130-16', 'Perusahaan, termasuk yang di bawah ambang SMK3, memiliki program pencegahan kecelakaan kerja dan penyakit akibat kerja yang dijalankan dan dievaluasi.', 'S'],
        ]],
    ]],

    'K3' => ['name' => 'Pasal 131 dan 307 · Komite K3', 'subs' => [
        '131' => ['name' => 'Pembentukan dan tugas Komite K3 (dahulu P2K3)', 'hint' => 'SK pembentukan dan susunan (modul P2K3), notulen rapat, laporan kegiatan, dokumen kajian kewajiban pembentukan. Permenaker 13/2025 mengatur teknis P2K3; selaraskan dengan peraturan pelaksana UU 27/2026.', 'items' => [
            ['131-1', 'Komite K3 sudah dibentuk dengan unsur pengusaha dan pekerja; P2K3 yang sudah ada diperlakukan sebagai Komite K3 (Pasal 307), dan nama dalam dokumen sudah diperbarui.', 'S'],
            ['131-2', 'SK dan uraian tugas mencakup fungsi Komite K3: perumusan kebijakan, pengawasan, koordinasi pendidikan dan pelatihan, serta penerimaan dan tindak lanjut laporan potensi bahaya dan risiko K3.', 'S'],
            ['131-3', 'Komite K3 bekerja: rapat berkala, notulen, tindak lanjut, dan pelaporan kegiatan sesuai Permenaker 13/2025 (periksa ketentuan pelaporan dan pengesahan pada teks resmi).', 'S'],
            ['131-4', 'Untuk perusahaan yang belum membentuk Komite K3, sudah ada kajian kewajiban berdasarkan Pasal 131 (yang tidak menyebut ambang eksplisit) dan pemantauan peraturan pelaksana.', 'S'],
        ]],
    ]],

    'K4' => ['name' => 'Pasal 132, 259-264, dan 286 · Pengawasan, Sanksi, dan Pidana', 'subs' => [
        '132' => ['name' => 'Kesiapan menghadapi pengawasan dan sanksi', 'hint' => 'Notulen briefing manajemen puncak tentang sanksi, laporan pemeriksaan pengawas dan register tindak lanjut, daftar laporan wajib, bukti pengendalian risiko dan pengawasan manajemen.', 'items' => [
            ['132-1', 'Manajemen puncak memahami sanksi administratif atas kegagalan menerapkan SMK3 (peringatan tertulis, pembatasan atau pembekuan kegiatan usaha, penghentian sementara alat produksi, denda administratif, hingga pencabutan perizinan berusaha) dan sudah dibriefing.', 'S'],
            ['264-1', 'Akses dan data untuk pengawas ketenagakerjaan siap, laporan ketenagakerjaan yang diwajibkan disampaikan, dan rekomendasi hasil pemeriksaan pengawas ditindaklanjuti sampai tuntas.', 'S'],
            ['286-1', 'Perusahaan dapat membuktikan kewajiban K3 benar-benar diterapkan (pengendalian risiko, pengawasan manajemen, rekaman tindakan perbaikan), terutama untuk risiko yang dapat berakibat disabilitas total tetap atau kematian.', 'S'],
        ]],
    ]],

    'K5' => ['name' => 'Ketentuan Lain Terkait K3 (Pasal 37, 102-118)', 'subs' => [
        '37' => ['name' => 'Kelompok pekerja yang perlu perhatian khusus', 'hint' => 'Induksi dan matriks risiko untuk peserta magang, kontrak kemitraan, penyandang disabilitas, pekerja muda, dan pekerja perempuan; catatan pemeriksaan kesehatan reproduksi; jadwal kerja dan lembur.', 'items' => [
            ['37-1', 'Peserta pemagangan mendapat perlindungan K3 dan jaminan kecelakaan kerja serta kematian (Pasal 37), termasuk induksi dan pengendalian risiko.', 'S'],
            ['102-1', 'Pihak dalam hubungan pekerjaan tertentu (termasuk kemitraan platform digital) dinilai perlindungan K3 dan jaminan sosialnya sesuai Pasal 102.', 'S'],
            ['104-1', 'Perlindungan pekerja penyandang disabilitas sesuai jenis dan ragam disabilitas (Pasal 104): penyesuaian pekerjaan, fasilitas, dan pengendalian risiko dievaluasi.', 'S'],
            ['106-1', 'Tidak ada pekerja anak di luar pengecualian yang diizinkan; usia, jenis pekerjaan, dan persyaratan keselamatan diperiksa (Pasal 106-112), dan perusahaan menengah dan besar memeriksa rantai pasoknya (Pasal 112 ayat 3).', 'S'],
            ['114-1', 'Perlindungan pekerja perempuan dijalankan: kehamilan, kerja malam, serta pemeriksaan kesehatan reproduksi berkala untuk sektor berisiko (Pasal 114).', 'S'],
            ['115-1', 'Waktu kerja, lembur, dan istirahat dievaluasi terhadap risiko kelelahan (Pasal 115-118 bersama peraturan waktu kerja yang berlaku).', 'S'],
        ]],
    ]],
];
