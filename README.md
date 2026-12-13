# Padli QHSES ERP (PHP Native + MySQL)

Satu platform, satu database (`qhses_erp`), 73 tabel, 16 modul QHSES.

## Instalasi (XAMPP)
1. Ekstrak folder `qhses` ke `C:\xampp\htdocs\qhses`.
2. Jalankan Apache + MySQL, buka phpMyAdmin → **Import** → pilih `database.sql`
   (database `qhses_erp` dibuat otomatis).
3. Buat file `.env` **di luar folder web** (lihat bagian *Konfigurasi & Keamanan*), lalu isi kredensial MySQL di sana.
4. Buka http://localhost/qhses/ → login.

Persyaratan: PHP 7.4+ (disarankan 8.x), ekstensi PDO MySQL & mbstring, MySQL/MariaDB.

## Konfigurasi & Keamanan

### Kredensial di file `.env` (di luar folder web)
`config.php` tidak lagi berisi password. Salin `.env.example` menjadi `.env` dan simpan **satu tingkat di atas document root**:

| Server | Document root | Letakkan `.env` di |
|---|---|---|
| XAMPP | `C:\xampp\htdocs` | `C:\xampp\.env` |
| cPanel | `/home/<user>/public_html` | `/home/<user>/.env` |
| Lainnya | bebas | di mana saja, lalu set variabel server `QHSES_ENV_FILE=/path/ke/.env` (`SetEnv` Apache / `fastcgi_param` Nginx) |

Aplikasi **menolak berjalan** bila `.env` ditemukan di dalam document root, supaya password tidak bisa diunduh lewat URL. Isi: `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`, `APP_URL`, `APP_KEY`, dst. (lihat komentar di `.env.example`). Di produksi pakai user MySQL khusus aplikasi, bukan `root`. Jangan commit `.env` ke Git.

### Login, password, dan 2FA
- **Tanpa akun demo**: tombol/auto-isi password demo sudah dihapus dari halaman login. `database.sql` hanya membuat satu admin awal (`admin@padli.local`, password sementara `Qhses@123`) yang **wajib ganti password pada login pertama**. Pengguna lain dibuat dari menu *Pengguna & Akses*. Instalasi lama: jalankan `migrate_security.sql` lalu nonaktifkan akun demo (`hse@`, `supervisor@`, `viewer@padli.local`).
- **Kebijakan password**: minimal 10 karakter, huruf besar + kecil + angka, tidak memuat nama akun, bukan kata umum / password bawaan. Password yang diatur admin lewat *Pengguna & Akses* otomatis **wajib diganti** oleh pengguna dan mengakhiri sesi lamanya.
- **Ganti password**: menu *Keamanan Akun* (sidebar) > `change_password.php`.
- **Reset password**: *Lupa password?* di halaman login mengirim tautan sekali pakai (30 menit) lewat `mail()` PHP. Syarat: `APP_URL` dan `MAIL_FROM` terisi di `.env` serta server mail PHP berfungsi. Tanpa email, admin membuat tautan di *Keamanan Pengguna* (berlaku 60 menit) dan mengirimnya langsung. Pesan ke pengguna selalu sama untuk email terdaftar maupun tidak.
- **Penguncian**: 5 kali gagal login (per email) mengunci akun 15 menit; 25 kali gagal dari satu IP memblokir IP tersebut 15 menit. Berlaku juga untuk kode 2FA dan password lama. Admin bisa membuka kunci di *Keamanan Pengguna*. Bila di belakang reverse proxy, pastikan `REMOTE_ADDR` berisi IP klien asli.
- **2FA (TOTP)**: kompatibel dengan Google/Microsoft Authenticator, Authy, dll. Diaktifkan di *Keamanan Akun* dengan QR; tersedia 10 kode pemulihan sekali pakai. Rahasia 2FA dienkripsi (AES-256-GCM) memakai `APP_KEY`, **jangan diganti** setelah dipakai. `ADMIN_2FA_REQUIRED=1` (bawaan) mewajibkan admin mengaktifkannya; admin lain dapat mereset 2FA seorang admin dari *Keamanan Pengguna* bila ponsel dan kode pemulihannya hilang.
- **Sesi**: cookie `HttpOnly` + `SameSite=Lax` (+ `Secure` di HTTPS), berakhir setelah `SESSION_IDLE_MINUTES` tidak aktif; perubahan password, peran, atau penonaktifan akun berlaku seketika. Pakai HTTPS di produksi.

## Pengguna dari Data Karyawan & Foreman (JSA → PTW)
**Pengguna & Akses (menu Master, khusus Admin)**
- Akun **hanya dapat dibuat dari data Karyawan** (Master > Karyawan): pilih karyawan, lalu isi email / User ID, hak akses, dan password. **Nama akun diambil otomatis dari karyawan** dan ikut berubah bila nama karyawan diubah. Satu karyawan satu akun; karyawan Nonaktif tidak dapat memiliki akun aktif.
- Karyawan yang diubah menjadi **Nonaktif** atau dihapus otomatis menonaktifkan akunnya dan mengakhiri sesinya (tercatat di Jejak Audit). Mengaktifkan kembali karyawan **tidak** mengaktifkan akun otomatis; admin mengaktifkannya sendiri.
- Akun lama (mis. admin bawaan) tanpa tautan tetap bisa login, tetapi baru bisa diubah lewat menu ini setelah dipilihkan karyawannya. Daftar menampilkan jumlah akun yang belum tertaut. Untuk admin bawaan, buat dulu data karyawannya di Master > Karyawan.
- Near miss lewat HP kini mengisi kolom **Pelapor** dari karyawan yang tertaut ke akun (bukan lagi tebakan nama).

**Hak akses `foreman` (Pengawas Lapangan)**
- Berlaku untuk **semua foreman**, di departemen mana pun. Syaratnya: akun tertaut ke karyawan yang masih aktif dan **departemen karyawan terisi** (supervisor PTW ditentukan dari departemen pengaju). Hak foreman dicek setiap permintaan, bukan dari sesi.
- Foreman dapat **membuat dan mengubah JSA serta PTW miliknya sendiri** (Disusun Oleh / Pemohon terkunci ke dirinya; JSA hanya bisa diubah selama **Draft**, foreman tidak dapat menyetujui JSA sendiri). Di modul lain foreman hanya melihat, kecuali **Lapor Near Miss** yang terbuka bagi semua peran. Foreman tidak dapat menghapus data. Beranda HP (`m.php`) menampilkan tombol Buat JSA, Ajukan PTW, dan daftar PTW saya.
- **Syarat mengajukan PTW**: PTW harus memuat JSA (kolom *JSA* pada form PTW) yang **disusun foreman itu sendiri**, **lengkap** (Nama Pekerjaan, Langkah Kerja, Bahaya per Langkah, Tindakan Pengendalian terisi), dan **tidak Kedaluwarsa**. Syarat diperiksa di server saat PTW disimpan dan saat tombol *Ajukan & tanda tangani* ditekan; bila tidak terpenuhi alasannya ditampilkan. Foreman menjadi tanda tangan tahap 1 (Pengaju); tahap Supervisor → HSE → Penyetuju mengikuti aturan penanda tangan PTW di bawah, dan tinjauan mereka mencakup JSA (tampil di detail dan PDF PTW).
- **Akses menu per pengguna (diatur admin)**: menu **Pengaturan > Akses Menu User** (`akses_menu.php`, khusus Admin) menampilkan semua akun dengan tombol *N menu (default role)*. Klik untuk membuka dialog: **Default role** = hanya menu bawaan peran; **Atur manual** = menu bawaan peran (terkunci, berlabel DEFAULT) ditambah menu tambahan lewat **tanda centang**. Admin selalu memiliki semua menu. Menu bawaan tiap peran diubah di `menu_role_defaults()` pada `includes/menu_akses.php` (admin & HSE Manager: semua menu; supervisor, foreman, viewer: sebagian). Pembatasan dicek di server (`menu_require()`) pada halaman modul dan halaman detailnya; dokumen yang menunggu tanda tangan pengguna tetap bisa dibuka dari kotak masuk Persetujuan. Perubahan tercatat di Jejak Audit. Database lama: kolom `users.menu_mode` & `users.menu_extra` dibuat otomatis, atau jalankan `migrate_menu_akses.sql`.
- **Akses pengajuan PTW (diatur admin)**: menu **Pengaturan > Akses Pengajuan PTW** (`ptw_akses.php`, khusus Admin) menampilkan karyawan aktif dengan **kotak centang**. Hanya karyawan yang dicentang yang dapat membuat dan mengajukan PTW (dicek di server dari karyawan yang tertaut ke akun, berlaku untuk semua peran). Bisa dicari / difilter per departemen, ada "pilih semua yang tampil", dan setiap pemberian / pencabutan tercatat di Jejak Audit. Saat pembaruan pertama, foreman yang sudah ada otomatis dicentang agar alur lama tidak terputus. Database lama: kolom `employees.ptw_submit` dibuat otomatis, atau jalankan `migrate_ptw_akses.sql`.
- **JSA otomatis**: kolom **Departemen** dan **Disusun Oleh** pada JSA tidak bisa diisi manual. JSA baru terisi dari karyawan yang tertaut ke akun pembuat (departemennya, dan NIK / id + namanya). Saat JSA diubah, nilai tersimpan dipertahankan. Akun tanpa tautan karyawan atau karyawan tanpa departemen tidak dapat menyimpan JSA sampai datanya dilengkapi.
- **Siapa yang boleh menandatangani tiap tahap PTW** (dicek di server dari data karyawan yang tertaut ke akun, selain hak akses):

  | Tahap | Syarat penanda tangan |
  | --- | --- |
  | 1 Pengaju | Akun yang karyawannya tercatat sebagai **Pemohon** (pengaju = pengguna itu sendiri). Foreman: Pemohon terkunci ke dirinya. |
  | 2 Supervisor | Hak akses `supervisor` (atau `admin`) **dan berasal dari departemen yang sama dengan Pemohon**. |
  | 3 HSE | Hak akses `hse_manager` (atau `admin`) **dan berasal dari departemen HSE & Kualitas** (kode `HSE`, atau nama memuat "HSE" dan "Kualitas"). |
  | 4 Penyetuju | Karyawan **berjabatan** Project Manager, Manajer Area (Area Manager), Superintendent, Supervisor Fasilitas, atau Supervisor Operasional, apa pun hak aksesnya. Bila kolom *Penyetuju* pada PTW diisi, hanya orang itu yang bisa menandatangani. |

  Kolom *Penyetuju* di form PTW hanya menampilkan karyawan aktif dengan jabatan di atas, dan server menolak penyetuju lain. Jabatan harus sama persis (mis. "Assistant Project Manager" tidak lolos); isi dalam kurung dicocokkan juga ("Manajer Area (Area Manager)"). Ubah daftar jabatan lewat `PTW_APPROVER_POSITIONS` di `.env`. Aturan pemisahan tugas tetap berlaku (satu pengguna tidak menandatangani dua tahap). Akun tanpa tautan karyawan (mis. admin lama) tidak dapat menandatangani PTW sampai ditautkan.
- **JSA terkunci**: JSA yang dipakai PTW berstatus diproses / disetujui tidak bisa diubah isinya (dan JSA yang dipakai PTW mana pun tidak bisa dihapus). Ubah lewat *Tarik persetujuan* PTW lebih dulu. Pemilihan JSA pada PTW juga terkunci setelah diajukan.
- Opsi `.env`: `PTW_JSA_ALL_ROLES=1` mewajibkan JSA lengkap untuk semua peran pengaju; `PTW_JSA_MUST_BE_APPROVED=1` mewajibkan status JSA *Disetujui* (bawaan: Draft atau Disetujui diterima, karena modul JSA belum punya alur persetujuan sendiri; HSE / supervisor dapat menyetujuinya dari menu JSA).
- PTW lama tanpa JSA tetap berlaku; syarat hanya diterapkan pada pengajuan baru oleh foreman (dan semua peran bila `PTW_JSA_ALL_ROLES=1`).
- **Sudah punya database lama?** Kolom `users.employee_id` dan `permits.jsa_id` dibuat otomatis saat pengguna pertama login setelah pembaruan. Bila user MySQL tak punya hak ALTER, jalankan `migrate_foreman.sql`. Instalasi baru cukup mengimpor `database.sql`.

## Perlindungan Data Pribadi (UU No. 27 Tahun 2022)
Grup menu **Perlindungan Data Pribadi (UU PDP)** (bawaan hanya Admin dan HSE Manager; akun lain diberi lewat Akses Menu User). Aplikasi membantu mendokumentasikan dan mengendalikan; dasar hukum, lama retensi, dan keputusan lapor tetap ditetapkan perusahaan (konsultasikan dengan penasihat hukum / pejabat PDP).
- **Catatan Pemrosesan Data (ROPA)**: tiap kegiatan memuat tujuan, subjek data, kategori data, dasar pemrosesan, penerima, lokasi simpan, jadwal retensi, pengamanan, dan DPIA. Pemrosesan data spesifik (kesehatan, biometrik) wajib DPIA dan tidak dapat berstatus Aktif tanpa dasar pemrosesan, jadwal retensi, pengamanan, dan tanggal DPIA.
- **Jadwal Retensi** dan **Laporan Retensi Data** (`pdp_retensi.php`): lama simpan per jenis data (MCU, penyakit akibat kerja, insiden, pelatihan, tamu, karyawan nonaktif, foto karyawan nonaktif) dipindai otomatis untuk menampilkan data yang sudah lewat masa retensi. Laporan hanya menampilkan; penghapusan atau anonimisasi dilakukan manual lewat modul asalnya.
- **Insiden Kebocoran Data Pribadi**: batas pemberitahuan 3 x 24 jam dihitung otomatis dari tanggal dan jam diketahui. Pengingat merah saat batas terlewat. Insiden tidak dapat ditutup sebelum pemberitahuan ke subjek data dan Lembaga PDP tercatat beserta isinya; pemberitahuan terlambat wajib disertai alasan; insiden yang sudah ditangani tidak dapat dihapus.
- **Pemisahan akses data medis**: menu Hasil MCU dan Penyakit Akibat Kerja tidak lagi bawaan peran Supervisor (hanya Admin dan HSE Manager; akun lain via Akses Menu User). Setiap pembukaan daftar atau data medis dicatat di Jejak Audit dengan aksi *Akses data*; pengingat jadwal MCU (memuat nama karyawan) hanya tampil bagi pemegang menu MCU. Foto karyawan hanya dapat dibuka pemegang menu Karyawan atau karyawan yang bersangkutan.
- **Database lama**: tabel `pdp_retention`, `pdp_ropa`, `pdp_breaches` dibuat otomatis saat login pertama; bila tanpa hak CREATE jalankan `migrate_pdp.sql`.

## Laporan HSE Harian, Mingguan & Bulanan
Menu **Overview > Laporan HSE Harian/Mingguan/Bulanan** (`hse_report.php`, logika di `includes/hse_report.php`). Tidak ada tabel atau input baru: seluruh angka dihitung otomatis dari modul yang sudah ada.
- **Periode**: Harian (satu tanggal), Mingguan (Senin-Minggu dari tanggal yang dipilih), Bulanan (pilih bulan).
- **Isi**: Insiden & near miss (per kategori / keparahan, hari hilang, pembanding periode sebelumnya), PTW berlaku (jenis, status, kerja berisiko tinggi, uji gas), inspeksi area & aset, temuan audit & CAPA (baru, selesai, terbuka, lewat tenggat), tamu / kontraktor & induksi, pelatihan, simulasi darurat, limbah, serta LTIFR / severity rate dan hari tanpa LTI (LTIFR butuh jam kerja bulan itu di menu Jam Kerja).
- **Keluaran**: tampilan layar, **Cetak / PDF** lewat browser (kop perusahaan + kolom tanda tangan), dan **CSV** (`&csv=1`, aman dari formula injection). Unduhan CSV tercatat di Jejak Audit.
- **Akses**: kunci menu `hse_report`; bawaan untuk Admin, HSE Manager, dan Supervisor (grup Overview), dapat diberikan ke akun lain lewat Akses Menu User.
- Bagian yang tabelnya belum ada ditampilkan "tidak tersedia" tanpa membuat laporan gagal. Definisi LTI = insiden dengan hari hilang > 0.

### Mandat HSE Officer per Site
Menu **Pengaturan > Mandat HSE Officer per Site** (`hse_mandat.php`, khusus Admin dan HSE Manager; logika di `includes/hse_mandat.php`). HSE Manager menugaskan HSE Officer untuk tiap site / lokasi; Officer **Utama** menjadi penanggung jawab dan satu-satunya yang dapat mengesahkan Formulir HSE Harian site itu, **Pendamping** membantu mengisi.
- **Site** (`hse_sites`): nama, kode, nama proyek (muncul di kop formulir), dan kata kunci lokasi. Modul **insiden, PTW, inspeksi, CAPA, temuan audit, simulasi, tamu, limbah, pelatihan, dan jam kerja** kini punya kolom **Site** di formulirnya (kolom `site_id`, dibuat otomatis). Laporan HSE menyaring berdasarkan kolom itu; untuk data lama tanpa Site, insiden / PTW / inspeksi tetap ikut bila kolom lokasinya memuat kata kunci site. Data lain yang belum diberi Site tidak ikut saat satu site dipilih.
- **Mandat** (`hse_mandates`): site, HSE Officer, peran, masa tugas. Dicek di server: penerima harus HSE Officer aktif di departemen HSE & Kualitas; satu Officer Utama per site pada tanggal yang sama; tanpa mandat ganda yang beririsan. Pencabutan hanya mengubah status ke *Dicabut* (riwayat tetap).

### Formulir HSE Harian (per site per tanggal)
Menu **Overview > Formulir HSE Harian** (`hse_daily.php`, logika `includes/hse_daily.php`), mengikuti format formulir HSE: 1 cuaca per jam, 2 aktivitas kerja, 3 manpower & safe man-hours, 4 informasi kecelakaan / insiden, 5 temuan unsafe action & condition, 6 housekeeping, serta kolom Dibuat / Diperiksa / Diketahui / Disetujui. Tombol **Unduh PDF** (`hse_daily_pdf.php`, memakai data tersimpan; laporan yang sudah disahkan memakai snapshot beku beserta segel dan nama penanda tangan) dan tombol Cetak lewat browser.
- **Otomatis dari modul lain**: jumlah Fatality / LTI / RWC / MTI / First aid / Nearmis (modul Insiden, kategori + tanggal + site), baris temuan (near miss dan temuan audit pada tanggal itu), dan akumulasi safe man-hours sejak LTI terakhir. **Diisi manual**: cuaca, aktivitas, manpower per perusahaan (man-hours = orang x jam kerja), housekeeping, temuan lapangan tambahan.
- **Pengesahan**: hanya HSE Officer **Utama yang bermandat di site itu pada tanggal tersebut** (dan masih HSE Officer aktif) yang dapat menekan *Sahkan*. Admin dan HSE Manager **tidak** dapat mengesahkan atas nama Officer. Butuh konfirmasi password (+ kode 2FA bila aktif). Syarat isi: cuaca, aktivitas, manpower, dan semua butir housekeeping terisi; tanggal tidak boleh di masa depan.
- Setelah disahkan isi **terkunci**, angka otomatis dibekukan ke snapshot, dan diberi **segel HMAC** (APP_KEY) yang dicek ulang setiap laporan dibuka. HSE Manager / admin menandai *Diperiksa* dan dapat *menarik pengesahan* (alasan wajib, tercatat di Jejak Audit). Kolom Diketahui dan Disetujui dibiarkan untuk tanda tangan basah.
- Laporan Mingguan / Bulanan menampilkan rekap kelengkapan: berapa laporan harian sudah disahkan dari yang seharusnya, total man-hours dan hari-orang.
- Nomor / revisi / tanggal berlaku formulir diatur lewat `.env`: `HSE_FORM_NO`, `HSE_FORM_REV`, `HSE_FORM_EFFECTIVE`.
- Officer bermandat boleh membuka Formulir HSE Harian dan Laporan HSE walau menunya belum diberikan di Akses Menu User. Agar menunya tampil di sidebar, berikan lewat Akses Menu User atau pakai peran supervisor.
- Semua perubahan tercatat di Jejak Audit. Tabel & kolom dibuat otomatis, atau jalankan `migrate_hse_mandat.sql`.

## Management of Change (MOC)
Menu **Manajemen Risiko > Management of Change (MOC)** dan **Tindak Lanjut MOC**. Memenuhi ISO 45001:2018 klausul 8.1.3 dan ISO 14001:2015 klausul 8.1: perubahan terencana (proses, peralatan, material, organisasi, prosedur, peraturan, kontraktor) dinilai risikonya, disetujui, dilaksanakan terkendali, lalu ditinjau efektivitas dan dampak tak terdugaannya.
- **Alur status**: Draft → Penilaian Risiko → Menunggu Persetujuan → Disetujui → Implementasi → Verifikasi → Ditutup (di luar jalur: Ditolak, Dibatalkan). *Menunggu Persetujuan / Disetujui / Ditolak* ditetapkan otomatis oleh tanda tangan digital dan tidak bisa dipilih manual.
- **Persetujuan 4 tahap** memakai mesin yang sama dengan PTW / CAPA / Insiden (Pengaju → Supervisor → HSE → Penyetuju; konfirmasi password + 2FA, rantai hash, verifikasi publik di `verify_sign.php`). Panel ada di `moc_view.php`; PDF di `moc_pdf.php` memuat stempel tanda tangan. Isi yang sudah ditandatangani (judul, jenis, sifat, uraian, alasan, jadwal, dampak, penilaian risiko, pengendalian) terkunci; ubah lewat *Tarik persetujuan*. Perlu `APP_KEY` di `.env`.
- **Syarat mengajukan**: uraian, alasan, rencana mulai, dampak K3 / lingkungan / mutu / hukum, hasil penilaian risiko, pengendalian, konsultasi pekerja, kebutuhan pelatihan, kontraktor terdampak, dan PIC terisi. Perubahan berisiko Sedang / Tinggi tidak boleh berstatus konsultasi *Belum* (ISO 45001 5.4).
- **Tingkat risiko otomatis**: dampak tertinggi dari K3 / lingkungan / mutu; dampak persyaratan hukum "Ya" menaikkan minimal ke Sedang. Kolom HIRA terkait menautkan ke register HIRA.
- **Sifat perubahan**: *Permanen*; *Sementara* wajib punya batas waktu berakhir (pengingat saat ≤ 14 hari dan saat terlewat); *Darurat* boleh masuk Implementasi sebelum persetujuan lengkap (Uraian dan Penilaian Risiko tetap wajib), tetapi persetujuan susulan wajib lengkap sebelum Ditutup dan muncul pengingat merah selama belum lengkap.
- **Implementasi** hanya bila tindak lanjut fase *Sebelum Implementasi* (pelatihan, revisi SOP / JSA / HIRA, pemasangan pengendalian) sudah Selesai. Tindak lanjut yang diselesaikan wajib memuat bukti, dan fase *Sebelum Implementasi* harus jatuh tempo paling lambat pada rencana mulai MOC.
- **Penutupan** wajib: Tanggal Implementasi, PSSR (Sudah; *Tidak Diperlukan* hanya untuk risiko Rendah), Tinjauan Efektivitas, kajian Dampak Tak Terduga, dan semua tindak lanjut Selesai. MOC yang sudah punya tindak lanjut atau tanda tangan tidak dapat dihapus (jejak audit); gunakan status Dibatalkan.
- **Dashboard & pengingat**: kartu MOC di beranda; pengingat untuk perubahan sementara melewati batas, tindak lanjut terlambat, MOC melewati rencana selesai, dan MOC Darurat belum disetujui. Hak akses menu mengikuti grup *Manajemen Risiko* (admin, HSE Manager, supervisor).
- **Database lama**: tabel `moc_requests` dan `moc_tasks` dibuat otomatis saat pengguna pertama login; bila user MySQL tak punya hak CREATE, jalankan `migrate_moc.sql`. Instalasi baru cukup mengimpor `database.sql`.

## Izin Kerja (PTW): QR Code & PDF
Menu **Manajemen Risiko > Izin Kerja (PTW)**. Setiap izin punya kode verifikasi acak (32 karakter, tidak bisa ditebak).
- **PTW Ruang Terbatas (Confined Space)**: (1) **Foreman wajib mengisi Standby Man** (kolom pada form PTW; wajib untuk jenis "Ruang Terbatas", dicek saat simpan dan saat pengajuan). (2) **HSE yang menyetujui wajib membuat form Gas Testing Result** di bagian *Gas Testing Result* pada `ptw_view.php` (hanya pengguna departemen HSE & Kualitas; disimpan lewat `ptw_gas.php`). Tahap **HSE tidak dapat ditandatangani** sebelum ada hasil **Aman** yang dibuat penanda tangan itu sendiri. Hasil Aman/Tidak Aman dinilai server dari bacaan O2, LEL, H2S, CO (bawaan O2 19,5-23,5%, LEL ≤10%, H2S ≤10 ppm, CO ≤25 ppm; ubah lewat `PTW_GAS_*` di `.env` sesuai prosedur perusahaan). Hasil uji menjadi lampiran di PDF PTW dan tercatat di Jejak Audit. Database lama: otomatis, atau jalankan `migrate_ptw_cs.sql`.
- **Lihat & QR**: ikon dokumen pada daftar, atau `ptw_view.php?id=…` (detail lengkap + QR Code + tombol *Unduh PDF*).
- **Unduh PDF**: ikon unduh pada daftar, atau `ptw_pdf.php?id=…` (A4, berisi QR vektor, checklist, kotak tanda tangan; izin yang belum disetujui / ditolak / kedaluwarsa diberi watermark). Dibuat langsung oleh PHP, tanpa library tambahan.
- **Verifikasi publik**: QR membuka `verify_ptw.php?t=KODE` tanpa login. Hanya menampilkan nomor, jenis pekerjaan, lokasi, status, dan masa berlaku. Pemohon, uraian, dan tindakan pencegahan hanya terlihat setelah login (tombol *Masuk untuk detail penuh* kembali ke izin yang sama setelah login).
- Status keabsahan dihitung otomatis: **Izin berlaku** (Disetujui dan dalam periode), **Belum berlaku**, **Masa berlaku berakhir**, **Menunggu persetujuan**, **Ditolak**, **Pekerjaan selesai**.

**Wajib untuk produksi:** isi `APP_URL` di `.env` dengan alamat publik aplikasi (mis. `https://erp.perusahaan.co.id/qhses`).
Bila kosong, alamat dideteksi dari browser sehingga QR bisa berisi `localhost` dan tidak terbuka dari ponsel.

**Sudah punya database lama?** Jalankan `migrate_ptw.sql` sekali di phpMyAdmin (menambah kolom Penyetuju, Uraian Pekerjaan, dan kode verifikasi tanpa menghapus data).
Instalasi baru cukup mengimpor `database.sql`.

## Persetujuan Bertingkat & Tanda Tangan Digital (PTW, CAPA, Laporan Insiden)
Menu **Persetujuan** (kotak masuk) dan panel *Persetujuan* di halaman detail `ptw_view.php`, `capa_view.php`, `record_view.php?e=incident`.
- **Alur**: Pengaju → Supervisor → HSE → Penyetuju (4 tahap, berurutan). Peran yang boleh menandatangani tiap tahap diatur di `approval_step()` pada `includes/approval.php`; untuk PTW ditambah syarat departemen / jabatan di `ptw_signer_problem()` pada `includes/access.php` (lihat bagian hak akses foreman).
- **Tanda tangan tanpa gambar**: penanda tangan memasukkan ulang password (dan kode 2FA bila aktif). Hasilnya **stempel teks**: nama + tanggal & jam WIB + **kode verifikasi** `XXXX-XXXX-XXXX`, tercetak di kotak persetujuan pada PDF PTW, CAPA, dan Laporan Insiden (termasuk rekap bulanan).
- **Aksi**: Ajukan (= tanda tangan Pengaju), Tanda tangan, Tolak (alasan wajib), Tarik persetujuan (alasan wajib). Satu pengguna tidak boleh menandatangani dua tahap pada dokumen yang sama (pemisahan tugas); longgarkan dengan `APPROVAL_ALLOW_SAME_SIGNER=1`.
- **Isi terkunci**: setelah diajukan, field utama dokumen tidak bisa diubah. Ubah lewat *Tarik persetujuan* lalu ajukan ulang. Status PTW *Disetujui* / *Ditolak* hanya ditetapkan oleh alur ini.
- **Anti-pemalsuan**: tabel `approval_signatures` hanya-tambah, tiap baris menyimpan sidik isi dokumen dan sidik baris sebelumnya (rantai). Kode verifikasi = HMAC dengan `APP_KEY`, jadi tidak bisa dibuat tanpa kunci server. Bila isi berubah atau data diubah langsung di database, PDF dan halaman detail menampilkan peringatan merah.
- **Verifikasi publik**: `verify_sign.php?c=KODE` (tanpa login; dibatasi percobaan) menampilkan jenis & nomor dokumen, nama, tahap, waktu, dan apakah isi dokumen masih sama.
- **Wajib**: `APP_KEY` di `.env` terisi (`php -r "echo bin2hex(random_bytes(32));"`) dan jangan diganti setelah dipakai, karena kode lama jadi tidak valid. Tabel dibuat otomatis; bila user MySQL tidak punya hak CREATE jalankan `migrate_approval.sql`. Disarankan mencabut hak UPDATE/DELETE atas `approval_signatures` dari user aplikasi.
- **PTW lama** yang sudah Disetujui/Selesai ditandai "Disetujui manual (sebelum alur digital)" dan tetap memakai kotak tanda tangan basah.

## Mobile / PWA untuk Lapangan
Aplikasi bisa dipasang di layar HP (Android: Chrome > *Pasang aplikasi*; iPhone: Safari > Bagikan > *Tambah ke Layar Utama*) dan punya halaman khusus lapangan.
- **Beranda Lapangan** (`m.php`, menu *Lapangan (HP)*): tombol besar Lapor Near Miss dan Scan QR, antrean laporan yang belum terkirim, draf inspeksi, dan dokumen yang menunggu tanda tangan. Di layar sempit semua halaman punya navigasi bawah.
- **Lapor Near Miss** (`lapor.php`): foto dari kamera/galeri (dikecilkan di HP ke maks. 1600 px), lokasi, cerita singkat, potensi keparahan. Hasilnya Laporan Insiden berkategori *Near Miss* (nomor `INC-…`, status *Dilaporkan*, foto tersimpan sebagai *Lokasi Kejadian*, kolom pelapor terisi bila nama akun cocok dengan satu karyawan). **Semua peran yang login boleh melapor near miss**, termasuk *viewer*; peran itu tetap tidak bisa membuat jenis data lain.
- **QR aset**: tiap aset (menu *Aset Keselamatan*) punya kode acak 32 karakter. *Label QR* (`aset_qr.php?all=1`, atau ikon QR per baris) mencetak label A4 untuk ditempel pada aset. Memindai QR membuka `scan.php?t=…`: penginspeksi (admin / HSE manager / supervisor) **langsung masuk form inspeksi** (draf yang sudah ada dilanjutkan, bukan dibuat ganda); peran lain melihat info aset dan tombol *Laporkan masalah di aset ini*. Belum login: diminta login lalu kembali ke QR yang sama. Menu *Scan QR Aset* membuka kamera di dalam aplikasi (butuh browser dengan `BarcodeDetector`, mis. Chrome Android); di browser lain pakai aplikasi Kamera bawaan HP atau ketik kode aset.
- **Saat sinyal lemah / offline**: halaman beranda dan form lapor tetap terbuka, dan laporan near miss **disimpan lebih dulu di HP (IndexedDB)** lalu dikirim otomatis begitu sinyal kembali. Pengiriman ulang aman (UUID mencegah laporan ganda). Yang **tidak** jalan offline: inspeksi aset, scan QR, persetujuan, dan halaman lain (butuh internet). Android bisa mengirim saat aplikasi dibuka kembali; iOS juga hanya saat aplikasi dibuka.
- **Keamanan**: service worker hanya menyimpan berkas statis dan 2 halaman (`m.php`, `lapor.php`); halaman dokumen, foto, dan data lain tidak pernah disimpan di HP. Salinan halaman dihapus saat keluar akun atau membuka halaman login. Laporan yang masih antre tetap ada di HP sampai terkirim; di HP bersama, kirim dulu sebelum keluar akun. Pembatasan: 30 laporan/jam/pengguna, 10 foto/laporan.
- **Wajib untuk produksi**: **HTTPS** (tanpa HTTPS browser tidak mau memasang PWA, menjalankan service worker, atau membuka kamera pemindai; `localhost` dikecualikan) dan `APP_URL` terisi agar QR pada label berisi alamat publik. Ikon aplikasi ada di `assets/icons/`; nama aplikasi mengikuti menu *Branding & Logo*.
- **Sudah punya database lama?** Tabel `mobile_submissions` dan kolom `equipment.qr_token` dibuat otomatis saat pertama dipakai. Bila user MySQL tak punya hak CREATE / ALTER, jalankan `migrate_mobile.sql`. Fitur lapor membutuhkan `migrate_records.sql` (foto insiden) yang sama dengan desktop.
- Setelah memperbarui aplikasi, ubah konstanta `VER` di `sw.js` bila berkas statis berubah agar HP mengambil versi baru.

## Karyawan: Foto, Kartu ID, QR Code & PDF
Menu **Master > Karyawan**. Setiap karyawan punya foto, Kartu ID ber-QR, dan tombol unduh PDF.
- **Foto**: diunggah dari form Tambah/Ubah karyawan, atau dari halaman Kartu ID (`karyawan_view.php?id=…`, ikon dokumen pada daftar). Foto otomatis dipotong potret 3:4 (480 x 640 px), EXIF dibuang, disimpan sebagai JPG bernama acak di `uploads/emp/` (folder diblokir dari akses langsung). Di ponsel, tombol pilih foto juga membuka kamera. Foto internal hanya tampil lewat `emp_photo.php` yang mewajibkan login.
- **Kartu ID**: halaman detail menampilkan pratinjau kartu depan & belakang, QR Code, dan data karyawan.
- **Desain Kartu ID (gambar latar)**: tombol *Desain Kartu ID* di menu Karyawan (atau `karyawan_desain.php`) untuk mengunggah gambar latar kartu **depan** dan **belakang**. Berlaku untuk semua karyawan, di pratinjau layar maupun PDF. Gambar otomatis dipotong tengah ke rasio CR80 potret (638 x 1011 px), diubah ke JPG bernama acak di `uploads/emp/` dan dilayani lewat `karyawan_bg.php` (wajib login). Bila latar terpasang, pita teal standar diganti gambar; kotak foto dan kotak QR tetap putih. Warna teks dapat *Otomatis* (dari kecerahan gambar), *Gelap*, atau *Putih*. Tanpa latar, kartu memakai desain standar. Hanya Admin, HSE Manager, dan Supervisor yang dapat mengubah; semua perubahan tercatat di Jejak Audit. Disimpan di tabel `app_settings` (dibuat otomatis, atau jalankan `migrate_branding.sql`).
- **Unduh PDF**: tombol *Unduh PDF Kartu* (atau ikon unduh pada daftar, atau `karyawan_pdf.php?id=…`; `?inline=1` untuk pratinjau). A4 berisi kartu depan & belakang **berukuran asli CR80 (54 x 85,6 mm)** lengkap dengan tanda potong. Cetak pada skala 100%.
- **Verifikasi publik**: QR membuka `verify_karyawan.php?t=KODE` **tanpa login**. Menampilkan foto, nama, NIK tersamar (hanya 3 karakter terakhir), jabatan, departemen, dan status (**Karyawan aktif** / **Kartu tidak berlaku** untuk status Nonaktif). No. HP, tanggal masuk, dan data lain tidak ditampilkan. Foto pada halaman publik hanya bisa diambil dengan kode QR yang sah.
- **Kode verifikasi**: acak 32 karakter, tidak bisa ditebak. Bila kartu hilang, tombol *Terbitkan ulang QR* membuat kode baru dan QR pada kartu lama langsung tidak berlaku.
- **Wajib untuk produksi**: isi `APP_URL` di `.env` (sama seperti PTW) agar QR tidak berisi `localhost`.
- **Persyaratan**: ekstensi PHP **GD** aktif (dipakai untuk memotong foto; `exif` opsional untuk memutar foto ponsel). Pada Nginx, tambahkan `location /uploads/ { deny all; }` (sudah mencakup `uploads/emp/`).
- **Sudah punya database lama?** Jalankan `migrate_idcard.sql` sekali di phpMyAdmin (menambah kolom `photo_file` dan `verify_token`, lalu mengisi kode untuk semua karyawan yang ada). Instalasi baru cukup mengimpor `database.sql`.

## CAPA: Foto, Cetak & PDF
Menu **Manajemen Insiden > Tindakan Korektif (CAPA)**.
- **Foto dokumentasi**: tiap CAPA bisa dilampiri foto **Sebelum** (kondisi temuan) dan **Sesudah** (bukti penyelesaian), baik dari form Tambah/Ubah maupun dari halaman detail (`capa_view.php?id=…`, ikon dokumen pada daftar; ada angka jumlah foto). Di ponsel, tombol pilih foto juga membuka kamera. Keterangan per foto bisa diisi di halaman detail.
- **Aturan penutupan**: CAPA tidak dapat disimpan sebagai **Selesai** (atau diisi Tanggal Selesai) bila belum ada minimal satu foto.
- **Cetak**: tombol *Cetak* di halaman detail membuka dialog cetak browser dengan tata letak A4 khusus (menu disembunyikan, foto 2 kolom, kolom tanda tangan PIC / HSE / Manajer).
- **Unduh PDF**: tombol *Unduh PDF* atau `capa_pdf.php?id=…` (A4, beberapa halaman bila foto banyak; berisi data CAPA, foto beserta keterangan, kotak pengesahan, nomor halaman). Dibuat langsung oleh PHP tanpa library tambahan; `?inline=1` untuk pratinjau di browser.
- **Penyimpanan foto**: foto diubah ke JPG, diperkecil (sisi terpanjang 1600 px), metadata EXIF dibuang, disimpan di `uploads/capa/` dengan nama acak. Folder ini diblokir dari akses langsung (`.htaccess`); foto hanya tampil lewat `capa_photo.php` yang mewajibkan login. Maksimum 20 foto per CAPA, 12 MB per file.
- **Persyaratan**: ekstensi PHP **GD** aktif (bawaan XAMPP; `exif` opsional untuk memutar foto ponsel otomatis). Tanpa GD hanya JPG yang diterima. Folder `uploads/` harus bisa ditulis oleh web server. Bila unggah banyak foto gagal, naikkan `upload_max_filesize` dan `post_max_size` di `php.ini`.
- **Sudah punya database lama?** Jalankan `migrate_capa.sql` sekali di phpMyAdmin (menambah tabel `capa_photos`). Instalasi baru cukup mengimpor `database.sql`.
- Bila memakai Nginx (bukan Apache), `.htaccess` tidak berlaku: tambahkan `location /uploads/ { deny all; }` pada konfigurasi server.

## Laporan Insiden & RCA: Foto, Cetak, PDF & Rekap Bulanan
Menu **Manajemen Insiden > Laporan Insiden** dan **Investigasi Insiden** (Investigasi = Root Cause Analysis / RCA).
- **Foto wajib**: Laporan Insiden tidak dapat disimpan tanpa minimal satu foto. RCA wajib punya minimal satu foto bukti begitu **Akar Penyebab** diisi atau status **Selesai**.
- **Jenis foto**: Insiden: *Lokasi Kejadian*, *Kondisi / Dampak*, *Tindakan Segera*. RCA: *Bukti Lapangan*, *Diagram RCA* (foto 5 Why / fishbone), *Akar Penyebab*. Unggah dari form Tambah/Ubah atau dari halaman detail (`record_view.php?e=incident|investigation&id=…`, ikon dokumen pada daftar; angka = jumlah foto). Keterangan per foto diisi di halaman detail.
- **Per laporan**: tombol *Cetak* (dialog cetak A4 dengan kolom tanda tangan) dan *Unduh PDF* (`record_pdf.php?e=…&id=…`). PDF dan halaman insiden otomatis menyertakan RCA terkait beserta fotonya.
- **Per bulan**: tombol *Rekap Bulanan* di atas daftar (pilih bulan) atau `report_month.php?e=incident|investigation&month=YYYY-MM`. Isinya ringkasan (jumlah per kategori / keparahan / status, hari kerja hilang, laporan tanpa foto), daftar, lalu tiap laporan satu halaman lengkap dengan foto. Tombol *Cetak* dan *Unduh PDF* (`report_month_pdf.php?e=…&month=…`). Bulan ditentukan dari Tanggal Kejadian (insiden) atau Tanggal Investigasi (RCA).
- **Penyimpanan foto**: sama seperti CAPA (JPG, maks. 1600 px, EXIF dibuang, nama acak) di `uploads/rec/`, hanya tampil lewat `record_photo.php` yang wajib login. Maks. 20 foto per laporan. Di PDF foto diperkecil ke 900 px agar berkas tidak terlalu besar; rekap bulan dengan ratusan foto bisa butuh `memory_limit` PHP lebih besar (halaman sudah meminta 512 MB).
- **Sudah punya database lama?** Jalankan `migrate_records.sql` sekali di phpMyAdmin (menambah tabel `record_photos`). Data insiden lama tanpa foto tetap tampil, tetapi baru bisa disimpan ulang setelah diberi foto. Instalasi baru cukup mengimpor `database.sql`.
- Pada Nginx, blokir juga `location /uploads/ { deny all; }` (sudah mencakup `uploads/rec/`).

## Inspeksi Aset Keselamatan: Checklist, CAPA Otomatis & Mitigasi Proaktif
Menu **Inspeksi & Kepatuhan > Inspeksi Aset** (`inspeksi_aset.php`) dan **Template Checklist**.

**Alur kerja**
1. **Template Checklist**: buat daftar periksa per tipe aset (APAR, Hydrant, P3K, Eye Wash, Detektor Asap, Alat Angkat sudah tersedia sebagai contoh). Tiap template punya frekuensi inspeksi (hari) dan butir pemeriksaan; butir bisa ditandai **Kritis**. Kelola butir lewat ikon dokumen pada daftar template (`checklist_view.php`); template bisa digandakan.
2. **Mulai inspeksi**: pilih aset (template dipilih otomatis sesuai tipe aset, atau manual). Sistem membuat draf berisi salinan butir template, jadi perubahan template tidak mengubah riwayat. Satu aset hanya punya satu draf aktif.
3. **Isi checklist** (`asset_inspect.php?id=…`, nyaman di ponsel): tiap butir *Sesuai / Tidak Sesuai / N/A*, catatan, dan foto bukti (tombol foto membuka kamera). Simpan draf kapan saja.
4. **Selesaikan inspeksi**: syarat semua butir terjawab, dan tiap butir *Tidak Sesuai* wajib berisi catatan + minimal satu foto. Setelah itu sistem otomatis:
   - menghitung **skor** (Sesuai / (Sesuai + Tidak Sesuai)) dan **hasil**: *Lulus*, *Perlu Tindak Lanjut* (ada temuan), atau *Tidak Lulus* (ada temuan kritis);
   - menerbitkan **CAPA** untuk tiap butir Tidak Sesuai (sumber *Inspeksi*, tertaut ke inspeksi dan aset, foto temuan disalin sebagai foto *Sebelum*, PIC sesuai pilihan di form). Target: **7 hari** untuk butir kritis, **30 hari** untuk butir lain;
   - memperbarui **Aset Keselamatan**: Inspeksi Terakhir, Inspeksi Berikutnya, dan Kondisi (*Baik* / *Perlu Perbaikan* / *Rusak* bila ada temuan kritis). Bila ada temuan, inspeksi ulang dijadwalkan lebih cepat: ≤ 7 hari (kritis) atau ≤ 14 hari (biasa), tidak melebihi frekuensi template. Inspeksi dengan tanggal lampau tidak memundurkan data aset.
5. **Lacak tindakan korektif**: halaman inspeksi menampilkan kode, status, dan keterlambatan CAPA tiap butir (tautan ke `capa_view.php`); CAPA tetap memakai aturan foto penutupan yang sudah ada. Setelah semua CAPA selesai, gunakan **Inspeksi ulang aset ini** untuk verifikasi dan memulihkan kondisi aset ke Baik.
6. **Cetak / PDF**: `asset_inspect_pdf.php?id=…` (checklist, tindak lanjut CAPA, foto bukti, kolom pengesahan). `?inline=1` untuk pratinjau.

**Dashboard & pengingat**
- Halaman Inspeksi Aset: kepatuhan jadwal (%), aset terlambat / jatuh tempo ≤ 7 hari, aset tidak laik, CAPA aset terbuka & terlambat, aset **menunggu verifikasi ulang** (CAPA selesai tetapi kondisi belum Baik), tren inspeksi & temuan 6 bulan, hasil 90 hari, kepatuhan per tipe aset, serta tabel **Prioritas Inspeksi** dengan tombol langsung *Inspeksi*.
- Dashboard utama menampilkan 4 KPI inspeksi aset. Lonceng pengingat kini juga memuat aset berstatus Rusak / Perlu Perbaikan dan tautan jadwal mengarah ke riwayat aset.
- Pada daftar Aset Keselamatan ada ikon baru untuk membuka inspeksi dan riwayat aset.

**Penyimpanan foto**: sama seperti CAPA (JPG, maks. 1600 px, EXIF dibuang, nama acak) di `uploads/insp/`, hanya tampil lewat `asset_inspect_photo.php` yang wajib login. Maks. 8 foto per butir. Pada Nginx tambahkan `location /uploads/ { deny all; }` (sudah mencakup `uploads/insp/`).

**Hak akses**: lihat = semua peran; isi / selesaikan inspeksi, kelola template = admin, hse_manager, supervisor; hapus inspeksi = admin, hse_manager. Aset yang sudah punya riwayat inspeksi tidak dapat dihapus (jejak audit).

**Sudah punya database lama?** Jalankan `migrate_inspeksi.sql` sekali di phpMyAdmin (menambah 5 tabel, kolom tautan pada `capa`, dan 6 template contoh). Bila `ALTER TABLE capa` melaporkan *Duplicate column*, kolom sudah ada dan aman diabaikan. Instalasi baru cukup mengimpor `database.sql`.

## Branding & Logo (menu Pengaturan)
Menu **Pengaturan > Branding & Logo** (khusus **Admin**) mengubah identitas aplikasi tanpa menyentuh kode:
- **Nama brand** (default `PADLI`) dan **Nama sistem** (default `QHSES ERP SYSTEM`) tampil di sidebar, halaman login, dan judul tab.
- **Nama perusahaan di dokumen** tampil di kop cetak, PDF, Kartu ID, dan halaman verifikasi QR (kosong = `APP_COMPANY` di `config.php`).
- **Logo** dapat berupa **Inisial** (teks 1-3 huruf), **Ikon** (20 pilihan), atau **Gambar** (PNG/JPG/WebP/GIF, maks. 5 MB; diperkecil ke 512 px, transparansi dipertahankan, SVG tidak diterima demi keamanan). Gambar juga menjadi favicon dan ikut tercetak di PDF.
- **Warna logo** untuk jenis Inisial dan Ikon. Ada pratinjau langsung (sidebar, login, kop dokumen) sebelum disimpan, dan tombol *Kembalikan ke awal*.
- PDF tidak dapat menggambar ikon SVG, jadi pada jenis **Ikon** PDF memakai teks inisial. Untuk logo identik di PDF, gunakan jenis **Gambar**.

Penyimpanan: tabel `app_settings` (dibuat otomatis saat menu dibuka pertama kali, atau jalankan `migrate_branding.sql` bila user database tidak punya hak CREATE) dan berkas logo di `uploads/brand/` (dilayani publik lewat `brand_logo.php` agar tampil di halaman login & verifikasi QR). Pastikan folder `uploads/brand/` dapat ditulis web server.

## Jejak Audit & Hapus Lunak (ISO 45001 / SMK3)
Menu **Pengaturan > Jejak Audit** (`audit_log.php`) dan **Pengaturan > Data Terhapus** (`data_terhapus.php`), khusus **Admin** dan **HSE Manager**.

**Yang dicatat** (tabel `audit_log`: waktu, nama + peran pengguna, IP, aksi, modul, kode data, ringkasan, dan nilai lama → baru):
- Tambah / ubah / hapus / pulihkan data di semua modul, termasuk perubahan hasil turunan (skor risiko, status CAPA, dsb.).
- **Persetujuan**: perubahan Status menjadi *Disetujui* tercatat sebagai aksi *Setujui*, *Ditolak* sebagai *Tolak*; perubahan status lain (mis. CAPA *Selesai*) sebagai *Ubah status*. Pelaku adalah pengguna yang login, bukan field Penyetuju pada form.
- Foto bukti (unggah, hapus, ubah keterangan), siklus Inspeksi Aset (mulai, simpan draf, selesai, CAPA otomatis, perubahan kondisi aset), butir & template checklist, foto dan QR Kartu ID, perubahan Branding.
- Keamanan: login, login gagal, logout, ganti / reset password, 2FA, dan aksi admin di Keamanan Pengguna. Password tidak pernah ditulis ke log.
- **Rantai sidik (tamper-evident)**: tiap baris `audit_log` menyimpan `row_hash` = HMAC-SHA256 (kunci turunan `APP_KEY`) atas isi baris + `prev_hash` baris sebelumnya; penulisan diserialkan lewat tabel `audit_chain_head`. Admin database yang mengubah, menyisipkan, atau menghapus baris memutus rantai dan **tidak bisa menghitung ulang sidiknya tanpa `APP_KEY`** (yang ada di `.env`, bukan di database). Tombol **Verifikasi sekarang** di Jejak Audit menunjukkan catatan pertama yang rusak; ekspor CSV memuat kolom sidik. Pemicu MySQL juga menolak `UPDATE`/`DELETE` atas `audit_log` (dibuat otomatis bila user DB punya hak TRIGGER; admin DB bisa menghapus pemicu, tetapi rantai tetap membongkarnya). **Penghapusan ekor log** tidak terlihat oleh rantai sendiri, karena itu jadwalkan `cron_audit_verify.php` harian (`30 6 * * * php /path/qhses/cron_audit_verify.php --quiet`): ia memverifikasi rantai, menulis *titik jangkar* (tanggal | id | sidik) ke `AUDIT_ANCHOR_FILE` di luar folder web, mengirimnya ke `REMINDER_EMAIL`, dan memastikan jangkar lama masih cocok. Simpan salinan jangkar di tempat yang tak bisa diubah admin database. **Batas**: pihak yang memegang DB **dan** `.env` (APP_KEY) sekaligus bisa menulis ulang seluruh rantai; jangkar di luar server menutup celah ini. Catatan sebelum fitur ini aktif tidak bersidik (dihitung sebagai *catatan lama*); mengganti `APP_KEY` membuat sidik lama gagal diverifikasi, jadi simpan cadangannya. Tetap disarankan mencabut hak `UPDATE`/`DELETE` atas `audit_log` dari user MySQL aplikasi dan menjadwalkan cadangan. Ekspor CSV tersedia (dan ekspor itu sendiri tercatat).
- Riwayat satu data: ikon jam pada daftar modul, atau klik kodenya di Jejak Audit.

**Hapus lunak**: tombol Hapus tidak lagi membuang data. Baris diberi tanda `deleted_at` / `deleted_by`, lalu disembunyikan dari daftar, dropdown, dasbor, analitik, pengingat, PDF, dan verifikasi QR (PTW atau Kartu ID yang dihapus langsung tidak sah). Berkas foto tidak pernah dihapus dari server. Pulihkan lewat **Data Terhapus**. Aplikasi sengaja tidak menyediakan hapus permanen.
- Data lain yang merujuk data terhapus (mis. nama karyawan pada MCU lama) tetap menampilkan nama untuk riwayat; sebelumnya rujukan itu dikosongkan diam-diam.
- Akun pengguna yang dihapus otomatis Nonaktif dan sesinya berakhir; setelah dipulihkan tetap Nonaktif sampai admin mengaktifkannya.
- Email akun yang dihapus tetap terpakai (unik) sampai akun itu dipulihkan.
- Aset yang punya riwayat inspeksi tetap tidak dapat dihapus.

**Migrasi**: kolom dan tabel dibuat otomatis saat pengguna pertama login setelah pembaruan (memerlukan hak CREATE / ALTER, sama seperti fitur keamanan). Bila tidak punya hak itu, jalankan `migrate_audit.sql` di phpMyAdmin. Instalasi baru cukup mengimpor `database.sql`.

## Pengendalian Dokumen (SOP, Instruksi Kerja, Form)
Menu **Pengendalian Dokumen > Pengendalian Dokumen** (`module.php?m=documents`) dan **Daftar Induk Dokumen** (`dokumen_daftar.php`). Inti sistem manajemen ISO: setiap dokumen terkendali punya nomor, nomor revisi, persetujuan, dan jadwal tinjau ulang.

**Alur kerja**
1. **Daftarkan dokumen** (Tambah Data): nomor dokumen (unik, mis. `SOP-HSE-001`), judul, jenis (SOP / Instruksi Kerja / Form / Kebijakan / Manual / Lainnya), standar, departemen, pemilik, dan siklus tinjau ulang (6 / 12 / 24 / 36 bulan). Kolom *Rev.*, *Disetujui Oleh*, *Tinjau Ulang*, dan *Status* **tidak diisi manual**: dihitung dari revisi, jadi daftar induk tidak bisa tidak sinkron.
2. **Buat revisi** di halaman detail (ikon dokumen pada daftar, `dokumen_view.php?id=…`): tanggal revisi, ringkasan perubahan, berkas (PDF / Word / Excel / PowerPoint / PNG / JPG, maks. 20 MB) dan/atau lokasi-tautan. Nomor revisi otomatis (Rev. 00 = penerbitan awal, lalu 01, 02, …). Hanya satu revisi terbuka pada satu waktu.
3. **Ajukan** (Draft → Diajukan). Syarat: ringkasan perubahan, tanggal revisi, dan berkas atau lokasi terisi. Setelah diajukan isi revisi terkunci; penyusun/HSE Manager dapat *Tarik pengajuan* kembali ke Draft.
4. **Setujui / Tolak** oleh **HSE Manager atau Admin**. Menyetujui perlu konfirmasi ulang password (dan kode 2FA bila aktif) dan mengisi *Berlaku sejak* (bawaan hari ini) serta *Tinjau ulang* (kosong = siklus dokumen). **Orang yang mengajukan tidak boleh menyetujui revisinya sendiri** (pemisahan tugas; longgarkan dengan `DOC_ALLOW_SELF_APPROVE=1`). Menolak wajib beralasan; penyusun memperbaiki revisi lalu mengajukan ulang.
5. Saat disetujui, revisi menjadi **Berlaku**, revisi berlaku sebelumnya otomatis **Usang** (tetap tersimpan sebagai riwayat), dan kepala dokumen (Rev., berlaku sejak, disetujui oleh, tinjau ulang) diperbarui.

**Status dokumen**: *Draft* (belum ada revisi disetujui), *Dalam Review* (revisi pertama diajukan), *Berlaku*, *Perlu Ditinjau* (Berlaku tetapi tanggal tinjau ulang sudah lewat; dihitung otomatis, tanpa tugas terjadwal), *Usang*.

**Tinjau ulang**
- **Tinjauan berkala**: bila dokumen ditinjau dan tidak perlu diubah, klik *Catat tinjauan* di halaman detail. Tanggal tinjau ulang dimajukan dan tinjauan tersimpan sebagai bukti (riwayat tinjauan, hanya-tambah). Bila isi perlu diubah, buat revisi baru.
- **Pengingat**: lonceng pengingat dan dasbor menampilkan dokumen yang tinjau ulangnya jatuh tempo ≤ 30 hari atau sudah lewat, serta revisi yang menunggu persetujuan (bagi HSE Manager / Admin).
- **Tarik dari peredaran**: HSE Manager / Admin dapat menandai dokumen **Usang** (alasan wajib). Dokumen berstatus Berlaku atau Dalam Review **tidak dapat dihapus**; tandai Usang dulu.

**Daftar Induk Dokumen** (`dokumen_daftar.php`): tabel semua dokumen dengan filter jenis / standar / departemen / status, **Cetak** (A4 lanskap, berkop) dan **Ekspor CSV**. Pengguna selain penyusun (viewer, foreman) hanya melihat dokumen berstatus Berlaku.

**Hak akses**: lihat daftar induk dan unduh dokumen berlaku = semua peran yang login; buat / ubah dokumen dan revisi, ajukan, catat tinjauan = admin, HSE manager, supervisor; setujui / tolak / tandai Usang = admin, HSE manager; hapus dokumen = admin, HSE manager. Berkas draf, ditolak, dan usang hanya dapat diunduh penyusun.

**Berkas**: disimpan di `uploads/doc/` dengan nama acak (folder diblokir dari akses langsung, tampil hanya lewat `dokumen_file.php` yang wajib login). Isi berkas diperiksa (bukan hanya ekstensi) dan sidik **SHA-256** disimpan per revisi sehingga berkas yang diubah di server dapat dideteksi. Berkas lama tidak pernah dihapus dari server. Bila unggah gagal, naikkan `upload_max_filesize` dan `post_max_size` di `php.ini`. Pada Nginx tambahkan `location /uploads/ { deny all; }` (sudah mencakup `uploads/doc/`).

**Jejak audit**: pembuatan revisi, pengajuan, persetujuan / penolakan, tinjauan, penandaan Usang, dan ekspor CSV tercatat di *Jejak Audit*. Revisi Draft / Ditolak yang dihapus bisa dipulihkan dari *Data Terhapus*.

**Sudah punya database lama?** Tabel `documents`, `document_revisions`, `document_reviews` dibuat otomatis saat pengguna pertama login setelah pembaruan. Bila user MySQL tak punya hak CREATE, jalankan `migrate_dokumen.sql` sekali di phpMyAdmin. Instalasi baru cukup mengimpor `database.sql`.

## Manajemen Mutu (Quality): NCR, Kalibrasi, Pemasok, Keluhan Pelanggan

Menu **Manajemen Mutu (Quality)** melengkapi sisi *Q* di samping modul HSE (ISO 9001: 8.7 pengendalian ketidaksesuaian, 7.1.5 sumber daya pemantauan dan pengukuran, 8.4 pengendalian pemasok, 9.1.2 kepuasan pelanggan). Semua modul memakai mesin CRUD generik, jejak audit, hapus lunak, dan pencarian seperti modul lain. Yang boleh menambah / mengubah: admin, HSE manager, supervisor (sama seperti modul lain).

**Laporan Ketidaksesuaian (NCR)**
- Alur status: *Open → Investigasi → Tindakan Perbaikan → Verifikasi → Ditutup*. Memuat sumber temuan (incoming, proses, inspeksi akhir, audit, keluhan, pemasok), produk / pekerjaan, no. PO / WO / batch, jumlah diperiksa vs tidak sesuai, tingkat keparahan (Minor / Major / Kritis), tindakan penahanan (containment), disposisi (konsesi, rework, repair, regrade, retur ke pemasok, scrap), kategori dan akar penyebab, tindakan korektif, PIC, dan target.
- **Aturan penutupan**: status *Ditutup* hanya bisa disimpan bila Disposisi, Akar Penyebab, Tindakan Korektif, dan Verifikasi Efektivitas terisi; NCR **Major / Kritis wajib tertaut ke CAPA** (kolom *CAPA Terkait*). Tanggal ditutup terisi otomatis dan dikosongkan bila NCR dibuka lagi. Jumlah tidak sesuai tidak boleh melebihi jumlah diperiksa.
- Bisa ditautkan ke pemasok (NCR pemasok) dan dirujuk dari keluhan pelanggan serta catatan kalibrasi. Opsi sumber CAPA bertambah: *Ketidaksesuaian Mutu (NCR)* dan *Keluhan Pelanggan*.

**Alat Ukur & Catatan Kalibrasi**
- *Alat Ukur* adalah daftar induk (kategori, merek / model, no. seri, rentang ukur, akurasi, lokasi, departemen, interval kalibrasi dalam bulan). *Catatan Kalibrasi* menyimpan riwayat setiap kalibrasi (internal / laboratorium eksternal, no. sertifikat, hasil, penyimpangan).
- **Status kalibrasi dihitung otomatis** dari catatan terbaru dan tanggal hari ini: *Terkalibrasi*, *Segera Jatuh Tempo* (≤ 30 hari), *Kedaluwarsa*, *Tidak Layak Pakai* (hasil terakhir Tidak Lulus), *Belum Dikalibrasi*, atau *Dipensiunkan*. Jatuh tempo diisi otomatis dari tanggal kalibrasi + interval bila dikosongkan. Status diperbarui saat data disimpan dan sekali per hari saat ada pengguna login.
- Hasil **Tidak Lulus** mewajibkan *Evaluasi Dampak pada Hasil Ukur Sebelumnya* (ISO 9001 7.1.5.2) dan dapat ditautkan ke NCR; kalibrasi oleh laboratorium eksternal mewajibkan no. sertifikat. Alat ukur yang sudah punya riwayat tidak bisa dihapus (ubah menjadi *Dipensiunkan*).

**Pemasok & Evaluasi Pemasok**
- *Pemasok* adalah daftar pemasok (kategori, produk / jasa, kontak, status: Dalam Evaluasi / Disetujui / Bersyarat / Dicoret). Status tetap diputuskan manual oleh QA / pembelian.
- *Evaluasi Pemasok*: isi skor 0-100 untuk lima kriteria; **skor total tertimbang dihitung otomatis**: Mutu 40%, Pengiriman 25%, Harga 15%, Layanan 10%, HSE & Dokumen 10%. Grade **A ≥ 85, B 70-84** (Lulus), **C 55-69** (Bersyarat), **D < 55** (Tidak Lulus). Daftar pemasok menampilkan skor / grade evaluasi terbaru dan jadwal evaluasi ulang (12 bulan). Pemasok yang sudah punya evaluasi atau NCR tidak bisa dihapus (ubah menjadi *Dicoret*).

**Keluhan Pelanggan**
- Mencatat saluran, pelanggan, pokok dan kategori keluhan, tingkat, penanggung jawab, **target tanggapan**, tanggapan pertama, penyelesaian, kepuasan pelanggan atas penyelesaian, serta tautan ke NCR dan CAPA. Penutupan butuh Penyelesaian dan Tanggapan Pertama.

**Dashboard & pengingat**: baris KPI baru (NCR terbuka dan terlambat, alat ukur tidak laik pakai, keluhan terbuka dan belum ditanggapi, skor rata-rata pemasok). Pengingat dashboard memuat NCR melewati target, kalibrasi jatuh tempo / kedaluwarsa / tidak lulus, keluhan melewati target tanggapan, dan evaluasi ulang pemasok.

**Sudah punya database lama?** Enam tabel (`suppliers`, `supplier_evaluations`, `measuring_instruments`, `ncr`, `calibration_records`, `complaints`) dibuat otomatis saat pengguna pertama login setelah pembaruan. Bila user MySQL tak punya hak CREATE, jalankan `migrate_mutu.sql` sekali di phpMyAdmin (aman diulang; tidak berisi data contoh). Instalasi baru cukup mengimpor `database.sql` (sudah memuat beberapa data contoh).

## Kontraktor, Tamu & Induksi Keselamatan

Menu **Kontraktor & Tamu** melengkapi sisi lapangan: siapa yang boleh masuk lokasi, apakah dokumen dan sertifikatnya masih berlaku, dan apakah ia sudah menjalani induksi keselamatan. Semua modul memakai mesin CRUD generik, jejak audit, hapus lunak, dan pencarian seperti modul lain.

**Prakualifikasi kontraktor**
- *Kontraktor* (data induk: bidang usaha, tingkat risiko Rendah / Sedang / Tinggi, kontrak, pemilik kontrak internal, status kerja sama Aktif / Nonaktif / Blacklist). Ikon dokumen pada daftar membuka `kontraktor_view.php`: **Status Akses beserta alasannya**, dokumen wajib, riwayat prakualifikasi, dan daftar pekerja.
- *Prakualifikasi Kontraktor*: enam kriteria skor 0-100 dengan bobot **SMK3 25%, Kinerja K3 (LTIFR / TRIR / insiden) 20%, Legalitas 20%, Kompetensi 15%, Pengendalian risiko & subkontraktor 10%, Tanggap darurat & asuransi 10%**. Skor total, grade, hasil, dan masa berlaku dihitung otomatis: **A ≥ 85, B 75-84 = Lulus; C 60-74 = Bersyarat (berlaku 6 bulan, wajib mencatat syarat); D < 60 = Tidak Lulus.** Hasil Lulus diturunkan menjadi Bersyarat bila ada kecelakaan fatal 3 tahun terakhir atau skor kriteria mana pun < 40. Lulus berlaku 24 bulan (12 bulan untuk kontraktor risiko Tinggi).
- **Status Akses** (dihitung, tidak diisi manual): *Diizinkan*, *Bersyarat*, *Ditangguhkan*, *Belum Prakualifikasi*, *Blacklist*. Kontraktor ditangguhkan bila: status Nonaktif, kontrak berakhir, prakualifikasi tidak lulus / berakhir, dokumen wajib kedaluwarsa, atau dokumen wajib dasar belum ada. Dokumen wajib dasar: NIB (OSS), BPJS Ketenagakerjaan, Asuransi; ditambah Sertifikat SMK3 / ISO 45001 untuk risiko Tinggi (ubah lewat `KONT_REQUIRED_DOCS` dan `KONT_REQUIRED_DOCS_HIGH` di `.env`, dipisah tanda `|`).

**Masa berlaku dokumen dan sertifikat**
- *Dokumen & Sertifikat Kontraktor* (NIB, SBU / SIUJK, BPJS, SMK3 / ISO 45001, asuransi, dst.) dan *Sertifikat Pekerja Kontraktor* (Ahli K3, operator crane / forklift, juru las, rigger, scaffolding, kerja di ketinggian, ruang terbatas, H2S, BOSIET / HUET, K3 listrik, MCU, dst.). Status **Berlaku / Segera Berakhir (≤ 30 hari) / Kedaluwarsa / Tanpa Batas Waktu** dihitung otomatis dan diperbarui sekali per hari.
- **Perpanjangan = tambah baris baru**: untuk tiap jenis, yang masa berlakunya paling akhir dipakai, jadi baris lama yang sudah kedaluwarsa tidak membuat status merah. Jenis "Lainnya" dihitung per baris.
- **Berkas scan**: ikon dokumen pada daftar (`kontraktor_berkas.php`). Berkas diperiksa isinya, disimpan di `uploads/doc/` dengan nama acak (diblokir dari akses langsung), sidik SHA-256 dicatat; berkas lama tidak pernah dihapus dari server.
- **Pekerja Boleh Masuk** bila: status Aktif, kontraktornya tidak ditangguhkan, induksi masih berlaku, dan tidak ada sertifikat wajib yang kedaluwarsa. Status *Boleh Masuk / Bersyarat / Tidak Boleh Masuk* tampil di daftar pekerja dan dihitung langsung saat QR dipindai.

**Tamu dan induksi keselamatan dengan QR**
1. **Pendaftaran mandiri**: cetak *Poster QR Tamu* (`tamu_poster.php`) dan pasang di pos keamanan. Tamu memindai QR, membuka `tamu.php` (tanpa login, Indonesia / English), mengisi data singkat, lalu langsung ke induksi. **Pra-registrasi**: staf membuat data di *Kunjungan Tamu*, lalu dari `tamu_view.php` mengirim tautan induksi + QR lewat WhatsApp.
2. **Induksi** (`induksi.php`, tanpa login): tamu membaca materi, mengerjakan kuis (soal diacak dari bank soal; **nilai lulus 80%, 5 soal**, ubah dengan `INDUCTION_PASS_PCT` dan `INDUCTION_QUESTIONS`), dan menyatakan paham. Tiga kali gagal dalam 15 menit mengunci percobaan dan mengarahkan ke induksi tatap muka (HSE dapat mencatatnya di `tamu_view.php`). Jawaban yang salah ditampilkan beserta penjelasannya. Pekerja kontraktor memakai halaman yang sama lewat QR kartunya; induksi pekerja berlaku **12 bulan** (`WORKER_INDUCTION_MONTHS`).
3. **QR pass**: setelah lulus, tamu mendapat QR pass di HP-nya (nama, tuan rumah, masa berlaku, area, dan APD wajib). QR membuka `verify_akses.php`: publik hanya melihat status dan nama yang disamarkan; petugas yang login melihat detail dan tombol **Check-in / Check-out**. Pendaftaran mandiri diberi peringatan agar petugas mencocokkan KTP / paspor dan mengonfirmasi ke tuan rumah.
4. **Gerbang** (`gate.php`, juga tile di Beranda HP): pindai QR dengan kamera (Chrome / Edge Android) atau cari manual, check-in / check-out, **Daftar Hadir Darurat (muster list)** yang bisa dicetak, dan tombol menutup orang yang lupa check-out. Pengingat dashboard menandai yang belum check-out sejak hari sebelumnya. Riwayat keluar-masuk disimpan di `site_access_log` (hanya-tambah).
5. **Kartu Pekerja** (`kartu_pekerja.php`, tombol *Kartu QR* di Pekerja Kontraktor): kartu CR80 ber-QR. Kartu bukan izin masuk; izin ditentukan oleh status saat QR dipindai, jadi kartu pekerja yang sertifikatnya kedaluwarsa otomatis ditolak.
- **Materi dan Soal Induksi** dapat diedit HSE (Indonesia / English, untuk Semua / Tamu / Pekerja Kontraktor). Materi bawaan bersifat umum; **sesuaikan dengan titik kumpul, area terlarang, dan aturan kendaraan di lokasi Anda.**

**Privasi data tamu (UU PDP)**: formulir publik hanya meminta 4 digit terakhir identitas (petugas memeriksa kartu fisiknya), mencatat persetujuan penggunaan data, dan menyimpan IP pendaftar untuk menelusuri penyalahgunaan. Tetapkan masa simpan data tamu perusahaan Anda dan hapus / anonimkan data lama secara berkala. Nama pada halaman verifikasi publik disamarkan; no. HP, ID, dan tuan rumah hanya terlihat petugas yang login.

**Pengaman pendaftaran publik**: kolom jebakan bot, CSRF, batas 12 pengiriman per 15 menit per alamat IP, dan kuota harian `GUEST_DAILY_MAX` (bawaan 300). Matikan pendaftaran mandiri dengan `GUEST_SELF_REGISTER=0` (pra-registrasi tetap bisa). Kode QR tamu / pekerja acak 32 karakter; *Terbitkan ulang kode* di `tamu_view.php` membatalkan QR lama.

**Hak akses**: kelola kontraktor, prakualifikasi, dokumen, pekerja, tamu, dan materi = admin, HSE manager, supervisor (seperti modul lain); hapus = admin, HSE manager. Gerbang (check-in / out) terbuka bagi semua peran yang login karena petugas keamanan biasanya memakai akun `viewer`; batasi dengan `GATE_ROLES` di `.env` (mis. `admin,hse_manager,viewer`). Setiap check-in / out tercatat di Jejak Audit beserta petugasnya.

**Wajib untuk produksi**: `APP_URL` di `.env` berisi alamat publik **HTTPS** (QR poster, kartu, dan pass memakainya; pemindai kamera juga butuh HTTPS). Jalankan di jaringan yang bisa dijangkau tamu dari ponsel mereka (internet, bukan hanya LAN).

**Sudah punya database lama?** Sepuluh tabel dan materi / soal bawaan dibuat otomatis saat pengguna pertama login setelah pembaruan. Bila user MySQL tak punya hak CREATE, jalankan `migrate_kontraktor.sql` sekali di phpMyAdmin (materi dan soal tetap terisi otomatis). Ubah `VER` di `sw.js` sudah dilakukan (v2) agar HP mengambil CSS baru. Mengaktifkan kembali data dari *Data Terhapus* tidak langsung menghitung ulang status; status diperbarui saat data terkait disimpan atau pada login pertama hari berikutnya.

## Sasaran HSE, Tinjauan Manajemen & Laporan Direksi

Menu **Sasaran & Tinjauan Manajemen** mengubah data yang sudah terkumpul di semua modul menjadi laporan yang siap dipresentasikan ke direksi (ISO 45001 / 14001 / 9001 klausul 6.2 sasaran dan 9.3 tinjauan manajemen, SMK3). Data dari modul lain hanya **dibaca**, tidak pernah diubah.

**1. Sasaran & Target HSE** (`module.php?m=objectives`)
- Satu baris = satu sasaran tahunan: tahun, kategori, standar, **indikator**, target, penanggung jawab, dan program / rencana aksi (apa, sumber daya, PJ, jadwal, cara evaluasi, klausul 6.2.2).
- **Indikator otomatis** (27 pilihan) dihitung langsung dari data: LTIFR / TRIR / Severity Rate (butuh *Jam Kerja*), jumlah LTI, near miss, inspeksi, simulasi darurat, audit, penutupan CAPA & ketepatan waktunya, penutupan temuan audit, MCU Fit, paparan NAB, monitoring lingkungan, kepatuhan regulasi dan sertifikasi, risiko Tinggi / Ekstrem aktif, penutupan NCR, keluhan tepat waktu, kalibrasi, skor pemasok, akses kontraktor, tinjau ulang dokumen. Satuan dan arah target (lebih rendah / lebih tinggi lebih baik) ditetapkan oleh indikatornya. Satu indikator otomatis hanya boleh satu sasaran per tahun.
- **Sasaran manual**: pilih *Manual*, isi satuan dan arah target, lalu catat capaian kumulatif per bulan di **Capaian Manual** (`objective_progress`). Nilai bulan terbaru yang tidak melewati tanggal penilaian dipakai. Capaian manual juga menggantikan indikator otomatis bila datanya tidak ada (mis. indikator "kondisi saat ini" untuk tahun lalu).

**2. Papan Capaian Sasaran** (`sasaran_capaian.php?y=2026`): target vs capaian vs tahun lalu, status, dan bilah progres per sasaran; ekspor CSV dan cetak. Tahun kosong menawarkan **paket sasaran awal** (target contoh yang **wajib Anda sesuaikan**) dan **salin dari tahun sebelumnya**. Detail satu sasaran (`sasaran_view.php`) memuat tren kumulatif bulanan.
- **Status** (dihitung, tidak diisi manual): *Tercapai*, *Dalam Jalur*, *Perlu Perhatian*, *Tidak Tercapai*, *Belum Ada Data*. Evaluasi kumulatif 1 Januari s.d. tanggal penilaian. Selama tahun berjalan, sasaran yang memenuhi target berstatus *Dalam Jalur* (belum final); jumlah kumulatif seperti near miss atau inspeksi dibandingkan dengan **prorata waktu** (≥ 100% = Dalam Jalur, ≥ 80% = Perlu Perhatian). Rasio / persen: di dalam toleransi 10% = Perlu Perhatian. Jumlah yang dibatasi (mis. LTI ≤ 0) langsung *Tidak Tercapai* bila terlampaui. **Skor** = % sasaran yang Tercapai atau Dalam Jalur dari yang punya data.
- Indikator berjenis **kondisi saat ini** (sertifikasi berlaku, kalibrasi, skor pemasok, dst.) hanya terhitung untuk tahun berjalan.
- **Pelaporan kecelakaan kerja eksternal**: menu **Manajemen Insiden > Lapor Eksternal** (`lapor_eksternal.php`) dan panel *Pelaporan kecelakaan kerja eksternal* di detail laporan insiden. Tiga kewajiban dicatat dengan **nomor laporan** dan **tanggal / jam laporan**: **Disnaker** (Permenaker 03/MEN/1998 Pasal 4, 2 x 24 jam sejak kejadian), **BPJS Ketenagakerjaan Tahap I** (2 x 24 jam sejak kecelakaan; Permenaker 5/2021 jo. 1/2025), dan **BPJS Tahap II** (2 x 24 jam sejak korban dinyatakan sembuh / cacat / meninggal, sekaligus pengajuan manfaat JKK). Setiap kewajiban punya **hitung mundur** langsung (hijau / biru, kuning di bawah 24 jam, merah di bawah 12 jam atau terlambat) dan status *tepat waktu* / *terlambat*; banner di Dashboard menghitung yang belum dicatat. Aplikasi hanya mencatat dan mengingatkan; laporan tetap disampaikan sendiri ke Disnaker dan BPJS. **Data korban** pada Laporan Insiden: jam kejadian, korban, **masa kerja** (otomatis dari tanggal bergabung karyawan), **bagian tubuh**, **jenis luka**, **penyebab langsung** dan **penyebab dasar**, hasil akhir dan tanggalnya; wajib lengkap untuk kategori cedera (First Aid, Medical Treatment, Restricted Work, LTI, Fatality) dan ikut tercetak di PDF. Jam kejadian yang kosong dihitung pukul 00.00 (perkiraan paling awal). Batas jam dan kategori wajib lapor dapat diubah lewat `EXT_*` di `.env`. Aturan diverifikasi 7 Oktober 2026; **periksa ulang peraturan terkini secara berkala**. Database lama: otomatis, atau jalankan `migrate_lapor_eksternal.sql`.
- **Definisi indikator K3 (satu basis: per 1.000.000 jam kerja)**, dipusatkan di `includes/k3.php` dan dicetak di halaman Analitik serta Laporan (layar dan PDF). **LTI** = Fatality + Lost Time Injury; **LTIFR** = LTI x 1.000.000 / jam kerja; **Recordable** = Fatality + LTI + Restricted Work + Medical Treatment; **TRIR** = Recordable x 1.000.000 / jam kerja; **Severity Rate** = hari hilang x 1.000.000 / jam kerja. First Aid, Near Miss, dan **Dangerous Occurrence** tidak masuk rasio (Dangerous Occurrence dihitung terpisah). TRIR sebelumnya memakai basis 200.000; untuk membandingkan dengan OSHA bagi nilai TRIR dengan 5. Kategori insiden baru: Fatality, Restricted Work, Dangerous Occurrence. **Database lama:** jalankan `migrate_k3.sql` sekali agar sasaran TRIR lama ikut basis baru (target dikalikan 5).
- LTIFR / TRIR memakai Jam Kerja yang sudah dicatat; bila jam kerja bulan berjalan belum diisi, nilainya memakai jam yang ada.

**3. Tinjauan Manajemen** (`module.php?m=management_reviews`, detail di `tinjauan_view.php`)
1. **Buat tinjauan**: judul, tahun, periode yang ditinjau, tanggal, pimpinan rapat, peserta, dan masukan naratif yang tidak bisa diambil dari data (perubahan isu, konsultasi pekerja, kecukupan sumber daya, umpan balik pelanggan, peluang perbaikan).
2. **Bahan otomatis** (klausul 9.3.2): status tindak lanjut tinjauan sebelumnya, sasaran, insiden / LTIFR / TRIR, CAPA, risiko HIRA, audit & temuan, kepatuhan regulasi, monitoring (MCU, NAB, lingkungan), pelatihan, inspeksi, simulasi darurat, NCR, keluhan, kalibrasi, pemasok, kontraktor & tamu, dokumen, ditambah daftar **hal yang perlu perhatian** yang diturunkan dari angka. Halaman detail menampilkan kelengkapan bahan (n/9).
3. **Catat keputusan** (klausul 9.3.3) langsung di halaman detail: uraian, kategori, PIC, target, dan tautan CAPA bila perlu. Status mengikuti tanggal selesai dan jatuh tempo (seperti CAPA). Lonceng pengingat menandai tindak lanjut terlambat, tinjauan yang segera tiba, tinjauan menunggu pengesahan >7 hari, dan (mulai Oktober) bila tahun berjalan belum punya tinjauan.
4. **Tandai Dilaksanakan**: syarat tanggal tinjauan (tidak di masa depan), peserta, kesimpulan, dan minimal satu keputusan. Data bahan **dibekukan** (snapshot) sehingga laporan tidak berubah walau data modul berubah kemudian; *Perbarui snapshot* tersedia sampai disahkan.
5. **Sahkan** oleh Admin / HSE Manager dengan konfirmasi password (+2FA bila aktif). Pengesah harus pengguna lain dari yang menandai Dilaksanakan (`TM_ALLOW_SELF_APPROVE=1` melonggarkan). Setelah disahkan: isi tinjauan dan keputusan **terkunci** (status, tanggal selesai, CAPA, dan catatan tindak lanjut tetap boleh diperbarui) dan dikunci dengan HMAC memakai `APP_KEY` (jangan diganti setelah dipakai). Bila isi berubah tanpa melalui aplikasi, halaman dan PDF menampilkan peringatan merah. Admin dapat *membuka kembali pengesahan* (alasan wajib, tercatat di Jejak Audit). Tinjauan yang sudah disahkan atau punya keputusan tidak dapat dihapus.

**4. Laporan Direksi** (`laporan_direksi.php?review=ID` atau pratinjau tahun `?y=2026`; PDF di `laporan_direksi_pdf.php`): ringkasan eksekutif (kartu angka, pesan kunci, hal yang perlu perhatian), papan capaian sasaran, kinerja keselamatan dengan grafik tren, risiko / CAPA / kepatuhan, kesehatan / lingkungan / pelatihan, mutu / kontraktor / dokumen, tindak lanjut sebelumnya, masukan dan keluaran tinjauan, serta kotak pengesahan (stempel digital + kode verifikasi, atau kotak tanda tangan basah). Tersedia **Mode Presentasi** (satu bagian per layar; panah / spasi / Esc), cetak A4 (satu bagian per halaman), dan unduh PDF. Pesan kunci adalah kalimat otomatis dari angka, tanpa interpretasi tambahan: tambahkan analisis Anda di kolom masukan / kesimpulan.

**5. Bukti Audit per Klausul** (`bukti_audit.php?std=9001|14001|45001`, opsional `&y=2026`): indeks bukti untuk auditor. Tiap klausul ISO (4 s.d. 10) menampilkan dokumen terkendali (dicocokkan dari jenis dokumen dan kata kunci judul / catatan; klausul 7.5 menampilkan semua dokumen standar itu), rekaman modul yang dipetakan ke klausul (sasaran, audit, NCR, CAPA, pelatihan, kalibrasi, HIRA, drill, dst.), dan temuan audit yang nomor klausulnya cocok. Status klausul: Bukti lengkap / Sebagian / Belum ada bukti. Temuan yang klausulnya tidak cocok tampil di bagian tersendiri. Tersedia cetak dan indeks CSV. Tanpa tabel baru; hanya bukti dari menu yang boleh dibuka akun yang tampil. Pemetaan klausul ke modul ada di `ba_catalog()` pada `includes/bukti_audit.php`; ubah di sana bila kebijakan sistem manajemen berbeda.

### Menu Lapangan (HP) tanpa login
- Di HP (deteksi user-agent), halaman awal / login otomatis membuka **beranda lapangan** `m.php`. Tautan "Buka menu lengkap" (`?desktop=1`, diingat 12 jam) membuka versi desktop; `?lapangan=1` kembali.
- **Tanpa login:** beranda lapangan, **Lapor Near Miss** (nama pelapor wajib, no. HP opsional; laporan tercatat "tanpa login", tidak ditautkan otomatis ke data karyawan, dan di Jejak Audit tertulis nama pelapor tidak terverifikasi), serta **Scan QR Aset** (hanya kode, nama, jenis, lokasi aset lewat token QR; pencarian manual lewat kode aset tetap wajib login).
- **Pengaman:** maks. 20 laporan per IP per jam (`public_field_log`), kolom jebakan bot, foto wajib dan batas jumlah foto yang sama seperti biasa. Inspeksi, PTW, persetujuan, gerbang, dan menu lain tetap wajib login.
- Matikan dengan `FIELD_PUBLIC=0` di `.env` (seluruh halaman di atas kembali wajib login).

### Matriks Hak Akses
`matriks_akses.php` (Pengaturan, admin dan HSE manager): matriks peran x grup / menu yang dihitung langsung dari `menu_role_defaults()` dan `modules.json` (selalu sama dengan aturan berlaku), baris tindakan (lihat / tambah-ubah / hapus / pengaturan), menu berbatas peran, dan daftar akun dengan menu tambahan manual. Bisa dicetak (semua rincian terbuka) sebagai dokumen audit klausul 5.3. Baris "Tindakan" mencerminkan `can_write()` / `can_delete()`; ubah bersamaan bila aturan itu berubah.

### Kualitas data & operasional
- **Deteksi Duplikat** (`duplikat.php`, admin): kelompok data yang diduga sama pada Karyawan (NIK, email, nama), Pekerja kontraktor (No. Identitas, nama + kontraktor), dan Kontraktor (NPWP, nama). Pilih data utama, tinjau dampak, lalu gabungkan: semua rujukan (kunci asing, kolom ref modul, kolom `employee_id` / `worker_id` / `contractor_id`) dipindah ke data utama dalam satu transaksi (batal total bila ada bentrok), duplikat masuk Data Terhapus, dan `audit_log` hanya ditambah (rantai hash tidak disentuh). "Bukan duplikat" disimpan di tabel `dup_dismissed` (dibuat otomatis). Foto / berkas yang melekat pada duplikat tidak dipindahkan otomatis.
- **Edit Massal** (`massal.php`, admin & HSE manager): ubah satu kolom untuk banyak data (Karyawan: status, departemen; Pekerja kontraktor: status). Alur sama dengan form biasa (hook turunan + Jejak Audit per data dengan nilai lama / baru / alasan), pratinjau dulu, semua atau tidak sama sekali, maks. 500 data. Daftar modul / kolom yang diizinkan ada di `KQ_BULK` (`includes/kualitas.php`); modul beralur persetujuan sengaja tidak disertakan.
- **Cadangan Database** (`cadangan.php` + `cron_backup.php`, admin): dump SQL dari snapshot konsisten (PHP murni, tanpa mysqldump), disimpan `.sql.gz` + manifest (SHA-256, baris per tabel, ujung rantai audit) di `BACKUP_DIR`. **Uji pemulihan** memulihkan ke database sementara, mencocokkan jumlah baris, lalu menjalankan `audit_verify()` pada hasil pemulihan. Jadwal: `php cron_backup.php --quiet` harian dan `php cron_backup.php --test-only --quiet` mingguan; gagal = kode keluar 1 + email ke `REMINDER_EMAIL`. Tidak termasuk cadangan: folder `uploads/`, `.env` / `APP_KEY` (simpan terpisah; tanpa APP_KEY yang sama rantai audit tidak lolos verifikasi), dan pemicu (dibuat ulang aplikasi).

**Hak akses**: lihat papan capaian, tinjauan, dan laporan = semua peran yang login; buat / ubah sasaran, capaian, tinjauan, dan keputusan = admin, HSE manager, supervisor; hapus = admin, HSE manager; sahkan = admin, HSE manager; buka kembali pengesahan = admin.

**Sudah punya database lama?** Empat tabel (`objectives`, `objective_progress`, `management_reviews`, `review_actions`) dibuat otomatis saat pengguna pertama login setelah pembaruan. Bila user MySQL tak punya hak CREATE, jalankan `migrate_sasaran.sql` sekali di phpMyAdmin. Instalasi baru cukup mengimpor `database.sql` (memuat beberapa sasaran contoh). `VER` di `sw.js` dinaikkan (v3) agar HP mengambil CSS baru.

## P2K3 / Komite K3 & Bukti Konsultasi Pekerja
Menu **P2K3 & Konsultasi Pekerja** (Papan P2K3, Susunan P2K3, Anggota P2K3, Rapat & Notulen P2K3, Tindak Lanjut P2K3). Mendukung Permenaker PER.04/MEN/1987 dan ISO 45001 klausul 5.4 (konsultasi & partisipasi pekerja). Verifikasi angka dan kewajiban terbaru dengan Disnaker setempat; batas yang bisa disesuaikan ada di `.env`.
- **Susunan** (`p2k3_committees`): masa bakti, SK pengangkatan, nomor & tanggal pengesahan Disnaker, status **Draft / Aktif / Berakhir**. P2K3 baru dibuat Draft, lengkapi anggota di halaman detail (`p2k3_view.php`, ikon dokumen), lalu ubah ke **Aktif**. Server menolak status Aktif bila belum ada tepat satu Ketua, satu Sekretaris berkeahlian K3 (kolom keahlian wajib), serta wakil unsur Pengusaha dan unsur Pekerja, atau bila ada P2K3 Aktif lain untuk lokasi dan masa bakti yang beririsan. P2K3 Berakhir terkunci sebagai arsip.
- **Anggota** (`p2k3_members`): peran Ketua / Sekretaris / Anggota, unsur Pengusaha / Pekerja. Maksimal satu Ketua dan satu Sekretaris aktif; mengganti pejabat = nonaktifkan yang lama lalu tambah yang baru (riwayat kehadiran tetap tersimpan).
- **Jadwal rapat**: di halaman detail P2K3 ada pembuat jadwal rapat rutin bulanan (bulan mulai, jumlah bulan, tanggal, jam). Bulan yang sudah punya rapat rutin atau di luar masa bakti dilewati. Rapat khusus dibuat dari menu Rapat & Notulen.
- **Rapat & notulen** (`p2k3_rapat.php`): agenda, masukan pekerja, daftar hadir (anggota + undangan), notulen, tindak lanjut. Alur **Dijadwalkan → Dilaksanakan → Disahkan** (atau Dibatalkan dengan alasan). Syarat Dilaksanakan: P2K3 Aktif, tanggal tidak di masa depan, agenda, minimal satu hadir, notulen terisi. **Pengesahan** oleh Ketua P2K3 yang bersangkutan, Admin, atau HSE Manager dengan konfirmasi password (+2FA); pemisahan tugas (bukan orang yang menandai Dilaksanakan; longgarkan `P2K3_ALLOW_SELF_APPROVE=1`). Setelah disahkan isi, daftar hadir, dan keputusan terkunci dan disidik HMAC (APP_KEY): perubahan langsung di database memunculkan peringatan merah. Admin dapat membuka kembali (alasan wajib, tercatat di Jejak Audit). Tombol *Cetak Notulen* memakai tata letak cetak A4.
- **Tindak lanjut** (`p2k3_actions`): sumber (Usulan Pekerja, Temuan Inspeksi / Audit, Insiden / Near Miss, dst.), pengusul, PIC, target, CAPA terkait. **Usulan pekerja yang ditutup (Selesai / Dibatalkan) wajib punya tanggapan** sebagai bukti umpan balik kepada pekerja. Status Terlambat otomatis.
- **Kepatuhan** dinilai otomatis: Ketua, Sekretaris ahli K3, unsur pengusaha & pekerja, SK, pengesahan Disnaker, masa bakti, rapat bulanan, tindak lanjut terlambat. Peta 12 bulan: bulan lewat tanpa rapat berstatus Dilaksanakan / Disahkan ditandai merah (minimum `P2K3_MIN_MEETINGS_PER_MONTH`, bawaan 1). Tampil di Papan P2K3, kartu dasbor, dan lonceng pengingat (rapat tidak tercatat, rapat lewat jadwal, notulen belum disahkan, masa bakti berakhir, belum ada nomor pengesahan, tindak lanjut terlambat); pengingat hanya untuk peran yang dapat mengubah data.
- **Laporan kegiatan** (`p2k3_laporan.php?c=ID&y=TAHUN&q=0-4`): per tahun atau triwulan berisi identitas, susunan, rekap rapat dan kehadiran, usulan pekerja beserta tanggapan, dan tindak lanjut; dicetak / disimpan PDF dari browser dengan kolom tanda tangan Ketua & Sekretaris. Dapat dipakai sebagai bahan laporan berkala ke Disnaker.
- **Tinjauan Manajemen**: butir *Konsultasi & partisipasi pekerja* terisi otomatis dari rapat terlaksana dan usulan pekerja pada periode tinjauan (catatan manual tetap dapat ditambahkan).
- **Hak akses**: tulis = Admin, HSE Manager, Supervisor. *Foreman* dan *Viewer* mendapat menu Papan P2K3, Susunan, dan Rapat & Notulen (baca saja) agar pekerja dapat melihat susunan dan notulen; ubah di `menu_role_defaults()` pada `includes/menu_akses.php`.
- Opsi `.env`: `P2K3_REQUIRED` (0 = matikan pengingat "belum dibentuk"), `P2K3_MIN_MEETINGS_PER_MONTH`, `P2K3_ALLOW_SELF_APPROVE`.
- **Database lama**: tabel dibuat otomatis saat login pertama setelah pembaruan, atau jalankan `migrate_p2k3.sql`. Instalasi baru cukup mengimpor `database.sql` (tanpa data contoh). Setelah memperbarui, `VER` di `sw.js` sudah dinaikkan ke `v6`.

## Bahan Kimia & SDS (Register, Masa Berlaku SDS, Lokasi Simpan, Kompatibilitas)
Menu **Bahan Kimia & SDS** (Papan Bahan Kimia & SDS, Register Bahan Kimia, Stok Bahan Kimia, Lokasi Simpan Bahan Kimia). Mengacu pada Kepmenaker KEP.187/MEN/1999 (pengendalian bahan kimia berbahaya) dan Permenaker 5/2018 (NAB faktor kimia). Pasal dan ketentuan terbaru perlu diverifikasi dengan Disnaker / ahli K3; kode ini tidak mengutip nomor pasal.
- **Register** (`chemicals`): nama, CAS (divalidasi format + digit pemeriksa), pemasok, wujud, kata sinyal / GHS, B3, nomor UN, NAB, APD, **kelas kompatibilitas** (utama + kedua, mis. asam nitrat = Asam + Pengoksidasi), satuan stok. Total stok, versi & masa berlaku SDS, dan status SDS **dihitung otomatis**. Bahan baru langsung diarahkan ke halaman detail (`kimia_view.php`) untuk unggah SDS.
- **SDS bermasa berlaku** (`chemical_sds`, dikelola di `kimia_view.php`): versi, tanggal terbit, berlaku sampai, bahasa, sumber, berkas (PDF disarankan; isi berkas dicek, nama disamarkan, SHA-256 disimpan). SDS dengan tanggal terbit terbaru = **SDS aktif**, versi lama otomatis *Digantikan* dan hanya dapat diunduh penyusun. Status: *Berlaku*, *Segera Kedaluwarsa*, *Kedaluwarsa*, *Belum Ada SDS*. Berkas hanya lewat `kimia_sds_file.php` (wajib login); semua yang punya menu Bahan Kimia, termasuk Foreman dan Viewer, dapat membaca SDS aktif.
- **Masa berlaku SDS adalah kebijakan internal, bukan angka dari regulasi.** Bila kolom *Berlaku sampai* kosong, dihitung terbit + `KIMIA_SDS_VALID_YEARS` tahun (bawaan 5); peringatan `KIMIA_SDS_WARN_DAYS` hari sebelumnya (bawaan 90). Keduanya di `.env`. Isi tanggal sendiri bila produsen menentukan lain.
- **Lokasi simpan** (`chem_locations`) dan **stok** (`chemical_stock`): stok per bahan per lokasi (kondisi terkini, bukan buku mutasi). Satuan stok selalu mengikuti bahan. Buat satu lokasi per ruang simpan yang benar-benar terpisah (lemari, rak, bay bertanggul), karena kompatibilitas dinilai per lokasi.
- **Kompatibilitas**: baris stok ditandai *Tidak Sesuai* bila di lokasi yang sama ada bahan dengan pasangan kelas terlarang (Mudah Terbakar x Pengoksidasi, Asam x Basa, Asam x Pengoksidasi, Reaktif Air x Asam / Basa / Pengoksidasi; Peroksida Organik dipisah dari semua kelas lain), lengkap dengan alasannya. Ini **pedoman umum tingkat kelas, bukan pengganti SDS bagian 7 dan 10**. Aturan ada di `KIM_RULES` (`includes/kimia.php`) dan dapat diperketat; matriksnya tampil di Papan. Stok 0 tidak dihitung.
- **Fasilitas lokasi** dihitung dari bahan yang tersimpan: cairan butuh penampung tumpahan + spill kit; Asam / Basa / Beracun butuh pencuci mata; Mudah Terbakar / Pengoksidasi / Peroksida / Gas butuh proteksi kebakaran; semua bahan berbahaya butuh ventilasi. Hasil: *Lengkap*, *Tidak Lengkap*, *Belum Ada Stok*.
- **Aturan**: bahan tidak dapat ditandai *Tidak Digunakan* selama stok > 0; lokasi tidak dapat dinonaktifkan selama masih menyimpan bahan; bahan / lokasi yang punya riwayat tidak dapat dihapus; stok baru tidak dapat dialihkan ke bahan *Tidak Digunakan* atau lokasi *Nonaktif*.
- **Papan & pengingat**: KPI (tanpa SDS, SDS kedaluwarsa / segera, lokasi konflik, fasilitas kurang, stok kedaluwarsa), kartu di dashboard, dan lonceng pengingat (untuk Admin / HSE Manager / Supervisor). **Cetak Register** (`kimia_register.php`) menghasilkan daftar bahan berbahaya lanskap yang dapat disimpan sebagai PDF.
- **Hak akses**: tulis = Admin, HSE Manager, Supervisor; hapus versi SDS = Admin, HSE Manager. *Foreman* dan *Viewer* mendapat Papan + Register (baca saja); ubah di `menu_role_defaults()` pada `includes/menu_akses.php`.
- **Jejak audit**: perubahan bahan / stok / lokasi dan unggah, ubah, hapus SDS tercatat; versi SDS yang dihapus dapat dipulihkan dari Data Terhapus (SDS aktif dan total stok dihitung ulang).
- **Batasan**: belum ada buku mutasi stok, label GHS / QR, atau tautan otomatis ke HIRA / JSA / PTW dan Monitoring Paparan (NAB diisi manual sebagai rujukan).
- **Database lama**: tabel dibuat otomatis saat login pertama setelah pembaruan (butuh tabel `suppliers` dari modul Mutu), atau jalankan `migrate_mutu.sql` lalu `migrate_kimia.sql`. Instalasi baru cukup mengimpor `database.sql` (tanpa data contoh). Folder `uploads/chem/` harus dapat ditulis web server.

## Limbah B3 (PP 22/2021): Kode, Batas Simpan, Izin Pihak Ketiga, Logbook, Neraca, SIMPEL
Grup menu **Limbah B3**: Papan Limbah B3, Logbook Limbah B3 · Masuk TPS, Penyerahan & Manifes · Keluar TPS, Logbook (Cetak), Neraca Limbah B3, Paket Pelaporan SIMPEL, Laporan SIMPEL, Pihak Pengelola, Izin Pengangkut / Pengolah / Pemanfaat, Kode & Karakteristik. Mengacu pada PP 22/2021 (Lampiran IX) dan Permen LHK 6/2021 (format pencatatan & neraca). Ketentuan dan tampilan SIMPEL perlu diverifikasi dengan DLH setempat; kode ini tidak mengutip nomor pasal.
- **Kode & karakteristik** (`lb3_codes`): kode, jenis, sumber (tidak spesifik / spesifik umum / spesifik khusus), kategori bahaya 1 / 2, enam karakteristik (meledak, menyala, reaktif, infeksius, korosif, beracun), estimasi timbulan kg/hari. Isi awal 14 kode umum sumber tidak spesifik hanyalah **contoh**: verifikasi terhadap hasil identifikasi limbah Anda dan tambahkan kode sumber spesifik bila ada.
- **Masuk TPS** (`lb3_entries`): tanggal dihasilkan & masuk TPS, jumlah + satuan (liter / m3 / pcs wajib disertai berat kg). **Batas simpan dihitung otomatis** sejak limbah dihasilkan: >= 50 kg/hari 90 hari; < 50 kg/hari kategori 1 = 180 hari, kategori 2 = 365 hari; kategori 2 sumber spesifik khusus = 365 hari. Timbulan harian yang belum diisi memakai 90 hari (konservatif). Sisa di TPS dihitung **FIFO** (penyerahan mengurangi entri tertua dulu); status: Di TPS, Mendekati Batas, Melebihi Batas, Sudah Dikelola.
- **Penyerahan & manifes** (`lb3_shipments`): tujuan (pengumpul / pemanfaat / pengolah / penimbun / dikelola sendiri), pengangkut, penerima, jenis & nomor manifes (Festronik). Saat simpan sistem memeriksa bahwa pengangkut dan penerima punya **izin berlaku pada tanggal itu yang mencakup kode limbahnya**, dan jumlah tidak melebihi stok tercatat; izin yang dipakai disimpan sebagai bukti.
- **Izin** (`lb3_permits`): jenis dokumen, nomor, masa berlaku, kode tercakup (pisahkan koma, `*` = semua), berkas scan (`limbah_berkas.php`). Syarat per peran ada di `LB3_REQ` (`includes/limbah.php`): pengangkut butuh rekomendasi KLHK **dan** izin Kemenhub; peran lain butuh satu izin sesuai jenisnya. Sesuaikan bila ketentuan berubah. Dokumen terbaru per jenis dianggap berlaku; yang lama dan lewat menjadi *Digantikan*. Baris "Perusahaan Sendiri" dipakai untuk rincian teknis / SLO TPS.
- **Logbook & neraca**: `limbah_logbook.php` (masuk, keluar, sisa per kode; kolom mengikuti format Lampiran Permen LHK 6/2021) dan `limbah_neraca.php` (saldo awal + dihasilkan - diserahkan per tujuan = sisa akhir, plus *belum terkelola* = melebihi batas simpan; kg atau ton). Keduanya: cetak / PDF dari browser (lanskap) dan **CSV** (titik koma, UTF-8 BOM).
- **SIMPEL**: `limbah_simpel.php` menyiapkan paket per periode (pemeriksaan kesiapan data, logbook, neraca, daftar manifes, pemetaan ke kebutuhan pelaporan). **Sistem tidak mengirim otomatis ke SIMPEL**: unduh, input / unggah di SIMPEL, lalu catat nomor tanda terima di *Laporan SIMPEL*. Laporan **Terkirim mengunci** entri & penyerahan pada periodenya (ubah ke *Direvisi* bila perlu koreksi) dan hanya bisa ditandai Terkirim bila tidak ada temuan "Perbaiki".
- **Pengingat & dasbor**: melebihi / mendekati batas simpan, izin pihak kedaluwarsa / segera berakhir, laporan terlambat atau belum dikirim, penyerahan melebihi stok tercatat.
- **Opsi `.env`**: `LB3_WARN_DAYS` (bawaan 14), `LB3_PERMIT_WARN_DAYS` (60), `LB3_REPORT_PERIOD` (`triwulan` | `semester`), `LB3_REPORT_DUE_DAYS` (30). Tiga yang terakhir adalah **kebijakan internal**, bukan angka dari regulasi.
- **Pengelolaan Limbah lama** (`waste`): kini untuk Non-B3; limbah B3 baru ditolak di sana. Data B3 lama tetap tersimpan sebagai arsip (dipakai di grafik / KPI hanya bila logbook B3 bulan itu kosong). Catat ulang limbah B3 yang masih di TPS lewat *Masuk TPS* dengan tanggal dihasilkan yang benar.
- **Database lama**: tabel dibuat otomatis saat login pertama setelah pembaruan, atau jalankan `migrate_limbah.sql`. Instalasi baru: impor `database.sql`.

## Pesawat & Instalasi Wajib Periksa (PJK3): Register, SKP, SIO Operator, Jadwal Uji Berkala
Menu **Pesawat & Instalasi (PJK3)** (Papan, Register Pesawat & Instalasi, Operator & SIO). Berbeda dari menu *Inspeksi Aset* (APAR, hydrant, P3K) yang diperiksa internal, modul ini untuk alat dan instalasi yang wajib diperiksa dan diuji pihak berwenang (PJK3 / pengawas ketenagakerjaan). Acuan awal per kategori: Permenaker 8/2020 (pesawat angkat & angkut), 37/2016 (bejana tekanan & tangki timbun), 38/2016 (pesawat tenaga & produksi, termasuk genset), 6/2017 (elevator & eskalator), 12/2015 (listrik). Judulnya sudah dicek ke sumber resmi, tetapi kolom *Acuan Peraturan* hanya usulan yang dapat diubah: **verifikasi cakupan dan ketentuan terbaru dengan Disnaker / ahli K3 / PJK3 Anda**. Kategori Boiler dan Penyalur Petir ditandai (verifikasi) karena peraturannya perlu dipastikan.
- **Register** (`reg_equipment`): kategori (pesawat angkat & angkut, bejana tekan & tangki timbun, boiler / pesawat uap, genset / pesawat tenaga & produksi, lift / elevator & eskalator, instalasi listrik, penyalur petir, lainnya), jenis, pabrikan, model, nomor seri (unik per kategori), kapasitas, lokasi, status alat, interval uji. Uji terakhir, hasil, SKP aktif, jatuh tempo, status uji, dan status operator **dihitung otomatis**. Alat baru langsung diarahkan ke halaman detail (`pjk3_view.php`).
- **Riwayat pemeriksaan & pengujian** (`reg_inspections`, di `pjk3_view.php`): jenis (pertama, berkala, khusus, ulang), tanggal, PJK3 / pemeriksa dan No. SK penunjukannya, Ahli K3, **No. laporan**, **No. SKP / sertifikat**, hasil (Layak Operasi / Layak Bersyarat / Tidak Layak), SKP berlaku sampai, temuan (wajib bila bersyarat / tidak layak), tindak lanjut, dan **berkas laporan / SKP** (isi berkas dicek, nama disamarkan, SHA-256 disimpan). Pemeriksaan dengan tanggal terbaru = aktif; yang lama otomatis *Digantikan* (hanya penyusun yang dapat mengunduhnya).
- Status uji: *Berlaku*, *Segera Jatuh Tempo*, *Jatuh Tempo*, *Belum Pernah Diuji*, *Tidak Layak*. **Jatuh tempo = "SKP berlaku sampai" bila diisi; jika tidak, tanggal uji + interval alat** (bawaan 12 bulan). **Periode uji tidak ditanam sebagai angka hukum**: berbeda menurut jenis alat dan masa berlaku SKP yang diterbitkan, jadi isi tanggal berlaku SKP atau sesuaikan interval per alat. Peringatan `PJK3_WARN_DAYS` hari sebelumnya (bawaan 60, di `.env`). Alat berstatus Tidak Beroperasi / Dihentikan dikecualikan dari peringatan.
- **Nama kolom SKP**: label mengikuti istilah yang Anda pakai (No. SKP / sertifikat). Sesuaikan label di `pjk3_view.php` bila dokumen yang diterbitkan di tempat Anda memakai istilah lain.
- **Operator & SIO** (`equipment_operators`): nama, karyawan (opsional), kategori, jenis / kelas SIO, nomor (unik), penerbit, tanggal terbit, berlaku sampai, status, lokasi arsip salinan. SIO tanpa tautan unit berlaku untuk semua alat sekategori; tautkan ke unit bila khusus satu alat. Alat yang mewajibkan operator (pilihan *Wajib Operator ber-SIO*: Sesuai Kategori / Ya / Tidak; bawaan kategori: pesawat angkat & angkut, boiler, genset = ya) ditandai *Tidak Ada Operator Valid* bila tidak ada operator aktif dengan SIO yang belum kedaluwarsa. Salinan SIO belum dapat diunggah (hanya lokasi arsip).
- **Papan & pengingat**: KPI, jadwal uji yang perlu tindakan, alat tanpa operator valid, SIO kedaluwarsa / segera, ringkasan per kategori, kartu di dashboard, dan lonceng pengingat (Admin / HSE Manager / Supervisor). **Cetak Register** (`pjk3_register.php`) menghasilkan daftar lanskap yang dapat disimpan sebagai PDF.
- **Hak akses**: tulis = Admin, HSE Manager, Supervisor; hapus catatan pemeriksaan = Admin, HSE Manager. *Foreman* dan *Viewer* mendapat Papan + Register (baca saja; data pribadi operator tidak termasuk). Berkas hanya lewat `pjk3_file.php` (wajib login). Ubah di `menu_role_defaults()`.
- **Jejak audit** untuk perubahan alat / operator dan unggah, ubah, hapus pemeriksaan; catatan pemeriksaan yang dihapus dapat dipulihkan dari Data Terhapus (jatuh tempo dihitung ulang).
- **Batasan**: belum ada pengingat otomatis ke email PJK3, penjadwalan kalender, pelacakan tindak lanjut temuan sebagai CAPA, atau unggah salinan SIO.
- **Database lama**: tabel dibuat otomatis saat login pertama setelah pembaruan, atau jalankan `migrate_pjk3.sql`. Instalasi baru cukup mengimpor `database.sql`. Folder `uploads/pjk3/` harus dapat ditulis web server.

## Audit SMK3 (PP 50/2012): Checklist 166 Kriteria & Tingkat Pencapaian

Modul **Audit** tetap mencatat audit dan temuannya. Untuk audit berstandar **SMK3 (PP 50/2012)** kini ada checklist 12 elemen / 166 kriteria beserta perhitungan tingkat pencapaian.

- **Akses**: daftar Audit, ikon *Checklist* pada audit berstandar SMK3 (`audit_smk3.php?id=`). Audit SMK3 yang baru dibuat langsung diarahkan ke checklist. Audit berstandar lain tidak memakai halaman ini.
- **Tingkat audit** (Tabel 1 Lampiran II): **Awal** 64 kriteria, **Transisi** 122 (awal + 58), **Lanjutan** 166 (semuanya). Bawaan Lanjutan. Mengubah tingkat hanya mengubah cakupan hitung; hasil kriteria di luar cakupan tetap tersimpan.
- **Penilaian per kriteria**: Sesuai, Minor, Mayor, Kritikal, atau Tidak Berlaku. Minor / Mayor / Kritikal wajib disertai uraian temuan, Tidak Berlaku wajib disertai alasan (Lampiran III butir 9 dan 10). Disimpan per elemen; bila ada satu kriteria belum lengkap, tidak ada yang tersimpan dan isian tetap tampil.
- **Perhitungan**: tingkat pencapaian = Sesuai / (kriteria dalam cakupan - Tidak Berlaku) x 100%, **dibulatkan ke bawah** satu desimal (aritmetika bilangan bulat, sehingga 84,96% tidak naik jadi 85%). Kriteria belum dinilai ikut sebagai pembagi, jadi angka berstatus *sementara* sampai semuanya dinilai. Ditampilkan keseluruhan, per elemen, dan per kolom tingkat (Awal / Transisi / Lanjutan).
- **Pita Tabel 2**: 0-59% Kurang, 60-84% Baik, 85-100% Memuaskan. Bila ada temuan **Kritikal atau Mayor**, hasilnya *Belum berhasil menerapkan SMK3* dan pita tidak dipakai (Lampiran II bagian C).
- **Temuan**: tombol *Simpan & buat temuan* (per kriteria) dan *Buat temuan untuk N ketidaksesuaian* (massal) membuat baris di modul **Temuan Audit** (Minor menjadi Minor NC; Mayor dan Kritikal menjadi Major NC; klausul `SMK3 x.x.x`; status Open). Kelola PIC, target, dan CAPA di modul Temuan seperti biasa.
- **Final**: hasil dapat difinalkan bila semua kriteria sudah dinilai dan menjadi terkunci. Membuka kembali (Admin / HSE Manager) wajib beralasan dan tercatat di Jejak Audit. Setiap perubahan penilaian tercatat di Jejak Audit pada entitas audit.
- **Laporan**: `audit_smk3_laporan.php?id=` (cetak / simpan PDF) mengikuti urutan Lampiran III: daftar kriteria dan pemenuhannya, kriteria tidak berlaku, uraian temuan, tindak lanjut, hasil audit.
- **Tabel**: `audit_smk3` (tingkat, status) dan `audit_smk3_items` (hasil per kriteria), dibuat otomatis; user MySQL tanpa hak CREATE jalankan `migrate_smk3.sql`. Teks kriteria dan penempatan tingkat ada di `includes/smk3_data.php`, bersumber dari PP 50/2012 Lampiran II.
- **Catatan sumber**: teks kriteria diambil dari salinan resmi PP 50/2012 (peraturan.bpk.go.id). Ekstraksi Tabel 1 kehilangan posisi kolom untuk elemen 10, 11, dan 12; penempatannya disimpulkan dari total resmi 64 / 58 / 44 (elemen 10: transisi 4 + lanjutan 2; elemen 11: lanjutan 3; elemen 12: awal 4, transisi 6, lanjutan 4). Mohon cocokkan dengan Tabel 1 pada dokumen resmi Anda sebelum dipakai untuk sertifikasi.

## Audit Surveillance ISO 45001:2018: Checklist per Klausul

Untuk audit berstandar **ISO 45001** di modul **Audit** kini ada checklist 92 butir (Bagian A surveillance + klausul 4-10), mengikuti pola Audit SMK3.

- **Akses**: daftar Audit, ikon *Checklist* pada audit berstandar ISO 45001 (`audit_iso45001.php?id=`) dan ikon *Laporan* (`audit_iso45001_laporan.php?id=`). Audit ISO 45001 yang baru dibuat langsung diarahkan ke checklist. Cocok untuk merekam audit surveillance lembaga sertifikasi maupun persiapan (audit internal) sebelumnya.
- **Jenis audit**: Surveillance 1, Surveillance 2, Sertifikasi Ulang; plus lembaga sertifikasi, nomor sertifikat, dan lingkup sertifikasi.
- **Bagian A** memuat butir khusus surveillance: tindak lanjut temuan audit sebelumnya, perubahan sejak audit terakhir, penggunaan tanda sertifikasi, pengaduan dan insiden serius, serta kinerja dan perbaikan berkelanjutan. Klausul 4-10 berisi pertanyaan audit dengan contoh bukti lazim.
- **Hasil per butir**: Sesuai, OFI, Minor NC, Mayor NC, Tidak Berlaku, Tidak Diaudit. OFI, NC, Tidak Berlaku, dan Tidak Diaudit wajib disertai uraian atau alasan.
- **Butir wajib** (ISO/IEC 17021-1 9.6.2.2: audit internal, tinjauan manajemen, tindak lanjut temuan, pengaduan, sasaran, kendali operasional, perubahan, tanda sertifikasi) ditandai dan tidak boleh *Tidak Diaudit*. Pada Sertifikasi Ulang semua butir wajib diaudit. Butir lain boleh disampel (*Tidak Diaudit* + rencana kunjungan berikutnya).
- **Ringkasan**: tingkat kesesuaian = Sesuai / (butir - Tidak Berlaku - Tidak Diaudit), informatif saja (ISO 45001 tidak bernilai persen). Ada Mayor NC: *sertifikasi tertahan*; hanya Minor NC: *dapat dipertahankan*; selain itu *tidak ada ketidaksesuaian*. Keputusan akhir tetap milik lembaga sertifikasi.
- **Temuan**: *Simpan & buat temuan* (per butir, termasuk OFI) dan *Buat temuan untuk N ketidaksesuaian* (massal, hanya NC) membuat baris di **Temuan Audit** (klausul `ISO 45001 x.x-n`, status Open); selanjutnya mengalir ke CAPA seperti biasa.
- **Final**: semua butir harus dinilai; hasil Final terkunci, dibuka kembali hanya Admin / HSE Manager dengan alasan tercatat di Jejak Audit. Laporan cetak / PDF memuat identitas, ringkasan, daftar butir, NC, OFI, butir tidak diaudit, tindak lanjut, dan kolom tanda tangan.
- **Database**: tabel `audit_iso45001` dan `audit_iso45001_items` dibuat otomatis; bila tanpa hak CREATE jalankan `migrate_iso45001.sql`. Teks butir ada di `includes/iso45001_data.php`.

## Audit ISO 14001:2026 (Lingkungan): Checklist per Klausul

Untuk audit berstandar **ISO 14001** di modul **Audit** tersedia checklist per klausul berdasarkan **ISO 14001:2026** (edisi keempat, terbit 15 April 2026, menggantikan edisi 2015 dan Amd 1:2024), dengan alur yang sama seperti Audit ISO 45001 (`audit_iso14001.php?id=`, laporan `audit_iso14001_laporan.php?id=`).

- **Jenis audit**: Audit Internal (bawaan), Surveillance 1 / 2, Sertifikasi Ulang, dan **Audit Transisi** (dari edisi 2015). Butir baru / berubah diberi lencana dan filter tersendiri; pada Audit Transisi butir itu wajib diaudit.
- **Perubahan yang tercakup**: kondisi lingkungan yang lebih luas di 4.1 dan 4.2 (iklim, polusi, sumber daya, keanekaragaman hayati, ekosistem), akuntabilitas kepemimpinan (5.1), perspektif daur hidup (6.1.2), risiko dan peluang berdiri sendiri (6.1.4), perencanaan tindakan menjadi 6.1.5, perencanaan perubahan (6.3), pihak eksternal menggantikan alih daya (8.1), tujuan dan program audit internal (9.2), masukan dan hasil tinjauan manajemen (9.3), serta klausul 10 tanpa 10.3 (perbaikan berkelanjutan digabung ke 10.1). Bagian A.6 memuat butir transisi.
- **Catatan sumber**: teks resmi standar berbayar; butir baru / berubah disusun dari ringkasan perubahan yang dipublikasikan (termasuk halaman resmi ISO), butir lain mengikuti struktur edisi 2015. Nomor klausul kewajiban kepatuhan (6.1.3) di edisi 2026 belum terkonfirmasi. Cocokkan dengan salinan resmi sebelum dipakai sebagai kriteria audit. Teks butir ada di `includes/iso14001_data.php`.
- **Peningkatan dari checklist 2015**: audit lama tidak kehilangan hasil. Saat aplikasi dibuka, nomor butir yang berubah (6.1.4 menjadi 6.1.5, 6.1.1 menjadi 6.1.4, 10.3-1 menjadi 10.1-2) dipindahkan otomatis dan kolom `crit_ver` ditambahkan; butir baru tampil sebagai Belum dinilai. Tanpa hak ALTER, jalankan `migrate_iso14001_2026.sql` sekali. Instalasi baru memakai `database.sql` atau `migrate_iso14001.sql`.

## Audit ISO 9001:2026 (Mutu): Checklist per Klausul

Untuk audit berstandar **ISO 9001** di modul **Audit** tersedia checklist per klausul berdasarkan **ISO 9001:2026** (edisi keenam, terbit 16 September 2026), dengan alur yang sama seperti Audit ISO 45001 / ISO 14001 (`audit_iso9001.php?id=`, laporan `audit_iso9001_laporan.php?id=`).

- **Jenis audit**: Audit Internal (bawaan), Surveillance 1 / 2, Sertifikasi Ulang, dan **Audit Transisi** (dari ISO 9001:2015 ke edisi 2026).
- **Butir baru / berubah 2026** diberi lencana dan filter tersendiri. Pada Audit Transisi, butir itu wajib diaudit. Perubahan yang tercakup: budaya mutu dan perilaku etis (5.1.1, 7.3), kebijakan mutu selaras strategi (5.2), perubahan iklim sebagai isu konteks (4.1), keputusan persyaratan pihak berkepentingan (4.2), risiko dan peluang dipisah (6.1.1 sampai 6.1.3), perencanaan perubahan (6.3), komunikasi pelanggan saat masalah pasokan (8.2.1), analisis dan evaluasi (9.1.3), tinjauan manajemen (9.3), serta klausul 10 tanpa 10.3 (perbaikan berkelanjutan digabung ke 10.1).
- **Bagian A** memuat tindak lanjut audit sebelumnya, perubahan, tanda sertifikasi, keluhan pelanggan, kinerja, dan **A.6 Transisi** (analisis kesenjangan, pemetaan persyaratan baru, pembaruan rujukan klausul).
- **Catatan sumber**: teks resmi standar berbayar. Butir baru / berubah disusun dari ringkasan perubahan yang dipublikasikan; butir lain mengikuti struktur ISO 9001:2015. Cocokkan nomor dan redaksi dengan salinan standar resmi sebelum dipakai sebagai kriteria audit. Teks butir ada di `includes/iso9001_data.php`.
- **Hasil, temuan, Final, dan laporan** sama dengan modul ISO 45001 / ISO 14001. Tabel `audit_iso9001` dan `audit_iso9001_items` dibuat otomatis, atau jalankan `migrate_iso9001.sql`.

## Audit ISO 31000:2018 (Manajemen Risiko): Checklist per Klausul

Modul **Audit** kini punya opsi Standar **ISO 31000** dan checklist 50 butir berdasarkan **ISO 31000:2018** (edisi kedua, masih berlaku; revisi sedang disiapkan ISO/TC 262), dengan alur yang sama seperti modul ISO lain (`audit_iso31000.php?id=`, laporan `audit_iso31000_laporan.php?id=`).

- **ISO 31000 adalah pedoman, bukan persyaratan, dan tidak untuk sertifikasi.** Karena itu tidak ada jenis audit surveillance, tanda sertifikasi, atau kesimpulan sertifikasi. Jenis audit: Audit Internal (bawaan) dan Penilaian Kesenjangan (gap assessment). Kriteria audit yang sebenarnya adalah kebijakan dan kerangka manajemen risiko organisasi sendiri yang merujuk ke ISO 31000.
- **Isi**: Bagian A (tindak lanjut, perubahan, efektivitas pada risiko utama), klausul 4 (8 prinsip), klausul 5 (kerangka: kepemimpinan, integrasi, rancangan, implementasi, evaluasi, perbaikan), dan klausul 6 (proses: komunikasi dan konsultasi, lingkup, konteks, kriteria, identifikasi, analisis, evaluasi, penanganan, pemantauan, pencatatan dan pelaporan).
- **Hasil, temuan, Final, dan laporan** sama dengan modul ISO lain. Kolom "Penilai independen" dan "Lingkup yang diaudit" memakai kolom `cert_body` dan `cert_scope`.
- **Catatan sumber**: teks resmi standar berbayar; butir disusun dengan kalimat sendiri mengikuti struktur klausul. Cocokkan dengan salinan resmi. Teks butir ada di `includes/iso31000_data.php`.
- **Database**: tabel `audit_iso31000` dan `audit_iso31000_items` dibuat otomatis, atau jalankan `migrate_iso31000.sql`.

## Audit ISO 55001:2024 (Manajemen Aset): Checklist per Klausul

Modul **Audit** kini punya opsi Standar **ISO 55001** dan checklist per klausul berdasarkan **ISO 55001:2024** (edisi kedua, terbit Juli 2024, menggantikan edisi 2014), dengan alur yang sama seperti Audit ISO 9001 / 14001 / 45001 (`audit_iso55001.php?id=`, laporan `audit_iso55001_laporan.php?id=`).

- **Jenis audit**: Audit Internal (bawaan), Surveillance 1 / 2, Sertifikasi Ulang, dan **Audit Transisi** (dari ISO 55001:2014 ke edisi 2024). Butir baru / berubah diberi lencana dan filter tersendiri; pada Audit Transisi butir itu wajib diaudit.
- **Perubahan yang tercakup**: iklim sebagai isu konteks (4.1), dampak aset pada pemangku kepentingan dan keputusan persyaratan yang ditangani (4.2), kerangka pengambilan keputusan aset (4.5), risiko dan peluang dipisah (6.1), rencana strategis manajemen aset / SAMP (6.2.1), perencanaan perubahan (6.3), data dan informasi (7.6), pengetahuan (7.7), manajemen siklus hidup (8.1), pihak eksternal (8.3), tambahan tinjauan manajemen (9.3), dan tindakan prediktif (10.3).
- **Catatan sumber**: teks resmi standar berbayar; butir baru / berubah disusun dari ringkasan perubahan yang dipublikasikan, butir lain mengikuti struktur edisi 2014. Cocokkan nomor dan redaksi dengan salinan resmi sebelum dipakai sebagai kriteria audit. Teks butir ada di `includes/iso55001_data.php`.
- **Database**: tabel `audit_iso55001` dan `audit_iso55001_items` dibuat otomatis, atau jalankan `migrate_iso55001.sql`. Opsi Standar tidak perlu perubahan kolom (`audits.standard` VARCHAR).

## Izin Kerja (PTW) Tipe 2: PTW Kontraktor

PTW yang ada (**Tipe 1 · PTW Standar**, menu Izin Kerja) **dipertahankan tanpa perubahan**. Ditambahkan **Tipe 2 · PTW Kontraktor** (menu Manajemen Risiko > PTW Kontraktor (Tipe 2)), dan **admin memilih tipe yang berlaku**: default aplikasi plus pengecualian per site (Pengaturan > Pengaturan PTW Tipe 2 > Tipe Izin Kerja). Site bertipe 2 menolak pembuatan PTW Standar baru; site bertipe 1 menolak pengajuan Tipe 2. PTW yang sudah ada tetap dapat diselesaikan.

Alur Tipe 2:
1. **Pemohon = Pekerja Kontraktor** berjabatan minimal supervisor, manajer, direktur, vice president, superintendent, atau assistant manager (kolom Jabatan di Pekerja Kontraktor; daftar kata dapat diubah lewat `PTW2_REQUESTER_POSITIONS` di `.env`). Pekerja masuk lewat **portal** `ptw2_kontraktor.php` dengan tautan pribadi dan **PIN 6 digit** yang diterbitkan admin / HSE Manager (Pengaturan > Akses Portal Kontraktor). Portal terpisah dari login internal: pekerja kontraktor tidak mendapat akses ke data lain aplikasi.
2. **Inspeksi area kerja** oleh Pekerja Kontraktor berjabatan **Safety** (kontraktor yang sama, bukan pemohon; `PTW2_SAFETY_POSITIONS`): wajib **foto lokasi dari kamera HP** (1-5 foto), centang **AMAN / TIDAK AMAN**, dan **alasan atau masukan** (wajib untuk keduanya); koordinat opsional. Inspeksi tidak memutuskan izin.
3. **HSE Officer** menandatangani (Setuju / Tolak / Inspeksi Ulang) bila sedang diberi **Mandat HSE Officer per Site** untuk site izin itu.
4. **Ship Repair Manager / Project Superintendent** menandatangani tahap akhir bila sedang diberi **Mandat per Site** (Pengaturan > Pengaturan PTW Tipe 2 > Mandat). Orang yang sama tidak boleh menandatangani dua tahap.
- Tanda tangan HSE dan tahap akhir memakai konfirmasi password (dan 2FA bila aktif), disimpan dalam rantai sidik dengan kode verifikasi HMAC; verifikasi publik di `verify_ptw2.php?t=`. Bila inspeksi menyatakan TIDAK AMAN, penyetuju wajib menulis alasan bila tetap menyetujui. Pencabutan mandat langsung menghentikan hak tanda tangan.
- Kontraktor yang ditangguhkan / Stop Work / blacklist (CSMS) tidak dapat mengajukan. Maksimal masa berlaku izin 30 hari (`PTW2_MAX_DAYS`), kecuali Painting (1 hari).
- Database: tabel `ptw2_*` dan kolom `hse_sites.ptw_type` dibuat otomatis, atau jalankan `migrate_ptw2.sql`. Folder foto `uploads/ptw2` (tidak dapat diakses langsung).
- **Gas Testing Result (Ruang Terbatas)**: izin Ruang Terbatas wajib Standby Man, dan HSE Officer bermandat wajib membuat Gas Testing Result (O2, LEL, H2S, CO, titik, alat, kalibrasi; batas gas sama dengan PTW Standar, dapat diubah di `.env` `PTW_GAS_*`). Hasil ditentukan sistem; tahap HSE hanya dapat disetujui bila hasil terakhir buatan penanda tangan itu **Aman** (menolak atau meminta inspeksi ulang tetap bisa). Hasil terikat pada sidik tanda tangan.
- **JSA opsional**: pemohon boleh mengosongkan JSA atau memilih JSA yang sudah ada (modul JSA, status Disetujui, atas nama kontraktor yang sama).
- **PTW Painting hanya 1 hari**: jenis pekerjaan *Painting*; tanggal selesai harus sama dengan tanggal mulai, dan izin kedaluwarsa paling lambat 24 jam sejak persetujuan akhir (mana yang lebih dulu). Berlaku untuk Tipe 2; PTW Standar tidak diubah.
- **Notifikasi otomatis** (WhatsApp lewat `WA_TOKEN` dan email lewat konfigurasi mail yang sudah ada): Safety kontraktor saat izin diajukan atau diminta inspeksi ulang, HSE Officer bermandat setelah inspeksi, Ship Repair Manager / Project Superintendent bermandat setelah HSE menyetujui, dan pemohon saat izin disetujui atau ditolak. Best-effort, tidak menggagalkan proses; matikan dengan `PTW2_NOTIFY=0`. Penerima memakai nomor HP dan email yang sudah ada di data karyawan / pekerja kontraktor.
- **Belum ada di Tipe 2**: PDF buatan server (cetak lewat peramban) dan tampilan di Laporan HSE terpadu.

## Perubahan & Ketentuan Utama K3 dan SMK3 2026 (UU No. 27 Tahun 2026)

UU No. 27 Tahun 2026 tentang Pelindungan Ketenagakerjaan (diundangkan 28 Oktober 2026) mencabut UU 13/2003 dan memuat ketentuan K3 pada Pasal 126-133. Pembaruan di aplikasi:

- **Halaman referensi** `regulasi_2026.php` (menu Kepatuhan Hukum & Perizinan > Perubahan K3 & SMK3 2026): status peraturan lama (dicabut, tetap berlaku, menunggu), ketentuan utama per pasal, hal yang belum final, prioritas tindakan, dan sumber. Tombol **Perbarui Register Regulasi** (idempotent): menambah UU 27/2026 beserta 14 kewajiban hukumnya, Permenaker 13/2025 (P2K3, menggantikan PER.04/MEN/1987), dan Kepdirjen PPK dan K3 No. 5/94/2026; menandai UU 13/2003 dan Permenaker 4/1987 sebagai **Dicabut**; memberi catatan pada PP 50/2012. Tidak ada data yang dihapus; peraturan baru masuk berstatus *Dalam Kajian* sampai diverifikasi.
- **Audit Kepatuhan UU 27/2026**: opsi Standar **UU 27/2026 (K3)** di modul Audit dengan checklist per kelompok pasal (Pasal 128-129, 130, 131 dan 307, 132 / 259-264 / 286, dan ketentuan terkait), alur sama seperti modul ISO (`audit_uu27.php`, `audit_uu27_laporan.php`; tabel `audit_uu27*`, atau `migrate_uu27.sql`). **Melengkapi, tidak menggantikan,** audit SMK3 PP 50/2012 dan dihitung terpisah.
- **Audit SMK3**: 166 kriteria dan penghitungan tidak berubah; ditambah catatan status 2026 di halaman audit.
- **P2K3 / Komite K3**: nama dan dasar hukum diperbarui (Permenaker 13/2025; UU 27/2026 Pasal 131 dan 307). Aturan di dalam modul (pengesahan susunan oleh Disnaker, rapat minimal sebulan sekali) **belum diubah** karena ketentuan teknis Permenaker 13/2025 dan peraturan pelaksana belum diverifikasi pada teks resminya.
- **Catatan sumber**: nomor pasal disusun dari teks undang-undang yang dipublikasikan dan ringkasan analisis publik. Verifikasi ke JDIH Kemnaker / BPK; peraturan pelaksana UU 27/2026 harus terbit paling lambat 28 Oktober 2027.

## Kepatuhan Hukum & Perizinan (ISO 45001 6.1.3, 9.1.2)
Menu **Kepatuhan Hukum & Perizinan**: Papan Kepatuhan Hukum, Register Regulasi, Kewajiban Hukum, Papan Perizinan, Perizinan & Sertifikasi.

**Kepatuhan hukum (tiga lapis)**
- **Register Regulasi** (`regulations`): jenis, status peraturan (Berlaku / Diubah / Dicabut + peraturan pengubah), **keberlakuan bagi organisasi** (Berlaku / Dalam Kajian / Tidak Berlaku, alasan wajib bila Tidak Berlaku), penanggung jawab, tautan sumber (hanya http/https), tanggal **terakhir dicek pembaruannya** dan jadwal cek berikutnya (6.1.3: persyaratan dijaga tetap mutakhir).
- **Kewajiban Hukum** (`reg_obligations`): kewajiban per pasal / butir, **penanggung jawab (wajib)**, bukti pemenuhan yang diperlukan, siklus evaluasi (bulan), tautan opsional ke izin / sertifikat sebagai bukti.
- **Evaluasi kepatuhan** (`reg_evaluations`, dikelola di `regulasi_eval.php`, ikon papan klip pada Kewajiban Hukum): tanggal, metode, evaluator, hasil (Patuh / Sebagian / Tidak Patuh), bukti dan berkas (disimpan di `uploads/regulasi`, nama acak, SHA-256), temuan, tindak lanjut, batas waktu, dan tautan CAPA. **Patuh wajib disertai bukti**; Sebagian / Tidak Patuh wajib disertai temuan, tindak lanjut, dan batas waktu. Evaluasi terbaru = Terkini, yang lama = Digantikan (riwayat tidak hilang).
- **Dihitung otomatis**: status kepatuhan kewajiban = hasil evaluasi terkini (belum ada = *Belum Dievaluasi*); evaluasi berikutnya = tanggal evaluasi + siklus; jadwal = Sesuai Jadwal / Segera Dievaluasi (`REG_WARN_DAYS`, bawaan 30) / Terlambat. Status kepatuhan **peraturan** = yang terburuk dari kewajiban berlakunya (Tidak Patuh > Sebagian > Belum Dievaluasi > Patuh). Peraturan yang belum punya kewajiban mempertahankan nilai manual lama (data contoh lama tidak hilang) dan diberi peringatan.
- **Siklus evaluasi adalah kebijakan internal**, bukan angka hukum: ISO 9.1.2 meminta frekuensi yang ditetapkan organisasi. Atur per kewajiban.
- **Papan** (`regulasi.php`): % patuh terbukti, cakupan evaluasi, kewajiban perlu tindakan, status per peraturan, beban per penanggung jawab, peraturan yang perlu dikaji / dicek pembaruannya. **Cetak Register** (`regulasi_register.php`, A4 lanskap) = informasi terdokumentasi untuk audit.
- **Daftar awal (usulan)**: tombol *Muat daftar awal* di papan (muncul bila peraturan < 10) menambahkan ±19 peraturan K3 / lingkungan yang lazim beserta kewajiban umumnya. Keberlakuan diisi *Dalam Kajian* dan penanggung jawab kosong. **Ini bukan nasihat hukum**: verifikasi nomor, status berlaku (perubahan / pencabutan, mis. UU Cipta Kerja), pasal, dan penerapannya ke JDIH / ahli hukum / ahli K3. Pasal hanya diisi bila yakin. Peraturan yang nomornya sudah ada tidak ditimpa, tetapi bila belum punya kewajiban, kewajiban awal ditambahkan dan status kepatuhannya kini dihitung dari kewajiban itu.
- Peraturan yang masih punya kewajiban, dan kewajiban yang sudah punya evaluasi, tidak dapat dihapus (jejak audit): ubah menjadi Dicabut / Tidak Berlaku.

**Perizinan & Sertifikasi** (`company_permits`)
- Jenis: NIB, Perizinan Berusaha, SLO (Sertifikat / Surat Laik Operasi), Izin / Persetujuan Limbah B3, Persetujuan Lingkungan / Teknis, Sertifikat SMK3, ISO 9001 / 14001 / 45001, lainnya. Isi nomor, penerbit, ruang lingkup, tanggal terbit / berakhir, penanggung jawab, audit surveilans berikutnya, dan unggah **berkas scan** (`izin_berkas.php`, `uploads/perizinan`). Izin tanpa masa berlaku (mis. NIB) dipilih lewat *Berlaku Selama Kegiatan Usaha*.
- **Status otomatis**: Berlaku / **Segera Berakhir** (bawaan 90 hari, `PERIZINAN_WARN_DAYS`; atur per izin di *Ingatkan Sebelum Berakhir* karena lama perpanjangan berbeda) / **Kedaluwarsa**. Status perpanjangan (Belum / Sedang Diproses) ditampilkan di pengingat. Setelah izin terbit ulang, ubah nomor dan tanggalnya; riwayat tercatat di Jejak Audit. Catatan lama dapat diubah menjadi Digantikan / Dicabut / Tidak Digunakan agar tidak dipantau.
- Papan (`izin.php`) menampilkan yang perlu tindakan, jadwal audit surveilans, daftar lengkap, dan **jenis utama yang belum terdaftar** (informasi, bukan penetapan kewajiban). Cetak register: `izin_register.php`.
- Izin pihak ketiga pengelola limbah B3 tetap di Limbah B3 > Izin Pengangkut / Pengolah / Pemanfaat. Kewajiban hukum dapat menautkan izin di sini sebagai bukti (status izin tampil di halaman evaluasi).

**Pengingat**: dasbor (lonceng + kartu KPI) menampilkan izin kedaluwarsa / segera berakhir, evaluasi terlambat / segera, Tidak Patuh, tindak lanjut terlambat, regulasi belum dikaji / dicek pembaruannya, kewajiban tanpa penanggung jawab. **Cron harian (email + WhatsApp)**: jadwalkan `cron_pengingat.php` sekali sehari (`0 7 * * * php /path/qhses/cron_pengingat.php >> /var/log/qhses-cron.log 2>&1`; `--dry-run` untuk uji tanpa kirim). Setiap run memperbarui status tersimpan (Segera Berakhir / Kedaluwarsa / Terlambat) walau tidak ada yang login, lalu mengirim ringkasan per penerima. Email: akun beremail yang tertaut ke penanggung jawab, cadangan `REMINDER_EMAIL`, butuh `MAIL_FROM`. WhatsApp: nomor dari Telepon karyawan penanggung jawab, cadangan `REMINDER_WA`, lewat gateway pihak ketiga (default Fonnte; isi `WA_TOKEN`, `WA_API_URL`). Ambang: izin 90/60/30/14/7/3/1/0 hari (dibatasi "Ingatkan Sebelum Berakhir"), evaluasi 30/14/7/0, lalu tiap minggu setelah lewat tempo. Pengiriman dicatat di tabel `reminder_log` (dibuat otomatis) sehingga cron yang terlewat menyusul pada run berikutnya dan tidak pernah dobel; item tanpa penerima dicoba lagi besok.
- Indikator lama (Analitik, Sasaran, Tinjauan Manajemen, laporan direksi) mengecualikan peraturan Tidak Berlaku / Dicabut; Tinjauan Manajemen menambahkan kewajiban yang belum dievaluasi / terlambat.
- **Hak akses**: viewer melihat papan regulasi, register, dan kewajiban; supervisor, HSE manager, dan admin melihat semuanya (perizinan termasuk); menu lain diberikan admin lewat Akses Menu User. Menambah / mengubah data: admin, HSE manager, supervisor; menghapus: admin dan HSE manager.
- Kolom baru `regulations` + tabel `reg_obligations`, `reg_evaluations`, `company_permits` dibuat otomatis saat login; user MySQL tanpa hak CREATE / ALTER jalankan `migrate_regulasi.sql` dan `migrate_perizinan.sql` di phpMyAdmin (ALTER cukup sekali). Nginx: `location /uploads/ { deny all; }`.

## Modul
1. Manajemen Risiko: HIRA (matriks 5x5 otomatis), JSA, Izin Kerja (PTW)
2. Manajemen Insiden: Laporan Insiden, Investigasi (5 Why, Fishbone, dst.), CAPA
3. Kesehatan Kerja: MCU, Penyakit Akibat Kerja, Monitoring Paparan (evaluasi NAB otomatis)
4. Pengelolaan Lingkungan: Aspek & Dampak, Monitoring (baku mutu otomatis), Limbah B3 / Non-B3
5. Tanggap Darurat: Rencana (ERP), Simulasi & Drill, Kontak Darurat
6. Inspeksi & Kepatuhan: **Inspeksi Aset (checklist, CAPA otomatis)**, Template Checklist, Inspeksi K3, Audit, Temuan Audit
7. APD & Aset HSE: Stok APD (berkurang otomatis saat distribusi), Distribusi, Aset (APAR, P3K, dll.)
8. Pelatihan & Kompetensi: Program, Catatan & masa berlaku sertifikat
9. Dashboard & Analitik: KPI, tren, LTIFR / TRIR / Severity Rate, matriks risiko, pengingat jatuh tempo
10. Pengendalian Dokumen: daftar SOP, instruksi kerja, dan form dengan nomor revisi, persetujuan, dan tanggal tinjau ulang (ISO 9001 / 14001 / 45001, SMK3)
11. Manajemen Mutu (Quality): NCR, Alat Ukur & Catatan Kalibrasi, Pemasok & Evaluasi Pemasok, Keluhan Pelanggan
12. Kontraktor & Tamu: prakualifikasi kontraktor, masa berlaku dokumen & sertifikat, pekerja kontraktor, tamu dengan induksi keselamatan ber-QR, Gerbang & daftar hadir darurat
13. Sasaran & Tinjauan Manajemen: sasaran HSE tahunan dengan capaian otomatis, tinjauan manajemen (bahan, keputusan, pengesahan), Laporan Direksi (layar, presentasi, cetak, PDF)
14. P2K3 / Komite K3: susunan & pengesahan, rapat bulanan, notulen bertanda tangan digital, tindak lanjut, bukti konsultasi pekerja (ISO 45001 5.4), laporan kegiatan
15a. Limbah B3: kode & karakteristik, batas simpan otomatis, izin pihak ketiga, logbook, neraca, paket pelaporan SIMPEL (PP 22/2021, Permen LHK 6/2021)
15. Bahan Kimia & SDS: register / inventaris, SDS bermasa berlaku (berkas, versi, status otomatis), lokasi simpan & fasilitas, kompatibilitas penyimpanan, register cetak (Kepmenaker 187/1999, Permenaker 5/2018)
16. Pesawat & Instalasi (PJK3): register pesawat angkat / bejana tekan / boiler / genset / lift / listrik / penyalur petir, riwayat pemeriksaan & SKP dengan berkas, operator ber-SIO, jadwal uji berkala otomatis (Permenaker 8/2020, 37/2016, 38/2016, 6/2017, 12/2015)

17. Kepatuhan Hukum & Perizinan: register regulasi, kewajiban hukum per pasal, evaluasi kepatuhan berkala dengan bukti, register perizinan & sertifikasi (NIB, SLO, izin B3, SMK3, ISO) dengan pengingat kedaluwarsa

## Struktur
- `includes/sasaran.php`, `includes/tinjauan.php`, `includes/laporan.php`, `migrate_sasaran.sql`, `sasaran_capaian.php`, `sasaran_view.php`, `tinjauan_view.php`, `laporan_direksi.php`, `laporan_direksi_pdf.php`, `assets/present.js` — modul Sasaran & Tinjauan Manajemen: skema, indikator otomatis, penilaian capaian, bahan tinjauan, alur pengesahan, laporan.
- `includes/modules.json` — definisi modul, field, dan menu. Tambah modul/field baru di sini
  (dan buat tabelnya di SQL) tanpa menulis ulang halaman CRUD.
- `includes/branding.php`, `branding.php`, `brand_logo.php` — pengaturan nama & logo (menu Branding & Logo).
- `includes/kontraktor.php`, `migrate_kontraktor.sql`, `kontraktor_view.php`, `kontraktor_berkas.php`, `kartu_pekerja.php`, `tamu.php`, `induksi.php`, `verify_akses.php`, `gate.php`, `tamu_view.php`, `tamu_poster.php` — modul Kontraktor, Tamu & Induksi.
- `includes/kimia.php`, `migrate_kimia.sql`, `kimia.php`, `kimia_view.php`, `kimia_register.php`, `kimia_sds_file.php` — modul Bahan Kimia & SDS: skema, matriks kompatibilitas, status SDS, fasilitas lokasi, validasi, pengingat, unduh SDS.
- `includes/pjk3.php`, `migrate_pjk3.sql`, `pjk3.php`, `pjk3_view.php`, `pjk3_register.php`, `pjk3_file.php` — modul Pesawat & Instalasi PJK3: skema, status uji & operator, validasi, pengingat, unduh laporan / SKP.
- `includes/regulasi.php`, `migrate_regulasi.sql`, `regulasi.php`, `regulasi_view.php`, `regulasi_eval.php`, `regulasi_file.php`, `regulasi_register.php` — Kepatuhan Hukum: skema, sinkronisasi status, validasi, daftar awal, pengingat.
- `includes/perizinan.php`, `migrate_perizinan.sql`, `izin.php`, `izin_berkas.php`, `izin_register.php`, `cron_pengingat.php` — Perizinan & Sertifikasi dan pengingat email/WhatsApp harian.
- `includes/hooks.php` — logika turunan (skor risiko, evaluasi NAB, status stok, status CAPA).
- `includes/mutu.php`, `migrate_mutu.sql` — modul Mutu: skema, skor evaluasi pemasok, status kalibrasi, aturan penutupan NCR / keluhan, statistik dan pengingat.
- `includes/env.php`, `includes/security.php`, `includes/auth_layout.php`, `login_2fa.php`, `change_password.php`, `forgot_password.php`, `reset_password.php`, `keamanan.php`, `pengguna_keamanan.php` — pemuat `.env`, password, penguncian, reset, 2FA.
- `includes/dokumen.php`, `dokumen_view.php`, `dokumen_daftar.php`, `dokumen_file.php` — Pengendalian Dokumen (revisi, persetujuan, tinjau ulang, daftar induk, unduh berkas).
- `module.php` — mesin CRUD generik (cari, paginasi, validasi, CSRF, hak akses).
- `index.php`, `analytics.php` — dashboard & analitik (grafik SVG, tanpa library JS).

## JSA & HIRA: Kelompok Textarea, Cetak, PDF, Word, Excel
- Form **JSA** berisi kelompok textarea *Langkah Kerja | Bahaya per Langkah | Tindakan Pengendalian*; form **HIRA** berisi *Sumber Bahaya | Potensi Konsekuensi | Pengendalian Risiko (Hierarki, lima tingkat; lihat bagian HIRA di bawah)*. Tombol **Tambah Kelompok** menambah kelompok di bawahnya; tiap kelompok bisa dihapus atau dinaik/turunkan.
- Isi disimpan di kolom `groups_json`. Kolom teks lama (JSA: `steps`/`hazards`/`controls`; HIRA: `hazard`/`consequence`/`controls`) otomatis diisi ulang dari kelompok (bernomor), jadi syarat kelengkapan JSA untuk PTW, dasbor, dan pencarian tidak berubah. Data lama dipecah per baris saat dibuka.
- Ikon dokumen di daftar membuka `grup_view.php` (detail + **Cetak**, **PDF**, **Word**, **Excel**); ikon unduh langsung mengunduh PDF (`grup_pdf.php`). Word/Excel dibuat oleh `grup_export.php`.
- Kolom `groups_json` dibuat otomatis; bila user MySQL tanpa hak ALTER jalankan `migrate_grup.sql`.

## HIRA: Hierarki Pengendalian & Risiko Residual (ISO 45001 8.1.2)
- **Hierarki per kelompok bahaya**: tiap kelompok memuat lima kolom pengendalian dari yang paling efektif: **1 Eliminasi, 2 Substitusi, 3 Rekayasa Teknik, 4 Administratif, 5 APD**. Kosongkan tingkat yang tidak berlaku. Tampil berlabel di detail, cetak, PDF, Word, dan Excel; kolom lama `controls` tetap terisi otomatis (berlabel) sehingga pencarian dan jejak audit tidak berubah.
- **Data lama** yang hanya punya satu teks pengendalian muncul sebagai kotak kuning *Pengendalian lama (belum dipilah)*; pindahkan ke tingkat yang sesuai lalu kosongkan kotak itu. Menyimpan tanpa mengubah isi tidak mengubah teks aslinya.
- **Risiko residual**: panel di bawah editor kelompok berisi Kemungkinan dan Keparahan **setelah** pengendalian (berlaku untuk risiko tertinggi pada register, sama seperti risiko awal). Skor dan level residual dihitung otomatis dengan matriks yang sama (1-4 Rendah, 5-9 Sedang, 10-16 Tinggi, 17-25 Ekstrem), dengan pratinjau langsung "Awal ... residual ... turun x%". Label field awal kini *Kemungkinan / Keparahan / Skor / Level Risiko Awal*.
- **Aturan**: residual tidak boleh lebih tinggi dari risiko awal (per dimensi). Isi Kemungkinan dan Keparahan residual keduanya atau kosongkan keduanya. Saat status **berubah** ke *Dikendalikan* atau *Ditutup* wajib ada minimal satu pengendalian dan penilaian residual; *Ditutup* ditolak bila residual masih Tinggi / Ekstrem (skor 10 ke atas). Data lama yang sudah berstatus tersebut tetap bisa diedit tanpa dipaksa melengkapi.
- **Catatan di detail** (tidak menghalangi): risiko awal Tinggi / Ekstrem tanpa pengendalian, atau hanya administratif / APD, residual belum dinilai, residual masih Tinggi / Ekstrem, dan pengendalian lama yang belum dipilah.
- **Dasbor memakai level saat ini**: untuk "Risiko Tinggi / Ekstrem Aktif", distribusi level, matriks risiko 5x5 (Analitik), indikator Sasaran, dan Tinjauan Manajemen / laporan direksi, risiko yang sudah dinilai residual dihitung dengan **level residual**, selain itu risiko awal. HIRA tanpa penilaian residual tidak berubah angkanya.
- **Kolom baru**: `hira.residual_likelihood`, `residual_severity`, `residual_score`, `residual_level` (dibuat otomatis saat login; user MySQL tanpa hak ALTER jalankan `migrate_hira.sql`). Hierarki tersimpan di `groups_json` yang sudah ada. Logika di `includes/hira.php`.

## Catatan Pelatihan: Sertifikat PDF, QR Code & Verifikasi Publik
- Ikon dokumen pada **Catatan Pelatihan** membuka `pelatihan_view.php` (detail, status berlaku / kedaluwarsa / tidak lulus, QR Code, tombol salin tautan). Ikon unduh langsung mengunduh **sertifikat PDF** A4 lanskap (`pelatihan_pdf.php`) yang memuat QR vektor, nomor sertifikat (kosong = dibuat otomatis `TRN-tahun-id`), dan kotak pengesahan HSE Manager.
- **Verifikasi publik**: QR membuka `verify_pelatihan.php?t=KODE` tanpa login (kode acak 32 karakter). Hanya menampilkan nomor sertifikat, nama, NIK tersamar, judul pelatihan, tanggal, hasil, dan status. Nilai, penyelenggara, jabatan, dan departemen tidak ditampilkan. Catatan yang dihapus tidak lagi dianggap sah.
- **Latar sertifikat (khusus Admin)**: menu *Program Pelatihan* > ubah > *Warna Latar Sertifikat*, *Warna Teks Sertifikat* (Otomatis / Gelap / Terang), dan unggah *gambar latar*. Berlaku untuk semua sertifikat dengan judul pelatihan tersebut. Gambar dipotong ke rasio A4 lanskap, disimpan di `uploads/cert/` (tidak bisa diakses langsung), dan menggantikan warna.
- **Logo sertifikat (khusus Admin)**: menu *Program Pelatihan* > ubah > *Logo sertifikat*. Bawaannya sertifikat memakai logo dari menu *Branding & Logo* (gambar logo, atau inisial bila belum ada gambar). Unggah logo lain bila satu pelatihan perlu logo berbeda, lalu atur *Posisi Logo Sertifikat* (Tengah / Kiri / Kanan / Sembunyikan) dan *Ukuran Logo Sertifikat* (Kecil / Sedang / Besar). Centang *Hapus logo khusus* untuk kembali mengikuti Branding & Logo; perubahan di Branding & Logo otomatis ikut ke semua sertifikat yang tidak memakai logo khusus.
- **Wajib untuk produksi**: isi `APP_URL` di `.env` agar QR tidak berisi `localhost`.
- Kolom baru dibuat otomatis; bila user MySQL tanpa hak ALTER jalankan `migrate_pelatihan.sql`.

## Lapor Near Miss: GPS Otomatis & Google Maps
- Saat form **Lapangan (HP) > Lapor Near Miss** dibuka, GPS diambil otomatis (akurasi terbaik selama ±12 detik). Koordinat, akurasi (meter), dan sumber (`gps` / `manual`) tersimpan di kolom `latitude`, `longitude`, `geo_accuracy`, `geo_source` pada `incidents`, dan ikut terkirim lewat antrean offline (koordinat diambil saat melapor, bukan saat terkirim). Koordinat juga ditulis pada baris penutup uraian laporan.
- Peta Google tampil di form, di detail laporan insiden (`record_view.php`, termasuk tautan *Buka di Google Maps*), dan PDF laporan memuat koordinat beserta tautan Google Maps.
- **Tanpa kunci API**: peta tampil sebagai pratinjau (embed Google Maps), titik berasal dari GPS. **Dengan kunci**: isi `GMAPS_API_KEY` di `.env` (Google Maps JavaScript API) agar pelapor bisa menggeser pin / mengetuk peta untuk mengoreksi titik. Batasi kunci ke alamat situs Anda (HTTP referrer).
- **GPS di browser hanya berfungsi lewat HTTPS** (atau localhost). Pasang HTTPS di produksi dan isi `APP_URL`. Bila GPS gagal atau izin ditolak, laporan tetap bisa dikirim tanpa koordinat.
- Kolom koordinat dibuat otomatis saat laporan pertama dengan koordinat dikirim; bila user MySQL tanpa hak ALTER jalankan `migrate_lokasi.sql`.

## Temuan Audit → CAPA (ISO 9001 / 14001 / 45001 klausul 10.2)
- **Tautan**: form CAPA punya pilihan *Temuan Audit Terkait* (`capa.finding_id`). Satu temuan boleh punya banyak CAPA. CAPA yang tertaut ke temuan otomatis bersumber **Audit** (sumber lain ditolak). Kolom dibuat otomatis saat login, atau jalankan `migrate_temuan_capa.sql` bila user MySQL tanpa hak ALTER; sebelum itu fitur ini tersembunyi dan aplikasi tetap berjalan.
- **Buat CAPA dari temuan**: di daftar *Temuan Audit* klik ikon **+** — form CAPA terbuka dengan temuan, sumber, PIC, dan target terisi. Ikon **centang** berlencana angka membuka daftar CAPA temuan itu.
- **Penutupan temuan**: temuan **Major NC / Minor NC** hanya dapat ditandai *Selesai* bila punya minimal satu CAPA dan semua CAPA-nya *Selesai* (dicek saat status berubah; data lama tidak terpengaruh). Observasi / OFI tidak diwajibkan. Penutupan **tidak otomatis**: setelah CAPA selesai, aplikasi mengingatkan agar auditor memverifikasi efektivitas lalu menutup temuan sendiri; bila CAPA dibuka kembali padahal temuannya Selesai, muncul peringatan.
- **Jejak penelusuran**: temuan yang masih punya CAPA tidak dapat dihapus. Detail dan PDF CAPA menampilkan temuan, klasifikasi, klausul, audit, dan uraiannya.

## Pencarian
- Daftar tiap modul: cari beberapa kata sekaligus (semua harus cocok) di teks, angka, tanggal (boleh dd-mm-yyyy), dan label referensi (mis. nama departemen / karyawan), plus dropdown filter untuk kolom pilihan (mis. Status).
- **Pencarian global**: kotak di header (`cari.php`) mencari di semua modul yang boleh dibuka akun; data pengguna dan data medis (UU PDP) tidak ikut dicari.

## CSMS: Contractor Safety Management System
Papan **Kontraktor & Tamu > Papan CSMS** (`csms.php`) menampilkan 6 tahap tiap kontraktor, dihitung otomatis dari data modul:

| Tahap | Sumber data |
| --- | --- |
| 1 Risiko | *Tingkat Risiko Pekerjaan* kontraktor (menentukan dokumen wajib & masa berlaku prakualifikasi) |
| 2 Prakualifikasi | Prakualifikasi Kontraktor (skor tertimbang, grade, masa berlaku) |
| 3 Persiapan | Dokumen & sertifikat wajib, induksi, kartu QR, Gerbang |
| 4 Pelaksanaan | PTW / JSA / Insiden / Jam Kerja yang tertaut ke kontraktor + **Pelanggaran & Sanksi** |
| 5 Evaluasi | **Evaluasi Kinerja Kontraktor** (berkala tiap 6 bulan + akhir kontrak) |
| 6 Penutupan | **Penutupan Kontrak Kontraktor** |

- **Kolom Kontraktor** ada di PTW, JSA, Laporan Insiden, dan Jam Kerja (kosong = karyawan sendiri). Jam kerja kontraktor dicatat sebagai **baris terpisah** (pilih Kontraktor); jangan dimasukkan lagi ke baris tanpa kontraktor, karena total situs = jumlah semua baris. PTW baru ditolak untuk kontraktor yang ditangguhkan / Blacklist / berstatus Stop Work.
- **Pelanggaran & Sanksi**: poin Ringan 1, Sedang 3, Berat 6. Sanksi aktif (belum Ditutup dan belum lewat tanggal berakhir) berefek langsung: *Skorsing Kontraktor* = kontraktor Ditangguhkan (semua pekerja Tidak Boleh Masuk); *Skorsing Pekerja* = pekerja itu saja; *Stop Work* = PTW baru ditolak; *Blacklist Kontraktor* = Status Kerja Sama menjadi Blacklist. Pelanggaran Berat minimal Surat Peringatan. Status akses dihitung ulang tiap hari, sehingga skorsing berbatas waktu berakhir sendiri.
- **Evaluasi Kinerja**: jam kerja, insiden, LTIFR, TRIR, dan pelanggaran diambil otomatis dari periode. Skor Insiden (30%) = 100 - 40 x LTI - 15 x cedera tercatat lain - 10 x kejadian signifikan (nyaris celaka & P3K tidak mengurangi, agar pelaporan tidak dihukum); korban jiwa = 0. Skor Disiplin (25%) = 100 - 5 x poin pelanggaran. Evaluator mengisi tiga skor lain (PTW / prosedur 20%, kompetensi & dokumen 15%, tindak lanjut 10%). Grade A >= 85, B 75-84, C 60-74, D < 60 (korban jiwa = D); C / D wajib berisi rekomendasi. **Evaluasi Final bergrade D menurunkan hasil prakualifikasi berikutnya dari Lulus menjadi Bersyarat (12 bulan).** Evaluasi yang terlambat (> 6 bulan, kontrak berjalan > 3 bulan, atau akhir kontrak belum Final) muncul di pengingat dan Papan CSMS.
- **Penutupan Kontrak** dapat Ditutup bila: ada evaluasi *Akhir Kontrak* Final, ringkasan HSE dan pelajaran terisi, lima daftar periksa Ya / Tidak Berlaku, tidak ada pelanggaran maupun PTW kontraktor yang masih terbuka. Saat Ditutup, kerja sama kontraktor menjadi **Nonaktif** dan pekerjanya otomatis Tidak Boleh Masuk. Yang sudah Ditutup terkunci (hanya Admin dapat mengubah).
- Tabel dan kolom dibuat otomatis saat login, atau jalankan `migrate_csms.sql` (setelah `migrate_kontraktor.sql`) bila user MySQL tanpa hak CREATE / ALTER; sebelum itu kolom Kontraktor disembunyikan dan aplikasi tetap berjalan.


## Impor Karyawan & Pekerja Kontraktor dari Excel

- Tombol **Impor Excel** muncul di daftar **Karyawan** dan **Pekerja Kontraktor** (Admin, HSE Manager, Supervisor). Alamat langsung: `import.php?m=employees` dan `import.php?m=contractor_workers`.
- Alur: **Unduh Templat Excel** → isi lembar *Data* → unggah → **Pratinjau** (tiap baris bertanda Baru / Perbarui / Lewati / Error; belum ada yang tersimpan) → **Impor**. Berkas `.xlsx` atau `.csv`, maksimal 2.000 baris / 5 MB per berkas.
- Templat dibuat otomatis dari data aplikasi: dropdown Departemen / Kontraktor / Status / Metode Induksi, lembar *Petunjuk*, dan lembar *Referensi*. Kolom NIK, No. Identitas, dan No. HP berformat Teks agar angka 0 di depan dan nomor panjang tidak rusak.
- **Karyawan**: kolom NIK*, Nama Lengkap*, Departemen (nama / kode), Jabatan, No. HP, Tanggal Masuk, Status. Data yang sudah ada dikenali dari **NIK**.
- **Pekerja Kontraktor**: kolom Kontraktor* (nama / kode, harus sudah terdaftar, bukan Blacklist), Nama Pekerja*, No. Identitas, Jabatan / Keahlian, No. HP, Status, Tanggal Induksi, Induksi Berlaku Sampai, Nilai Induksi, Metode Induksi. Dikenali dari **No. Identitas** pada kontraktor yang sama (bila kosong, dari nama).
- Saat data sudah ada, pilih **Lewati** atau **Perbarui** (sel kosong tidak menimpa data lama).
- Aturan sama dengan formulir manual: validasi modul (`kont_validate`), kode otomatis (PKJ-…), masa berlaku induksi otomatis, token QR kartu pekerja / Kartu ID karyawan, status induksi / sertifikat / masuk dihitung ulang, akun tertaut karyawan ikut disinkronkan. Setiap baris tercatat di **Jejak Audit** (aksi *Impor Excel* untuk ringkasan).
- Server butuh ekstensi PHP `zip` untuk `.xlsx`; bila belum aktif, hanya CSV yang dapat diunggah.
- File baru: `import.php`, `includes/import_data.php`, `includes/xlsx_io.php`. Diubah: `module.php` (tombol), `includes/audit.php` (label aksi), `includes/bootstrap.php` (ikon upload). Tidak ada perubahan database.

## Dashboard Terpadu (Mutu · Lingkungan · K3 · Tata Kelola)

- Menu **Overview > Dashboard Terpadu** (`dashboard_terpadu.php`); tombol pintasan juga ada di Dashboard operasional. Tidak ada tabel baru.
- Empat kartu status (ISO 9001 Mutu, ISO 14001 Lingkungan, ISO 45001 K3, Tata Kelola & Kepatuhan), masing-masing berisi indikator yang dibaca dari fungsi statistik modul yang sudah ada (`mutu_stats`, `lb3_stats`, `kim_stats`, `izn_stats`, `pjk_stats`, `p2k3_dash`, `rg_stats`, `moc_stats`, `kont_stats`, `csms_stats`, `pdp_stats`, `sasaran_dash`, `doc_stats`) ditambah query langsung (insiden, TRIR, CAPA, temuan, pelatihan, APD).
- Warna: **merah** bila ada item terlambat / kedaluwarsa / tidak layak, **kuning** bila ada item terbuka atau segera jatuh tempo, hijau bila terkendali, abu-abu untuk angka informasi. Status kartu = warna terburuk indikatornya. Kepatuhan pelatihan: merah < 80%, kuning < 95% (ubah di `dashboard_terpadu.php` bila kebijakan berbeda).
- Setiap indikator hanya tampil bila modulnya aktif **dan** menu terkait boleh dibuka akun itu (`menu_can`), sehingga tautannya tidak berujung "Akses ditolak". Data kesehatan (paparan kerja) hanya masuk bila menu `exposure` diberikan.
- Juga menampilkan daftar prioritas (`reminders()`), batang kepatuhan terukur, dan tren 6 bulan (insiden & LTI, NCR & keluhan, limbah B3). Tombol Cetak tersedia.
- Akses: Admin & HSE Manager (semua menu) dan Supervisor (grup Overview) otomatis. Peran viewer / foreman: berikan lewat Pengaturan > Akses Menu User bila perlu.
- File baru: `dashboard_terpadu.php`. Diubah: `includes/modules.json` (entri menu), `index.php` (tombol).

## Notifikasi Pengingat (email + WhatsApp) & Ringkasan Manajemen

- **Cron baru `cron_notifikasi.php`** (jadwalkan sekali sehari, mis. `15 7 * * * php /path/ke/qhses/cron_notifikasi.php >> /var/log/qhses-notif.log 2>&1`, di samping `cron_pengingat.php`). Uji tanpa mengirim: `php cron_notifikasi.php --dry-run`.
- **Jenis yang diingatkan** (izin perusahaan & evaluasi hukum tetap oleh `cron_pengingat.php`): CAPA, NCR, keluhan pelanggan (tanggapan pertama), temuan audit, kalibrasi alat ukur, tindak lanjut tinjauan manajemen / P2K3 / MOC, uji berkala PJK3, SIO operator, sertifikasi karyawan, sertifikat pekerja kontraktor, dokumen kontraktor, inspeksi aset. Atur subset lewat `NOTIF_RULES`.
- **Ambang**: item bertanggal jatuh tempo diingatkan pada H-3 / H-1 / hari-H (tindak lanjut), atau H-30 … hari-H (kalibrasi, SIO, sertifikat); bila lewat tempo, **satu pengingat per minggu** sampai `NOTIF_MAX_OVERDUE_WEEKS` (bawaan 8). Dicatat di `reminder_log` (per item + ambang + tanggal jatuh tempo): cron yang terlewat beberapa hari tetap mengirim yang tertinggal dan **tidak pernah dobel**.
- **Penerima**: penanggung jawab (PIC) item: email dari akun yang tertaut ke karyawan, No. HP dari data karyawan. Untuk sertifikat / dokumen kontraktor penerimanya sponsor internal kontraktor. PIC tanpa kontak memakai `REMINDER_EMAIL` / `REMINDER_WA`; bila itu pun kosong, item tidak dicatat dan dicoba lagi besok.
- **Ringkasan manajemen**: tiap hari kerja Admin & HSE Manager menerima jumlah item terlambat per jenis, jumlah yang jatuh tempo ≤ 7 hari, dan 10 item paling lama terlambat beserta PIC-nya (eskalasi). Atur lewat `NOTIF_DIGEST`, `NOTIF_DIGEST_ROLES`, `NOTIF_DIGEST_DAYS`.
- **Menu Pengaturan > Notifikasi Pengingat** (Admin & HSE Manager): status email / WhatsApp / APP_URL, **kapan cron terakhir berjalan** (peringatan bila > 36 jam), cakupan penerima per jenis, pratinjau pengingat berikutnya, pesan uji (email ke akun sendiri; WA hanya ke nomor sendiri / `REMINDER_WA`), dan 30 pengiriman terakhir. Halaman ini tidak mengirim pengingat sungguhan.
- Butuh `MAIL_FROM` + mail() server untuk email, dan `WA_TOKEN` + ekstensi `curl` untuk WhatsApp (gateway pihak ketiga). Tidak ada tabel baru selain `reminder_log` yang sudah dipakai `cron_pengingat.php`.
- File baru: `includes/notifikasi.php`, `cron_notifikasi.php`, `notifikasi.php`. Diubah: `includes/modules.json` (menu), `.env.example`.

## Impor Excel diperluas (7 modul) & Ekspor Excel di setiap daftar

- **Impor** kini tersedia di daftar **Karyawan, Pekerja Kontraktor, Kontraktor, Sertifikat Pekerja Kontraktor, Aset (Alat Keselamatan), Bahan Kimia, dan Catatan Pelatihan** (tombol *Impor Excel*; `import.php?m=<modul>`). Alurnya sama: unduh templat → isi → pratinjau (Baru / Perbarui / Lewati / Error) → impor.
- **Satu mesin** (`includes/import_data.php`): tiap modul hanya mendeklarasikan kolom, kunci pengenal data lama, dan aturan lintas kolom. Validasi & hook sama dengan formulir manual (validator Kontraktor / Bahan Kimia, nilai bawaan, kode otomatis KTR- / PKJ- / BK-, token QR kartu & sertifikat, status turunan, Jejak Audit per baris).
- **Kunci pengenal data lama**: Karyawan = NIK · Pekerja = No. Identitas (atau nama) per kontraktor · Kontraktor = nama · Sertifikat Pekerja = pekerja + jenis + no. sertifikat (atau tanggal berakhir) · Aset = Kode Aset · Bahan Kimia = nama + No. CAS · Catatan Pelatihan = karyawan + pelatihan + tanggal.
- **Urutan impor yang disarankan**: Departemen → Karyawan → Kontraktor → Pekerja Kontraktor → Sertifikat Pekerja; Pemasok → Bahan Kimia; Pelatihan → Catatan Pelatihan. Rujukan (departemen, karyawan, kontraktor, pemasok, pelatihan, pekerja) harus sudah ada; yang tidak ditemukan ditandai Error pada pratinjau.
- Templat memuat dropdown dari data aplikasi (rujukan hanya peringatan bila nilai lain diketik; pilihan tetap menolak nilai di luar daftar) dan lembar *Referensi*. Dropdown memakai rentang sel sehingga daftar panjang (mis. kelas kompatibilitas bahan kimia) tidak terpotong batas 255 karakter Excel.
- **Ekspor Excel**: tombol *Ekspor Excel* di setiap daftar modul (`ekspor.php?m=<modul>`), memakai pencarian & filter yang sedang aktif, tanpa pagination (maks. 20.000 baris; lebih dari itu diminta mempersempit filter). Angka diekspor sebagai angka, tanggal sebagai tanggal Excel (format yyyy-mm-dd), rujukan sebagai "NIK - Nama" / "KODE · Nama". Lembar *Info* mencatat siapa, kapan, dan filternya. Berkas ditulis bertahap ke berkas sementara, jadi aman untuk daftar besar.
- **Hak akses ekspor**: peran yang boleh menulis (Admin, HSE Manager, Supervisor). Viewer hanya bila `EXPORT_ALLOW_VIEWER=1` di `.env`. Tidak tersedia untuk data medis (MCU, penyakit akibat kerja) dan akun pengguna. Setiap ekspor tercatat di Jejak Audit (aksi *export*) beserta jumlah baris dan filternya.
- **Putaran data**: berkas hasil Ekspor Karyawan, Kontraktor, Pekerja Kontraktor, Aset, Bahan Kimia, dan Catatan Pelatihan dapat diedit lalu diimpor kembali dengan mode *Perbarui* (kolom turunan diabaikan). Ekspor Sertifikat Pekerja tidak memuat kolom Kontraktor, jadi untuk memperbaruinya gunakan templat impor.
- File baru: `ekspor.php`, `includes/ekspor.php`. Diubah: `includes/import_data.php` (ditulis ulang menjadi generik), `includes/xlsx_io.php` (angka, tanggal, filter, penulisan bertahap), `import.php`, `module.php` (tombol), `.env.example`.


## Login SSO (Google Workspace / Microsoft Entra ID / Active Directory) dan Gerbang HP offline

### SSO (OpenID Connect)
Satu sumber data: akun dipasangkan ke **Master > Karyawan lewat kolom Email** (kolom baru *Email Kantor*; bisa diisi lewat Impor Excel). Login pertama dengan email yang cocok membuat/menautkan akun otomatis; karyawan Nonaktif otomatis tidak bisa masuk. Peran **tidak** diambil dari penyedia identitas: akun baru berperan `SSO_DEFAULT_ROLE` (viewer, tidak pernah admin), naikkan di Pengguna & Akses.

1. Daftarkan aplikasi di penyedia identitas dengan alamat pengalihan `APP_URL/sso_callback.php` (APP_URL wajib HTTPS).
   - **Google Workspace**: Google Cloud Console > APIs & Services > Credentials > OAuth client ID (Web). Isi `SSO_PROVIDER=google`, `SSO_GOOGLE_HD=domain.co.id`.
   - **Microsoft / Active Directory**: Entra ID > App registrations > New (Web) > buat Client secret. Isi `SSO_PROVIDER=microsoft`, `SSO_TENANT=<Directory (tenant) ID>`. AD lokal dipakai lewat sinkronisasi Entra Connect (atau AD FS dengan `SSO_PROVIDER=oidc`).
   - Lainnya (Keycloak, Okta): `SSO_PROVIDER=oidc`, `SSO_ISSUER=https://...`.
2. Isi `SSO_*` di `.env` (lihat `.env.example`), `SSO_ENABLED=1`.
3. Pastikan Email semua karyawan terisi. Cek di **Pengaturan > Single Sign-On** (uji koneksi, cakupan email, email ganda, tautan akun).
4. Setelah semua lancar, opsional `SSO_ENFORCE=1` (hanya admin yang boleh password: jalur darurat di `login.php?local=1`).

Catatan: akun hasil SSO belum punya password aplikasi. Password itu hanya dipakai untuk **konfirmasi tanda tangan digital**; buat di menu *Ganti Password*. Dengan `SSO_TRUST_IDP_MFA=1` (bawaan) admin SSO tidak dipaksa 2FA aplikasi, jadi wajibkan MFA di penyedia identitas. Keluar dari aplikasi tidak mengeluarkan sesi di penyedia identitas (single logout belum ada).

### Gerbang HP (`gate_hp.php`), bisa offline
- Satpam membuka **Gerbang & Tamu** di HP (pasang sebagai aplikasi). Pindai QR: bila online, keputusan diambil langsung dari server; bila offline, dari **daftar offline** di HP (diunduh otomatis, tombol *Perbarui*). Check-in / check-out masuk antrean dan **dikirim otomatis saat sinyal kembali** (selama aplikasi terbuka).
- Tab *Di lokasi* = daftar hadir darurat yang tetap jalan offline. Tab *Antrean* = catatan yang belum terkirim.
- Aturan: waktu catatan = waktu scan (dikoreksi selisih jam HP-server); UUID per catatan mencegah ganda; catatan hanya diterima dari akun yang sama; bila sudah ada catatan lebih baru (mis. satpam lain), catatan masuk riwayat tanpa mengubah status; check-in yang ternyata sudah tidak sah saat sinkron tetap dicatat (orang sudah masuk) dan ditandai "PERIKSA" di Jejak Audit.
- Keamanan data di HP: token QR tidak disimpan (hanya hash), tanpa No. HP/ID, daftar lebih tua dari `GATE_OFFLINE_MAX_HOURS` menolak check-in offline (check-out tetap boleh), dihapus setelah `GATE_OFFLINE_PURGE_HOURS` dan saat keluar akun. Pakai kunci layar HP.
- Batasan: pemindai kamera bawaan hanya di Chrome/Edge/Samsung (Android); iOS pakai pencarian manual. Pengiriman otomatis hanya saat aplikasi terbuka (tanpa background sync).
- Migrasi: otomatis, atau `migrate_sso.sql` dan `migrate_gerbang_offline.sql` bila user MySQL tanpa hak ALTER.

### Delegasi tanda tangan PTW tahap HSE kepada HSE Officer
Admin dan HSE Manager dapat mencentang HSE Officer di **Pengaturan > Akses TTD PTW HSE Officer** agar ikut boleh menandatangani **tahap 3 (HSE / Verifikator HSE)** pada PTW. Syarat: karyawan aktif, departemen HSE & Kualitas, jabatan "HSE Officer" (`PTW_HSE_DELEGATE_POSITIONS`), punya akun. Hak dicek langsung ke database pada setiap tanda tangan: dicabut / jabatan berubah / nonaktif = langsung tidak berlaku. Aturan lain tetap: konfirmasi password + 2FA, pemisahan tugas, syarat Gas Testing Ruang Terbatas. Tanda tangan hasil delegasi tercatat dengan peran `hse_officer (delegasi)` dan dasar haknya di Jejak Audit. HSE Officer tidak bisa memberi delegasi ke siapa pun. Tahap Pengaju, Supervisor, dan Penyetuju tidak berubah. Migrasi otomatis, atau `migrate_ptw_hse_sign.sql`.


## Tampilan terang / gelap

- Tombol bulan/matahari ada di bilah atas (desktop), bilah atas HP (`m.php` dan halaman mobile), dan pojok kanan atas halaman masuk. Pilihan disimpan **per perangkat** (localStorage `qhses-theme`), jadi tablet di ruang lantai produksi mengingat pilihannya sendiri.
- Belum pernah memilih: mengikuti pengaturan perangkat. Untuk tampilan awal tetap, isi `THEME_DEFAULT=dark` atau `THEME_DEFAULT=light` di `.env` (bawaan `auto`).
- Cetak dan PDF selalu terang. Halaman cetak khusus (kartu pekerja, poster tamu, QR aset) tidak ikut tema.
- File baru: `includes/theme.php`, `assets/theme.css`. Diubah: `includes/layout.php`, `includes/mobile.php`, `includes/auth_layout.php`, `includes/kontraktor.php`, `includes/bootstrap.php` (ikon bulan), `login.php`, `verify_*.php`, `sw.js` (cache v9).
- Menambah warna baru di `style.css` / `mobile.css`: tambahkan padanan gelapnya di `assets/theme.css` (blok `html[data-theme="dark"]`), atau pakai variabel (`--card`, `--ink`, `--line`, `--teal-t`).

## Keamanan server (wajib dibaca sebelum produksi)

### 1. PHP harus versi yang sudah ditambal (PHP2Shell, 21 Okt 2026)
Dua celah kritis RCE di runtime PHP (CVE-2026-109618 dan CVE-2026-109619) ditambal di **PHP 8.5.12, 8.4.27, 8.3.36, dan 8.2.35**. Celahnya ada di PHP, bukan di kode aplikasi, jadi memperbarui QHSES saja tidak cukup.
- Periksa versi: `php -v` (atau `phpinfo()` di hosting). Naikkan ke versi di atas, atau minta penyedia hosting memastikannya.
- **Restart Apache / PHP-FPM** setelah upgrade; proses lama tetap memakai PHP lama.
- Bila server sempat terbuka ke internet pada versi lama sejak 17 Okt 2026: periksa berkas `.php` yang baru / berubah di folder web dan `uploads/`, lalu ganti rahasia di `.env` (`DB_PASS`, `SSO_CLIENT_SECRET`, `WA_TOKEN`). **Hati-hati dengan `APP_KEY`**: kunci ini dipakai untuk segel HMAC dan rantai hash Jejak Audit; mengganti akan membuat verifikasi segel / rantai lama gagal. Putuskan dulu dan catat tanggal penggantian.
- PHP 8.2 berakhir dukungan 31 Des 2026.

### 2. Perlindungan berkas
- **Apache**: `.htaccess` di root dan `includes/` sudah disertakan (blokir `.env`, `*.sql`, `*.md`, `cron_*.php`, folder `includes/`). Pastikan `AllowOverride` aktif.
- **Nginx / IIS** mengabaikan `.htaccess`. Pasang aturan di `deploy/nginx-qhses.conf.example` (atau padanan IIS) dan uji: `https://domain/database.sql`, `/README.md`, `/includes/bootstrap.php`, `/uploads/` harus 403/404.
- Idealnya letakkan `.env` dan folder cadangan di luar document root (sudah menjadi bawaan aplikasi).

### 3. Header keamanan HTTP
Dikirim otomatis oleh `includes/headers.php` (CSP, anti-iframe, nosniff, Referrer / Permissions Policy, HSTS di HTTPS). Atur lewat `SECURITY_CSP`, `SECURITY_HSTS`, `SECURITY_HSTS_SUBDOMAINS` di `.env`. Setelah deploy, buka beberapa halaman (login, dashboard, Lapor Near Miss dengan peta, scan QR) dengan konsol browser terbuka; bila ada fitur yang terblokir CSP, set `SECURITY_CSP=report` sementara lalu sesuaikan daftar sumber di `sec_csp_policy()`.

### 4. Impor Excel
Pembacaan `.xlsx` dibatasi: maksimal 40 MB per komponen dan 120 MB total setelah dibuka, 2000 komponen, dan berkas yang memuat DTD / entitas XML ditolak (cegah zip bomb dan XXE). Batas ada di `includes/xlsx_io.php` (`XLSX_MAX_*`).


## Hazard Observation (5W) + akses portal kontraktor
Menu **Inspeksi & Kepatuhan > Hazard Observation** (`hazard.php`; logika di `includes/hazard.php`; kunci menu `hazard`, bawaan Admin, HSE Manager, dan Supervisor, bisa diberikan ke akun lain lewat Akses Menu User).
- **Metode 5W**: What (temuan), Who (terlibat / terpapar), Where (lokasi), When (tanggal & jam, tidak boleh di masa depan), Why (mengapa berbahaya / penyebab). Semua wajib diisi.
- **Foto Before / After** diambil langsung dari kamera HP (`<input type="file" capture="environment">`), lalu diproses server (EXIF dibuang, dijadikan JPEG, diperkecil) dan disimpan di `uploads/hazard/` (dilindungi `.htaccess`; hanya terbuka lewat `hazard_foto.php` untuk akun internal atau portal untuk kontraktor yang sama).
- **Status**: Open (awal) atau Close. Hanya **Pekerja Kontraktor berjabatan Safety dari kontraktor yang bertanggung jawab** yang dapat Close, wajib foto After + catatan tindakan perbaikan. HSE tidak dapat menutup atas nama kontraktor.
- **Pembuat temuan**: HSE Officer (karyawan HSE & Kualitas berjabatan HSE Officer), HSE Manager, atau Admin lewat `hazard.php` (wajib memilih kontraktor penutup); serta Safety kontraktor lewat portal `hazard_kontraktor.php?t=<tautan pribadi>` (kontraktornya otomatis kontraktor sendiri).
- **Login**: memakai portal Pekerja Kontraktor yang sudah ada (tautan pribadi + PIN 6 digit dari *Pengaturan > Pengaturan PTW Tipe 2 > Akses Portal Kontraktor*). Satu PIN berlaku untuk Hazard Observation (Safety) dan pengajuan PTW (pemohon).
- **Pengajuan PTW kontraktor**: hanya Pekerja Kontraktor berjabatan minimal supervisor, manajer, direktur, vice president, superintendent, atau assistant manager yang mendapat peran Pemohon (daftar kata jabatan dapat diubah lewat `PTW2_REQUESTER_POSITIONS` di `.env`).
- **Notifikasi** WhatsApp / email (best-effort): Safety kontraktor dikabari saat ada temuan Open; HSE Officer pembuat dikabari saat temuan di-Close. Matikan dengan `HAZARD_NOTIFY=0`.
- **Database**: tabel `hazard_obs` dibuat otomatis; bila user MySQL tanpa hak CREATE, jalankan `migrate_hazard.sql`. Folder `uploads/hazard` harus dapat ditulis web server.

## Data Demo (akun tiap peran, kontraktor, auditor & surveyor eksternal)
`seed_demo.sql` mengisi akun demo untuk setiap peran (admin, HSE Manager, HSE Officer, supervisor, Project Manager, foreman, viewer), 3 kontraktor beserta pekerja / PIN portal / PTW Tipe 2 / Hazard Observation, serta akun **Auditor Eksternal** dan **Surveyor Eksternal** (peran viewer, hanya baca, menu diatur lewat Akses Menu User). Cara pakai: login sekali agar tabel modul terbentuk, lalu impor `seed_demo.sql` di phpMyAdmin (aman diulang). Daftar akun, password, PIN, dan alur demo ada di `DEMO_AKUN.md`. Hapus semua data demo dengan `seed_demo_hapus.sql`. **Jangan dipakai di produksi** (password demo diketahui umum).

## Pembaruan: foto di Verifikasi Akses & pop-up tanda tangan PTW

- **Foto pekerja di Verifikasi Akses** (`verify_akses.php`): memindai QR kartu pekerja kontraktor kini selalu menampilkan foto pekerja (dengan petunjuk "Cocokkan wajah"), baik dipindai lewat kamera bawaan HP (belum login) maupun lewat Gerbang. Gambar dilayani lewat `verify_akses.php?t=TOKEN&img=1` (hanya untuk token QR yang sah). Nama pemindai yang belum login tetap disamarkan, tanpa nomor identitas / HP. Set `KONT_FOTO_PUBLIK=0` di `.env` untuk mengembalikan aturan lama (foto hanya untuk petugas login).
- **Pop-up tanda tangan PTW** (`includes/ptw_popup.php`): saat HSE Officer atau Ship Repair Manager / Project Superintendent membuka aplikasi dan ada PTW yang sedang menunggu tanda tangannya (PTW Kontraktor Tipe 2 per mandat site, dan PTW Standar di kotak masuk Persetujuan), muncul pop-up berisi daftar PTW dan tombol *Tandatangani sekarang*. Tombol *Nanti* menyembunyikannya sampai login berikutnya atau ada PTW baru. Tampil di versi desktop dan beranda HP (`m.php`). Matikan dengan `PTW_POPUP=0`. Halaman PTW Kontraktor yang dibuka dari pop-up dapat diakses walau menu PTW Kontraktor tidak ada di Akses Menu User akun tersebut.

## Durasi Pekerja di Site (> 8 jam & > 24 jam)
Kode: `includes/overstay.php`, `overstay_action.php`, `cron_overstay.php`. Berlaku untuk **pekerja kontraktor** (tamu tidak ikut).
- **> 8 jam sejak check-in** (`OVERSTAY_HOURS`): pop-up notifikasi muncul di semua halaman bagi **Safety Officer** (peran hse_manager / karyawan departemen HSE / jabatan memuat "safety"), **Foreman**, **Supervisor**, dan **Penjaga Gerbang** (jabatan satpam / security / petugas gerbang, atau akun yang diberi menu Gerbang). Salah satu dari mereka wajib mengisi **ada pekerjaan overtime atau tidak** (bila Ya, uraian wajib). Cukup satu orang; setelah diisi pop-up hilang untuk semua dan keterangan tampil di Gerbang & Daftar Hadir. Tombol "Nanti" menunda 15 menit. Pengingat juga muncul di dashboard dan tercatat di Jejak Audit.
- **> 24 jam** (`OVERSTAY_CRITICAL_HOURS`): halaman **Verifikasi Akses** (`verify_akses.php`) dan **Gerbang HP** menampilkan pop-up berisi durasi yang melebihi batas serta total waktu di site sejak check-in. Check-in / check-out otomatis ditahan sampai petugas membaca pop-up; pop-up 8 jam tidak bisa ditunda untuk pekerja yang sudah > 24 jam.
- **Email / WhatsApp**: jadwalkan `cron_overstay.php` tiap 15-30 menit (`php cron_overstay.php --dry-run` untuk uji). Sekali per pekerja per check-in per tahap.
- Tabel `overstay_notes` dibuat otomatis; atau jalankan `migrate_overstay.sql`. Pengaturan di `.env.example` (`OVERSTAY*`).
