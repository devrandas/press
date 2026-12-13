<?php
/**
 * Data butir checklist Audit ISO 14001:2026 (Sistem Manajemen Lingkungan, SML), edisi keempat, terbit 15 April 2026;
 * menggantikan ISO 14001:2015 beserta Amd 1:2024 (perubahan iklim).
 *   - Bagian A     : kesinambungan, tindak lanjut, dan transisi dari ISO 14001:2015.
 *   - Klausul 4-10 : pertanyaan audit per klausul, disusun ulang dengan kalimat sendiri (bukan salinan teks standar).
 * Nomor butir = nomor klausul + urutan (mis. 6.1.2-3), bukan sub-klausul resmi standar.
 *
 * CATATAN SUMBER: teks resmi ISO 14001:2026 berbayar. Butir bertanda N disusun dari ringkasan perubahan yang dipublikasikan
 * (kondisi lingkungan yang lebih luas di 4.1 dan 4.2: iklim, polusi, ketersediaan sumber daya, keanekaragaman hayati, ekosistem;
 * akuntabilitas kepemimpinan; perspektif daur hidup 6.1.2; risiko dan peluang berdiri sendiri 6.1.4; perencanaan tindakan menjadi 6.1.5;
 * perencanaan perubahan 6.3; alih daya menjadi proses, produk, dan jasa dari pihak eksternal di 8.1; tujuan audit dan program audit di 9.2;
 * masukan dan hasil tinjauan manajemen di 9.3; 10.1 dan 10.3 edisi 2015 digabung menjadi 10.1, tidak ada lagi 10.3).
 * Nomor klausul 6.1.3 (kewajiban kepatuhan) di edisi 2026 belum terkonfirmasi pada sumber gratis. Cocokkan nomor dan redaksi dengan
 * salinan standar resmi yang dimiliki organisasi sebelum dipakai sebagai kriteria audit.
 *
 * Penanda ketiga: 'W' = wajib setiap kunjungan surveillance (ISO/IEC 17021-1 9.6.2.2), 'S' = boleh disampel.
 * Penanda keempat (opsional): 'N' = baru atau berubah dibanding ISO 14001:2015 (fokus audit transisi).
 *
 * KOMPATIBILITAS DATA: nomor butir dari versi 2015 dipertahankan, kecuali yang dipindah otomatis oleh iso14_migrate_2026()
 * (6.1.4-x menjadi 6.1.5-x, 6.1.1-x menjadi 6.1.4-x, 10.3-1 menjadi 10.1-2) agar hasil penilaian lama tidak hilang.
 * Struktur: [id bagian => ['name' => ..., 'subs' => [id sub => ['name' => ..., 'hint' => bukti lazim, 'items' => [[no, pertanyaan, W|S, N?], ...]]]]]
 */
return [
    'A' => ['name' => 'Kesinambungan, Tindak Lanjut & Transisi', 'subs' => [
        'A.1' => ['name' => 'Tindak lanjut temuan audit sebelumnya', 'hint' => 'Laporan audit terakhir, formulir CAPA, bukti verifikasi efektivitas.', 'items' => [
            ['A.1-1', 'Semua ketidaksesuaian (Mayor dan Minor) dari audit sebelumnya sudah dikoreksi, penyebabnya dianalisis, dan tindakan korektifnya terbukti efektif.', 'W'],
            ['A.1-2', 'Observasi / peluang perbaikan dari audit sebelumnya sudah dievaluasi dan ditanggapi (dilaksanakan, atau ditolak dengan alasan tertulis).', 'W'],
            ['A.1-3', 'Permintaan lain dari lembaga sertifikasi atau manajemen pada audit sebelumnya (mis. bukti susulan) sudah dipenuhi.', 'W'],
        ]],
        'A.2' => ['name' => 'Perubahan sejak audit terakhir', 'hint' => 'Catatan MOC, kegiatan, proses, atau lokasi baru, perubahan peraturan lingkungan, surat pemberitahuan ke lembaga sertifikasi.', 'items' => [
            ['A.2-1', 'Perubahan organisasi, proses, bahan, lokasi, kapasitas produksi, atau peraturan lingkungan sudah dinilai dampaknya pada SML dan lingkup sertifikasi; perubahan material sudah diberitahukan ke lembaga sertifikasi.', 'W'],
            ['A.2-2', 'Lingkup dan batas SML pada dokumen dan sertifikat masih sesuai dengan kegiatan yang benar-benar dijalankan.', 'W'],
        ]],
        'A.3' => ['name' => 'Penggunaan sertifikat dan tanda sertifikasi', 'hint' => 'Contoh kop surat, situs web, spanduk, kemasan, dan materi promosi yang memuat logo atau pernyataan sertifikasi.', 'items' => [
            ['A.3-1', 'Logo dan pernyataan sertifikasi dipakai sesuai aturan lembaga sertifikasi: tidak menyesatkan, lingkupnya benar, dan tidak ditempel pada produk atau kemasannya.', 'W'],
        ]],
        'A.4' => ['name' => 'Pengaduan, insiden lingkungan, dan penegakan hukum', 'hint' => 'Register pengaduan masyarakat, laporan insiden lingkungan, surat dari regulator, bukti pelaporan ke instansi.', 'items' => [
            ['A.4-1', 'Pengaduan terkait lingkungan (bau, kebisingan, limbah, pencemaran) dari masyarakat, pelanggan, atau regulator dicatat, ditangani, dan hasilnya didokumentasikan.', 'W'],
            ['A.4-2', 'Insiden lingkungan serius (tumpahan, pencemaran, pelanggaran baku mutu), teguran, atau sanksi regulator sejak audit terakhir sudah dicatat dan diberitahukan sebagaimana diminta lembaga sertifikasi dan peraturan yang berlaku.', 'W'],
        ]],
        'A.5' => ['name' => 'Kinerja dan perbaikan berkelanjutan', 'hint' => 'Data sasaran lingkungan dan capaiannya, program kerja, hasil observasi lapangan di lokasi sampel.', 'items' => [
            ['A.5-1', 'SML terbukti efektif membantu mencapai sasaran lingkungan, dan kemajuan kegiatan perbaikan berkelanjutan yang direncanakan dapat ditunjukkan.', 'W'],
            ['A.5-2', 'Pengendalian operasional terhadap aspek lingkungan signifikan tetap berjalan efektif di lokasi atau proses yang dijadikan sampel (diamati langsung di lapangan).', 'W'],
        ]],
        'A.6' => ['name' => 'Transisi dari ISO 14001:2015 ke edisi 2026', 'hint' => 'Analisis kesenjangan, rencana transisi yang disepakati dengan lembaga sertifikasi, daftar dokumen yang direvisi, bukti pelatihan. Sumber lembaga sertifikasi menyebut batas transisi sekitar akhir Mei 2029; konfirmasikan tanggal pastinya dengan lembaga sertifikasi Anda.', 'items' => [
            ['A.6-1', 'Ada analisis kesenjangan terhadap ISO 14001:2026 dan rencana transisi dengan jadwal, penanggung jawab, dan kesepakatan dengan lembaga sertifikasi (audit surveillance, sertifikasi ulang, atau audit transisi).', 'S', 'N'],
            ['A.6-2', 'Persyaratan baru atau berubah (kondisi lingkungan yang lebih luas, risiko dan peluang terpisah, perencanaan perubahan, pihak eksternal, tujuan audit internal) sudah dipetakan ke proses dan dokumen, lalu diterapkan.', 'S', 'N'],
            ['A.6-3', 'Rujukan nomor klausul pada dokumen, formulir, daftar periksa audit, dan perangkat lunak sudah diperbarui (mis. perencanaan tindakan kini 6.1.5, perbaikan berkelanjutan kini 10.1, tidak ada lagi 10.3).', 'S', 'N'],
        ]],
    ]],

    'K4' => ['name' => 'Klausul 4 · Konteks Organisasi', 'subs' => [
        '4.1' => ['name' => 'Memahami organisasi dan konteksnya', 'hint' => 'Analisis isu internal dan eksternal (SWOT / PESTEL), kondisi lingkungan setempat (iklim, kualitas air dan udara, ketersediaan sumber daya, keanekaragaman hayati), notulen peninjauan isu.', 'items' => [
            ['4.1-1', 'Isu internal dan eksternal yang berpengaruh pada tujuan dan hasil SML sudah ditentukan, termasuk kondisi lingkungan yang lebih luas: perubahan iklim, tingkat pencemaran, ketersediaan sumber daya alam, keanekaragaman hayati, dan kesehatan ekosistem.', 'S', 'N'],
            ['4.1-2', 'Isu tersebut ditinjau dan diperbarui secara berkala atau saat terjadi perubahan.', 'S'],
        ]],
        '4.2' => ['name' => 'Kebutuhan dan harapan pihak berkepentingan', 'hint' => 'Daftar pihak berkepentingan (regulator, masyarakat sekitar, pelanggan, pemegang saham), matriks kebutuhan dan harapan.', 'items' => [
            ['4.2-1', 'Pihak berkepentingan yang relevan dengan SML sudah ditentukan beserta kebutuhan dan harapannya, termasuk yang terkait kondisi lingkungan pada 4.1.', 'S', 'N'],
            ['4.2-2', 'Kebutuhan dan harapan yang menjadi kewajiban kepatuhan (hukum dan persyaratan lain yang diadopsi) sudah ditetapkan.', 'S'],
        ]],
        '4.3' => ['name' => 'Lingkup SML', 'hint' => 'Dokumen lingkup, daftar lokasi, fungsi, dan kegiatan, kesesuaian dengan sertifikat.', 'items' => [
            ['4.3-1', 'Batas dan penerapan SML ditetapkan dengan mempertimbangkan isu (4.1), kewajiban kepatuhan (4.2), unit organisasi, fungsi, serta kegiatan, produk, dan jasanya.', 'S'],
            ['4.3-2', 'Lingkup memuat kewenangan dan kemampuan organisasi mengendalikan atau memengaruhi, dan tersedia sebagai informasi terdokumentasi.', 'S'],
        ]],
        '4.4' => ['name' => 'Sistem manajemen lingkungan', 'hint' => 'Peta proses, manual SML, interaksi antarproses.', 'items' => [
            ['4.4-1', 'SML beserta proses yang diperlukan dan interaksinya sudah ditetapkan, dijalankan, dipelihara, dan terus ditingkatkan.', 'S'],
        ]],
    ]],

    'K5' => ['name' => 'Klausul 5 · Kepemimpinan', 'subs' => [
        '5.1' => ['name' => 'Kepemimpinan dan komitmen', 'hint' => 'Wawancara manajemen puncak, notulen rapat, alokasi anggaran lingkungan, bukti turun ke lapangan.', 'items' => [
            ['5.1-1', 'Manajemen puncak menunjukkan akuntabilitas yang terlihat atas efektivitas SML dan kinerja lingkungan, dan memastikan SML mencapai hasil yang dimaksud.', 'S', 'N'],
            ['5.1-2', 'Kebijakan dan sasaran lingkungan ditetapkan dan selaras dengan arah strategis serta konteks organisasi.', 'S'],
            ['5.1-3', 'SML terintegrasi dalam proses bisnis dan sumber dayanya tersedia.', 'S'],
            ['5.1-4', 'Manajemen puncak mengomunikasikan pentingnya SML yang efektif, mengarahkan dan mendukung orang berkontribusi, mendorong perbaikan berkelanjutan, dan mendukung peran manajemen lain.', 'S'],
            ['5.1-5', 'Manajemen puncak memastikan pertimbangan lingkungan menjadi bagian dari budaya organisasi dan keputusan bisnis, bukan hanya tanggung jawab fungsi lingkungan.', 'S', 'N'],
        ]],
        '5.2' => ['name' => 'Kebijakan lingkungan', 'hint' => 'Dokumen kebijakan bertanggal dan bertanda tangan, bukti sosialisasi, papan pengumuman, situs web.', 'items' => [
            ['5.2-1', 'Kebijakan lingkungan tersedia sebagai informasi terdokumentasi, sesuai dengan tujuan dan konteks organisasi, serta menjadi kerangka penetapan sasaran.', 'S'],
            ['5.2-2', 'Kebijakan memuat komitmen melindungi lingkungan (termasuk mencegah pencemaran dan komitmen lain yang relevan dengan konteks), memenuhi kewajiban kepatuhan, dan perbaikan berkelanjutan SML.', 'S'],
            ['5.2-3', 'Kebijakan dikomunikasikan di dalam organisasi dan tersedia bagi pihak berkepentingan.', 'S'],
        ]],
        '5.3' => ['name' => 'Peran, tanggung jawab, dan wewenang', 'hint' => 'Struktur organisasi, uraian jabatan, surat penunjukan (mis. penanggung jawab pengendalian pencemaran), wawancara pekerja.', 'items' => [
            ['5.3-1', 'Tanggung jawab dan wewenang untuk peran yang relevan dengan SML ditetapkan, dikomunikasikan, dan dipahami di semua tingkat.', 'S'],
            ['5.3-2', 'Ada penanggung jawab yang berwenang memastikan SML sesuai standar dan melaporkan kinerjanya kepada manajemen puncak.', 'S'],
        ]],
    ]],

    'K6' => ['name' => 'Klausul 6 · Perencanaan', 'subs' => [
        '6.1.1' => ['name' => 'Tindakan menangani risiko dan peluang: umum', 'hint' => 'Dokumen perencanaan SML yang menunjukkan hubungan isu 4.1, pihak berkepentingan 4.2, aspek lingkungan, kewajiban kepatuhan, serta risiko dan peluang.', 'items' => [
            ['6.1.1-1', 'Perencanaan SML mempertimbangkan isu (4.1), kebutuhan pihak berkepentingan (4.2), dan lingkup SML, lalu menentukan apa yang perlu ditangani lewat aspek lingkungan, kewajiban kepatuhan, serta risiko dan peluang.', 'S'],
        ]],
        '6.1.2' => ['name' => 'Aspek lingkungan', 'hint' => 'Register aspek dan dampak lingkungan, kriteria signifikansi, hasil penilaian, pembaruan setelah perubahan, peta daur hidup.', 'items' => [
            ['6.1.2-1', 'Aspek lingkungan dari kegiatan, produk, dan jasa yang dapat dikendalikan atau dipengaruhi beserta dampak lingkungannya sudah diidentifikasi dengan perspektif daur hidup (konsep ini diperjelas pada edisi 2026).', 'S', 'N'],
            ['6.1.2-2', 'Identifikasi mencakup kondisi normal, abnormal (start-up, shutdown, perawatan), dan situasi darurat yang dapat diperkirakan, serta perubahan terencana dan kegiatan baru.', 'S'],
            ['6.1.2-3', 'Kriteria signifikansi ditetapkan, aspek lingkungan signifikan ditentukan secara konsisten, dan dikomunikasikan ke fungsi dan tingkat terkait.', 'S'],
            ['6.1.2-4', 'Aspek, dampak, kriteria, dan aspek signifikan tersimpan sebagai informasi terdokumentasi dan diperbarui.', 'S'],
        ]],
        '6.1.3' => ['name' => 'Kewajiban kepatuhan', 'hint' => 'Register regulasi lingkungan, daftar persetujuan lingkungan / izin, RKL-RPL atau UKL-UPL, evaluasi pembaruan regulasi. Nomor klausul ini di edisi 2026 belum terkonfirmasi; periksa pada standar resmi.', 'items' => [
            ['6.1.3-1', 'Ada proses menentukan dan mengakses kewajiban kepatuhan (hukum dan persyaratan lain) terbaru yang terkait aspek lingkungan organisasi.', 'S'],
            ['6.1.3-2', 'Cara kewajiban itu berlaku bagi organisasi dan apa yang perlu dikomunikasikan sudah ditentukan.', 'S'],
            ['6.1.3-3', 'Kewajiban kepatuhan disimpan sebagai informasi terdokumentasi dan diperbarui saat ada perubahan.', 'S'],
        ]],
        '6.1.4' => ['name' => 'Risiko dan peluang (klausul tersendiri sejak edisi 2026)', 'hint' => 'Register risiko dan peluang yang terpisah dari register aspek lingkungan, penilaian risiko bisnis akibat isu pada klausul 4, peluang (adaptasi iklim, ekonomi sirkular).', 'items' => [
            ['6.1.4-1', 'Risiko dan peluang yang perlu ditangani ditentukan tersendiri, terpisah dari aspek lingkungan; isu pada klausul 4 tidak otomatis dianggap risiko bisnis, melainkan dievaluasi dengan cermat, termasuk peluang seperti adaptasi iklim dan ekonomi sirkular.', 'S', 'N'],
            ['6.1.4-2', 'Tindakan untuk menangani risiko dan peluang direncanakan, diintegrasikan ke proses SML, dan efektivitasnya dievaluasi.', 'S'],
            ['6.1.4-3', 'Risiko dan peluang tersimpan sebagai informasi terdokumentasi sejauh diperlukan dan ditinjau saat konteks berubah.', 'S', 'N'],
        ]],
        '6.1.5' => ['name' => 'Perencanaan tindakan (sebelumnya 6.1.4)', 'hint' => 'Program pengelolaan lingkungan, rencana pengendalian aspek signifikan, rencana tanggap darurat.', 'items' => [
            ['6.1.5-1', 'Tindakan untuk aspek lingkungan signifikan, kewajiban kepatuhan, serta risiko dan peluang direncanakan.', 'S'],
            ['6.1.5-2', 'Tindakan diintegrasikan ke proses SML atau proses bisnis dan efektivitasnya dievaluasi, dengan mempertimbangkan opsi teknologi, keuangan, operasional, dan bisnis.', 'S'],
        ]],
        '6.2' => ['name' => 'Sasaran lingkungan dan perencanaan pencapaiannya', 'hint' => 'Daftar sasaran (mis. energi, air, limbah, emisi), program pencapaian, laporan capaian bulanan atau triwulanan, notulen pemantauan.', 'items' => [
            ['6.2-1', 'Sasaran lingkungan ditetapkan pada fungsi dan tingkat yang relevan, konsisten dengan kebijakan, terukur bila praktis, dan memperhitungkan aspek signifikan serta kewajiban kepatuhan.', 'W'],
            ['6.2-2', 'Sasaran dipantau, dikomunikasikan, dan diperbarui bila perlu.', 'W'],
            ['6.2-3', 'Rencana pencapaian sasaran menetapkan apa yang dikerjakan, sumber daya, penanggung jawab, jadwal, dan cara mengevaluasi hasil (indikator).', 'W'],
        ]],
        '6.3' => ['name' => 'Perencanaan perubahan', 'hint' => 'Formulir permintaan dan persetujuan perubahan SML, penilaian dampak, bukti komunikasi dan pelatihan, tinjauan hasil setelah perubahan.', 'items' => [
            ['6.3-1', 'Bila organisasi menentukan perlunya perubahan yang memengaruhi atau dapat memengaruhi SML, perubahan itu dilakukan secara terencana: tujuan dan konsekuensinya, integritas SML, sumber daya, dan tanggung jawab dipertimbangkan.', 'S', 'N'],
            ['6.3-2', 'Perubahan dikomunikasikan kepada pihak terdampak, dan hasilnya ditinjau untuk memastikan SML tetap mencapai hasil yang dimaksud.', 'S', 'N'],
        ]],
    ]],

    'K7' => ['name' => 'Klausul 7 · Dukungan', 'subs' => [
        '7.1' => ['name' => 'Sumber daya', 'hint' => 'Anggaran lingkungan, struktur tim, fasilitas pengolahan air limbah dan penyimpanan limbah, peralatan pemantauan.', 'items' => [
            ['7.1-1', 'Sumber daya untuk menetapkan, menerapkan, memelihara, dan memperbaiki SML sudah ditentukan dan disediakan.', 'S'],
        ]],
        '7.2' => ['name' => 'Kompetensi', 'hint' => 'Matriks kompetensi, sertifikat (mis. operator IPAL, pengelola limbah B3), catatan pelatihan, evaluasi efektivitas pelatihan.', 'items' => [
            ['7.2-1', 'Kompetensi yang diperlukan orang yang memengaruhi kinerja lingkungan dan kemampuan memenuhi kewajiban kepatuhan sudah ditentukan.', 'S'],
            ['7.2-2', 'Orang yang bersangkutan kompeten berdasarkan pendidikan, pelatihan, atau pengalaman yang sesuai.', 'S'],
            ['7.2-3', 'Tindakan untuk memperoleh kompetensi dijalankan, efektivitasnya dievaluasi, dan buktinya didokumentasikan.', 'S'],
        ]],
        '7.3' => ['name' => 'Kepedulian', 'hint' => 'Wawancara pekerja di lapangan, materi induksi dan toolbox meeting, poster kebijakan dan aspek signifikan.', 'items' => [
            ['7.3-1', 'Pekerja mengetahui kebijakan lingkungan, aspek lingkungan signifikan serta dampak aktual atau potensial yang terkait pekerjaannya.', 'S'],
            ['7.3-2', 'Pekerja memahami kontribusinya pada efektivitas SML, termasuk perbaikan kinerja lingkungan, dan akibat bila tidak memenuhi persyaratan SML dan kewajiban kepatuhan.', 'S'],
        ]],
        '7.4' => ['name' => 'Komunikasi', 'hint' => 'Matriks komunikasi, bukti komunikasi internal dan eksternal, pelaporan ke regulator, tanggapan pengaduan.', 'items' => [
            ['7.4-1', 'Proses komunikasi internal dan eksternal ditetapkan: apa, kapan, kepada siapa, bagaimana, dan siapa yang berwenang.', 'S'],
            ['7.4-2', 'Komunikasi mempertimbangkan kewajiban kepatuhan, dan informasi yang disampaikan konsisten dengan informasi yang dihasilkan SML dan dapat diandalkan.', 'S'],
            ['7.4-3', 'Organisasi menanggapi komunikasi yang relevan dari pihak berkepentingan, dan menyimpan bukti komunikasi sesuai kebutuhan.', 'S'],
        ]],
        '7.5' => ['name' => 'Informasi terdokumentasi', 'hint' => 'Daftar induk dokumen, revisi terkini di titik pakai, kontrol rekaman, retensi.', 'items' => [
            ['7.5-1', 'SML memuat informasi terdokumentasi yang disyaratkan standar dan yang dianggap perlu oleh organisasi.', 'S'],
            ['7.5-2', 'Pembuatan dan pembaruan dokumen (identifikasi, format, tinjauan, persetujuan) terkendali.', 'S'],
            ['7.5-3', 'Pengendalian dokumen dan rekaman menjamin ketersediaan, perlindungan, distribusi, penyimpanan, retensi, pengendalian perubahan, dan pemusnahan, termasuk dokumen eksternal.', 'S'],
        ]],
    ]],

    'K8' => ['name' => 'Klausul 8 · Operasi', 'subs' => [
        '8.1' => ['name' => 'Perencanaan dan pengendalian operasi', 'hint' => 'SOP dan instruksi kerja, pengelolaan limbah B3 dan non-B3, IPAL dan hasil uji efluen, uji emisi, manifes limbah, kontrak dan evaluasi vendor, pengamatan langsung di lapangan.', 'items' => [
            ['8.1-1', 'Proses yang diperlukan untuk memenuhi persyaratan SML dan menangani risiko, peluang, dan aspek signifikan direncanakan, dikendalikan, dan dijalankan dengan kriteria operasi yang jelas.', 'W'],
            ['8.1-2', 'Perubahan terencana dikendalikan dan akibat perubahan yang tidak direncanakan ditinjau, dengan tindakan untuk mengurangi dampak buruknya.', 'W'],
            ['8.1-3', 'Proses, produk, dan jasa yang disediakan pihak eksternal (termasuk yang dulu disebut alih daya, mis. pengangkut dan pengolah limbah, kontraktor, pemasok) dikendalikan sesuai persyaratan SML dan kewajiban kepatuhan, dengan jangkauan pengawasan sampai ke rantai nilai.', 'S', 'N'],
            ['8.1-4', 'Dengan perspektif daur hidup, persyaratan lingkungan ditetapkan pada pengadaan dan, bila relevan, desain produk atau jasa; informasi lingkungan disampaikan kepada penyedia eksternal, pelanggan, dan pengguna (pengiriman, penggunaan, akhir masa pakai).', 'S'],
            ['8.1-5', 'Informasi terdokumentasi tersedia sejauh diperlukan untuk meyakini proses dijalankan sesuai rencana.', 'S'],
        ]],
        '8.2' => ['name' => 'Kesiapan dan tanggap darurat', 'hint' => 'Rencana tanggap darurat (tumpahan, kebakaran, kebocoran), spill kit, jadwal dan laporan simulasi, daftar tim darurat.', 'items' => [
            ['8.2-1', 'Proses merespons situasi darurat potensial yang teridentifikasi sudah ditetapkan, dan tindakan untuk mencegah atau mengurangi dampak lingkungannya direncanakan.', 'S'],
            ['8.2-2', 'Respons dilakukan, diuji berkala bila praktis, dan proses serta rencana ditinjau setelah simulasi atau kejadian nyata.', 'S'],
            ['8.2-3', 'Informasi dan pelatihan tanggap darurat diberikan kepada pihak yang relevan, termasuk kontraktor dan masyarakat sekitar bila perlu.', 'S'],
        ]],
    ]],

    'K9' => ['name' => 'Klausul 9 · Evaluasi Kinerja', 'subs' => [
        '9.1.1' => ['name' => 'Pemantauan, pengukuran, analisis, dan evaluasi: umum', 'hint' => 'Rencana pemantauan, data konsumsi energi dan air, timbulan limbah, hasil uji efluen dan emisi, sertifikat kalibrasi alat ukur.', 'items' => [
            ['9.1.1-1', 'Apa yang dipantau dan diukur (termasuk karakteristik operasi yang memengaruhi aspek signifikan) ditetapkan beserta metode, kriteria, indikator, dan waktunya.', 'W'],
            ['9.1.1-2', 'Alat pemantauan dan pengukuran dikalibrasi atau diverifikasi, hasilnya dianalisis, dan kinerja lingkungan serta efektivitas SML dievaluasi dan dikomunikasikan; buktinya didokumentasikan.', 'W'],
        ]],
        '9.1.2' => ['name' => 'Evaluasi pemenuhan', 'hint' => 'Laporan evaluasi kepatuhan hukum, hasil pelaporan berkala ke regulator (mis. RKL-RPL, SIMPEL), tindak lanjut hasil evaluasi.', 'items' => [
            ['9.1.2-1', 'Ada proses mengevaluasi pemenuhan kewajiban kepatuhan dengan frekuensi yang ditetapkan.', 'S'],
            ['9.1.2-2', 'Tindakan diambil bila ada ketidakpatuhan.', 'S'],
            ['9.1.2-3', 'Pengetahuan dan pemahaman tentang status pemenuhan dipelihara, dan hasil evaluasinya didokumentasikan.', 'S'],
        ]],
        '9.2' => ['name' => 'Audit internal', 'hint' => 'Program audit tahunan yang terdokumentasi, rencana audit yang memuat tujuan, kriteria, dan lingkup, laporan audit, kompetensi auditor, daftar temuan dan tindak lanjutnya.', 'items' => [
            ['9.2-1', 'Audit internal dilakukan pada interval terencana untuk memastikan SML memenuhi persyaratan organisasi dan standar, serta diterapkan dan dipelihara secara efektif.', 'W'],
            ['9.2-2', 'Program audit (frekuensi, metode, tanggung jawab, persyaratan perencanaan, pelaporan) direncanakan dan didokumentasikan dengan mempertimbangkan kepentingan lingkungan proses, perubahan, dan hasil audit sebelumnya.', 'W', 'N'],
            ['9.2-3', 'Kriteria dan lingkup tiap audit ditetapkan, dan auditor dipilih secara objektif serta tidak mengaudit pekerjaannya sendiri.', 'W'],
            ['9.2-4', 'Hasil audit dilaporkan kepada manajemen terkait, koreksi dan tindakan korektif dijalankan tanpa penundaan tidak semestinya, dan bukti pelaksanaan tersimpan.', 'W'],
            ['9.2-5', 'Setiap audit internal memiliki tujuan (objectives) yang jelas, selain kriteria dan lingkup.', 'W', 'N'],
        ]],
        '9.3' => ['name' => 'Tinjauan manajemen', 'hint' => 'Notulen dan bahan tinjauan manajemen, daftar hadir manajemen puncak, daftar keputusan dan tindak lanjut. Edisi 2026 memerinci umum, masukan (9.3.2), dan hasil (9.3.3); periksa daftar masukan pada standar resmi.', 'items' => [
            ['9.3-1', 'Manajemen puncak meninjau SML pada interval terencana untuk memastikan kesesuaian, kecukupan, dan efektivitasnya.', 'W'],
            ['9.3-2', 'Masukan tinjauan memuat status tindak lanjut tinjauan sebelumnya, perubahan isu, pihak berkepentingan, kewajiban kepatuhan, aspek signifikan, risiko dan peluang, serta sejauh mana sasaran tercapai.', 'W', 'N'],
            ['9.3-3', 'Masukan tinjauan juga memuat informasi kinerja lingkungan: ketidaksesuaian dan tindakan korektif, hasil pemantauan, pemenuhan kewajiban kepatuhan, hasil audit, kecukupan sumber daya, serta komunikasi pihak berkepentingan termasuk pengaduan.', 'W'],
            ['9.3-4', 'Hasil tinjauan (kesimpulan kesesuaian, kecukupan, dan efektivitas, peluang perbaikan, kebutuhan perubahan SML dan sumber daya, serta tindakan bila sasaran belum tercapai) didokumentasikan dan ditindaklanjuti.', 'W', 'N'],
        ]],
    ]],

    'K10' => ['name' => 'Klausul 10 · Perbaikan', 'subs' => [
        '10.1' => ['name' => 'Perbaikan berkelanjutan (gabungan 10.1 dan 10.3 edisi 2015)', 'hint' => 'Daftar peluang perbaikan dan tindak lanjutnya, tren kinerja lingkungan, hasil tinjauan manajemen.', 'items' => [
            ['10.1-1', 'Peluang perbaikan sudah ditentukan dan tindakan yang diperlukan diterapkan untuk mencapai hasil yang diharapkan dari SML.', 'S', 'N'],
            ['10.1-2', 'Organisasi terus meningkatkan kesesuaian, kecukupan, dan efektivitas SML untuk meningkatkan kinerja lingkungan.', 'W', 'N'],
        ]],
        '10.2' => ['name' => 'Ketidaksesuaian dan tindakan korektif', 'hint' => 'Laporan ketidaksesuaian dan insiden lingkungan, analisis akar penyebab (RCA), CAPA, verifikasi efektivitas.', 'items' => [
            ['10.2-1', 'Bila terjadi ketidaksesuaian, organisasi bereaksi, mengendalikan dan mengoreksinya, serta menangani konsekuensinya termasuk mitigasi dampak lingkungan.', 'W'],
            ['10.2-2', 'Perlunya tindakan untuk menghilangkan penyebab dievaluasi dengan meninjau ketidaksesuaian, menentukan penyebabnya, dan menelaah apakah yang serupa pernah atau berpotensi terjadi.', 'W'],
            ['10.2-3', 'Tindakan yang diperlukan diterapkan, efektivitasnya ditinjau, risiko dan peluang diperbarui, dan SML diubah bila perlu.', 'W'],
            ['10.2-4', 'Informasi terdokumentasi membuktikan sifat ketidaksesuaian, tindakan yang diambil, dan hasil tindakan korektif.', 'W'],
        ]],
    ]],
];
