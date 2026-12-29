# KasKita V2 — Phase 3: Backend QRIS Sandbox

## Ruang lingkup
- Laravel HTTP Client terhubung ke Midtrans Core API Sandbox, acquirer GoPay. Autentikasi memakai Server Key, bukan key name, client key atau signature secret.
- Charge dibuat dari nominal database dan order ID unik. Respons charge bukan bukti pembayaran. GET Status server-side memverifikasi settlement.
- Route web anggota memakai auth, role, active-account check dan CSRF untuk POST; tambahan pemeriksaan pemilik, throttle, flag dan database Sandbox.
- PaymentMethod QRIS (Sandbox), migration enum non-destruktif; master payment dan audit dibuat secara atomik. CashService mengabaikan pending attempt.
- Manual tunai/transfer bank tetap berfungsi. Attempt aktif atau needs_review memblokir pencatatan manual. Payment QRIS tidak bisa diedit/dihapus manual. Periode dengan riwayat attempt tidak bisa dihapus atau diubah nominal.
- Kegagalan komunikasi menghasilkan unknown; slot tidak dilepaskan. Tidak ada pengulangan charge otomatis. Rekonsiliasi order yang sama melalui GET Status. Konflik dan refund masuk needs_review tanpa otomatis mengubah saldo.
- UI anggota dan daftar rekonsiliasi bendahara menyusul Phase 4–5. Tidak ada webhook publik, refund otomatis, pembayaran riil, atau mode produksi.

## Endpoint JSON (belum dihubungkan ke tombol)
| Method | Route | Fungsi |
|---|---|---|
| POST | /anggota/iuran-saya/{bill}/qris | Buat atau gunakan kembali attempt aktif |
| GET | /anggota/qris/{attempt} | Baca status lokal |
| POST | /anggota/qris/{attempt}/refresh | Verifikasi status server ke server |

Flag false: endpoint tidak aktif. Uji otomatis memakai HTTP fake dan SQLite in-memory. Runtime PHP/Laravel target tidak tersedia pada saat penyusunan paket, jadi seluruh pengujian harus dijalankan di laptop.

## Referensi
- https://docs.midtrans.com/reference/qris
- https://docs.midtrans.com/reference/get-transaction-status
- https://docs.midtrans.com/docs/get-status-api-requests
- https://docs.midtrans.com/docs/access-keys
