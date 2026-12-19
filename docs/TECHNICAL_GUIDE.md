# Dokumentasi teknis dan serah terima KasKita

## 1. Tujuan dan ruang lingkup

Permasalahan awal: pencatatan kas yang tersebar membuat status iuran, tunggakan, saldo, dan bukti pengeluaran sulit dilacak. KasKita memusatkan pencatatan dan menyediakan akses transparan sesuai peran. MVP mencatat satu kelompok, dengan Bendahara sebagai pengelola dan Anggota sebagai pengguna read-only. Tidak memproses transfer uang secara langsung.

## 2. Hak akses

| Kemampuan | Publik | Bendahara | Anggota aktif |
|---|---|---|---|
| Landing dan login | Ya | Ya | Ya |
| Dashboard | Tidak | Kelompok | Pribadi + saldo kelompok |
| Kelola akun anggota | Tidak | Ya | Tidak |
| Terbit/ubah/hapus periode | Tidak | Ya, mengikuti aturan histori | Tidak |
| Catat/koreksi/hapus pembayaran | Tidak | Ya, jika aturan saldo terpenuhi | Tidak |
| Kuitansi | Tidak | Semua transaksi aktif | Milik sendiri |
| Pengeluaran dan nota | Tidak | Kelola | Lihat |
| Laporan dan ekspor | Tidak | Ya | Tidak |

Anggota nonaktif tidak dapat mengakses akun. Tidak ada registrasi publik.

## 3. Struktur dan tanggung jawab file

| Lokasi | Tanggung jawab |
|---|---|
| routes/web.php | Landing, login, logout, redirect dashboard, kuitansi, nota, kelompok route privat |
| routes/bendahara.php | Route khusus Bendahara |
| routes/anggota.php | Route read-only Anggota |
| app/Http/Middleware/EnsureRole.php, EnsureActiveMember.php | Pembatasan peran dan status aktif |
| app/Http/Requests/ | Validasi login, anggota, tagihan, pembayaran, pengeluaran |
| app/Http/Controllers/ | Alur HTTP, respons Blade atau dokumen |
| app/Policies/PaymentPolicy.php, ExpensePolicy.php | Otorisasi akses kuitansi/nota |
| app/Services/MemberService.php | Akun, profil, status dan histori |
| app/Services/BillingService.php | Penerbitan dan koreksi periode |
| app/Services/PaymentService.php | Pencatatan, koreksi, referensi dan penghapusan pembayaran |
| app/Services/ExpenseService.php, ReceiptStorage.php | Pengeluaran, saldo, simpan/validasi nota |
| app/Services/CashService.php, DashboardSummary.php | Perhitungan dan ringkasan |
| app/Services/ReportService.php, ReportExporter.php | Rekap periode, PDF, XLSX |
| app/Services/AuditLogger.php | Pencatatan audit, penyaringan data sensitif |
| database/migrations/ | Skema, FK dan unique constraints |
| resources/views/, resources/css/, resources/js/ | Blade, UI dan interaksi |
| tests/Feature/ | Skenario HTTP dan aturan bisnis |
| storage/app/private/receipts/ | Nota privat (bukan folder public, jangan commit) |

## 4. Skema domain

Tujuh tabel domain (Laravel juga dapat memiliki tabel infrastruktur). ERD lengkap dan data dictionary ada di PROJECT_SPEC.md.

```mermaid
erDiagram
    users ||--o| members : profile
    members ||--o{ bills : has
    billing_periods ||--o{ bills : generates
    bills ||--o| payments : settles
    users ||--o{ billing_periods : creates
    users ||--o{ payments : records
    users ||--o{ expenses : records
    users ||--o{ audit_logs : acts
```

- users: identitas login, email unik, password hash, role.
- members: profil, tanggal bergabung, status aktif; user_id unik.
- billing_periods: bulan-tahun unik, nominal dan due_date.
- bills: tagihan per anggota, unique(billing_period_id, member_id), nominal historis.
- payments: satu pembayaran per bill, unique(bill_id), referensi unik, tanggal/metode dan pencatat.
- expenses: tanggal, kategori, deskripsi, nominal, path nota privat dan metadata.
- audit_logs: aktor, aksi, tipe/id entitas, snapshot sebelum/sesudah, waktu.

Relasi historis dibatasi oleh foreign key dan pemeriksaan audit service. Anggota dan periode bersejarah tidak dapat dihapus sembarangan.

## 5. Business rules inti

1. Penerbitan periode menghasilkan tagihan bagi anggota yang aktif saat itu, bukan bendahara atau anggota nonaktif. Anggota baru tidak otomatis memperoleh tagihan lampau.
2. Status Lunas bila ada pembayaran; tanpa pembayaran, Menunggak sejak hari setelah due_date; selain itu Belum Lunas. Tidak ada kolom status tagihan manual.
3. Satu tagihan dibayar penuh, nominal ditentukan server. Kode referensi dan nominal tidak bisa diedit manual. Koreksi tanggal/metode dicatat audit; kode referensi yang dihapus tidak digunakan kembali.
4. Nominal transaksi integer Rupiah. CashService menghitung saldo dari semua pemasukan dikurangi semua pengeluaran. Belum dibayar bukan pemasukan.
5. Pengeluaran wajib disertai nota asli JPG/JPEG/PNG/PDF maksimal 2 MiB saat tambah. Penggantian nota diperbolehkan; file lama dan audit tetap disimpan. Pencatatan atau koreksi tidak boleh membuat saldo kini negatif.
6. Laporan periode memakai paid_at/spent_at, bukan bulan tagihan. Saldo awal = akumulasi sebelum bulan; saldo akhir = saldo awal + pemasukan periode - pengeluaran periode. Saldo historis bisa berbeda dari saldo kini.
7. CashService dan transaksi DB menjaga hitungan konsisten. Lock kas bersama menggunakan baris Bendahara sebagai guard; unique constraints menjaga identitas periode/tagihan/pembayaran. Snapshot laporan tidak diarsipkan permanen. SQLite test tidak membuktikan race-condition MySQL.

### Contoh mudah untuk presentasi

Misal saldo awal Rp1.000.000, dua pembayaran masing-masing Rp150.000, satu pengeluaran Rp80.000. Total pemasukan Rp300.000, pengeluaran Rp80.000, saldo akhir Rp1.220.000. Anggota yang belum membayar tidak menambah saldo; jika membayar tagihan bulan lalu hari ini, pemasukan masuk bulan transaksi hari ini.

## 6. Jalur halaman utama

| URL | Hak akses |
|---|---|
| / dan /login | Publik |
| /dashboard | Redirect sesuai role |
| /bendahara/dashboard | Bendahara |
| /bendahara/anggota | Bendahara |
| /bendahara/tagihan | Bendahara |
| /bendahara/pembayaran | Bendahara |
| /bendahara/pengeluaran | Bendahara |
| /bendahara/laporan | Bendahara |
| /bendahara/laporan/pdf, /bendahara/laporan/excel | Bendahara |
| /anggota/dashboard | Anggota aktif |
| /anggota/iuran-saya | Anggota aktif |
| /anggota/riwayat-pembayaran | Anggota aktif |
| /anggota/pengeluaran | Anggota aktif |
| /kuitansi/{payment} | Bendahara atau anggota pemilik |
| /nota/{expense}, /nota/{expense}/preview | Pengguna terautentikasi yang diizinkan policy |
| /setup-check | Lokal + IP loopback saja; tidak untuk produksi |

Untuk method dan nama route definitif jalankan php artisan route:list.

## 7. Serah terima

- [ ] Isi nama/NIM semua anggota tim dan kontribusi aktual.
- [ ] Commit source final, composer.lock, package-lock.json, migration, test, docs.
- [ ] Verifikasi hasil test isolasi SQLite; salin ringkasan aktual.
- [ ] UAT MySQL development dengan data fiktif, catat screenshot anonim.
- [ ] Ekspor dua laporan demo; file asli disimpan di lokasi privat, bukan repo.
- [ ] Buat backup DB, receipt files, dan catatan cara restore.
- [ ] Rekam versi PHP, Laravel, MySQL, Node, npm, Composer dan commit hash.
- [ ] Simpan desain acuan lintas ukuran di docs/ui.
- [ ] Siapkan laptop demo dan akun lokal; jangan menampilkan kata sandi.
- [ ] Tinjau hasil Git/security dan dokumentasikan masalah tersisa.

Release kandidat MVP untuk demonstrasi lokal. Hosting publik dan pengelolaan kas sungguhan tidak dicakup sebagai tindakan otomatis; butuh akun produksi, proteksi, backup dan pengujian server terpisah.
