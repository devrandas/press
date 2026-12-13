<?php
/**
 * Data butir checklist Audit ISO 55001:2024 (Sistem Manajemen Aset, SMA), edisi kedua, terbit Juli 2024; menggantikan ISO 55001:2014.
 *   - Bagian A     : kesinambungan, tindak lanjut, dan transisi dari ISO 55001:2014.
 *   - Klausul 4-10 : pertanyaan audit per klausul, disusun ulang dengan kalimat sendiri (bukan salinan teks standar).
 * Nomor butir = nomor klausul + urutan (mis. 6.2.1-2), bukan sub-klausul resmi standar.
 *
 * CATATAN SUMBER: teks resmi ISO 55001:2024 berbayar. Butir bertanda N disusun dari ringkasan perubahan yang dipublikasikan
 * (iklim di 4.1; dampak aset pada pemangku kepentingan dan keputusan persyaratan mana yang ditangani di 4.2; pengambilan keputusan aset 4.5;
 * pemisahan risiko dan peluang 6.1; SAMP 6.2.1; perencanaan perubahan 6.3; data dan informasi 7.6; pengetahuan 7.7; siklus hidup di 8.1;
 * proses, produk, teknologi, dan jasa dari pihak eksternal 8.3; tambahan masukan dan hasil tinjauan manajemen 9.3; tindakan prediktif 10.3).
 * Butir tanpa N mengikuti struktur ISO 55001:2014 yang tidak berubah substansinya. Cocokkan nomor dan redaksi dengan salinan standar
 * resmi yang dimiliki organisasi sebelum dipakai sebagai kriteria audit.
 *
 * Penanda ketiga: 'W' = wajib setiap kunjungan surveillance (ISO/IEC 17021-1 9.6.2.2), 'S' = boleh disampel.
 * Penanda keempat (opsional): 'N' = baru atau berubah dibanding ISO 55001:2014 (fokus audit transisi).
 * Struktur: [id bagian => ['name' => ..., 'subs' => [id sub => ['name' => ..., 'hint' => bukti lazim, 'items' => [[no, pertanyaan, W|S, N?], ...]]]]]
 */
return [
    'A' => ['name' => 'Kesinambungan, Tindak Lanjut & Transisi', 'subs' => [
        'A.1' => ['name' => 'Tindak lanjut temuan audit sebelumnya', 'hint' => 'Laporan audit terakhir, formulir CAPA / NCR, bukti verifikasi efektivitas.', 'items' => [
            ['A.1-1', 'Semua ketidaksesuaian (Mayor dan Minor) dari audit sebelumnya sudah dikoreksi, penyebabnya dianalisis, dan tindakan korektifnya terbukti efektif.', 'W'],
            ['A.1-2', 'Observasi / peluang perbaikan dari audit sebelumnya sudah dievaluasi dan ditanggapi (dilaksanakan, atau ditolak dengan alasan tertulis).', 'W'],
            ['A.1-3', 'Permintaan lain dari lembaga sertifikasi atau manajemen pada audit sebelumnya (mis. bukti susulan) sudah dipenuhi.', 'W'],
        ]],
        'A.2' => ['name' => 'Perubahan sejak audit terakhir', 'hint' => 'Catatan perubahan portofolio aset, aset atau lokasi baru, aset yang dilepas, perubahan organisasi atau penyedia jasa utama, surat pemberitahuan ke lembaga sertifikasi.', 'items' => [
            ['A.2-1', 'Perubahan portofolio aset, organisasi, proses, lokasi, penyedia jasa utama, atau persyaratan pemangku kepentingan dan peraturan sudah dinilai dampaknya pada SMA dan lingkup sertifikasi; perubahan material sudah diberitahukan ke lembaga sertifikasi.', 'W'],
            ['A.2-2', 'Lingkup dan batas SMA pada dokumen dan sertifikat masih sesuai dengan aset dan kegiatan yang benar-benar dikelola.', 'W'],
        ]],
        'A.3' => ['name' => 'Penggunaan sertifikat dan tanda sertifikasi', 'hint' => 'Contoh kop surat, situs web, spanduk, laporan tahunan, dan materi promosi yang memuat logo atau pernyataan sertifikasi.', 'items' => [
            ['A.3-1', 'Logo dan pernyataan sertifikasi dipakai sesuai aturan lembaga sertifikasi: tidak menyesatkan dan lingkupnya benar.', 'W'],
        ]],
        'A.4' => ['name' => 'Keluhan pemangku kepentingan dan kegagalan aset serius', 'hint' => 'Register keluhan, laporan insiden dan kegagalan aset besar, surat dari regulator atau pelanggan utama, bukti pemberitahuan.', 'items' => [
            ['A.4-1', 'Keluhan pemangku kepentingan terkait kinerja aset atau layanan dicatat, ditangani, dan hasilnya didokumentasikan.', 'W'],
            ['A.4-2', 'Kegagalan aset serius (kerusakan besar, henti operasi berkepanjangan, insiden terkait aset) atau tindakan regulator sejak audit terakhir sudah dicatat dan diberitahukan sebagaimana diminta lembaga sertifikasi.', 'W'],
        ]],
        'A.5' => ['name' => 'Kinerja dan perbaikan berkelanjutan', 'hint' => 'Capaian sasaran manajemen aset (ketersediaan, keandalan, biaya siklus hidup), program perbaikan, pengamatan di lokasi sampel.', 'items' => [
            ['A.5-1', 'SMA terbukti efektif membantu mencapai sasaran manajemen aset, dan kemajuan kegiatan perbaikan berkelanjutan yang direncanakan dapat ditunjukkan.', 'W'],
            ['A.5-2', 'Pengendalian operasional atas aset (pemeliharaan, inspeksi, pengoperasian) tetap berjalan efektif di lokasi atau kelompok aset yang dijadikan sampel (diamati langsung).', 'W'],
        ]],
        'A.6' => ['name' => 'Transisi dari ISO 55001:2014 ke edisi 2024', 'hint' => 'Analisis kesenjangan, rencana transisi yang disepakati dengan lembaga sertifikasi, daftar dokumen yang direvisi, bukti pelatihan. Masa transisi lazimnya tiga tahun sejak terbit (Juli 2024); konfirmasikan tanggalnya dengan lembaga sertifikasi.', 'items' => [
            ['A.6-1', 'Ada analisis kesenjangan terhadap ISO 55001:2024 dan rencana transisi dengan jadwal, penanggung jawab, dan kesepakatan dengan lembaga sertifikasi (audit surveillance, sertifikasi ulang, atau audit transisi).', 'S', 'N'],
            ['A.6-2', 'Persyaratan baru atau berubah (kerangka pengambilan keputusan, SAMP, data dan pengetahuan, perencanaan perubahan, tindakan prediktif) sudah dipetakan ke proses dan dokumen, lalu diterapkan.', 'S', 'N'],
            ['A.6-3', 'Rujukan nomor klausul pada dokumen, formulir, daftar periksa audit, dan perangkat lunak sudah diperbarui (mis. perbaikan berkelanjutan kini 10.1, ketidaksesuaian 10.2, tindakan prediktif 10.3).', 'S', 'N'],
        ]],
    ]],

    'K4' => ['name' => 'Klausul 4 · Konteks Organisasi', 'subs' => [
        '4.1' => ['name' => 'Memahami organisasi dan konteksnya', 'hint' => 'Analisis isu internal dan eksternal (SWOT / PESTEL), catatan penilaian relevansi perubahan iklim bagi aset, notulen peninjauan isu.', 'items' => [
            ['4.1-1', 'Isu internal dan eksternal yang relevan dengan tujuan organisasi dan kemampuan SMA mencapai hasilnya sudah ditentukan serta ditinjau berkala atau saat terjadi perubahan.', 'S'],
            ['4.1-2', 'Organisasi sudah menentukan apakah perubahan iklim relevan bagi aset dan manajemen aset, dan keputusannya tercatat serta dipertimbangkan dalam perencanaan.', 'S', 'N'],
        ]],
        '4.2' => ['name' => 'Kebutuhan dan harapan pemangku kepentingan', 'hint' => 'Daftar pemangku kepentingan dan persyaratannya, catatan keputusan persyaratan mana yang ditangani SMA, analisis dampak aset terhadap masyarakat dan pelanggan.', 'items' => [
            ['4.2-1', 'Pemangku kepentingan yang relevan dengan SMA beserta persyaratan dan harapannya (termasuk hukum dan peraturan) sudah ditentukan.', 'S'],
            ['4.2-2', 'Organisasi memutuskan persyaratan pemangku kepentingan mana yang akan ditangani melalui SMA, dan keputusan itu tercatat.', 'S', 'N'],
            ['4.2-3', 'Dampak aset dan kegiatan manajemen aset terhadap pemangku kepentingan sudah ditentukan dan dipertimbangkan dalam pengambilan keputusan dan penetapan prioritas.', 'S', 'N'],
        ]],
        '4.3' => ['name' => 'Lingkup SMA', 'hint' => 'Dokumen lingkup, daftar portofolio dan sistem aset, batas organisasi dan lokasi, persetujuan manajemen puncak.', 'items' => [
            ['4.3-1', 'Batas dan penerapan SMA ditetapkan dengan mempertimbangkan isu (4.1), persyaratan pemangku kepentingan (4.2), dan portofolio atau kelompok aset yang dikelola.', 'S'],
            ['4.3-2', 'Lingkup tersedia sebagai informasi terdokumentasi dan disetujui manajemen puncak.', 'S'],
        ]],
        '4.4' => ['name' => 'Sistem manajemen aset', 'hint' => 'Peta proses manajemen aset, interaksi antarproses, manual atau kerangka SMA.', 'items' => [
            ['4.4-1', 'SMA beserta proses yang diperlukan dan interaksinya sudah ditetapkan, dijalankan, dipelihara, dan terus ditingkatkan.', 'S'],
        ]],
        '4.5' => ['name' => 'Pengambilan keputusan manajemen aset', 'hint' => 'Kerangka atau prosedur keputusan aset (kriteria, metode, alat), contoh keputusan investasi, penggantian, atau penghapusan beserta dasar pertimbangannya.', 'items' => [
            ['4.5-1', 'Ada kerangka pengambilan keputusan manajemen aset yang menetapkan kriteria, metode, dan alat yang dipakai.', 'S', 'N'],
            ['4.5-2', 'Keputusan aset mempertimbangkan konteks, persyaratan pemangku kepentingan, risiko dan peluang, serta nilai yang hendak dicapai.', 'S', 'N'],
            ['4.5-3', 'Keputusan di tingkat strategis, taktis, dan operasional konsisten satu sama lain (garis pandang dari tujuan organisasi sampai pekerjaan lapangan) dan didokumentasikan sesuai kebutuhan.', 'S', 'N'],
        ]],
    ]],

    'K5' => ['name' => 'Klausul 5 · Kepemimpinan', 'subs' => [
        '5.1' => ['name' => 'Kepemimpinan dan komitmen', 'hint' => 'Wawancara manajemen puncak, bukti persetujuan kebijakan, lingkup, dan SAMP, notulen rapat, alokasi anggaran aset.', 'items' => [
            ['5.1-1', 'Manajemen puncak menyetujui kebijakan manajemen aset, lingkup SMA, dan rencana strategis manajemen aset (SAMP).', 'S', 'N'],
            ['5.1-2', 'Sasaran manajemen aset selaras dengan sasaran organisasi, dan SMA terintegrasi dalam proses bisnis.', 'S'],
            ['5.1-3', 'Sumber daya yang diperlukan SMA tersedia, dan SMA dipastikan mencapai hasil yang dimaksud.', 'S'],
            ['5.1-4', 'Manajemen puncak mengomunikasikan pentingnya manajemen aset yang efektif, mendorong kerja sama lintas fungsi, serta mengarahkan dan mendukung orang berkontribusi.', 'S'],
            ['5.1-5', 'Manajemen puncak mendorong perbaikan berkelanjutan dan mendukung peran manajemen lain di bidang tanggung jawabnya.', 'S'],
        ]],
        '5.2' => ['name' => 'Kebijakan manajemen aset', 'hint' => 'Dokumen kebijakan bertanggal dan bertanda tangan, bukti keterkaitan dengan rencana organisasi, bukti sosialisasi.', 'items' => [
            ['5.2-1', 'Kebijakan manajemen aset sesuai dengan tujuan organisasi, konsisten dengan rencana organisasi dan kebijakan lain, serta menjadi kerangka penetapan sasaran manajemen aset.', 'S'],
            ['5.2-2', 'Kebijakan memuat komitmen memenuhi persyaratan yang berlaku dan komitmen perbaikan berkelanjutan SMA.', 'S'],
            ['5.2-3', 'Kebijakan tersedia sebagai informasi terdokumentasi, dikomunikasikan di dalam organisasi, dan tersedia bagi pemangku kepentingan yang relevan.', 'S'],
        ]],
        '5.3' => ['name' => 'Peran, tanggung jawab, dan wewenang', 'hint' => 'Struktur organisasi, uraian jabatan, surat penunjukan (mis. pemilik aset, manajer aset), matriks tanggung jawab.', 'items' => [
            ['5.3-1', 'Tanggung jawab dan wewenang untuk peran yang relevan dengan manajemen aset ditetapkan, dikomunikasikan, dan dipahami di seluruh organisasi.', 'S'],
            ['5.3-2', 'Ada penanggung jawab yang memastikan SMA sesuai standar dan melaporkan kinerja SMA serta aset kepada manajemen puncak.', 'S'],
        ]],
    ]],

    'K6' => ['name' => 'Klausul 6 · Perencanaan', 'subs' => [
        '6.1' => ['name' => 'Tindakan menangani risiko dan peluang', 'hint' => 'Register risiko aset (termasuk risiko kegagalan aset, manajemen aset, dan SMA), register peluang terpisah, kriteria dan hasil penilaian risiko, rencana tindak.', 'items' => [
            ['6.1-1', 'Risiko dan peluang yang perlu ditangani ditentukan dari isu (4.1), persyaratan pemangku kepentingan (4.2), dan lingkup SMA, dan keduanya ditangani secara terpisah.', 'S', 'N'],
            ['6.1-2', 'Proses penilaian risiko ditetapkan (kriteria, metode) dan mencakup kemungkinan kegagalan aset, manajemen aset, dan SMA, bukan hanya kinerja aset.', 'S', 'N'],
            ['6.1-3', 'Penilaian risiko memperhitungkan efektivitas pengendalian yang sudah ada, dan hasilnya dipakai menetapkan tindakan dan prioritas.', 'S'],
            ['6.1-4', 'Tindakan atas risiko dan peluang diintegrasikan ke proses SMA, dijalankan, dan efektivitasnya dievaluasi.', 'S'],
        ]],
        '6.2.1' => ['name' => 'Rencana strategis manajemen aset (SAMP)', 'hint' => 'Dokumen SAMP, persetujuan manajemen puncak, keterkaitan dengan rencana bisnis (RKAP / RJPP), jadwal tinjauan.', 'items' => [
            ['6.2.1-1', 'SAMP ditetapkan dan didokumentasikan: peran aset dalam mencapai tujuan organisasi, lingkup dan portofolio aset, serta pendekatan menyusun rencana manajemen aset.', 'S', 'N'],
            ['6.2.1-2', 'SAMP selaras dengan rencana organisasi dan kebijakan manajemen aset, serta ditinjau dan diperbarui berkala atau saat konteks berubah.', 'S', 'N'],
            ['6.2.1-3', 'SAMP disetujui manajemen puncak dan dikomunikasikan kepada pihak yang berkepentingan di dalam organisasi.', 'S', 'N'],
        ]],
        '6.2.2' => ['name' => 'Sasaran manajemen aset', 'hint' => 'Daftar sasaran (ketersediaan, keandalan, biaya siklus hidup, tingkat risiko), laporan capaian, notulen pemantauan.', 'items' => [
            ['6.2.2-1', 'Sasaran manajemen aset ditetapkan pada fungsi dan tingkat yang relevan, konsisten dengan kebijakan dan SAMP, serta terukur atau dapat dievaluasi.', 'W'],
            ['6.2.2-2', 'Sasaran dipantau, dikomunikasikan, diperbarui bila perlu, dan tersedia sebagai informasi terdokumentasi.', 'W'],
        ]],
        '6.2.3' => ['name' => 'Perencanaan untuk mencapai sasaran', 'hint' => 'Rencana manajemen aset per kelompok aset, rencana pemeliharaan dan penggantian, rencana anggaran, hasil optimasi.', 'items' => [
            ['6.2.3-1', 'Rencana manajemen aset menetapkan kegiatan sepanjang siklus hidup aset, sumber daya, penanggung jawab, jadwal, hasil yang diharapkan, dan cara mengevaluasinya.', 'W'],
            ['6.2.3-2', 'Penyusunan rencana mempertimbangkan kekritisan aset, risiko, nilai, kriteria keputusan, serta pertimbangan keuangan dan non-keuangan, dan menyeimbangkan kinerja, biaya, dan risiko.', 'S'],
            ['6.2.3-3', 'Rencana manajemen aset diselaraskan dengan SAMP dan rencana lain organisasi, serta ditinjau dan diperbarui berkala.', 'S'],
        ]],
        '6.3' => ['name' => 'Perencanaan perubahan', 'hint' => 'Formulir permintaan dan persetujuan perubahan, penilaian risiko sebelum perubahan, bukti komunikasi, tinjauan hasil.', 'items' => [
            ['6.3-1', 'Perubahan yang dapat memengaruhi pencapaian sasaran manajemen aset direncanakan secara terkendali, dan risikonya dinilai sebelum perubahan dilakukan.', 'S', 'N'],
            ['6.3-2', 'Perubahan dikomunikasikan kepada pihak terdampak, sumber daya dan tanggung jawab ditetapkan, dan hasilnya ditinjau.', 'S', 'N'],
        ]],
    ]],

    'K7' => ['name' => 'Klausul 7 · Dukungan', 'subs' => [
        '7.1' => ['name' => 'Sumber daya', 'hint' => 'Anggaran pemeliharaan dan investasi, struktur tim, peralatan kerja dan alat uji, fasilitas bengkel.', 'items' => [
            ['7.1-1', 'Sumber daya untuk menetapkan, menerapkan, memelihara, dan memperbaiki SMA sudah ditentukan dan disediakan.', 'S'],
        ]],
        '7.2' => ['name' => 'Kompetensi', 'hint' => 'Matriks kompetensi, sertifikat (teknisi, operator, inspektor), catatan pelatihan, evaluasi efektivitas pelatihan.', 'items' => [
            ['7.2-1', 'Kompetensi yang diperlukan orang yang memengaruhi kinerja aset dan SMA sudah ditentukan, dan orang tersebut kompeten berdasarkan pendidikan, pelatihan, atau pengalaman.', 'S'],
            ['7.2-2', 'Tindakan untuk memperoleh kompetensi dijalankan, efektivitasnya dievaluasi, dan buktinya didokumentasikan.', 'S'],
        ]],
        '7.3' => ['name' => 'Kepedulian', 'hint' => 'Wawancara pekerja di lapangan, materi induksi, bukti sosialisasi kebijakan dan sasaran manajemen aset.', 'items' => [
            ['7.3-1', 'Orang yang bekerja di bawah kendali organisasi mengetahui kebijakan dan sasaran manajemen aset, kontribusi mereka pada efektivitas SMA, dan akibat bila tidak memenuhi persyaratan SMA.', 'S'],
        ]],
        '7.4' => ['name' => 'Komunikasi', 'hint' => 'Matriks komunikasi internal dan eksternal, laporan kinerja aset ke pemangku kepentingan.', 'items' => [
            ['7.4-1', 'Komunikasi internal dan eksternal yang relevan dengan SMA ditetapkan: apa, kapan, kepada siapa, bagaimana, dan siapa yang berwenang.', 'S'],
        ]],
        '7.5' => ['name' => 'Informasi terdokumentasi', 'hint' => 'Daftar induk dokumen, revisi terkini di titik pakai, kontrol rekaman, retensi.', 'items' => [
            ['7.5-1', 'SMA memuat informasi terdokumentasi yang disyaratkan standar dan yang dianggap perlu oleh organisasi.', 'S'],
            ['7.5-2', 'Pembuatan dan pembaruan dokumen (identifikasi, format, tinjauan, persetujuan) terkendali.', 'S'],
            ['7.5-3', 'Pengendalian dokumen dan rekaman menjamin ketersediaan, perlindungan, distribusi, penyimpanan, retensi, pengendalian perubahan, dan pemusnahan, termasuk dokumen eksternal.', 'S'],
        ]],
        '7.6' => ['name' => 'Data dan informasi', 'hint' => 'Register aset, CMMS / EAM, kamus data, aturan validasi dan kepemilikan data, laporan kualitas data, kebijakan keamanan dan retensi.', 'items' => [
            ['7.6-1', 'Kebutuhan data dan informasi untuk mendukung aset, manajemen aset, dan pengambilan keputusan sudah ditentukan secara spesifik (atribut, tingkat rincian, ketepatan, ketersediaan).', 'S', 'N'],
            ['7.6-2', 'Kualitas data dikelola: pengumpulan, validasi, penyimpanan, kepemilikan, keamanan, dan retensi data diatur dan dijalankan.', 'S', 'N'],
            ['7.6-3', 'Register aset dan sistem informasi (mis. CMMS) konsisten satu sama lain, mutakhir, dan cukup untuk mendukung keputusan manajemen aset.', 'S', 'N'],
        ]],
        '7.7' => ['name' => 'Pengetahuan', 'hint' => 'Daftar pengetahuan kritis, dokumentasi pelajaran dari kegagalan, mekanisme alih pengetahuan, pelatihan lintas generasi.', 'items' => [
            ['7.7-1', 'Pengetahuan yang diperlukan untuk manajemen aset sudah ditentukan, dipelihara, dan tersedia bila diperlukan.', 'S', 'N'],
            ['7.7-2', 'Ada cara menangani pengetahuan yang usang dan perubahan kebutuhan, termasuk memperoleh pengetahuan baru atau mengalihkan pengetahuan dari orang yang meninggalkan organisasi.', 'S', 'N'],
        ]],
    ]],

    'K8' => ['name' => 'Klausul 8 · Operasi', 'subs' => [
        '8.1' => ['name' => 'Perencanaan dan pengendalian operasi, termasuk manajemen siklus hidup', 'hint' => 'Rencana dan realisasi pemeliharaan (PM / CM, work order), hasil inspeksi dan pemantauan kondisi, daftar kekritisan aset, berita acara serah terima dan commissioning, kajian biaya siklus hidup, catatan penghapusan aset, pengamatan langsung di lapangan.', 'items' => [
            ['8.1-1', 'Proses siklus hidup aset (penciptaan atau perolehan, pemanfaatan, pemeliharaan, perbaikan, pembaruan, dan pelepasan) direncanakan, dijalankan, dan dikendalikan dengan kriteria operasi yang jelas.', 'W', 'N'],
            ['8.1-2', 'Rencana manajemen aset dijalankan sesuai rencana, penyimpangan ditangani, dan bukti pelaksanaan (mis. work order, laporan inspeksi) tersedia.', 'W'],
            ['8.1-3', 'Kekritisan dan risiko aset dipakai untuk menentukan prioritas pemeliharaan, inspeksi, penggantian, dan investasi.', 'S'],
            ['8.1-4', 'Perolehan atau pembangunan aset baru (termasuk commissioning, serah terima, dan kesiapan operasi) serta pelepasan atau penghapusan aset dikendalikan.', 'S'],
            ['8.1-5', 'Biaya siklus hidup, kinerja, dan risiko dipertimbangkan bersama saat memutuskan memperbaiki, mengganti, atau melepas aset.', 'S', 'N'],
            ['8.1-6', 'Informasi terdokumentasi tersedia sejauh diperlukan untuk meyakini proses dijalankan sesuai rencana.', 'S'],
        ]],
        '8.2' => ['name' => 'Pengendalian perubahan', 'hint' => 'Catatan perubahan desain, konfigurasi, prosedur, atau organisasi yang memengaruhi aset, penilaian risiko, bukti persetujuan.', 'items' => [
            ['8.2-1', 'Perubahan terencana yang memengaruhi aset atau manajemen aset dikendalikan, dan risikonya dinilai sebelum diterapkan.', 'W'],
            ['8.2-2', 'Akibat perubahan yang tidak direncanakan ditinjau, dan tindakan untuk mengurangi dampak buruknya dijalankan.', 'W'],
        ]],
        '8.3' => ['name' => 'Proses, produk, teknologi, dan jasa dari pihak eksternal', 'hint' => 'Daftar kontraktor pemeliharaan dan pemasok suku cadang, kontrak dan SLA, evaluasi kinerja penyedia, bukti penyerahan data dari penyedia. Di edisi 2014 disebut alih daya (outsourcing).', 'items' => [
            ['8.3-1', 'Proses, produk, teknologi, dan jasa dari pihak eksternal yang memengaruhi manajemen aset ditentukan, dan pengendaliannya dijelaskan serta dijalankan.', 'S', 'N'],
            ['8.3-2', 'Kriteria seleksi, evaluasi kinerja, dan evaluasi ulang penyedia eksternal ditetapkan dan diterapkan, dan hasilnya didokumentasikan.', 'S'],
            ['8.3-3', 'Persyaratan SMA (termasuk data dan informasi aset dari penyedia) dikomunikasikan kepada penyedia, dan organisasi tetap memegang kendali atas proses yang diserahkan.', 'S', 'N'],
        ]],
    ]],

    'K9' => ['name' => 'Klausul 9 · Evaluasi Kinerja', 'subs' => [
        '9.1' => ['name' => 'Pemantauan, pengukuran, analisis, dan evaluasi', 'hint' => 'Indikator kinerja aset (ketersediaan, MTBF, MTTR, backlog, biaya), indikator kinerja SMA, laporan berkala, sertifikat kalibrasi alat ukur.', 'items' => [
            ['9.1-1', 'Apa yang dipantau dan diukur (kinerja aset, kinerja manajemen aset, kinerja dan efektivitas SMA, termasuk aspek keuangan dan non-keuangan) beserta metode dan waktunya ditetapkan.', 'W'],
            ['9.1-2', 'Hasil pemantauan dianalisis dan dievaluasi terhadap sasaran, dan kinerja aset serta efektivitas SMA dievaluasi; buktinya didokumentasikan.', 'W'],
            ['9.1-3', 'Alat pemantauan dan pengukuran dikalibrasi atau diverifikasi, dan kualitas data yang dipakai untuk evaluasi terjaga.', 'S'],
            ['9.1-4', 'Hasil evaluasi dilaporkan kepada pihak yang relevan dan dipakai sebagai dasar tindakan dan keputusan.', 'S'],
        ]],
        '9.2' => ['name' => 'Audit internal', 'hint' => 'Program audit tahunan, rencana dan laporan audit, kompetensi auditor, daftar temuan dan tindak lanjutnya.', 'items' => [
            ['9.2-1', 'Audit internal dilakukan pada interval terencana untuk memastikan SMA memenuhi persyaratan organisasi dan standar, serta diterapkan dan dipelihara secara efektif.', 'W'],
            ['9.2-2', 'Program audit (frekuensi, metode, tanggung jawab, persyaratan perencanaan, pelaporan) disusun dengan mempertimbangkan pentingnya proses, perubahan, dan hasil audit sebelumnya.', 'W'],
            ['9.2-3', 'Kriteria dan lingkup tiap audit ditetapkan, dan auditor dipilih secara objektif serta tidak mengaudit pekerjaannya sendiri.', 'W'],
            ['9.2-4', 'Hasil audit dilaporkan kepada manajemen terkait, koreksi dan tindakan korektif dijalankan tanpa penundaan tidak semestinya, dan bukti pelaksanaan tersimpan.', 'W'],
        ]],
        '9.3' => ['name' => 'Tinjauan manajemen', 'hint' => 'Notulen dan bahan tinjauan manajemen, daftar hadir manajemen puncak, daftar keputusan dan tindak lanjut. Periksa masukan dan hasil tambahan edisi 2024 pada salinan standar resmi.', 'items' => [
            ['9.3-1', 'Manajemen puncak meninjau SMA pada interval terencana untuk memastikan kesesuaian, kecukupan, dan efektivitasnya.', 'W'],
            ['9.3-2', 'Masukan tinjauan memuat status tindak lanjut tinjauan sebelumnya, perubahan isu dan persyaratan pemangku kepentingan, serta sejauh mana sasaran manajemen aset tercapai.', 'W', 'N'],
            ['9.3-3', 'Masukan tinjauan juga memuat informasi kinerja: kinerja aset dan SMA, ketidaksesuaian dan tindakan korektif, hasil pemantauan, hasil audit, kecukupan sumber daya, risiko dan peluang, serta peluang perbaikan.', 'W'],
            ['9.3-4', 'Hasil tinjauan (keputusan dan tindakan) memuat peluang perbaikan, kebutuhan perubahan SMA, dan kebutuhan sumber daya, serta didokumentasikan dan ditindaklanjuti.', 'W', 'N'],
        ]],
    ]],

    'K10' => ['name' => 'Klausul 10 · Perbaikan', 'subs' => [
        '10.1' => ['name' => 'Perbaikan berkelanjutan', 'hint' => 'Daftar peluang perbaikan dan tindak lanjutnya, tren kinerja aset, hasil tinjauan manajemen. Di edisi 2014 bernomor 10.3.', 'items' => [
            ['10.1-1', 'Organisasi terus meningkatkan kesesuaian, kecukupan, dan efektivitas SMA serta kinerja manajemen aset dan kinerja aset.', 'W'],
            ['10.1-2', 'Peluang perbaikan ditentukan dan tindakan yang diperlukan diterapkan, dengan memanfaatkan hasil evaluasi kinerja dan tinjauan manajemen.', 'W'],
        ]],
        '10.2' => ['name' => 'Ketidaksesuaian dan tindakan korektif', 'hint' => 'Laporan insiden dan kegagalan aset, analisis akar penyebab (RCA / RCFA), CAPA, verifikasi efektivitas. Di edisi 2014 bernomor 10.1.', 'items' => [
            ['10.2-1', 'Bila terjadi ketidaksesuaian atau insiden, organisasi bereaksi, mengendalikan dan mengoreksinya, serta menangani konsekuensinya.', 'W'],
            ['10.2-2', 'Perlunya tindakan untuk menghilangkan penyebab dievaluasi dengan meninjau kejadian, menentukan penyebabnya, dan menelaah apakah yang serupa pernah atau berpotensi terjadi di tempat lain.', 'W'],
            ['10.2-3', 'Tindakan yang diperlukan diterapkan, efektivitasnya ditinjau, risiko dan peluang diperbarui, dan SMA diubah bila perlu.', 'W'],
            ['10.2-4', 'Informasi terdokumentasi membuktikan sifat ketidaksesuaian atau insiden, tindakan yang diambil, dan hasilnya.', 'W'],
        ]],
        '10.3' => ['name' => 'Tindakan prediktif', 'hint' => 'Model degradasi dan prediksi kegagalan, data pemantauan kondisi, penentuan titik intervensi optimal, laporan dampak jangka panjang keputusan. Menggantikan tindakan pencegahan (10.2 edisi 2014).', 'items' => [
            ['10.3-1', 'Ada proses tindakan prediktif untuk memperkirakan kapan keputusan tentang aset, manajemen aset, dan SMA akan dibutuhkan.', 'S', 'N'],
            ['10.3-2', 'Proses itu menentukan kemungkinan terjadi dan dampak ketidaksesuaian serta inisiatif perbaikan, dan menentukan titik intervensi yang optimal berdasarkan data (bukan hanya jadwal kalender atau kegagalan).', 'S', 'N'],
            ['10.3-3', 'Pengaruh jangka panjang keputusan hasil tindakan prediktif dilaporkan kepada pemangku kepentingan yang relevan.', 'S', 'N'],
        ]],
    ]],
];
