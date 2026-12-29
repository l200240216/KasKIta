# KasKita V2 — Phase 4: Pembayaran QRIS Anggota

## Tujuan dan perubahan
- Halaman Iuran Saya menampilkan aksi QRIS untuk tagihan belum lunas hanya jika fitur, database dan konfigurasi Sandbox valid.
- Modal Detail Iuran menampilkan nominal penuh, status transaksi, QR dinamis (hanya URL HTTPS resmi Sandbox), tautan simulator, order ID, dan waktu verifikasi. Form web memakai CSRF dan POST/Redirect/GET; JSON API Phase 3 tetap tersedia bagi client yang meminta JSON.
- Menutup modal atau reload tidak membuat charge baru. Lanjutkan order aktif yang sama. Jika pending atau unknown, gunakan Cek Status Pembayaran. QR baru hanya setelah order lama dikonfirmasi closed.
- Settlement terverifikasi mencatat satu payment; kuitansi dan saldo terbarui secara otomatis dari tabel payments. QRIS tercatat sebagai metode QRIS (Sandbox) dan pencatat otomatis.
- Seluruh dashboard yang menggunakan database kaskita_qris_sandbox diberi penanda simulasi, bahkan ketika flag QRIS dimatikan. Jangan pakai data ini sebagai kas riil; laporan ekspor bukan dokumen keuangan riil.
- Rekonsiliasi dari akun Bendahara, penyelesaian needs_review dan webhook publik belum tersedia. UI ini menggunakan pengecekan status yang dipicu tombol oleh anggota (tidak ada webhook atau polling otomatis).

## Instalasi aman (Windows PowerShell 5.1)
1. Hentikan server sementara. Pastikan Phase 3 sudah sukses: php artisan test --filter=Qris (15 lulus sebelum update), database kaskita_qris_sandbox, migration Phase 3 Ran.
2. Extract paket, buka terminal pada folder berisi update.ps1, jalankan:
   powershell -NoProfile -ExecutionPolicy Bypass -File ".\update.ps1" -ProjectPath "C:\Users\HYPE AMD\Downloads\KasKita-QRIS"
3. Script preflight hash seluruh patch (menerima LF/CRLF), PHP lint file non-Blade, dan backup file existing. Jika hash berbeda, berhenti sebelum copy dan kirim nama file. Script tidak menyentuh .env, database, repo Git, atau Midtrans.
4. Masuk ke folder KasKita-QRIS. Jalankan php artisan optimize:clear; php artisan view:cache; npm run build; php artisan test --filter=Qris; php artisan test. Target 23 test QRIS (4 + 11 + 8), seluruh suite tanpa gagal. Tidak ada migration baru pada fase ini. Jangan migrate:fresh, db:wipe, seed ulang data existing.
5. Jika semua lulus, buka .env. Pastikan APP_ENV=local, DB_DATABASE=kaskita_qris_sandbox, MIDTRANS_SANDBOX_SERVER_KEY berisi server key yang benar (izin Core API Write, bukan nama key/client key/signature secret key), merchant ID sesuai akun jika diisi. Ubah KASKITA_QRIS_ENABLED=true. Jalankan php artisan optimize:clear.
6. Cek dengan php artisan tinker --execute="dump(app(App\Services\Qris\MidtransSandboxClient::class)->available());" (hasil true artinya konfigurasi lokal lolos pemeriksaan, bukan berarti kredensial telah dikonfirmasi oleh Midtrans).
7. Buka KasKita-QRIS via Herd jika sudah disiapkan, atau php artisan serve --host=127.0.0.1 --port=8001; akses http://127.0.0.1:8001.

## Menjalankan simulasi
- Login akun anggota Sandbox yang memiliki tagihan belum lunas. Jika memakai data demo bawaan, anggota27@kaskita.test hingga anggota30@kaskita.test memiliki tagihan bulan berjalan belum lunas; password sesuai KASKITA_DEMO_PASSWORD yang dipakai ketika seeding.
- Jika database Sandbox benar-benar kosong (users=0, members=0, bills=0, expenses=0), seeder existing dapat dipakai hanya pada database tersebut: isi KASKITA_DEMO_PASSWORD dengan password lokal minimal 8 karakter, KASKITA_DEMO=true, php artisan optimize:clear, php artisan db:seed, lalu set KASKITA_DEMO=false lagi dan clear cache. Jangan jalankan bila sudah ada data.
- Pilih Iuran Saya > Bayar QRIS > Bayar dengan QRIS. QRIS akan muncul dengan status menunggu pembayaran.
- Klik Salin URL, kemudian Buka Simulator Midtrans (https://simulator.sandbox.midtrans.com/v2/qris/index), tempel QR Code Image URL, jalankan Scan QR, lalu selesaikan pembayaran simulasi sesuai layar.
- Kembali ke KasKita, klik Cek Status Pembayaran. Jika Midtrans settle valid, status lunas, kuitansi baru dan saldo bertambah sebesar nominal penuh. Klik cek kembali/reload tidak boleh menambah payment lagi.
- Jika persetujuan belum muncul, cek ulang setelah beberapa detik, jangan membayar ulang. Jika unknown/needs_review, jangan menghapus atau mengganti order, jangan membuat penerimaan manual. Simpan Order ID untuk pemeriksaan, jangan bagikan kredensial.
- Jangan scan QR Sandbox dengan aplikasi bank/e-wallet asli, dan jangan memindahkan flag/credential ke database V1.

## Pengujian
QrisUiTest (8 test): feature-off, tampilan detail lokal tanpa charge, alur browser pending->settlement/kuitansi, provider error/resume, expired/QR baru, mismatch/review, isolasi pemilik, URL gambar non-sandbox ditolak. HTTP di-fake, SQLite in-memory; phpunit memaksa feature-off dan mengosongkan key asli, test QRIS mengaktifkan config palsu secara lokal. Ditulis berdasarkan Phase 3, belum dieksekusi pada PHP Laravel target. Node syntax check dan manifest/ZIP check sudah dilakukan.

## Referensi
- https://docs.midtrans.com/docs/testing-payment-on-sandbox
- https://simulator.sandbox.midtrans.com/v2/qris/index
- https://docs.midtrans.com/reference/qris
