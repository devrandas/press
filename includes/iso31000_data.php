<?php
/**
 * Data butir checklist Audit ISO 31000:2018 (Manajemen Risiko, Pedoman), edisi kedua, terbit Februari 2018.
 *   - Bagian A     : tindak lanjut dan kesinambungan.
 *   - Klausul 4-6  : prinsip (4), kerangka (5), dan proses (6) manajemen risiko, disusun ulang dengan kalimat sendiri (bukan salinan teks standar).
 * Nomor butir = nomor klausul + urutan (mis. 6.4.2-1), bukan sub-klausul resmi standar.
 *
 * CATATAN: ISO 31000 adalah PEDOMAN (guidelines, memakai kata "should"), bukan persyaratan, dan tidak untuk sertifikasi. Karena itu
 * "kriteria audit" yang sebenarnya adalah kebijakan dan kerangka manajemen risiko yang ditetapkan organisasi sendiri dengan merujuk ke
 * ISO 31000. Ketidaksesuaian berarti menyimpang dari kerangka organisasi itu atau dari praktik yang dinyatakannya selaras dengan pedoman,
 * bukan menyimpang dari "persyaratan" standar. Cocokkan nomor dan redaksi dengan salinan standar resmi (berbayar).
 * Standar ini sedang dalam proses revisi oleh ISO/TC 262; periksa edisi terbaru sebelum audit.
 *
 * Penanda ketiga: selalu 'S' (tidak ada surveillance). Penanda keempat (N) tidak dipakai.
 * Struktur: [id bagian => ['name' => ..., 'subs' => [id sub => ['name' => ..., 'hint' => bukti lazim, 'items' => [[no, pertanyaan, 'S'], ...]]]]]
 */
return [
    'A' => ['name' => 'Kesinambungan & Tindak Lanjut', 'subs' => [
        'A.1' => ['name' => 'Tindak lanjut temuan audit sebelumnya', 'hint' => 'Laporan audit atau penilaian terakhir, rencana tindak, bukti penyelesaian.', 'items' => [
            ['A.1-1', 'Temuan (ketidaksesuaian) dari audit atau penilaian manajemen risiko sebelumnya sudah dikoreksi, penyebabnya dianalisis, dan tindakannya terbukti efektif.', 'S'],
            ['A.1-2', 'Observasi dan peluang perbaikan dari audit sebelumnya sudah dievaluasi dan ditanggapi (dilaksanakan, atau ditolak dengan alasan tertulis).', 'S'],
        ]],
        'A.2' => ['name' => 'Perubahan sejak audit terakhir', 'hint' => 'Perubahan strategi, struktur, portofolio, proses, peraturan, atau teknologi; pembaruan profil risiko.', 'items' => [
            ['A.2-1', 'Perubahan strategi, organisasi, proses, portofolio, peraturan, atau lingkungan eksternal sudah dinilai dampaknya pada kerangka dan proses manajemen risiko, dan kerangka diperbarui bila perlu.', 'S'],
        ]],
        'A.3' => ['name' => 'Efektivitas pada risiko utama', 'hint' => 'Profil risiko, daftar risiko utama (top risks), laporan pemantauan, pengamatan pada unit atau proyek sampel.', 'items' => [
            ['A.3-1', 'Risiko utama organisasi dikelola sesuai rencana penanganan, dan tingkat risiko berada dalam batas yang dinyatakan manajemen (selera dan toleransi risiko).', 'S'],
            ['A.3-2', 'Manajemen risiko terbukti dipakai dalam keputusan nyata di unit, proyek, atau proses yang dijadikan sampel (diamati langsung dan lewat wawancara).', 'S'],
        ]],
    ]],

    'K4' => ['name' => 'Klausul 4 · Prinsip', 'subs' => [
        '4' => ['name' => 'Prinsip manajemen risiko', 'hint' => 'Kebijakan dan kerangka manajemen risiko, wawancara manajemen dan pemilik risiko, contoh keputusan, notulen rapat, bukti keterlibatan pemangku kepentingan.', 'items' => [
            ['4-1', 'Terintegrasi: manajemen risiko menjadi bagian dari seluruh kegiatan organisasi, bukan kegiatan terpisah.', 'S'],
            ['4-2', 'Terstruktur dan komprehensif: pendekatannya sistematis dan konsisten sehingga hasilnya dapat dibandingkan dan diandalkan.', 'S'],
            ['4-3', 'Disesuaikan: kerangka dan proses sesuai dengan konteks eksternal dan internal serta tujuan organisasi, bukan salinan templat generik.', 'S'],
            ['4-4', 'Inklusif: pemangku kepentingan yang tepat dilibatkan pada waktu yang tepat, dan pengetahuan serta pandangan mereka dipertimbangkan.', 'S'],
            ['4-5', 'Dinamis: risiko yang muncul, berubah, atau hilang saat konteks berubah dikenali dan ditanggapi secara tepat waktu.', 'S'],
            ['4-6', 'Informasi terbaik yang tersedia: masukan berasal dari data historis dan terkini serta ekspektasi masa depan, dan keterbatasan serta ketidakpastiannya dinyatakan.', 'S'],
            ['4-7', 'Faktor manusia dan budaya: perilaku dan budaya memengaruhi seluruh aspek manajemen risiko dan dipertimbangkan.', 'S'],
            ['4-8', 'Perbaikan berkelanjutan: manajemen risiko ditingkatkan lewat pembelajaran dan pengalaman.', 'S'],
        ]],
    ]],

    'K5' => ['name' => 'Klausul 5 · Kerangka', 'subs' => [
        '5.1' => ['name' => 'Umum', 'hint' => 'Dokumen kerangka manajemen risiko (framework), peta keterkaitan dengan tata kelola dan perencanaan.', 'items' => [
            ['5.1-1', 'Organisasi memiliki kerangka manajemen risiko yang membantu mengintegrasikan manajemen risiko ke seluruh kegiatan dan fungsi penting, dengan komponen dan cara kerja yang disesuaikan kebutuhan organisasi.', 'S'],
        ]],
        '5.2' => ['name' => 'Kepemimpinan dan komitmen', 'hint' => 'Kebijakan manajemen risiko bertanda tangan, notulen rapat direksi atau komite risiko, alokasi anggaran, wawancara manajemen puncak.', 'items' => [
            ['5.2-1', 'Manajemen puncak dan badan pengawas memastikan manajemen risiko terintegrasi ke seluruh kegiatan dan menunjukkan kepemimpinan serta komitmen.', 'S'],
            ['5.2-2', 'Ada pernyataan atau kebijakan manajemen risiko, dan sumber daya serta wewenang yang diperlukan ditetapkan.', 'S'],
            ['5.2-3', 'Manajemen puncak menyelaraskan manajemen risiko dengan strategi dan tujuan, menetapkan akuntabilitas, menumbuhkan kesadaran risiko, dan memastikan kepatuhan pada kewajiban hukum.', 'S'],
        ]],
        '5.3' => ['name' => 'Integrasi', 'hint' => 'Peta integrasi ke tata kelola, perencanaan strategis, penganggaran, manajemen proyek, dan pelaporan; contoh pengambilan keputusan.', 'items' => [
            ['5.3-1', 'Manajemen risiko terintegrasi ke dalam tata kelola, strategi, perencanaan, manajemen, pelaporan, kebijakan, nilai, dan budaya organisasi.', 'S'],
            ['5.3-2', 'Tanggung jawab manajemen risiko melekat pada struktur dan proses organisasi, termasuk proses pengambilan keputusan.', 'S'],
        ]],
        '5.4.1' => ['name' => 'Rancangan: memahami organisasi dan konteksnya', 'hint' => 'Analisis konteks eksternal dan internal (SWOT, PESTEL), profil organisasi, peta pemangku kepentingan.', 'items' => [
            ['5.4.1-1', 'Konteks eksternal dan internal organisasi (mis. kondisi sosial, hukum, pasar, teknologi, tata kelola, kapabilitas, budaya, kontrak) sudah dipahami dan dipakai merancang kerangka.', 'S'],
        ]],
        '5.4.2' => ['name' => 'Rancangan: menyatakan komitmen manajemen risiko', 'hint' => 'Kebijakan manajemen risiko, pernyataan selera risiko, indikator kinerja manajemen risiko.', 'items' => [
            ['5.4.2-1', 'Manajemen puncak menyatakan dan mengomunikasikan komitmen: tujuan dan alasan manajemen risiko, keterkaitan dengan tujuan organisasi, akuntabilitas, sumber daya, cara menangani konflik tujuan, ukuran kinerja, dan jadwal tinjauan.', 'S'],
        ]],
        '5.4.3' => ['name' => 'Rancangan: peran, wewenang, tanggung jawab, dan akuntabilitas', 'hint' => 'Matriks peran (pemilik risiko, koordinator risiko, komite risiko), uraian jabatan, surat penunjukan.', 'items' => [
            ['5.4.3-1', 'Peran, wewenang, tanggung jawab, dan akuntabilitas manajemen risiko ditetapkan dan dikomunikasikan, termasuk pemilik risiko yang berwenang mengelola risikonya.', 'S'],
        ]],
        '5.4.4' => ['name' => 'Rancangan: pengalokasian sumber daya', 'hint' => 'Anggaran fungsi manajemen risiko, pelatihan, perangkat lunak register risiko, pengelolaan pengetahuan.', 'items' => [
            ['5.4.4-1', 'Sumber daya yang memadai dialokasikan untuk manajemen risiko: orang dengan keterampilan dan pelatihan, proses, alat, sistem informasi, dan pengembangan pengetahuan.', 'S'],
        ]],
        '5.4.5' => ['name' => 'Rancangan: komunikasi dan konsultasi', 'hint' => 'Rencana komunikasi dan konsultasi risiko, forum dengan pemangku kepentingan, laporan ke manajemen.', 'items' => [
            ['5.4.5-1', 'Pendekatan komunikasi dan konsultasi ditetapkan untuk mendukung kerangka dan memudahkan penerapan manajemen risiko yang efektif, secara terbuka dan dua arah.', 'S'],
        ]],
        '5.5' => ['name' => 'Implementasi', 'hint' => 'Rencana implementasi bertahap, jadwal, peran, bukti perubahan proses pengambilan keputusan.', 'items' => [
            ['5.5-1', 'Kerangka diimplementasikan dengan rencana yang memuat waktu dan sumber daya, mengenali siapa yang membuat keputusan, kapan, dan bagaimana, serta mengubah proses pengambilan keputusan bila perlu.', 'S'],
            ['5.5-2', 'Pengaturan manajemen risiko dipahami dan dijalankan secara nyata oleh orang di semua tingkat yang terkait.', 'S'],
        ]],
        '5.6' => ['name' => 'Evaluasi', 'hint' => 'Laporan evaluasi kinerja kerangka, indikator, tinjauan berkala oleh manajemen atau audit internal.', 'items' => [
            ['5.6-1', 'Efektivitas kerangka dievaluasi dengan mengukur kinerja terhadap tujuan, indikator, rencana implementasi, dan perilaku yang diharapkan, secara berkala.', 'S'],
            ['5.6-2', 'Hasil evaluasi menentukan apakah kerangka masih sesuai untuk mendukung tercapainya tujuan organisasi.', 'S'],
        ]],
        '5.7.1' => ['name' => 'Perbaikan: adaptasi', 'hint' => 'Catatan penyesuaian kerangka setelah perubahan konteks, tinjauan tahunan kebijakan dan kerangka.', 'items' => [
            ['5.7.1-1', 'Organisasi memantau dan menyesuaikan kerangka terhadap perubahan eksternal dan internal sehingga nilai manajemen risiko tetap terjaga.', 'S'],
        ]],
        '5.7.2' => ['name' => 'Perbaikan: perbaikan berkelanjutan', 'hint' => 'Daftar perbaikan kerangka, pelajaran dari kejadian, tren kematangan manajemen risiko.', 'items' => [
            ['5.7.2-1', 'Kesesuaian, kecukupan, dan efektivitas kerangka serta cara integrasinya terus ditingkatkan, dengan memanfaatkan hasil evaluasi, dan tindakan perbaikan ditetapkan serta ditindaklanjuti.', 'S'],
        ]],
    ]],

    'K6' => ['name' => 'Klausul 6 · Proses', 'subs' => [
        '6.1' => ['name' => 'Umum', 'hint' => 'Prosedur atau pedoman manajemen risiko, contoh penerapan pada strategi, operasi, dan proyek.', 'items' => [
            ['6.1-1', 'Proses manajemen risiko diterapkan secara sistematis pada kebijakan, prosedur, dan praktik di tingkat strategis, operasional, program, dan proyek; prosesnya dinamis, berulang, dan disesuaikan.', 'S'],
        ]],
        '6.2' => ['name' => 'Komunikasi dan konsultasi', 'hint' => 'Rencana komunikasi, notulen lokakarya risiko, daftar hadir, catatan masukan pemangku kepentingan.', 'items' => [
            ['6.2-1', 'Pemangku kepentingan dan pakar yang relevan dilibatkan di setiap langkah proses, untuk membawa keahlian yang berbeda, menyelaraskan pandangan, dan membangun rasa memiliki atas risiko.', 'S'],
            ['6.2-2', 'Informasi risiko disampaikan tepat waktu, mudah dipahami, dan ada mekanisme umpan balik.', 'S'],
        ]],
        '6.3.2' => ['name' => 'Penetapan lingkup', 'hint' => 'Dokumen lingkup penilaian risiko per kegiatan, proyek, atau fungsi: tujuan, keputusan, hasil, batas, alat.', 'items' => [
            ['6.3.2-1', 'Lingkup kegiatan manajemen risiko ditetapkan secara jelas: tujuan dan keputusan yang perlu dibuat, hasil yang diharapkan, batas, sumber daya, alat dan teknik penilaian risiko, serta hubungannya dengan proyek, proses, atau kegiatan lain.', 'S'],
        ]],
        '6.3.3' => ['name' => 'Konteks eksternal dan internal', 'hint' => 'Catatan analisis konteks untuk kegiatan yang dinilai, dokumen perencanaan terkait.', 'items' => [
            ['6.3.3-1', 'Konteks eksternal dan internal kegiatan yang dinilai sudah ditetapkan (faktor sosial, hukum, pasar, teknologi, tata kelola, kapabilitas, kontrak, budaya, hubungan dengan pemangku kepentingan).', 'S'],
        ]],
        '6.3.4' => ['name' => 'Penetapan kriteria risiko', 'hint' => 'Matriks risiko, skala kemungkinan dan konsekuensi, pernyataan selera dan toleransi risiko, kriteria tingkat risiko.', 'items' => [
            ['6.3.4-1', 'Kriteria risiko ditetapkan: jenis dan ukuran konsekuensi, ukuran kemungkinan, cara menentukan tingkat risiko, tingkat yang dapat diterima atau ditoleransi, serta cara menggabungkan beberapa risiko.', 'S'],
            ['6.3.4-2', 'Kriteria risiko selaras dengan nilai, tujuan, dan sumber daya organisasi, konsisten dengan kebijakan, dan ditinjau serta diubah bila perlu.', 'S'],
        ]],
        '6.4.2' => ['name' => 'Identifikasi risiko', 'hint' => 'Register risiko, hasil lokakarya atau wawancara, daftar periksa sumber risiko, analisis kejadian lalu.', 'items' => [
            ['6.4.2-1', 'Risiko ditemukan, dikenali, dan dijelaskan: sumber risiko, peristiwa, penyebab, dan konsekuensi potensial, termasuk risiko yang sumbernya di luar kendali organisasi.', 'S'],
            ['6.4.2-2', 'Identifikasi memakai informasi yang relevan, tepat, dan mutakhir, dengan orang yang berpengetahuan sesuai, dan dilakukan berulang saat kondisi berubah.', 'S'],
        ]],
        '6.4.3' => ['name' => 'Analisis risiko', 'hint' => 'Hasil penilaian kemungkinan dan konsekuensi, analisis efektivitas pengendalian, catatan asumsi dan ketidakpastian.', 'items' => [
            ['6.4.3-1', 'Sifat dan tingkat risiko dianalisis dengan mempertimbangkan kemungkinan, besarnya konsekuensi, kerumitan dan keterkaitan, faktor waktu, kerentanan, serta efektivitas pengendalian yang ada.', 'S'],
            ['6.4.3-2', 'Ketidakpastian, bias, asumsi, dan keterbatasan sumber data serta teknik analisis dinyatakan secara jelas.', 'S'],
        ]],
        '6.4.4' => ['name' => 'Evaluasi risiko', 'hint' => 'Profil risiko, peta panas (heat map), keputusan tindak lanjut per risiko, catatan keputusan.', 'items' => [
            ['6.4.4-1', 'Hasil analisis dibandingkan dengan kriteria risiko untuk menentukan tindakan lanjutan (tidak berbuat apa-apa, menangani, menganalisis lebih jauh, mempertahankan pengendalian, atau mengkaji ulang tujuan), dan keputusannya didokumentasikan serta dikomunikasikan.', 'S'],
        ]],
        '6.5.2' => ['name' => 'Pemilihan opsi penanganan risiko', 'hint' => 'Analisis opsi penanganan (biaya dan manfaat), persetujuan pemilik risiko, catatan risiko residu.', 'items' => [
            ['6.5.2-1', 'Opsi penanganan (menghindari risiko, mengambil atau meningkatkan risiko demi peluang, menghilangkan sumber risiko, mengubah kemungkinan, mengubah konsekuensi, membagi risiko, atau mempertahankan risiko) dipilih dengan menyeimbangkan manfaat terhadap biaya dan upaya.', 'S'],
            ['6.5.2-2', 'Pilihan penanganan mempertimbangkan kewajiban hukum, nilai, dan persepsi pemangku kepentingan; risiko baru yang mungkin timbul dari penanganan dan risiko residu juga dinilai.', 'S'],
        ]],
        '6.5.3' => ['name' => 'Penyusunan dan penerapan rencana penanganan risiko', 'hint' => 'Rencana penanganan risiko (risk treatment plan) dengan pemilik, jadwal, anggaran, dan indikator; status pelaksanaan.', 'items' => [
            ['6.5.3-1', 'Rencana penanganan risiko memuat alasan pemilihan opsi, penanggung jawab, tindakan, sumber daya, ukuran kinerja, kendala, pelaporan, dan jadwal.', 'S'],
            ['6.5.3-2', 'Rencana diintegrasikan ke rencana dan proses manajemen, dijalankan sesuai jadwal, dan risiko residu didokumentasikan serta dipantau.', 'S'],
        ]],
        '6.6' => ['name' => 'Pemantauan dan tinjauan', 'hint' => 'Jadwal tinjauan risiko, indikator risiko utama (KRI), laporan pemantauan, hasil tinjauan kerangka dan proses.', 'items' => [
            ['6.6-1', 'Pemantauan dan tinjauan direncanakan di semua tahap proses, dengan tanggung jawab yang jelas, untuk memastikan dan meningkatkan kualitas dan efektivitas rancangan, penerapan, dan hasil proses.', 'S'],
            ['6.6-2', 'Hasil pemantauan dan tinjauan dipakai untuk menyesuaikan pengendalian, penanganan, dan kriteria, serta dimasukkan ke pengukuran kinerja dan pelaporan.', 'S'],
        ]],
        '6.7' => ['name' => 'Pencatatan dan pelaporan', 'hint' => 'Register risiko, laporan risiko berkala kepada manajemen puncak dan komite, kebijakan retensi dan kerahasiaan.', 'items' => [
            ['6.7-1', 'Proses manajemen risiko dan hasilnya didokumentasikan dan dilaporkan melalui mekanisme yang sesuai, sebagai bahan komunikasi, pengambilan keputusan, perbaikan, dan interaksi dengan pemangku kepentingan.', 'S'],
            ['6.7-2', 'Keputusan tentang pencatatan dan pelaporan mempertimbangkan kebutuhan pengguna, sensitivitas informasi, biaya, frekuensi, metode, dan ketepatan waktu, termasuk laporan kepada manajemen puncak dan badan pengawas.', 'S'],
        ]],
    ]],
];
