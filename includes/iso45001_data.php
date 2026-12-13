<?php
/**
 * Data butir checklist Audit Surveillance ISO 45001:2018.
 *   - Bagian A  : butir khusus surveillance (tindak lanjut audit sebelumnya, perubahan, penggunaan tanda sertifikasi, pengaduan, kinerja).
 *   - Klausul 4-10 : pertanyaan audit per klausul, disusun ulang dengan kalimat sendiri (bukan salinan teks standar).
 * Nomor butir = nomor klausul + urutan (mis. 5.4-2), bukan sub-klausul resmi standar.
 *
 * Penanda ketiga tiap butir:
 *   'W' = wajib diaudit pada setiap kunjungan surveillance (ISO/IEC 17021-1 klausul 9.6.2.2: audit internal dan tinjauan manajemen,
 *         tindak lanjut temuan sebelumnya, penanganan pengaduan, efektivitas terhadap sasaran, kemajuan perbaikan berkelanjutan,
 *         kendali operasional, tinjauan perubahan, penggunaan tanda sertifikasi). Butir W tidak boleh dinyatakan "Tidak Diaudit".
 *   'S' = boleh diambil sampel; lembaga sertifikasi dapat membagi cakupannya ke beberapa kunjungan dalam satu siklus 3 tahun.
 * Struktur: [id bagian => ['name' => ..., 'subs' => [id sub => ['name' => ..., 'hint' => bukti lazim, 'items' => [[no, pertanyaan, W|S], ...]]]]]
 * Ubah hanya bila standar atau kebijakan lembaga sertifikasi berubah.
 */
return [
    'A' => ['name' => 'Kesinambungan & Tindak Lanjut Surveillance', 'subs' => [
        'A.1' => ['name' => 'Tindak lanjut temuan audit sebelumnya', 'hint' => 'Laporan audit terakhir, formulir CAPA, bukti verifikasi efektivitas.', 'items' => [
            ['A.1-1', 'Semua ketidaksesuaian (Mayor dan Minor) dari audit sebelumnya sudah dikoreksi, penyebabnya dianalisis, dan tindakan korektifnya terbukti efektif.', 'W'],
            ['A.1-2', 'Observasi / peluang perbaikan dari audit sebelumnya sudah dievaluasi dan ditanggapi (dilaksanakan, atau ditolak dengan alasan tertulis).', 'W'],
            ['A.1-3', 'Permintaan lain dari lembaga sertifikasi pada audit sebelumnya (mis. bukti susulan) sudah dipenuhi.', 'W'],
        ]],
        'A.2' => ['name' => 'Perubahan sejak audit terakhir', 'hint' => 'Catatan MOC, struktur organisasi baru, daftar proyek / lokasi, surat pemberitahuan ke lembaga sertifikasi.', 'items' => [
            ['A.2-1', 'Perubahan organisasi, proses, lokasi, jumlah pekerja, kontraktor utama, atau peraturan sudah dinilai dampaknya pada SMK3 dan pada lingkup sertifikasi; perubahan material sudah diberitahukan ke lembaga sertifikasi.', 'W'],
            ['A.2-2', 'Lingkup dan batas sertifikasi pada dokumen dan sertifikat masih sesuai dengan kegiatan yang benar-benar dijalankan.', 'W'],
        ]],
        'A.3' => ['name' => 'Penggunaan sertifikat dan tanda sertifikasi', 'hint' => 'Contoh kop surat, situs web, spanduk, kemasan, dan materi promosi yang memuat logo atau pernyataan sertifikasi.', 'items' => [
            ['A.3-1', 'Logo dan pernyataan sertifikasi dipakai sesuai aturan lembaga sertifikasi: tidak menyesatkan, lingkupnya benar, dan tidak ditempel pada produk atau kemasannya.', 'W'],
        ]],
        'A.4' => ['name' => 'Pengaduan, insiden serius, dan penegakan hukum', 'hint' => 'Register pengaduan, laporan insiden, surat dari regulator, bukti pelaporan ke instansi.', 'items' => [
            ['A.4-1', 'Pengaduan terkait K3 dari pekerja, kontraktor, masyarakat, atau regulator dicatat, ditangani, dan hasilnya didokumentasikan.', 'W'],
            ['A.4-2', 'Insiden serius, pelanggaran peraturan, atau tindakan penegakan hukum sejak audit terakhir sudah dicatat dan diberitahukan sebagaimana diminta lembaga sertifikasi dan peraturan yang berlaku.', 'W'],
        ]],
        'A.5' => ['name' => 'Kinerja dan perbaikan berkelanjutan', 'hint' => 'Data sasaran K3 dan capaiannya, program kerja, hasil observasi lapangan di lokasi sampel.', 'items' => [
            ['A.5-1', 'SMK3 terbukti efektif membantu mencapai sasaran K3, dan kemajuan kegiatan perbaikan berkelanjutan yang direncanakan dapat ditunjukkan.', 'W'],
            ['A.5-2', 'Pengendalian operasional tetap berjalan efektif di lokasi atau proyek yang dijadikan sampel (diamati langsung di lapangan).', 'W'],
        ]],
    ]],

    'K4' => ['name' => 'Klausul 4 · Konteks Organisasi', 'subs' => [
        '4.1' => ['name' => 'Memahami organisasi dan konteksnya', 'hint' => 'Analisis isu internal dan eksternal (mis. SWOT / PESTEL), notulen peninjauan isu.', 'items' => [
            ['4.1-1', 'Isu internal dan eksternal yang berpengaruh pada tujuan dan hasil SMK3 sudah ditentukan.', 'S'],
            ['4.1-2', 'Isu tersebut ditinjau dan diperbarui secara berkala atau saat terjadi perubahan.', 'S'],
        ]],
        '4.2' => ['name' => 'Kebutuhan dan harapan pekerja serta pihak berkepentingan', 'hint' => 'Daftar pihak berkepentingan, matriks kebutuhan dan harapan, hubungannya dengan persyaratan hukum.', 'items' => [
            ['4.2-1', 'Pihak berkepentingan yang relevan (pekerja, kontraktor, regulator, pelanggan, dan lainnya) sudah ditentukan beserta kebutuhan dan harapannya.', 'S'],
            ['4.2-2', 'Kebutuhan dan harapan yang menjadi persyaratan hukum atau persyaratan lain sudah ditetapkan.', 'S'],
        ]],
        '4.3' => ['name' => 'Lingkup SMK3', 'hint' => 'Dokumen lingkup, daftar lokasi dan kegiatan, kesesuaian dengan sertifikat.', 'items' => [
            ['4.3-1', 'Batas dan penerapan SMK3 ditetapkan dengan mempertimbangkan isu (4.1), persyaratan (4.2), dan kegiatan terkait pekerjaan.', 'S'],
            ['4.3-2', 'Lingkup mencakup kegiatan, produk, dan jasa yang dapat memengaruhi kinerja K3, serta tersedia sebagai informasi terdokumentasi.', 'S'],
        ]],
        '4.4' => ['name' => 'Sistem manajemen K3', 'hint' => 'Peta proses, manual SMK3, interaksi antarproses.', 'items' => [
            ['4.4-1', 'SMK3 beserta proses yang diperlukan dan interaksinya sudah ditetapkan, dijalankan, dipelihara, dan terus ditingkatkan.', 'S'],
        ]],
    ]],

    'K5' => ['name' => 'Klausul 5 · Kepemimpinan dan Partisipasi Pekerja', 'subs' => [
        '5.1' => ['name' => 'Kepemimpinan dan komitmen', 'hint' => 'Wawancara manajemen puncak, notulen rapat, alokasi anggaran K3, bukti turun ke lapangan.', 'items' => [
            ['5.1-1', 'Manajemen puncak menunjukkan akuntabilitas atas pencegahan cedera dan gangguan kesehatan serta penyediaan tempat kerja yang aman dan sehat.', 'S'],
            ['5.1-2', 'Kebijakan dan sasaran K3 ditetapkan dan selaras dengan arah strategis organisasi.', 'S'],
            ['5.1-3', 'SMK3 terintegrasi dalam proses bisnis dan sumber dayanya tersedia.', 'S'],
            ['5.1-4', 'Manajemen puncak mengomunikasikan pentingnya SMK3 yang efektif, mengarahkan dan mendukung orang berkontribusi, serta mendukung peran manajemen lain.', 'S'],
            ['5.1-5', 'Budaya K3 dikembangkan, dan pekerja dilindungi dari tindakan balasan ketika melaporkan insiden, bahaya, risiko, atau peluang.', 'S'],
            ['5.1-6', 'Proses konsultasi dan partisipasi pekerja berjalan, termasuk dukungan pada pembentukan dan kerja komite K3 (P2K3).', 'S'],
        ]],
        '5.2' => ['name' => 'Kebijakan K3', 'hint' => 'Dokumen kebijakan bertanggal dan bertanda tangan, bukti sosialisasi, papan pengumuman, situs web.', 'items' => [
            ['5.2-1', 'Kebijakan K3 tersedia sebagai informasi terdokumentasi, sesuai dengan tujuan dan konteks organisasi, serta menjadi kerangka penetapan sasaran.', 'S'],
            ['5.2-2', 'Kebijakan memuat komitmen menyediakan kondisi kerja aman dan sehat, menghilangkan bahaya dan mengurangi risiko, memenuhi persyaratan hukum dan lain, perbaikan berkelanjutan, serta konsultasi dan partisipasi pekerja.', 'S'],
            ['5.2-3', 'Kebijakan dikomunikasikan di dalam organisasi dan tersedia bagi pihak berkepentingan.', 'S'],
        ]],
        '5.3' => ['name' => 'Peran, tanggung jawab, dan wewenang', 'hint' => 'Struktur organisasi, uraian jabatan, surat penunjukan, wawancara pekerja.', 'items' => [
            ['5.3-1', 'Tanggung jawab dan wewenang untuk peran yang relevan dengan K3 ditetapkan, dikomunikasikan, dan didokumentasikan di semua tingkat.', 'S'],
            ['5.3-2', 'Pekerja di semua tingkat memahami dan menjalankan tanggung jawab K3 yang menjadi kendalinya.', 'S'],
            ['5.3-3', 'Ada penanggung jawab yang berwenang melaporkan kinerja SMK3 kepada manajemen puncak.', 'S'],
        ]],
        '5.4' => ['name' => 'Konsultasi dan partisipasi pekerja', 'hint' => 'Notulen P2K3, daftar hadir, kotak saran, catatan keterlibatan pekerja pada HIRA dan investigasi insiden.', 'items' => [
            ['5.4-1', 'Ada proses konsultasi dan partisipasi pekerja di semua tingkat dan fungsi, termasuk pekerja non-manajerial, dalam pengembangan, perencanaan, penerapan, evaluasi, dan tindakan perbaikan SMK3.', 'S'],
            ['5.4-2', 'Pekerja diberi waktu, sarana, pelatihan, serta informasi yang jelas, tepat waktu, dan mudah dipahami untuk berpartisipasi.', 'S'],
            ['5.4-3', 'Hambatan partisipasi (mis. bahasa, takut sanksi, jadwal shift) sudah diidentifikasi dan dikurangi.', 'S'],
            ['5.4-4', 'Pekerja non-manajerial dikonsultasikan pada: penentuan kebutuhan pihak berkepentingan, kebijakan, peran, persyaratan hukum, sasaran, pengendalian kontraktor dan pengadaan, apa yang dipantau, program audit, dan perbaikan berkelanjutan.', 'S'],
            ['5.4-5', 'Pekerja non-manajerial berpartisipasi dalam identifikasi bahaya, penilaian risiko dan peluang, penetapan pengendalian, kebutuhan kompetensi dan pelatihan, pemantauan, serta investigasi insiden dan tindakan korektif.', 'S'],
            ['5.4-6', 'Pekerja kontraktor dan pihak luar yang terdampak dilibatkan sesuai ketentuan organisasi.', 'S'],
        ]],
    ]],

    'K6' => ['name' => 'Klausul 6 · Perencanaan', 'subs' => [
        '6.1.1' => ['name' => 'Tindakan menangani risiko dan peluang: umum', 'hint' => 'Register risiko dan peluang, rencana tindak, hubungannya dengan isu 4.1 dan 4.2.', 'items' => [
            ['6.1.1-1', 'Risiko dan peluang yang terkait isu (4.1), kebutuhan pihak berkepentingan (4.2), dan lingkup SMK3 (4.3) sudah ditentukan.', 'S'],
            ['6.1.1-2', 'Tindakan untuk menangani risiko dan peluang, termasuk kesiapan darurat, direncanakan, diintegrasikan ke proses SMK3, dan efektivitasnya dievaluasi.', 'S'],
        ]],
        '6.1.2' => ['name' => 'Identifikasi bahaya serta penilaian risiko dan peluang', 'hint' => 'HIRA / JSA, metodologi penilaian, matriks risiko, bukti keterlibatan pekerja, pembaruan setelah insiden atau perubahan.', 'items' => [
            ['6.1.2-1', 'Identifikasi bahaya berlangsung proaktif dan berkelanjutan, mencakup pengorganisasian kerja, kegiatan rutin dan non-rutin, insiden lalu, keadaan darurat, kontraktor dan tamu, perubahan, serta pengetahuan baru.', 'S'],
            ['6.1.2-2', 'Risiko K3 dinilai dengan metodologi yang ditetapkan dengan memperhitungkan efektivitas pengendalian yang sudah ada; risiko lain terhadap SMK3 juga dinilai.', 'S'],
            ['6.1.2-3', 'Peluang K3 (meningkatkan kinerja K3, menyesuaikan pekerjaan dengan pekerja) dan peluang lain bagi SMK3 sudah dinilai.', 'S'],
            ['6.1.2-4', 'Metodologi dan kriteria penilaian risiko dan peluang didokumentasikan, dijaga, dan dipakai konsisten.', 'S'],
        ]],
        '6.1.3' => ['name' => 'Penentuan persyaratan hukum dan persyaratan lain', 'hint' => 'Register peraturan, evaluasi pembaruan, daftar persyaratan pelanggan dan kontraktual.', 'items' => [
            ['6.1.3-1', 'Ada proses menentukan dan mengakses persyaratan hukum dan persyaratan lain yang terbaru dan berlaku bagi bahaya, risiko K3, dan SMK3.', 'S'],
            ['6.1.3-2', 'Cara persyaratan itu berlaku bagi organisasi dan apa yang perlu dikomunikasikan sudah ditentukan, dan informasinya dijaga serta diperbarui.', 'S'],
        ]],
        '6.1.4' => ['name' => 'Perencanaan tindakan', 'hint' => 'Program K3, rencana pengendalian risiko, rencana tanggap darurat.', 'items' => [
            ['6.1.4-1', 'Tindakan untuk risiko dan peluang, persyaratan hukum, dan kesiapan tanggap darurat direncanakan dengan memperhatikan hierarki pengendalian dan hasil bagian SMK3 lain.', 'S'],
            ['6.1.4-2', 'Opsi teknologi, keuangan, dan operasional serta pandangan pihak berkepentingan dipertimbangkan, dan tindakan diintegrasikan ke proses bisnis.', 'S'],
        ]],
        '6.2' => ['name' => 'Sasaran K3 dan perencanaan pencapaiannya', 'hint' => 'Daftar sasaran, program pencapaian, laporan capaian bulanan atau triwulanan, notulen pemantauan.', 'items' => [
            ['6.2-1', 'Sasaran K3 ditetapkan pada fungsi dan tingkat yang relevan, konsisten dengan kebijakan, terukur atau dapat dievaluasi, dan memperhitungkan persyaratan, hasil penilaian risiko, serta konsultasi pekerja.', 'W'],
            ['6.2-2', 'Sasaran dipantau, dikomunikasikan, dan diperbarui bila perlu.', 'W'],
            ['6.2-3', 'Rencana pencapaian sasaran menetapkan apa yang dikerjakan, sumber daya, penanggung jawab, jadwal, dan cara mengevaluasi hasil (indikator), serta diintegrasikan ke proses bisnis.', 'W'],
        ]],
    ]],

    'K7' => ['name' => 'Klausul 7 · Dukungan', 'subs' => [
        '7.1' => ['name' => 'Sumber daya', 'hint' => 'Anggaran K3, struktur tim HSE, fasilitas, peralatan keselamatan.', 'items' => [
            ['7.1-1', 'Sumber daya (SDM, infrastruktur, keuangan, teknologi) untuk menetapkan, menerapkan, memelihara, dan memperbaiki SMK3 sudah ditentukan dan disediakan.', 'S'],
        ]],
        '7.2' => ['name' => 'Kompetensi', 'hint' => 'Matriks kompetensi, sertifikat (Ahli K3, operator, juru las, dst.), catatan pelatihan, evaluasi efektivitas pelatihan.', 'items' => [
            ['7.2-1', 'Kompetensi yang diperlukan pekerja yang memengaruhi kinerja K3, termasuk kemampuan mengenali bahaya, sudah ditentukan.', 'S'],
            ['7.2-2', 'Pekerja kompeten berdasarkan pendidikan, pelatihan, atau pengalaman yang sesuai.', 'S'],
            ['7.2-3', 'Tindakan untuk memperoleh dan memelihara kompetensi dijalankan, efektivitasnya dievaluasi, dan buktinya didokumentasikan.', 'S'],
        ]],
        '7.3' => ['name' => 'Kepedulian', 'hint' => 'Wawancara pekerja di lapangan, materi induksi dan toolbox meeting, bukti kewenangan menghentikan pekerjaan.', 'items' => [
            ['7.3-1', 'Pekerja mengetahui kebijakan dan sasaran K3, kontribusinya pada efektivitas SMK3, dan akibat bila tidak memenuhi persyaratan SMK3.', 'S'],
            ['7.3-2', 'Pekerja mengetahui insiden dan hasil investigasi yang relevan bagi mereka, bahaya dan risiko di pekerjaannya, serta tindakan yang sudah ditetapkan.', 'S'],
            ['7.3-3', 'Pekerja mampu menarik diri dari situasi yang dinilai berbahaya serius dan segera, dan terlindungi dari akibat yang tidak semestinya.', 'S'],
        ]],
        '7.4' => ['name' => 'Komunikasi', 'hint' => 'Matriks komunikasi, bukti komunikasi internal dan eksternal, pelaporan ke regulator.', 'items' => [
            ['7.4-1', 'Proses komunikasi internal dan eksternal ditetapkan: apa, kapan, kepada siapa, bagaimana, dan siapa yang berwenang.', 'S'],
            ['7.4-2', 'Komunikasi internal antar tingkat dan fungsi memungkinkan pekerja berkontribusi pada perbaikan berkelanjutan, dengan memperhatikan keberagaman (bahasa, budaya, literasi, disabilitas).', 'S'],
            ['7.4-3', 'Komunikasi eksternal sesuai proses yang ditetapkan dan persyaratan hukum; informasi yang disampaikan konsisten dengan informasi dalam SMK3.', 'S'],
        ]],
        '7.5' => ['name' => 'Informasi terdokumentasi', 'hint' => 'Daftar induk dokumen, revisi terkini di titik pakai, kontrol rekaman, retensi.', 'items' => [
            ['7.5-1', 'SMK3 memuat informasi terdokumentasi yang disyaratkan standar dan yang dianggap perlu oleh organisasi.', 'S'],
            ['7.5-2', 'Pembuatan dan pembaruan dokumen (identifikasi, format, tinjauan, persetujuan) terkendali.', 'S'],
            ['7.5-3', 'Pengendalian dokumen dan rekaman menjamin ketersediaan, perlindungan, distribusi, penyimpanan, retensi, pengendalian perubahan, dan pemusnahan, termasuk dokumen eksternal.', 'S'],
        ]],
    ]],

    'K8' => ['name' => 'Klausul 8 · Operasi', 'subs' => [
        '8.1.1' => ['name' => 'Perencanaan dan pengendalian operasi: umum', 'hint' => 'SOP, instruksi kerja, izin kerja (PTW), JSA, pengamatan langsung di lokasi sampel.', 'items' => [
            ['8.1.1-1', 'Proses yang diperlukan untuk memenuhi persyaratan SMK3 direncanakan, diterapkan, dikendalikan, dan dipelihara dengan kriteria operasi yang jelas.', 'W'],
        ]],
        '8.1.2' => ['name' => 'Menghilangkan bahaya dan mengurangi risiko K3', 'hint' => 'Hasil HIRA, daftar pengendalian per bahaya, inspeksi area dan APD, pengamatan pekerjaan berisiko tinggi.', 'items' => [
            ['8.1.2-1', 'Pengendalian ditetapkan menurut hierarki: eliminasi, substitusi, rekayasa teknik dan pengorganisasian kerja, administratif dan pelatihan, lalu APD.', 'W'],
            ['8.1.2-2', 'Pengendalian yang terpasang di lapangan sesuai dengan hasil penilaian risiko dan terbukti berjalan.', 'W'],
        ]],
        '8.1.3' => ['name' => 'Manajemen perubahan', 'hint' => 'Formulir MOC, penilaian risiko sebelum perubahan, PSSR, tinjauan akibat tak terduga.', 'items' => [
            ['8.1.3-1', 'Perubahan terencana dan sementara (produk, jasa, proses, lokasi, peralatan, pekerja, peraturan, teknologi) dikendalikan dan risiko K3-nya dinilai sebelum diterapkan.', 'W'],
            ['8.1.3-2', 'Akibat perubahan yang tidak direncanakan ditinjau, dan tindakan untuk mengurangi dampak buruknya dijalankan.', 'W'],
        ]],
        '8.1.4' => ['name' => 'Pengadaan', 'hint' => 'Prakualifikasi kontraktor (CSMS), kontrak dengan klausul K3, evaluasi kinerja kontraktor, spesifikasi pembelian.', 'items' => [
            ['8.1.4-1', 'Pengadaan produk, bahan, peralatan, dan jasa dikendalikan agar sesuai SMK3, dan bahaya serta risikonya dikenali sebelum dipakai.', 'S'],
            ['8.1.4-2', 'Koordinasi dengan kontraktor mengidentifikasi dan mengendalikan bahaya dari dan terhadap kegiatan kontraktor, termasuk bagi pekerja kontraktor dan pihak lain.', 'S'],
            ['8.1.4-3', 'Fungsi dan proses yang dialihdayakan dikendalikan dan sesuai persyaratan hukum serta SMK3.', 'S'],
        ]],
        '8.2' => ['name' => 'Kesiapan dan tanggap darurat', 'hint' => 'Rencana tanggap darurat, jadwal dan laporan simulasi, alat pemadam, P3K, daftar tim darurat.', 'items' => [
            ['8.2-1', 'Proses dan rencana tanggap darurat dibuat berdasarkan situasi darurat yang mungkin terjadi, termasuk pertolongan pertama dan evakuasi.', 'S'],
            ['8.2-2', 'Peralatan dan personel tanggap darurat tersedia dan terlatih, simulasi dilakukan berkala, dan rencana diperbarui setelah simulasi atau kejadian nyata.', 'S'],
            ['8.2-3', 'Informasi darurat dikomunikasikan kepada pekerja, kontraktor, tamu, otoritas, dan masyarakat sekitar sesuai kebutuhan.', 'S'],
        ]],
    ]],

    'K9' => ['name' => 'Klausul 9 · Evaluasi Kinerja', 'subs' => [
        '9.1.1' => ['name' => 'Pemantauan, pengukuran, analisis, dan evaluasi: umum', 'hint' => 'Rencana pemantauan, data LTIFR / TRIR, hasil inspeksi, sertifikat kalibrasi alat ukur.', 'items' => [
            ['9.1.1-1', 'Apa yang dipantau dan diukur (pemenuhan persyaratan hukum, kegiatan terkait bahaya dan risiko, kemajuan sasaran, efektivitas pengendalian) sudah ditetapkan beserta metode, kriteria, dan waktunya.', 'W'],
            ['9.1.1-2', 'Alat pemantauan dan pengukuran dikalibrasi atau diverifikasi, hasilnya dianalisis, dan kinerja K3 serta efektivitas SMK3 dievaluasi; buktinya didokumentasikan.', 'W'],
        ]],
        '9.1.2' => ['name' => 'Evaluasi pemenuhan', 'hint' => 'Laporan evaluasi kepatuhan hukum, tindak lanjut hasil evaluasi.', 'items' => [
            ['9.1.2-1', 'Ada proses mengevaluasi pemenuhan persyaratan hukum dan persyaratan lain dengan frekuensi yang ditetapkan, dan tindakan diambil bila perlu.', 'S'],
            ['9.1.2-2', 'Pengetahuan dan pemahaman tentang status pemenuhan dipelihara, dan hasil evaluasinya didokumentasikan.', 'S'],
        ]],
        '9.2' => ['name' => 'Audit internal', 'hint' => 'Program audit tahunan, rencana dan laporan audit, kompetensi auditor, daftar temuan dan tindak lanjutnya.', 'items' => [
            ['9.2-1', 'Audit internal dilakukan pada interval terencana untuk memastikan SMK3 memenuhi persyaratan organisasi dan standar, serta diterapkan dan dipelihara secara efektif.', 'W'],
            ['9.2-2', 'Program audit (frekuensi, metode, tanggung jawab, konsultasi, persyaratan perencanaan, pelaporan) direncanakan dengan mempertimbangkan pentingnya proses, perubahan, dan hasil audit sebelumnya.', 'W'],
            ['9.2-3', 'Kriteria dan lingkup tiap audit ditetapkan, dan auditor dipilih secara objektif serta tidak mengaudit pekerjaannya sendiri.', 'W'],
            ['9.2-4', 'Hasil audit dilaporkan kepada manajemen terkait, termasuk pekerja dan wakilnya; koreksi dan tindakan korektif dijalankan tanpa penundaan tidak semestinya; bukti pelaksanaan tersimpan.', 'W'],
        ]],
        '9.3' => ['name' => 'Tinjauan manajemen', 'hint' => 'Notulen dan bahan tinjauan manajemen, daftar hadir manajemen puncak, daftar keputusan dan tindak lanjut.', 'items' => [
            ['9.3-1', 'Manajemen puncak meninjau SMK3 pada interval terencana untuk memastikan kesesuaian, kecukupan, dan efektivitasnya.', 'W'],
            ['9.3-2', 'Masukan tinjauan memuat status tindak lanjut tinjauan sebelumnya, perubahan isu dan pihak berkepentingan, serta sejauh mana kebijakan dan sasaran tercapai.', 'W'],
            ['9.3-3', 'Masukan tinjauan juga memuat informasi kinerja K3: insiden, ketidaksesuaian dan tindakan korektif, hasil pemantauan, pemenuhan hukum, hasil audit, konsultasi dan partisipasi pekerja, risiko dan peluang, kecukupan sumber daya, serta komunikasi pihak berkepentingan.', 'W'],
            ['9.3-4', 'Keluaran tinjauan memuat kesimpulan kesesuaian, kecukupan, dan efektivitas, peluang perbaikan, kebutuhan perubahan SMK3 dan sumber daya, serta tindakan bila sasaran belum tercapai; hasilnya dikomunikasikan kepada pekerja dan wakilnya dan didokumentasikan.', 'W'],
        ]],
    ]],

    'K10' => ['name' => 'Klausul 10 · Perbaikan', 'subs' => [
        '10.1' => ['name' => 'Umum', 'hint' => 'Daftar peluang perbaikan dan tindak lanjutnya.', 'items' => [
            ['10.1-1', 'Peluang perbaikan sudah ditentukan dan tindakan yang diperlukan diterapkan untuk mencapai hasil yang diharapkan dari SMK3.', 'S'],
        ]],
        '10.2' => ['name' => 'Insiden, ketidaksesuaian, dan tindakan korektif', 'hint' => 'Laporan insiden dan near miss, investigasi dan analisis akar penyebab (RCA), CAPA, verifikasi efektivitas, pelaporan ke Disnaker dan BPJS Ketenagakerjaan.', 'items' => [
            ['10.2-1', 'Ada proses melaporkan, menyelidiki, dan menindaklanjuti insiden dan ketidaksesuaian secara tepat waktu.', 'W'],
            ['10.2-2', 'Respons terhadap insiden atau ketidaksesuaian mencakup reaksi segera, pengendalian dan koreksi, serta penanganan akibatnya.', 'W'],
            ['10.2-3', 'Investigasi insiden melibatkan pekerja dan pihak terkait, menentukan akar penyebab, dan menelaah apakah kejadian serupa pernah atau berpotensi terjadi.', 'W'],
            ['10.2-4', 'Penilaian risiko ditinjau ulang bila perlu; tindakan korektif ditetapkan menurut hierarki pengendalian dan manajemen perubahan, efektivitasnya ditinjau, dan SMK3 diubah bila diperlukan.', 'W'],
            ['10.2-5', 'Informasi terdokumentasi membuktikan sifat insiden atau ketidaksesuaian, tindakan yang diambil, hasilnya, dan efektivitasnya; hasilnya dikomunikasikan ke pekerja, wakilnya, dan pihak berkepentingan.', 'W'],
        ]],
        '10.3' => ['name' => 'Perbaikan berkelanjutan', 'hint' => 'Tren kinerja K3, program perbaikan, inisiatif budaya K3, bukti partisipasi pekerja.', 'items' => [
            ['10.3-1', 'Organisasi terus meningkatkan kesesuaian, kecukupan, dan efektivitas SMK3 untuk meningkatkan kinerja K3.', 'W'],
            ['10.3-2', 'Budaya K3 yang mendukung SMK3 ditingkatkan, pekerja didorong ikut dalam tindakan perbaikan, hasil perbaikan dikomunikasikan, dan buktinya terdokumentasi.', 'S'],
        ]],
    ]],
];
