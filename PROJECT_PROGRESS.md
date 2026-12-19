# PROJECT_PROGRESS — KasKita

| Phase | Status |
|---|---|
| 0 — Requirements Analysis | Selesai dianalisis |
| 1 — System Design | Direview dan direvisi; persetujuan pengguna masih diperlukan |
| 2 — Project Setup | Terverifikasi oleh pengguna: 7 test lulus (23 assertions); MySQL dan saldo demo sesuai. |
| 3 — Authentication & RBAC | Terverifikasi oleh pengguna: seluruh alur diuji berhasil setelah koreksi Blade baris 14. Jumlah test terbaru belum ditunjukkan. |
| 4 — Manajemen Data Anggota | Pengguna melaporkan semua skenario berhasil. |
| 5 — Tagihan Iuran dan Iuran Saya | Pengguna melaporkan selesai dan meminta fase berikutnya. |
| 6 — Pembayaran Iuran | Pengguna melaporkan semua berhasil, meminta fase berikutnya. |
| 7 — Pengeluaran Kas & Bukti Nota | Pengguna melaporkan upload nota berhasil setelah memperbaiki konfigurasi PHP; hasil suite test belum ditunjukkan. |
| 8 — Integrasi Dashboard | Pengguna meminta lanjut ke fase berikutnya; hasil suite belum ditunjukkan. |
| 9 — Laporan Keuangan & Ekspor | Pengguna melaporkan selesai dan meminta fase berikutnya; hasil suite belum ditampilkan. |
| 10 — Responsive UI & Design Polish | Pengguna melaporkan seluruh pengujian berhasil; hasil angka suite belum dikirim. |
| 11 — Final Testing & Documentation | Dokumentasi final tersedia; menunggu bukti suite final, UAT, review Git, dan serah terima pengguna. |

## Lingkungan dan pembagian

Windows + Laravel Herd, PHP 8.5 (dikonfirmasi), Composer, Laravel CLI, MySQL, Node.js, npm, Git dilaporkan terinstal. Target Laravel 13. Repository mulai dari nol. Pengguna adalah Anggota 1, pemilik foundation, autentikasi, anggota, pengeluaran, dan dashboard. Pengujian runtime dilakukan di laptop.

## Revisi Phase 1

- Koreksi K8: kode referensi otomatis immutable.
- Koreksi K16: kuitansi modal tanpa unduh PDF terpisah.
- Seeder dua periode konsisten dengan tanggal jatuh tempo.
- Lock kas bersama, audit snapshot, kebijakan nota historis, middleware aktif, dan rencana acceptance test.
- Board 01 dan 07 tersedia; navigasi mobile ditentukan berdasarkan master prompt.
- 8 design board disertakan di folder docs/ui untuk referensi.

## Paket Phase 2

Migration tabel domain, enum, model, service perhitungan kas, audit logger dasar, seeder demo opsional, layout dan komponen Blade awal, halaman setup-check lokal, tes fondasi, konfigurasi Vite/Tailwind serta script setup skeleton resmi Laravel.

Fondasi dan migration sudah diverifikasi oleh pengguna melalui screenshot test dan halaman setup-check. Belum ada CRUD, laporan, atau kontrol transaksi tulis; jangan gunakan sebagai sistem keuangan produksi.

## Paket Phase 3

- Login session Laravel dengan validasi, pembatasan percobaan (5 kegagalan per akun/IP per menit, 30 per IP per menit), regenerasi sesi, pesan generik, logout via POST dengan CSRF.
- Role middleware Bendahara/Anggota dan validasi anggota aktif pada setiap akses privat; anggota nonaktif atau tanpa record anggota tidak dapat masuk. Tidak ada registrasi publik.
- Landing resmi dengan CTA login, halaman login sesuai pola design, dan shell dashboard desktop/mobile sesuai design board; dashboard awal read-only memakai CashService dan data real. Menu modul berikutnya belum aktif.
- 11 test tambahan AuthenticationTest; pengguna melaporkan semua pengujian berhasil setelah perbaikan Blade. Migration, seeder, file .env dan data MySQL tidak diubah.
- Perhitungan final dashboard, CRUD dan akses nota/kuitansi akan dituntaskan pada fase terkait. Phase 1 tetap mencatat keputusan revisi untuk review; lanjutnya Phase 2/3 mengikuti arahan pengguna.

## Paket Phase 4

- Daftar anggota dari MySQL dengan ringkasan aktif/nonaktif, pencarian nama/email, filter status, paginasi 5 per halaman, halaman desktop dan card mobile.
- Modal tambah, detail, edit, ubah status, konfirmasi hapus. Tambah membuat User + Member aktif, password awal di-hash; edit hanya nama, telepon dan email (password tidak diubah).
- Mutasi dilindungi server-side RBAC, FormRequest, transaksi DB, lock kas bersama, dan audit snapshot tanpa password. Anggota dengan tagihan aktif/historis tidak dapat dihapus. Nonaktif memblokir login dan akses privat berikutnya, riwayat tetap ada.
- Untuk implementasi Phase 5: billing service harus mengambil CashService::acquireMutationLock() sebelum membaca daftar anggota aktif, dan snapshot audit periode (termasuk hapus) wajib menyimpan member_ids berupa array ID integer agar pemeriksaan riwayat tetap berlaku setelah periode dihapus.
- 12 test MemberManagementTest; pengguna melaporkan semua pengujian berhasil (jumlah output terbaru belum diperlihatkan). Tidak ada migration baru atau perubahan .env.
- Selesaikan verifikasi Phase 4 sebelum Phase 5 — Tagihan Iuran. Tidak ada reset database atau seed ulang.

## Paket Phase 5

- Penerbitan tagihan bulanan untuk anggota aktif saat penerbitan, bulan-tahun unik; tidak mengisi tagihan lampau bagi anggota baru. Kebijakan implementasi: hanya bulan berjalan/mendatang untuk periode baru, jatuh tempo tidak boleh sebelum awal periode atau hari ini pada penerbitan; edit jatuh tempo historis boleh selama tidak sebelum awal periodenya. Nominal integer Rp1–Rp1.000.000.000.
- Filter bulan/tahun/nama/status, pagination, ringkasan periode, detail tagihan, edit periode (nominal hanya jika belum pernah dibayar, jatuh tempo tetap dapat diubah), hapus hanya tanpa riwayat pembayaran. Mutasi transaksi dan lock yang sama dengan MemberService.
- Snapshot billing_period menyimpan member_ids integer, termasuk delete; MemberService dapat mempertahankan riwayat anggota setelah periode dihapus.
- Iuran Saya read-only untuk anggota pemilik tagihan, filter tahun dan status, total terbayar berdasarkan tahun periode, bukan tanggal transaksi (laporan tetap berdasarkan tanggal transaksi).
- Kontrak Phase 6: semua audit payment (created/updated/deleted) wajib menyimpan billing_period_id, bill_id, member_id, reference_code. CashService lock harus diambil sebelum mutasi tagihan/pembayaran. BillingService::hasEverPayment mengecek audit agar nominal dan hapus periode tetap terkunci setelah pembayaran dikoreksi/dihapus.
- 13 test tambahan BillingManagementTest; target total 43. Pengguna melaporkan selesai; output test belum ditunjukkan. Tidak ada migration, dependency baru atau perubahan .env. Catat Bayar diaktifkan oleh patch Phase 6.

## Paket Phase 6

- Bendahara mencatat pembayaran penuh dari tagihan belum lunas, termasuk tagihan lama milik anggota nonaktif. Nominal otomatis dari database, unique bill_id, transaksi dan lock kas bersama sebelum mutasi.
- Referensi REF-YYYYMMDD-INISIAL-NN otomatis, tidak dapat diubah, jumlah digit urutan bertambah bila melebihi 99; pemeriksaan referensi aktif dan audit historis.
- Koreksi hanya tanggal dan metode. Penghapusan memperhitungkan saldo saat ini agar tidak negatif, dan mengembalikan status tagihan berdasarkan jatuh tempo. Tanggal transaksi tidak boleh di masa depan atau sebelum 2000-01-01. Referensi tetap sama bila tanggal dikoreksi.
- Audit payment menyimpan billing_period_id, bill_id, member_id, nominal, tanggal, metode, reference_code dan recorded_by. BillingService melindungi periode yang pernah memiliki pembayaran, termasuk yang sudah dihapus.
- Riwayat anggota dengan filter tahun transaksi, metode, pencarian periode/referensi dan ringkasan; PaymentPolicy melindungi kuitansi sendiri atau Bendahara. Kuitansi modal, bukan PDF individual, menampilkan nama anggota dan pencatat.
- 14 test tambahan PaymentManagementTest; target total 57. Pengguna melaporkan berhasil; output test belum ditunjukkan. Tanpa migration, dependency, atau perubahan .env. Tidak ada pembayaran online/gateway atau cicilan.

## Paket Phase 7

- Bendahara mencatat, mengedit, mencari, memfilter, dan menghapus pengeluaran berdasarkan tanggal transaksi; seluruh perubahan memanggil lock kas dan transaksi DB yang sama dengan pembayaran. Saldo kumulatif tidak boleh negatif.
- Nota JPG/JPEG, PNG, atau PDF wajib saat tambah; ukuran maksimal 2 MiB. Validasi ekstensi, MIME/isi dan ukuran di server; simpan privat dengan nama acak. Nama penjual dan nomor invoice opsional. Tanggal tidak di masa depan. Nominal integer Rp1–Rp1.000.000.000.
- Edit boleh mempertahankan atau mengganti nota. Nota lama tetap disimpan untuk audit; file baru yang gagal digunakan dibersihkan jika tidak direferensikan. Delete mempertahankan arsip lama dan audit snapshot, bukan menghapus file fisik.
- Anggota aktif hanya baca daftar pengeluaran seluruh kelompok dan pratinjau nota aktual melalui route terautentikasi serta policy. Ringkasan bulanan berdasarkan tanggal transaksi, saldo kumulatif, kelengkapan nota berdasarkan file yang tersedia dan MIME sesuai. Tidak ada akses publik ke file privat.
- 12 test tambahan ExpenseManagementTest, target 69 test (hasil suite belum dikirim). Tidak ada migration, perubahan .env, seeding ulang, atau dependency baru.
- Batasan: validasi format bukan pemindaian antivirus; tidak ada UI untuk file historis; PDF dapat dibuka pada tab baru bila browser tidak merender iframe; tampilan belum diverifikasi pixel-perfect.

## Paket Phase 8

- Dashboard Bendahara mengikuti K5: saldo kumulatif saat ini, pemasukan/pengeluaran berdasarkan paid_at/spent_at pada periode terpilih, progres berdasarkan tagihan periode yang dipilih dengan status per hari ini. Total Tunggakan hanya yang lewat jatuh tempo; Belum Dibayar mencakup semua tagihan unpaid (seluruh periode). Nilai dinamis, bukan angka Figma.
- Tombol Catat Pembayaran dan Catat Pengeluaran menuju modal modul masing-masing. Ringkasan status menuju daftar terfilter; transaksi terbaru menuju kuitansi/nota; daftar lima tagihan tertua yang belum dibayar menuju detail. Badge sidebar menghitung jumlah tagihan belum dibayar untuk semua periode, bukan jumlah anggota unik.
- Dashboard Anggota tetap read-only: tagihan pribadi bulan ini, status pembayaran, tunggakan pribadi seluruh periode, tiga kuitansi terbaru milik akun sendiri dan tiga pengeluaran terbaru seluruh kelompok. Link kuitansi/nota tetap dilindungi middleware/policy yang telah ada. Nota yang hilang ditandai, bukan diklaim terlampir.
- Pembacaan ringkasan dalam satu transaksi DB; konsistensi snapshot mengandalkan isolation level database (default MySQL REPEATABLE READ); keberadaan file nota diperiksa saat baca. Tidak ada perubahan aturan mutasi kas, migration, seeder, dependency, .env atau php.ini.
- Navigasi desktop menampilkan badge tagihan Bendahara; mobile tetap empat shortcut, disesuaikan untuk halaman finansial; semua menu tersedia melalui hamburger kecuali laporan yang menyusul Phase 9.
- 10 test tambahan DashboardIntegrationTest; target total 79. Hasil runtime belum dikirim; integritas patch dan pemeriksaan statis dilakukan. Verifikasi desain final di Phase 10.
- Catatan lingkungan: kegagalan upload Phase 7 berasal dari PHP error 6 (folder sementara default C:/WINDOWS tidak writable). Pengguna berhasil setelah mengatur upload_tmp_dir ke folder privat di profil Herd. Jangan simpan path lokal tersebut di repo; konfigurasi masing-masing laptop berbeda. Kode dd debugging wajib dihapus.

## Paket Phase 9

- Laporan Bendahara bulanan (periode bulan/tahun) menggunakan ReportService dan CashService: saldo awal = kumulatif sebelum bulan, pemasukan/pengeluaran berdasarkan paid_at/spent_at, saldo akhir kumulatif sampai akhir bulan. Rincian dan ringkasan dibaca dalam transaksi dengan lock kas bersama, konsistensi diverifikasi secara aritmetis, lock dilepas sebelum proses ekspor. Seluruh transaksi dibaca, preview dipaginasi 10 per halaman, ekspor selalu lengkap.
- PDF asli memakai Dompdf, XLSX asli memakai PhpSpreadsheet; nominal Excel numerik dan kolom teks diatur sebagai string eksplisit guna mencegah formula injection. PDF berisi ringkasan, tabel, periode, pencatat laporan dan waktu pembuatan. File nota asli tidak dilampirkan ke laporan.
- Ekspor memerlukan dependency Composer dompdf/dompdf ~3.1.6 dan phpoffice/phpspreadsheet ~5.13.0 (versi aktual dipilih Composer); installer source tetap memeriksa versi file sebelum overwrite dan tidak mengubah .env/DB/migration. Composer update dependency dan lockfile terpisah, jangan gunakan --ignore-platform-reqs.
- Akses PDF, XLSX, preview Bendahara saja; file privat, response no-store. Folder sementara privat storage/app/private/report-tmp, file Excel sementara dibersihkan setelah dibaca. Tidak ada unduhan kuitansi individual.
- 10 test tambahan FinancialReportTest; target 89. Pengujian PHP/Laravel dan render PDF/Excel runtime belum dijalankan di sini. Report menggunakan memory untuk hasil bulanan; cocok untuk skala kelompok MVP, perlu optimisasi streaming/query untuk data sangat besar.
- Preview dan ekspor masing-masing membaca snapshot terkini, sehingga perubahan transaksi setelah membuka preview akan tercermin pada ekspor yang kemudian dilakukan. Ini bukan pengarsipan laporan immutable.
- Phase 9 mengaktifkan route bendahara.laporan.index/pdf/excel serta menu laporan. Desain PDF memakai font DejaVu Sans (bundled Dompdf) untuk kompatibilitas offline, bukan font web.

## Paket Phase 10

- Penyempurnaan komponen bersama berdasarkan board desain KasKita: kartu ringkasan, nominal responsif, navigasi desktop/mobile, header, landing page, form login, dialog dan tombol aksi. Konsistensi font Plus Jakarta Sans, Spline Sans Mono, dan warna hijau tetap dipertahankan.
- Menu mobile memiliki state aria-expanded; tutup saat memilih link, klik di luar, Escape, atau beralih ke desktop. Navigasi bawah tetap kontekstual seperti Phase 8, semua menu dapat ditemukan di hamburger.
- Skip link ke konten utama, label tombol dialog, indikator error yang terhubung ke input, fokus pada field bermasalah, dukungan reduced motion, safe-area untuk perangkat mobile, modal maksimum tinggi viewport, padding mobile, dan scroll tabel.
- Unggah nota tetap memakai multipart/form-data. Nama dan ukuran file muncul sebagai informasi; aturan MIME dan batas 2 MiB tetap di server. Tidak ada perubahan pada pengaturan php.ini, folder temporary, maupun ExpenseRequest.
- 6 test tambahan ResponsiveUiTest, target 95 test. Test HTTP memeriksa markup dan link untuk kedua peran, bukan perilaku browser/pixel-perfect. Node syntax check serta integritas paket dilakukan; runtime Laravel, build Vite, dan render browser akhir wajib diverifikasi di laptop.
- Tidak ada dependency baru, perubahan controller, model, service, route, .env, migration, seeder, maupun data produksi. Tidak menyertakan reset database.
- Keputusan UI: detail/tagihan dan nominal panjang boleh membungkus jika layar sempit; kontrol input di mobile menggunakan font minimal 16px. Menu lengkap dan kartu tetap memakai struktur phase sebelumnya untuk mengurangi risiko regresi.

## Paket Phase 11

- README dan README_SETUP diperbarui dari dokumentasi fondasi ke implementasi MVP aktual. PROJECT_SPEC adalah rancangan awal dan keputusan desain; dokumen teknis serta progress berikutnya menjelaskan implementasi yang berkembang.
- docs/TECHNICAL_GUIDE.md: arsitektur, akses, struktur code, ERD, aturan bisnis, URL, dan serah terima.
- docs/UAT_CHECKLIST.md: 36 skenario fungsional, target 95 test, perhitungan demo, audit/defect dan tanda persetujuan. Hasil aktual harus diisi oleh penguji; tidak difabrikasi.
- docs/DEMO_GUIDE.md: alur demonstrasi 7–10 menit, pertanyaan dosen dan jawaban singkat.
- docs/GIT_DEPLOYMENT.md: backup privat, review Git, push manual, kebutuhan staging/production dan pengujian tambahan.
- Installer dokumen memeriksa baseline dan integritas patch, mencadangkan file asli dan berhenti jika konflik; tidak mengubah kode aplikasi atau konfigurasi, .env, APP_KEY, MySQL, nota, migration, seeder, dependency, atau remote Git.
- verify.ps1 memeriksa perlindungan phpunit.xml (SQLite in-memory, APP_ENV testing, DB_URL kosong, demo flag false dengan force), platform requirements, membersihkan config/route/view cache, memeriksa Blade/PHP, build frontend, dan menjalankan suite. Script belum diuji pada Windows di lingkungan penyusun; tidak menjalankan reset, seed, atau deployment. Gunakan pada laptop development saja.
- Semua fitur MVP telah dilalui oleh pengguna. Target suite tetap 95; hasil akhir dan UAT perlu dicatat sebelum menyatakan lulus final. Hosting belum dipilih. Tidak ada provisioning akun Bendahara production khusus; seeder demo bukan untuk deployment nyata.

## Langkah penutupan

1. Pasang patch dokumentasi, jalankan verify.ps1 atau pemeriksaan manual di laptop development.
2. Isi hasil UAT dari bukti aktual, review kerja tim serta commit final.
3. Backup data dan nota secara privat, review Git sebelum upload, buat release candidate untuk demo.
4. Jika diputuskan hosting publik, rencanakan provisioning akun produksi serta staging dan security review terlebih dahulu.

## Phase 11 — Hotfix tanggal dan validasi (menunggu retest)

- Pengguna mengirim hasil akhir 91 passed, 4 failed, 838 assertions.
- Dua kegagalan BillingManagementTest menunjukkan SQLite menyimpan due_date sebagai tanggal + jam otomatis Eloquent. Mutator kalender di BillingPeriod, Member, Payment dan Expense menormalkan nilai tulis menjadi YYYY-MM-DD tanpa mengubah created_at/updated_at atau skema.
- PaymentManagementTest menemukan transaksi 30 November tidak terhitung karena batas <= string tanggal terakhir. Tanggal akhir kini inklusif melalui rentang setengah terbuka (>= awal, < hari setelah akhir) pada CashService dan semua daftar/ringkasan/laporan bulanan. Bentuk timestamp lama SQLite tetap terhitung; MySQL DATE tetap kompatibel. Tidak ada perubahan nominal atau data historis melalui installer.
- ResponsiveUiTest memakai POST invalid sungguhan, assert redirect dan session error, mengonfirmasi akun tidak dibuat, lalu GET dengan cookie session yang sama untuk memeriksa markup dan teks error. Tidak menghapus assertion atau mengubah validasi server.
- FinancialReportTest diperkuat dengan transaksi di akhir/pangkal bulan, data SQLite lama, raw date, dan konsistensi dashboard, daftar serta laporan. Target jumlah test tetap 95 (assertions bertambah).
- Pemeriksaan statis dan simulasi pembanding SQLite dilakukan. PHP/Laravel runtime belum tersedia di lingkungan pembuat patch. Hasil retest dari laptop masih diperlukan.
