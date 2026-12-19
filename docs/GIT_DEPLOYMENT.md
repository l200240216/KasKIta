# GitHub, Backup, dan Persiapan Deployment

## 1. Backup lokal sebelum serah terima

Hentikan aplikasi (Ctrl+C) dan pastikan tidak ada transaksi ketika mengambil snapshot. Gunakan PowerShell di root project. Konfirmasi nama schema dan user database lokal sebelum perintah. Contoh nama `kaskita`:

```powershell
$backup = Join-Path ([Environment]::GetFolderPath('MyDocuments')) ("KasKitaBackup_" + (Get-Date -Format "yyyyMMdd_HHmmss"))
New-Item -ItemType Directory -Path $backup -ErrorAction Stop
mysqldump -u root -p --single-transaction --no-tablespaces --result-file="$backup\kaskita.sql" kaskita
if ($LASTEXITCODE -ne 0) { throw "Backup database gagal. Jangan lanjut." }
Copy-Item -LiteralPath ".\storage\app\private\receipts" -Destination "$backup\receipts" -Recurse -ErrorAction Stop
Get-ChildItem $backup
```

Ganti root/schema jika konfigurasi berbeda, masukkan password lewat prompt. --result-file menghindari masalah encoding redirection PowerShell 5.1. Backup memuat data sensitif (termasuk password hash); simpan di lokasi pribadi, terenkripsi bila tersedia, tidak di GitHub ataupun folder publik. Simpan APP_KEY dan credential secara terpisah di tempat rahasia. Jangan regenerasi key aplikasi lama.

Uji restore pada schema baru, bukan pada DB utama. Import SQL hanya setelah memverifikasi nama schema target (gunakan MySQL client dengan perintah SOURCE yang menunjuk file privat). Salin nota ke storage/app/private/receipts dari backup yang sama, jaga APP_KEY untuk lingkungan restore sesuai. Periksa jumlah baris, saldo, akses nota, dan login sebelum menyatakan backup valid. Langkah restore tidak diotomatisasi karena berpotensi menimpa data target.

## 2. Review repository lokal

Di root KasKita:

```powershell
git status
git branch --show-current
git remote -v
git check-ignore --no-index .env
git check-ignore --no-index storage/app/private/receipts/contoh.png
git ls-files
git log --all -- .env
```

Perhatikan daftar file, bukan membagikan isi rahasia. Pastikan .gitignore yang ada mengecualikan setidaknya .env dan turunan berisi credential (tetap izinkan .env.example yang kosong), vendor/, node_modules/, public/build/, public/hot, storage log, private receipt files/temporary/sessions/cache, database dump, dan file SQLite lokal. Fixture ilustrasi yang ada di database/seeders/fixtures boleh dilacak.

Jika .env atau file sensitif pernah terlacak pada commit lama, STOP. Menghapus file atau menambahkan ke .gitignore saja tidak menghapus histori. Rotasi credential yang terekspos, koordinasikan pembersihan histori dan audit dengan tim sebelum push. Jangan push data kas nyata. Panduan resmi GitHub: https://docs.github.com/en/migrations/importing-source-code/using-the-command-line-to-import-source-code/adding-locally-hosted-code-to-github.

Setelah daftar file aman, review perubahan. Jika repo belum ada, jalankan git init -b main sekali. Jika sudah ada, tidak perlu init ulang.

```powershell
git add -A
git diff --cached --name-only
git diff --cached --stat
git status
```

Tinjau staged diff secara lokal; jangan kirim diff berisi credential. Jika ada file yang seharusnya tidak ikut, keluarkan file tersebut dari stage dan perbaiki ignore. Commit hanya setelah lolos review:

```powershell
git commit -m "docs: finalize KasKita MVP and acceptance checklist"
```

Catatan: jika fase sebelumnya belum pernah dicommit, pesan yang mencerminkan seluruh perubahan misalnya "feat: complete KasKita MVP". Jangan membuat commit palsu atas kontribusi anggota tim.

## 3. Push ke GitHub (manual)

Buat repository **Private** kosong di GitHub terlebih dahulu untuk tim, tanpa README/initial commit otomatis apabila repo lokal sudah memiliki histori. Salin URL yang benar. Jika belum ada origin, jalankan:

```powershell
git remote add origin https://github.com/USERNAME/NAMA-REPO.git
git remote -v
git branch --show-current
```

Jika branch aktif main dan remote baru kosong, jalankan:

```powershell
git push -u origin main
```

Jika branch aktif berbeda, push branch tersebut atau buat pull request sesuai aturan tim. Jika origin sudah ada, cek tujuan; jangan menambahkan ulang atau mengganti remote tanpa konfirmasi. Jangan force push pada histori tim. Untuk repository bersama, use feature branches dan PR ke develop/main; jangan memalsukan kontribusi.

Setelah upload, buka file README, lockfile, migration, test dan docs di GitHub. Pastikan tidak ada .env, nota real, dump, atau credential. Tambahkan anggota dan dosen sesuai kebutuhan, melalui pengaturan akses repository.

## 4. Deployment: tahap berikutnya, bukan otomatis

Untuk demo mata kuliah, cukup menjalankan `php artisan serve` secara lokal dan membagikan source privat. Hosting web publik tidak diperlukan jika tidak diminta dosen. Jangan mempublikasikan development server.

Sebelum hosting sungguhan:

1. Pilih server PHP yang memenuhi lockfile KasKita; aktifkan ekstensi Composer yang diperlukan, MySQL khusus, HTTPS, akses konfigurasi privat.
2. Set document root hanya ke folder public/ Laravel. Jangan mengarahkan domain ke root repository atau memindahkan .env ke folder web publik.
3. Siapkan secret .env di server secara privat: APP_ENV=production, APP_DEBUG=false, APP_URL=https://domain-anda, DB credential terbatas, KASKITA_DEMO=false. Gunakan APP_KEY baru hanya pada instalasi baru.
4. Siapkan backup/restore dan persistent storage/app/private/receipts. storage dan bootstrap/cache harus dapat ditulis oleh user proses aplikasi, bukan izin akses terbuka untuk semua.
5. Dari source yang telah ditinjau: composer install --no-dev --prefer-dist --optimize-autoloader; npm ci dan npm run build di build environment. Cek composer check-platform-reqs. Jangan install dev test dependencies ke production secara tidak sengaja.
6. Pastikan schema target benar, backup dan migration telah direview, baru jalankan php artisan migrate --force pada target. Tidak pernah migrate:fresh pada DB operasional. Jalankan php artisan optimize setelah konfigurasi server benar.
7. **Provisioning akun Bendahara produksi belum tersedia sebagai fitur UI/command khusus.** Seeder demo sengaja menolak production. Tambahkan proses provisioning yang diaudit dengan password kuat secara terpisah sebelum peluncuran; jangan mengubah APP_ENV menjadi local atau mengaktifkan demo pada production untuk mengakali pembatasan.
8. Uji login, role, akses privat, logout, limit login, akses nota, rekap, concurrency MySQL, HTTPS dan larangan akses /setup-check. Pastikan debug tidak muncul; lakukan audit dependency dan uji backup restore. Dokumentasikan retensi nota dan data pribadi.
9. Tambahkan monitoring, patch rutin, penanganan kehilangan akun/darurat, kebijakan privasi serta backup terjadwal sesuai kebutuhan kelompok.

Rujukan teknis:
- Laravel 13 deployment: https://laravel.com/docs/13.x/deployment
- Laravel 13 error handling: https://laravel.com/docs/13.x/errors
- GitHub import source code: tautan pada bagian 2.

Belum ada server/domain/remote yang dikonfirmasi. Tidak ada deployment, push, migrasi production atau backup otomatis yang dilakukan pada Phase 11. Gunakan checklist ini sebagai persiapan staging, bukan jaminan aplikasi siap produksi.
