# Panduan menjalankan KasKita — Phase 11

## A. Project sudah terpasang (Farel)

Gunakan folder project lama:

```powershell
cd "C:\Users\HYPE AMD\Downloads\KasKita_Phase2\KasKita_Phase2\KasKita"
php artisan config:clear
npm run build
php artisan serve
```

Jangan jalankan setup.ps1 fase awal, key:generate, migrate:fresh, migration rollback, atau seed ulang database yang sudah berisi data. Buka http://127.0.0.1:8000. Untuk mengakhiri server, tekan Ctrl+C.

## B. Instalasi baru dari GitHub atau salinan source final

Prasyarat: PHP 8.5 seperti laptop pengembang, Composer, MySQL, Node/npm yang kompatibel dengan lockfile, Git. PHP membutuhkan ekstensi yang diperiksa Composer; antara lain pdo_mysql, pdo_sqlite untuk test, fileinfo, mbstring, zip, gd, dan ekstensi XML yang diminta dependency.

1. Jika repository final sudah tersedia, clone ke folder baru:

   ```powershell
   git clone https://github.com/USERNAME/NAMA-REPO.git KasKita
   cd KasKita
   composer install
   npm ci
   Copy-Item .env.example .env
   php artisan key:generate
   ```

   Ganti URL placeholder. Untuk source dari teman, cukup buka root repository; jangan menyalin `vendor` dan `node_modules` dari mesin lain. Gunakan lockfile yang sudah ditinjau, jangan composer update tanpa kebutuhan.

2. Buat schema MySQL baru dengan nama unik (misalnya kaskita_demo_farel). Masuk MySQL dari PowerShell:

   ```powershell
   mysql -u root -p
   ```

   Di prompt MySQL:

   ```sql
   CREATE DATABASE kaskita_demo_farel CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   EXIT;
   ```

   Jika schema sudah ada, hentikan langkah dan pilih nama baru. Gunakan user DB khusus jika memungkinkan. Root hanya untuk development lokal, bukan deployment.

3. Edit .env yang baru dengan editor (bukan mengetik pasangan KEY=VALUE langsung ke PowerShell). Isi `DB_CONNECTION=mysql`, `DB_HOST=127.0.0.1`, `DB_PORT=3306`, `DB_DATABASE` dengan schema baru, `DB_USERNAME`, `DB_PASSWORD`. Jangan share .env.

   ```powershell
   php artisan config:clear
   php artisan migrate
   php artisan migrate:status
   ```

   Pastikan target database benar sebelum migrate. Tidak ada perintah reset.

4. Khusus database demo baru dan kosong: pada .env, set APP_ENV=local, KASKITA_DEMO=true, KASKITA_DEMO_PASSWORD dengan kata sandi lokal min. 8 karakter. Jalankan:

   ```powershell
   php artisan config:clear
   php artisan db:seed
   ```

   Seeder akan menolak database berisi data. Setelah sukses, set KASKITA_DEMO=false, kosongkan KASKITA_DEMO_PASSWORD dari .env dan jalankan config:clear. Kata sandi akun tetap yang ditentukan saat seeding. Login bendahara@kaskita.test dan anggota01@kaskita.test; data seluruhnya fiktif.

5. Build dan jalankan:

   ```powershell
   npm run build
   php artisan serve
   ```

## C. Uji otomatis

Lakukan pada development saja. Periksa konfigurasi `phpunit.xml`: APP_ENV=testing, DB_CONNECTION=sqlite, DB_DATABASE=:memory:, DB_URL kosong, KASKITA_DEMO=false; lima nilai ini harus memiliki force=true. Hapus cache config sebelum test, pastikan ekstensi pdo_sqlite aktif.

```powershell
php artisan config:clear
php artisan test
```

Target 95 test. Jangan mengganti DB test dengan MySQL berisi data. Bukti hasil akhir dicatat di docs/UAT_CHECKLIST.md.

## D. Pemecahan masalah

| Gejala | Langkah |
|---|---|
| php tidak dikenali | Cek `Get-Command php`, `php --ini`, buka PowerShell baru setelah mengubah PATH. |
| Koneksi MySQL gagal | Cek service MySQL, host/port dan credential lokal .env, lalu config:clear. Tidak perlu mengirim password. |
| Upload error 6: unable to create temporary file | `php --ini` dan `php -i` untuk melihat konfigurasi; buka php.ini yang benar dan pilih direktori temp privat yang dapat ditulis akun proses PHP. Jangan pakai C:\WINDOWS sebagai temp atau beri Everyone full control. Restart server. |
| Upload >2 MiB | Gunakan JPG/JPEG/PNG/PDF asli dengan ukuran <= 2 MiB. Server PHP perlu upload_max_filesize dan post_max_size yang cukup; aturan aplikasi tetap 2 MiB. |
| Blade error | config:clear, view:clear, lalu periksa file/line error; jangan meninggalkan dd(), dump() debug di form. |
| CSS lama | npm run build, Ctrl+F5; browser zoom 100%. |
| Gagal ekspor laporan | composer check-platform-reqs, cek ekstensi gd/zip dan permission folder privat/temp. Jangan gunakan --ignore-platform-reqs. |

Untuk backup, GitHub, deployment, demo, lihat docs/.
