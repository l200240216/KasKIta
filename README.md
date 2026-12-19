# KasKita

**Aplikasi Web Pencatatan Iuran dan Pengeluaran Kelompok**

KasKita membantu bendahara mengelola tagihan, pembayaran penuh, pengeluaran, bukti nota, serta laporan kas bulanan. Anggota dapat memantau kewajiban pribadi dan penggunaan kas kelompok tanpa mengubah transaksi.

Proyek final mata kuliah — Teknik Informatika, Universitas Muhammadiyah Surakarta. Implementasi MVP lokal sampai Phase 10 telah dilaporkan berhasil oleh pengembang; Phase 11 mencatat verifikasi akhir dan serah terima. Belum diklaim siap produksi.

## Fitur

| Publik | Bendahara | Anggota |
|---|---|---|
| Landing page, login | Dashboard, CRUD anggota, tagihan bulanan, pembayaran penuh, pengeluaran dengan nota, laporan bulanan PDF dan XLSX | Dashboard pribadi, iuran saya, riwayat pembayaran dan kuitansi pribadi, pengeluaran dan nota kelompok |
| Tidak ada registrasi publik | Pencatatan audit dan pembatasan transaksi | Hanya baca |

## Teknologi

- Laravel 13, PHP 8.5 untuk lingkungan pengembangan yang telah digunakan.
- MySQL dan Eloquent ORM; PHPUnit dengan SQLite in-memory bagi pengujian otomatis.
- Blade, Tailwind CSS 4, Vite, JavaScript.
- Plus Jakarta Sans dan Spline Sans Mono; desain desktop dan mobile orisinal KasKita.
- Composer, npm, Dompdf untuk PDF, PhpSpreadsheet untuk XLSX.
- Git/GitHub untuk kolaborasi.

Versi aktual dipasang sesuai file `composer.lock` dan `package-lock.json`. Nominal memakai integer Rupiah, zona waktu Asia/Jakarta, locale Indonesia.

## Menjalankan project

Jika project sudah berjalan di laptop, jangan mengulang migration atau seeding. Jalankan:

```powershell
php artisan config:clear
npm run build
php artisan serve
```

Buka http://127.0.0.1:8000.

Untuk instalasi baru dari repository, atau menyiapkan database khusus demo, ikuti [README_SETUP.md](README_SETUP.md). Jangan menggunakan database yang berisi data asli untuk latihan atau pengujian destruktif.

Akun demo yang dibuat oleh seeder: `bendahara@kaskita.test` dan `anggota01@kaskita.test`. Kata sandi ditentukan pengembang secara lokal, tidak disimpan dalam Git.

## Arsitektur

```mermaid
flowchart LR
    Browser["Browser / Blade"] --> Route["Route + middleware"]
    Route --> Validation["FormRequest / otorisasi"]
    Validation --> Controller["Controller / Policy"]
    Controller --> Service["Service: aturan bisnis"]
    Service --> Model["Eloquent model"]
    Model --> Database[("MySQL")]
    Service --> Storage["Penyimpanan nota privat"]
    Controller --> View["Blade / PDF / XLSX"]
    View --> Browser
```

Status tagihan dihitung dari pembayaran dan jatuh tempo. Pembayaran hanya sekali penuh. Saldo dihitung dari transaksi, bukan nilai yang diedit manual. Kuitansi adalah modal, bukan file PDF individual. Laporan bulanan menggunakan tanggal transaksi.

## Dokumentasi

- [Panduan instalasi](README_SETUP.md)
- [Rancangan sistem awal / ERD](PROJECT_SPEC.md)
- [Riwayat phase](PROJECT_PROGRESS.md)
- [Dokumentasi teknis dan serah terima](docs/TECHNICAL_GUIDE.md)
- [Checklist pengujian akhir / UAT](docs/UAT_CHECKLIST.md)
- [Panduan Git, backup, dan deployment](docs/GIT_DEPLOYMENT.md)
- [Skenario demo presentasi](docs/DEMO_GUIDE.md)
- `docs/ui/`: delapan design board desktop/mobile (desain acuan, bukan screenshot runtime).

## Pengujian

```powershell
php artisan config:clear
php artisan test
```

Target: 95 test untuk paket Phase 2–10, termasuk 93 domain feature tests dan 2 contoh standar Laravel bila tetap ada. Pastikan `phpunit.xml` menetapkan DB_CONNECTION=sqlite, DB_DATABASE=:memory:, DB_URL kosong dan APP_ENV=testing dengan force=true; jangan mengarahkan test ke MySQL operasional.

## Tim

- Anggota 1: fondasi, autentikasi/RBAC, data anggota, pengeluaran, dashboard.
- Anggota 2: tagihan, pembayaran.
- Laporan dan integrasi: dikerjakan sebagai modul lintas tim. Sesuaikan nama, NIM, kontribusi akhir, dan riwayat Git berdasarkan pekerjaan aktual sebelum pengumpulan.

## Batasan MVP

Pencatatan manual, bukan gateway pembayaran; tidak mendukung cicilan, multi-kelompok, atau registrasi publik. Tidak ada pengarsipan laporan immutable atau unduh PDF kuitansi individual. Nota privat diperiksa format dan ukuran, bukan dipindai antivirus. Pengujian concurrency MySQL, keamanan produksi, backup/restore, hosting, dan provisioning akun riil perlu verifikasi terpisah.
