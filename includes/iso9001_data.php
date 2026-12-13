<?php
/**
 * Data butir checklist Audit ISO 9001:2026 (Sistem Manajemen Mutu), edisi keenam yang terbit 16 September 2026.
 *   - Bagian A     : kesinambungan, tindak lanjut, dan transisi dari ISO 9001:2015.
 *   - Klausul 4-10 : pertanyaan audit per klausul, disusun ulang dengan kalimat sendiri (bukan salinan teks standar).
 * Nomor butir = nomor klausul + urutan (mis. 6.1.3-2), bukan sub-klausul resmi standar.
 *
 * CATATAN SUMBER: teks resmi ISO 9001:2026 berbayar. Butir bertanda N disusun dari ringkasan perubahan yang dipublikasikan
 * (budaya mutu dan perilaku etis 5.1.1 / 7.3, kebijakan mutu selaras strategi 5.2, risiko dan peluang dipisah 6.1.1 sampai 6.1.3,
 * perubahan terencana 6.3, komunikasi pelanggan 8.2.1, analisis 9.1.3, tinjauan manajemen 9.3, klausul 10 tanpa 10.3, perubahan iklim 4.1,
 * pihak berkepentingan 4.2). Butir tanpa N mengikuti struktur ISO 9001:2015 yang tidak berubah. Cocokkan nomor dan redaksi dengan
 * salinan standar resmi yang dimiliki organisasi sebelum dipakai sebagai kriteria audit.
 *
 * Penanda ketiga: 'W' = wajib setiap kunjungan surveillance (ISO/IEC 17021-1 9.6.2.2), 'S' = boleh disampel.
 * Penanda keempat (opsional): 'N' = baru atau berubah dibanding ISO 9001:2015 (fokus audit transisi).
 * Struktur: [id bagian => ['name' => ..., 'subs' => [id sub => ['name' => ..., 'hint' => bukti lazim, 'items' => [[no, pertanyaan, W|S, N?], ...]]]]]
 */
return [
    'A' => ['name' => 'Kesinambungan, Tindak Lanjut & Transisi', 'subs' => [
        'A.1' => ['name' => 'Tindak lanjut temuan audit sebelumnya', 'hint' => 'Laporan audit terakhir, formulir CAPA / NCR, bukti verifikasi efektivitas.', 'items' => [
            ['A.1-1', 'Semua ketidaksesuaian (Mayor dan Minor) dari audit sebelumnya sudah dikoreksi, penyebabnya dianalisis, dan tindakan korektifnya terbukti efektif.', 'W'],
            ['A.1-2', 'Observasi / peluang perbaikan dari audit sebelumnya sudah dievaluasi dan ditanggapi (dilaksanakan, atau ditolak dengan alasan tertulis).', 'W'],
            ['A.1-3', 'Permintaan lain dari lembaga sertifikasi atau manajemen pada audit sebelumnya (mis. bukti susulan) sudah dipenuhi.', 'W'],
        ]],
        'A.2' => ['name' => 'Perubahan sejak audit terakhir', 'hint' => 'Catatan perubahan, produk atau jasa baru, lokasi atau proses baru, perubahan pemasok utama, surat pemberitahuan ke lembaga sertifikasi.', 'items' => [
            ['A.2-1', 'Perubahan organisasi, proses, produk atau jasa, lokasi, pemasok kunci, atau persyaratan pelanggan dan peraturan sudah dinilai dampaknya pada SMM dan lingkup sertifikasi; perubahan material sudah diberitahukan ke lembaga sertifikasi.', 'W'],
            ['A.2-2', 'Lingkup dan batas SMM pada dokumen dan sertifikat masih sesuai dengan kegiatan yang benar-benar dijalankan.', 'W'],
        ]],
        'A.3' => ['name' => 'Penggunaan sertifikat dan tanda sertifikasi', 'hint' => 'Contoh kop surat, situs web, spanduk, kemasan, dan materi promosi yang memuat logo atau pernyataan sertifikasi.', 'items' => [
            ['A.3-1', 'Logo dan pernyataan sertifikasi dipakai sesuai aturan lembaga sertifikasi: tidak menyesatkan, lingkupnya benar, dan tidak ditempel pada produk atau kemasannya sehingga terkesan produknya yang disertifikasi.', 'W'],
        ]],
        'A.4' => ['name' => 'Keluhan pelanggan dan insiden mutu serius', 'hint' => 'Register keluhan pelanggan, laporan penarikan produk, surat dari regulator atau pelanggan utama, bukti pemberitahuan.', 'items' => [
            ['A.4-1', 'Keluhan pelanggan dicatat, ditangani, dan hasilnya didokumentasikan, serta dipakai sebagai masukan perbaikan.', 'W'],
            ['A.4-2', 'Kegagalan mutu serius (produk atau jasa tidak sesuai yang sampai ke pelanggan, penarikan produk, tindakan regulator) sejak audit terakhir sudah dicatat dan diberitahukan sebagaimana diminta lembaga sertifikasi.', 'W'],
        ]],
        'A.5' => ['name' => 'Kinerja dan perbaikan berkelanjutan', 'hint' => 'Data sasaran mutu dan capaiannya (kepuasan pelanggan, OTD, tingkat cacat), program perbaikan, hasil pengamatan di lokasi sampel.', 'items' => [
            ['A.5-1', 'SMM terbukti efektif membantu mencapai sasaran mutu, dan kemajuan kegiatan perbaikan berkelanjutan yang direncanakan dapat ditunjukkan.', 'W'],
            ['A.5-2', 'Pengendalian operasional atas produk atau jasa tetap berjalan efektif di lokasi atau proses yang dijadikan sampel (diamati langsung).', 'W'],
        ]],
        'A.6' => ['name' => 'Transisi dari ISO 9001:2015 ke edisi 2026', 'hint' => 'Analisis kesenjangan, rencana transisi yang disepakati dengan lembaga sertifikasi, daftar dokumen yang direvisi, bukti pelatihan. Batas akhir transisi yang dipublikasikan Global ACI: 30 September 2029; konfirmasikan dengan lembaga sertifikasi.', 'items' => [
            ['A.6-1', 'Ada analisis kesenjangan terhadap ISO 9001:2026 dan rencana transisi dengan jadwal, penanggung jawab, dan kesepakatan dengan lembaga sertifikasi (audit surveillance, sertifikasi ulang, atau audit transisi).', 'S', 'N'],
            ['A.6-2', 'Persyaratan baru atau berubah (budaya mutu dan perilaku etis, risiko dan peluang terpisah, perencanaan perubahan, komunikasi pelanggan) sudah dipetakan ke proses dan dokumen, lalu diterapkan.', 'S', 'N'],
            ['A.6-3', 'Rujukan nomor klausul pada dokumen, formulir, daftar periksa audit, dan perangkat lunak sudah diperbarui, termasuk tidak ada lagi rujukan ke klausul 10.3.', 'S', 'N'],
        ]],
    ]],

    'K4' => ['name' => 'Klausul 4 · Konteks Organisasi', 'subs' => [
        '4.1' => ['name' => 'Memahami organisasi dan konteksnya', 'hint' => 'Analisis isu internal dan eksternal (SWOT / PESTEL), catatan penilaian relevansi perubahan iklim, notulen peninjauan isu.', 'items' => [
            ['4.1-1', 'Isu internal dan eksternal yang relevan dengan tujuan, arah strategis, dan kemampuan SMM mencapai hasilnya sudah ditentukan.', 'S'],
            ['4.1-2', 'Organisasi sudah menentukan apakah perubahan iklim merupakan isu yang relevan bagi SMM, dan keputusannya tercatat.', 'S', 'N'],
            ['4.1-3', 'Isu tersebut dipantau dan ditinjau secara berkala atau saat terjadi perubahan.', 'S'],
        ]],
        '4.2' => ['name' => 'Kebutuhan dan harapan pihak berkepentingan', 'hint' => 'Daftar pihak berkepentingan, persyaratannya, dan catatan keputusan mana yang ditangani lewat SMM; masukan ke tinjauan manajemen.', 'items' => [
            ['4.2-1', 'Pihak berkepentingan yang relevan dengan SMM beserta persyaratannya sudah ditentukan.', 'S'],
            ['4.2-2', 'Organisasi memutuskan persyaratan pihak berkepentingan mana yang ditangani melalui SMM, dan perubahan informasi ini dipantau serta dibawa ke tinjauan manajemen.', 'S', 'N'],
        ]],
        '4.3' => ['name' => 'Lingkup SMM', 'hint' => 'Dokumen lingkup, daftar lokasi dan produk atau jasa, alasan bila ada persyaratan yang tidak berlaku (mis. desain), kesesuaian dengan sertifikat.', 'items' => [
            ['4.3-1', 'Batas dan penerapan SMM ditetapkan dengan mempertimbangkan isu (4.1), persyaratan pihak berkepentingan (4.2), serta produk dan jasanya.', 'S'],
            ['4.3-2', 'Lingkup tersedia sebagai informasi terdokumentasi; persyaratan yang dinyatakan tidak berlaku punya alasan yang sah dan tidak mengurangi kesesuaian produk atau jasa.', 'S'],
        ]],
        '4.4' => ['name' => 'Sistem manajemen mutu dan prosesnya', 'hint' => 'Peta proses, matriks proses dan penanggung jawab, indikator proses, manual mutu bila ada.', 'items' => [
            ['4.4-1', 'Proses yang diperlukan SMM beserta interaksinya ditetapkan: masukan, keluaran, urutan, kriteria dan metode pemantauan, sumber daya, tanggung jawab, serta risiko dan peluangnya.', 'S'],
            ['4.4-2', 'Proses dijalankan sesuai rencana, dievaluasi, diperbaiki, dan informasi terdokumentasi dipelihara serta dipertahankan sejauh diperlukan.', 'S'],
        ]],
    ]],

    'K5' => ['name' => 'Klausul 5 · Kepemimpinan', 'subs' => [
        '5.1.1' => ['name' => 'Kepemimpinan dan komitmen: umum', 'hint' => 'Wawancara manajemen puncak dan pekerja, notulen rapat, keputusan yang menempatkan mutu di atas target produksi, bukti dukungan terhadap pelaporan masalah mutu.', 'items' => [
            ['5.1.1-1', 'Manajemen puncak menunjukkan akuntabilitas atas efektivitas SMM dan memastikan kebijakan serta sasaran mutu ditetapkan dan selaras dengan arah strategis dan konteks.', 'S'],
            ['5.1.1-2', 'SMM terintegrasi dalam proses bisnis, pendekatan proses dan pemikiran berbasis risiko (dan peluang) dipromosikan, dan sumber daya yang diperlukan tersedia.', 'S'],
            ['5.1.1-3', 'Manajemen puncak mengomunikasikan pentingnya SMM yang efektif dan pemenuhan persyaratannya, serta memastikan SMM mencapai hasil yang dimaksud.', 'S'],
            ['5.1.1-4', 'Manajemen puncak mengarahkan dan mendukung orang berkontribusi pada efektivitas SMM, mendorong perbaikan, dan mendukung peran manajemen lain di bidangnya.', 'S'],
            ['5.1.1-5', 'Manajemen puncak mempromosikan dan memberi teladan budaya mutu serta perilaku etis di dalam organisasi.', 'S', 'N'],
            ['5.1.1-6', 'Pekerja berani menghentikan pengiriman atau melaporkan masalah mutu tanpa tekanan target produksi, dan laporan tersebut ditanggapi.', 'S', 'N'],
        ]],
        '5.1.2' => ['name' => 'Fokus pada pelanggan', 'hint' => 'Persyaratan pelanggan, hasil survei kepuasan, risiko dan peluang yang memengaruhi kepuasan pelanggan.', 'items' => [
            ['5.1.2-1', 'Persyaratan pelanggan serta persyaratan hukum dan peraturan yang berlaku ditentukan, dipahami, dan dipenuhi secara konsisten.', 'S'],
            ['5.1.2-2', 'Risiko dan peluang yang dapat memengaruhi kesesuaian produk atau jasa dan kemampuan meningkatkan kepuasan pelanggan ditentukan dan ditangani; fokus pada kepuasan pelanggan dipelihara.', 'S'],
        ]],
        '5.2' => ['name' => 'Kebijakan mutu', 'hint' => 'Dokumen kebijakan bertanggal dan bertanda tangan, bukti keterkaitan dengan konteks dan strategi, bukti sosialisasi, papan pengumuman, situs web.', 'items' => [
            ['5.2-1', 'Kebijakan mutu sesuai dengan tujuan, konteks, dan arah strategis organisasi, dan menjadi kerangka penetapan sasaran mutu.', 'S', 'N'],
            ['5.2-2', 'Kebijakan memuat komitmen memenuhi persyaratan yang berlaku dan komitmen perbaikan berkelanjutan SMM.', 'S'],
            ['5.2-3', 'Kebijakan tersedia sebagai informasi terdokumentasi, dikomunikasikan dan dipahami di dalam organisasi, serta tersedia bagi pihak berkepentingan yang relevan.', 'S'],
        ]],
        '5.3' => ['name' => 'Peran, tanggung jawab, dan wewenang', 'hint' => 'Struktur organisasi, uraian jabatan, surat penunjukan (mis. wakil manajemen), wawancara pekerja.', 'items' => [
            ['5.3-1', 'Tanggung jawab dan wewenang untuk peran yang relevan ditetapkan, dikomunikasikan, dan dipahami di seluruh organisasi.', 'S'],
            ['5.3-2', 'Ada penanggung jawab yang memastikan SMM sesuai standar, proses menghasilkan keluaran yang dimaksud, serta melaporkan kinerja SMM, risiko dan peluang, dan peluang perbaikan kepada manajemen puncak.', 'S', 'N'],
        ]],
    ]],

    'K6' => ['name' => 'Klausul 6 · Perencanaan', 'subs' => [
        '6.1.1' => ['name' => 'Menentukan risiko dan peluang', 'hint' => 'Register risiko dan register peluang terpisah, hubungannya dengan isu 4.1 dan persyaratan 4.2, notulen penentuan.', 'items' => [
            ['6.1.1-1', 'Risiko dan peluang yang perlu ditangani ditentukan dari isu (4.1) dan persyaratan pihak berkepentingan (4.2), untuk memberi keyakinan SMM mencapai hasil, mencegah atau mengurangi efek yang tidak diinginkan, dan mencapai perbaikan.', 'S', 'N'],
            ['6.1.1-2', 'Risiko dan peluang ditentukan dan dicatat secara terpisah, sehingga masing-masing punya pemilik dan tindak lanjut.', 'S', 'N'],
        ]],
        '6.1.2' => ['name' => 'Tindakan menangani risiko', 'hint' => 'Penilaian risiko (kemungkinan, dampak, kecukupan pengendalian yang ada), rencana tindak, rencana kesinambungan usaha, evaluasi efektivitas.', 'items' => [
            ['6.1.2-1', 'Tindakan menangani risiko direncanakan sebanding dengan dampak potensialnya pada kesesuaian produk atau jasa, dengan menganalisis kemungkinan, dampak, dan kecukupan pengendalian yang sudah ada.', 'S', 'N'],
            ['6.1.2-2', 'Opsi penanganan risiko (menghindari, menghilangkan sumber, mengubah kemungkinan atau akibat, berbagi, menerima) dipilih secara sadar, termasuk untuk gangguan yang mengancam kesinambungan usaha.', 'S', 'N'],
            ['6.1.2-3', 'Tindakan diintegrasikan ke proses SMM, dijalankan, dan efektivitasnya dievaluasi.', 'S', 'N'],
        ]],
        '6.1.3' => ['name' => 'Tindakan menangani peluang', 'hint' => 'Daftar peluang perbaikan, prioritas, rencana tindak, hasil terukur (mis. penurunan scrap, waktu siklus), peninjauan efektivitas.', 'items' => [
            ['6.1.3-1', 'Peluang dianalisis dan dievaluasi, dan peluang yang layak dikejar dipilih dengan prioritas yang jelas.', 'S', 'N'],
            ['6.1.3-2', 'Tindakan menangani peluang direncanakan, diintegrasikan ke proses SMM, dan dijalankan.', 'S', 'N'],
            ['6.1.3-3', 'Efektivitas tindakan atas peluang dievaluasi dengan hasil yang dapat diukur.', 'S', 'N'],
        ]],
        '6.2' => ['name' => 'Sasaran mutu dan perencanaan pencapaiannya', 'hint' => 'Daftar sasaran, program pencapaian, laporan capaian bulanan atau triwulanan, notulen pemantauan.', 'items' => [
            ['6.2-1', 'Sasaran mutu ditetapkan pada fungsi, tingkat, dan proses yang relevan, konsisten dengan kebijakan, relevan dengan kesesuaian produk atau jasa dan kepuasan pelanggan, serta terukur.', 'W'],
            ['6.2-2', 'Sasaran dipantau, dikomunikasikan, diperbarui bila perlu, dan tersedia sebagai informasi terdokumentasi.', 'W'],
            ['6.2-3', 'Rencana pencapaian sasaran menetapkan apa yang dikerjakan, sumber daya, penanggung jawab, jadwal, dan cara mengevaluasi hasil.', 'W'],
        ]],
        '6.3' => ['name' => 'Perencanaan perubahan', 'hint' => 'Formulir permintaan dan persetujuan perubahan, penilaian dampak, bukti komunikasi dan pelatihan, tinjauan hasil setelah perubahan.', 'items' => [
            ['6.3-1', 'Perubahan pada SMM direncanakan: tujuan dan konsekuensinya, integritas SMM, ketersediaan sumber daya, dan pembagian tanggung jawab dipertimbangkan.', 'S', 'N'],
            ['6.3-2', 'Perubahan dikomunikasikan kepada pihak yang terdampak, orang yang terlibat dilatih, dan hasilnya ditinjau untuk memastikan perubahan memberi hasil yang dimaksud.', 'S', 'N'],
        ]],
    ]],

    'K7' => ['name' => 'Klausul 7 · Dukungan', 'subs' => [
        '7.1.1' => ['name' => 'Sumber daya: umum', 'hint' => 'Anggaran, rencana kebutuhan sumber daya, dan evaluasi kemampuan dan keterbatasan sumber daya internal serta penyedia eksternal.', 'items' => [
            ['7.1.1-1', 'Sumber daya untuk menetapkan, menerapkan, memelihara, dan memperbaiki SMM sudah ditentukan dan disediakan, dengan mempertimbangkan kemampuan dan keterbatasan sumber daya internal serta yang perlu didapat dari penyedia eksternal.', 'S'],
        ]],
        '7.1.2' => ['name' => 'Orang', 'hint' => 'Analisis beban kerja, jumlah dan komposisi personel proses kritis.', 'items' => [
            ['7.1.2-1', 'Jumlah orang yang diperlukan untuk operasi dan pengendalian SMM yang efektif sudah ditentukan dan disediakan.', 'S'],
        ]],
        '7.1.3' => ['name' => 'Infrastruktur', 'hint' => 'Daftar mesin dan peralatan, jadwal dan catatan perawatan, fasilitas, teknologi informasi.', 'items' => [
            ['7.1.3-1', 'Infrastruktur (bangunan, peralatan, perangkat keras dan lunak, transportasi, komunikasi) yang diperlukan untuk operasi proses dan kesesuaian produk atau jasa ditentukan, disediakan, dan dipelihara.', 'S'],
        ]],
        '7.1.4' => ['name' => 'Lingkungan untuk operasi proses', 'hint' => 'Kondisi area kerja (suhu, kebersihan, pencahayaan, ergonomi, faktor sosial dan psikologis), hasil pemantauan.', 'items' => [
            ['7.1.4-1', 'Lingkungan kerja (sosial, psikologis, dan fisik) yang diperlukan untuk operasi proses dan kesesuaian produk atau jasa ditentukan, disediakan, dan dikelola.', 'S'],
        ]],
        '7.1.5' => ['name' => 'Sumber daya pemantauan dan pengukuran', 'hint' => 'Daftar alat ukur, sertifikat kalibrasi, label status kalibrasi, penanganan alat yang kedapatan menyimpang.', 'items' => [
            ['7.1.5-1', 'Sumber daya pemantauan dan pengukuran yang dipakai terbukti sesuai dengan tujuan dan dipelihara, dengan informasi terdokumentasi sebagai buktinya.', 'S'],
            ['7.1.5-2', 'Alat ukur yang ketertelusurannya dipersyaratkan dikalibrasi atau diverifikasi, status kalibrasinya jelas, dilindungi dari penyetelan atau kerusakan, dan dampaknya ditangani bila alat terbukti tidak sesuai.', 'S'],
        ]],
        '7.1.6' => ['name' => 'Pengetahuan organisasi', 'hint' => 'Pelajaran dari kegagalan dan keberhasilan, basis pengetahuan, pelatihan, transfer pengetahuan dari pekerja yang akan pensiun.', 'items' => [
            ['7.1.6-1', 'Pengetahuan yang diperlukan untuk operasi proses dan kesesuaian produk atau jasa sudah ditentukan, dipelihara, dan tersedia; kebutuhan pengetahuan baru ditangani bila konteks berubah.', 'S'],
        ]],
        '7.2' => ['name' => 'Kompetensi', 'hint' => 'Matriks kompetensi, sertifikat, catatan pelatihan, evaluasi efektivitas pelatihan.', 'items' => [
            ['7.2-1', 'Kompetensi yang diperlukan orang yang memengaruhi kinerja dan efektivitas SMM sudah ditentukan, dan orang tersebut kompeten berdasarkan pendidikan, pelatihan, atau pengalaman.', 'S'],
            ['7.2-2', 'Tindakan untuk memperoleh kompetensi dijalankan, efektivitasnya dievaluasi, dan buktinya didokumentasikan.', 'S'],
        ]],
        '7.3' => ['name' => 'Kepedulian', 'hint' => 'Wawancara pekerja di lapangan, materi induksi dan toolbox meeting, poster kebijakan dan sasaran mutu, bukti sosialisasi budaya mutu.', 'items' => [
            ['7.3-1', 'Orang yang bekerja di bawah kendali organisasi mengetahui kebijakan mutu, sasaran mutu yang relevan, kontribusi mereka pada efektivitas SMM, dan akibat bila tidak memenuhi persyaratan SMM.', 'S'],
            ['7.3-2', 'Orang yang bersangkutan memahami budaya mutu dan perilaku etis yang diharapkan organisasi, dan peran mereka di dalamnya.', 'S', 'N'],
        ]],
        '7.4' => ['name' => 'Komunikasi', 'hint' => 'Matriks komunikasi internal dan eksternal, bukti pelaksanaan.', 'items' => [
            ['7.4-1', 'Komunikasi internal dan eksternal yang relevan dengan SMM ditetapkan: apa, kapan, kepada siapa, bagaimana, dan siapa yang berwenang.', 'S'],
        ]],
        '7.5' => ['name' => 'Informasi terdokumentasi', 'hint' => 'Daftar induk dokumen, revisi terkini di titik pakai, kontrol rekaman, retensi.', 'items' => [
            ['7.5-1', 'SMM memuat informasi terdokumentasi yang disyaratkan standar dan yang dianggap perlu oleh organisasi untuk efektivitas SMM.', 'S'],
            ['7.5-2', 'Pembuatan dan pembaruan dokumen (identifikasi, format, tinjauan, persetujuan) terkendali.', 'S'],
            ['7.5-3', 'Pengendalian dokumen dan rekaman menjamin ketersediaan, perlindungan, distribusi, penyimpanan, retensi, pengendalian perubahan, dan pemusnahan, termasuk dokumen eksternal.', 'S'],
        ]],
    ]],

    'K8' => ['name' => 'Klausul 8 · Operasi', 'subs' => [
        '8.1' => ['name' => 'Perencanaan dan pengendalian operasi', 'hint' => 'Rencana mutu, SOP dan instruksi kerja, rencana inspeksi, pengamatan langsung di lini atau lokasi layanan, catatan perubahan.', 'items' => [
            ['8.1-1', 'Proses yang diperlukan untuk memenuhi persyaratan produk dan jasa direncanakan, dijalankan, dan dikendalikan, dengan kriteria proses dan penerimaan produk, sumber daya, serta informasi terdokumentasi yang jelas.', 'W'],
            ['8.1-2', 'Perubahan terencana dikendalikan dan akibat perubahan yang tidak direncanakan ditinjau, dengan tindakan untuk mengurangi dampak buruknya; proses yang dialihdayakan juga dikendalikan.', 'W'],
        ]],
        '8.2.1' => ['name' => 'Komunikasi dengan pelanggan', 'hint' => 'Catatan komunikasi pelanggan, penanganan pertanyaan dan pesanan, umpan balik, pemberitahuan keterlambatan atau masalah pasokan.', 'items' => [
            ['8.2.1-1', 'Komunikasi dengan pelanggan mencakup informasi produk dan jasa, pertanyaan, kontrak atau pesanan, umpan balik termasuk keluhan, penanganan atau pengendalian milik pelanggan, serta persyaratan tindakan darurat.', 'S'],
            ['8.2.1-2', 'Bila ada masalah pasokan yang dapat memengaruhi pesanan, jadwal, atau alternatif yang tersedia, pelanggan diberi tahu secara akurat dan tepat waktu.', 'S', 'N'],
        ]],
        '8.2.2' => ['name' => 'Penentuan persyaratan produk dan jasa', 'hint' => 'Spesifikasi, persyaratan peraturan, katalog atau brosur, klaim yang disampaikan ke pelanggan.', 'items' => [
            ['8.2.2-1', 'Persyaratan produk dan jasa (termasuk hukum, peraturan, dan yang dianggap perlu organisasi) ditentukan, dan klaim yang disampaikan mampu dipenuhi.', 'S'],
        ]],
        '8.2.3' => ['name' => 'Tinjauan persyaratan produk dan jasa', 'hint' => 'Tinjauan kontrak atau pesanan, catatan perbedaan persyaratan yang diselesaikan, amandemen pesanan.', 'items' => [
            ['8.2.3-1', 'Sebelum berkomitmen kepada pelanggan, organisasi meninjau bahwa persyaratannya dapat dipenuhi, dan perbedaan persyaratan diselesaikan; hasil tinjauan didokumentasikan.', 'S'],
            ['8.2.3-2', 'Bila persyaratan berubah, dokumen terkait diubah dan orang terkait diberi tahu.', 'S'],
        ]],
        '8.3' => ['name' => 'Desain dan pengembangan produk dan jasa (bila berlaku)', 'hint' => 'Rencana desain, masukan dan keluaran desain, catatan tinjauan, verifikasi, validasi, dan perubahan desain.', 'items' => [
            ['8.3-1', 'Proses desain dan pengembangan direncanakan (tahapan, tinjauan, verifikasi, validasi, tanggung jawab, sumber daya, antarmuka) dan masukan desain (fungsi, kinerja, peraturan, standar) ditetapkan.', 'S'],
            ['8.3-2', 'Pengendalian desain dijalankan: hasil yang hendak dicapai ditetapkan, tinjauan, verifikasi, dan validasi dilakukan, dan masalah ditindaklanjuti.', 'S'],
            ['8.3-3', 'Keluaran desain memenuhi persyaratan masukan, memuat kriteria penerimaan dan karakteristik penting untuk penggunaan yang aman dan tepat.', 'S'],
            ['8.3-4', 'Perubahan desain diidentifikasi, ditinjau, dikendalikan, dan disetujui sebelum diterapkan, dengan memperhatikan dampaknya pada produk yang sudah ada.', 'S'],
        ]],
        '8.4' => ['name' => 'Pengendalian proses, produk, dan jasa dari penyedia eksternal', 'hint' => 'Daftar pemasok terseleksi, evaluasi dan evaluasi ulang pemasok, spesifikasi pembelian, inspeksi penerimaan, perjanjian dengan penyedia.', 'items' => [
            ['8.4-1', 'Kriteria seleksi, evaluasi, pemantauan kinerja, dan evaluasi ulang penyedia eksternal ditetapkan dan diterapkan, dan hasilnya didokumentasikan.', 'S'],
            ['8.4-2', 'Jenis dan tingkat pengendalian atas penyedia eksternal ditetapkan agar tidak memengaruhi kemampuan memberi produk atau jasa yang sesuai secara konsisten kepada pelanggan.', 'S'],
            ['8.4-3', 'Persyaratan kepada penyedia eksternal (proses, produk, jasa, kompetensi, interaksi, pengendalian, verifikasi di lokasi penyedia) dikomunikasikan secara memadai sebelum pembelian.', 'S'],
        ]],
        '8.5.1' => ['name' => 'Pengendalian produksi dan penyediaan jasa', 'hint' => 'Instruksi kerja, rencana kontrol, parameter proses, validasi proses khusus, catatan produksi, pencegahan kesalahan manusia, pengamatan langsung.', 'items' => [
            ['8.5.1-1', 'Produksi dan penyediaan jasa dilakukan dalam kondisi terkendali: informasi tentang karakteristik produk, hasil yang dicapai, sumber daya, pemantauan, kriteria, dan kompetensi tersedia dan dipenuhi.', 'W'],
            ['8.5.1-2', 'Proses yang hasilnya tidak dapat diverifikasi sepenuhnya divalidasi dan divalidasi ulang; tindakan mencegah kesalahan manusia dan kegiatan pelepasan, penyerahan, dan pascapenyerahan dijalankan.', 'W'],
        ]],
        '8.5.2' => ['name' => 'Identifikasi dan ketertelusuran', 'hint' => 'Label identifikasi, nomor lot atau serial, catatan ketertelusuran, simulasi telusur balik.', 'items' => [
            ['8.5.2-1', 'Keluaran diidentifikasi dengan cara yang tepat, status terhadap persyaratan pemantauan dan pengukuran dapat dikenali, dan identifikasi unik serta catatan ketertelusuran dipelihara bila dipersyaratkan.', 'S'],
        ]],
        '8.5.3' => ['name' => 'Properti milik pelanggan atau penyedia eksternal', 'hint' => 'Daftar dan penyimpanan material milik pelanggan, laporan bila rusak atau hilang.', 'items' => [
            ['8.5.3-1', 'Properti milik pelanggan atau penyedia eksternal diidentifikasi, diverifikasi, dilindungi, dijaga selama dikendalikan organisasi, dan pemiliknya diberi tahu bila hilang, rusak, atau tidak layak pakai.', 'S'],
        ]],
        '8.5.4' => ['name' => 'Preservasi', 'hint' => 'Kondisi penyimpanan, pengemasan, penanganan, perlindungan selama pengiriman.', 'items' => [
            ['8.5.4-1', 'Keluaran dipreservasi selama produksi dan penyediaan jasa (identifikasi, penanganan, pengendalian kontaminasi, pengemasan, penyimpanan, transmisi, perlindungan) agar tetap sesuai persyaratan.', 'S'],
        ]],
        '8.5.5' => ['name' => 'Kegiatan pascapenyerahan', 'hint' => 'Layanan garansi, pemeliharaan, umpan balik pelanggan, persyaratan pembuangan atau daur ulang.', 'items' => [
            ['8.5.5-1', 'Persyaratan kegiatan pascapenyerahan (garansi, pemeliharaan, layanan tambahan, pemusnahan akhir) ditentukan dan dipenuhi dengan mempertimbangkan risiko, sifat produk, dan umpan balik pelanggan.', 'S'],
        ]],
        '8.5.6' => ['name' => 'Pengendalian perubahan', 'hint' => 'Catatan tinjauan perubahan produksi atau jasa, orang yang mengesahkan, tindakan yang timbul.', 'items' => [
            ['8.5.6-1', 'Perubahan atas produksi atau penyediaan jasa ditinjau dan dikendalikan sejauh perlu untuk menjaga kesesuaian dengan persyaratan; hasil tinjauan, pemberi persetujuan, dan tindakan yang timbul didokumentasikan.', 'S'],
        ]],
        '8.6' => ['name' => 'Pelepasan produk dan jasa', 'hint' => 'Catatan inspeksi akhir, bukti kriteria penerimaan terpenuhi, nama pemberi pelepasan, laporan pengujian.', 'items' => [
            ['8.6-1', 'Pengaturan terencana untuk memverifikasi persyaratan produk atau jasa terpenuhi dilaksanakan di tahap yang tepat, dan pelepasan ke pelanggan hanya setelah itu selesai kecuali disetujui pihak berwenang dan pelanggan; bukti dan orang yang berwenang melepas tercatat.', 'S'],
        ]],
        '8.7' => ['name' => 'Pengendalian keluaran yang tidak sesuai', 'hint' => 'Register NCR, area karantina, catatan konsesi, hasil perbaikan atau penolakan, tindakan bila ditemukan setelah penyerahan.', 'items' => [
            ['8.7-1', 'Keluaran yang tidak sesuai diidentifikasi dan dikendalikan agar tidak dipakai atau diserahkan secara tidak sengaja, dan penanganannya (koreksi, pemisahan, penahanan, pemberitahuan, otorisasi konsesi) dijalankan.', 'W'],
            ['8.7-2', 'Kesesuaian diverifikasi ulang setelah koreksi, dan informasi terdokumentasi tentang ketidaksesuaian, tindakan, konsesi, dan pihak yang memutuskan dipelihara.', 'W'],
        ]],
    ]],

    'K9' => ['name' => 'Klausul 9 · Evaluasi Kinerja', 'subs' => [
        '9.1.1' => ['name' => 'Pemantauan, pengukuran, analisis, dan evaluasi: umum', 'hint' => 'Rencana pemantauan, indikator proses dan mutu (OTD, tingkat cacat, scrap), laporan kinerja berkala.', 'items' => [
            ['9.1.1-1', 'Apa yang dipantau dan diukur, metode, waktu pemantauan, serta waktu analisis dan evaluasi hasilnya ditetapkan.', 'W'],
            ['9.1.1-2', 'Kinerja dan efektivitas SMM dievaluasi, dan informasi terdokumentasi sebagai bukti hasil dipelihara.', 'W'],
        ]],
        '9.1.2' => ['name' => 'Kepuasan pelanggan', 'hint' => 'Hasil survei, umpan balik, pujian dan keluhan, analisis pangsa pasar atau retensi pelanggan.', 'items' => [
            ['9.1.2-1', 'Persepsi pelanggan tentang sejauh mana kebutuhan dan harapannya terpenuhi dipantau secara berkala.', 'W'],
            ['9.1.2-2', 'Metode memperoleh, memantau, dan meninjau informasi kepuasan pelanggan ditetapkan, dan hasilnya dipakai untuk perbaikan.', 'W'],
        ]],
        '9.1.3' => ['name' => 'Analisis dan evaluasi', 'hint' => 'Laporan analisis data (tren, Pareto), bukti hasilnya dibawa ke tinjauan manajemen.', 'items' => [
            ['9.1.3-1', 'Data dan informasi dari pemantauan dianalisis dan dievaluasi untuk menilai kesesuaian produk dan jasa, kepuasan pelanggan, kinerja dan efektivitas SMM, serta efektivitas perencanaan.', 'S', 'N'],
            ['9.1.3-2', 'Analisis juga menilai efektivitas tindakan atas risiko dan atas peluang secara terpisah, kinerja penyedia eksternal, dan kebutuhan perbaikan SMM.', 'S', 'N'],
        ]],
        '9.2' => ['name' => 'Audit internal', 'hint' => 'Program audit tahunan, rencana dan laporan audit, kompetensi auditor, daftar temuan dan tindak lanjutnya.', 'items' => [
            ['9.2-1', 'Audit internal dilakukan pada interval terencana untuk memastikan SMM memenuhi persyaratan organisasi dan standar, serta diterapkan dan dipelihara secara efektif.', 'W'],
            ['9.2-2', 'Program audit internal (frekuensi, metode, tanggung jawab, persyaratan perencanaan, pelaporan) disusun dengan mempertimbangkan pentingnya proses, perubahan, sasaran, dan hasil audit sebelumnya.', 'W'],
            ['9.2-3', 'Kriteria dan lingkup tiap audit ditetapkan, dan auditor dipilih secara objektif serta tidak mengaudit pekerjaannya sendiri.', 'W'],
            ['9.2-4', 'Hasil audit dilaporkan kepada manajemen terkait, koreksi dan tindakan korektif dijalankan tanpa penundaan tidak semestinya, dan bukti pelaksanaan serta hasil audit tersimpan.', 'W'],
        ]],
        '9.3' => ['name' => 'Tinjauan manajemen', 'hint' => 'Notulen dan bahan tinjauan manajemen, daftar hadir manajemen puncak, daftar keputusan dan tindak lanjut.', 'items' => [
            ['9.3-1', 'Manajemen puncak meninjau SMM pada interval terencana untuk memastikan kesesuaian, kecukupan, efektivitas, dan keselarasannya dengan arah strategis.', 'W'],
            ['9.3-2', 'Masukan tinjauan memuat status tindak lanjut tinjauan sebelumnya, perubahan isu dan pihak berkepentingan, serta efektivitas tindakan atas risiko dan atas peluang.', 'W', 'N'],
            ['9.3-3', 'Masukan tinjauan juga memuat kinerja SMM: kepuasan pelanggan dan umpan balik, sejauh mana sasaran tercapai, kinerja proses dan kesesuaian produk atau jasa, ketidaksesuaian dan tindakan korektif, hasil pemantauan, hasil audit, kinerja penyedia eksternal, dan kecukupan sumber daya.', 'W'],
            ['9.3-4', 'Hasil tinjauan (keputusan dan tindakan) memuat peluang perbaikan, kebutuhan perubahan SMM, dan kebutuhan sumber daya, serta didokumentasikan dan ditindaklanjuti.', 'W', 'N'],
        ]],
    ]],

    'K10' => ['name' => 'Klausul 10 · Perbaikan', 'subs' => [
        '10.1' => ['name' => 'Perbaikan berkelanjutan (menggantikan 10.1 dan 10.3 edisi 2015)', 'hint' => 'Daftar peluang perbaikan dan tindak lanjutnya, tren kinerja, hasil tinjauan manajemen.', 'items' => [
            ['10.1-1', 'Peluang perbaikan ditentukan dan dipilih, dan tindakan yang diperlukan diterapkan untuk memenuhi persyaratan pelanggan dan meningkatkan kepuasan pelanggan.', 'W', 'N'],
            ['10.1-2', 'Kesesuaian, kecukupan, dan efektivitas SMM terus ditingkatkan, dengan memanfaatkan hasil analisis dan evaluasi serta keluaran tinjauan manajemen.', 'W', 'N'],
        ]],
        '10.2' => ['name' => 'Ketidaksesuaian dan tindakan korektif', 'hint' => 'Register NCR dan CAPA, analisis akar penyebab, verifikasi efektivitas, keluhan pelanggan yang diproses sebagai ketidaksesuaian.', 'items' => [
            ['10.2-1', 'Bila terjadi ketidaksesuaian, termasuk yang bersumber dari keluhan pelanggan, organisasi bereaksi, mengendalikan dan mengoreksinya, serta menangani konsekuensinya.', 'W', 'N'],
            ['10.2-2', 'Perlunya tindakan untuk menghilangkan penyebab dievaluasi dengan meninjau ketidaksesuaian, menentukan penyebabnya, dan menelaah apakah yang serupa pernah atau berpotensi terjadi.', 'W'],
            ['10.2-3', 'Tindakan yang diperlukan diterapkan, efektivitasnya ditinjau, risiko dan peluang diperbarui, dan SMM diubah bila perlu.', 'W'],
            ['10.2-4', 'Informasi terdokumentasi membuktikan sifat ketidaksesuaian, tindakan yang diambil, dan hasil tindakan korektif.', 'W'],
        ]],
    ]],
];
