# KasKita V2 - QRIS Sandbox (Phase 1)

Status: rancangan dan fondasi skema; belum ada integrasi pembayaran aktif. Pengembangan menggunakan Midtrans Core API QRIS Sandbox, transaksi simulasi saja. Jangan gunakan database/demo Sandbox sebagai kas nyata.

## Tujuan dan batasan

Anggota aktif dapat memilih tagihan sendiri, menerima QR dinamis dengan nominal penuh, dan melihat status berdasarkan verifikasi server. Bendahara tetap dapat mencatat pembayaran tunai/transfer manual. Satu tagihan hanya dapat menghasilkan satu pembayaran sah; tidak ada cicilan. KasKita bukan payment gateway dan tidak menyimpan PIN, saldo wallet, atau kredensial konsumen. V2 Sandbox tidak menyediakan transaksi riil, pencairan dana, refund nyata, atau webhook publik.

## Skema dan aturan

```mermaid
erDiagram
  USERS ||--o{ PAYMENT_ATTEMPTS : initiates
  BILLS ||--o{ PAYMENT_ATTEMPTS : has
  BILLS ||--o| PAYMENTS : settled_by
  PAYMENT_ATTEMPTS o|--o| PAYMENTS : creates
```

Tabel lama bills, payments, users dan CashService tetap menjadi basis yang berlaku. Tabel baru payment_attempts menyimpan semua upaya pembayaran (termasuk gagal dan kedaluwarsa).

| Kolom | Fungsi |
|---|---|
| bill_id, initiated_by | Tagihan dan pengguna anggota yang memulai transaksi; FK restrict |
| active_bill_id | Sama dengan bill_id selama slot masih aktif; unique nullable agar satu tagihan tidak memiliki dua attempt aktif; NULL setelah penutupan terverifikasi |
| payment_id | FK unique nullable ke pembayaran yang benar-benar tercatat |
| order_id | ID order unik, dibuat server (maks. 50 karakter), tidak pernah dipakai ulang untuk attempt lain |
| provider, environment | midtrans dan sandbox; tidak ada opsi production |
| amount | Snapshot nominal penuh integer Rupiah, bukan input dari browser |
| status, provider_status | Status internal dan status terakhir provider |
| provider_transaction_id | ID transaksi provider yang unik jika tersedia |
| qr_url | URL QR dari response resmi; tidak bebas diisi pengguna |
| expires_at, verified_at, settled_at | Waktu kedaluwarsa, verifikasi dan settlement |
| review_reason | Kode masalah singkat yang aman, bukan response rahasia |
| created_at, updated_at | Waktu pencatatan |

Catatan: unique pada active_bill_id tidak sendirian menjamin kesamaan active_bill_id dan bill_id. Service harus menegakkan kesamaan, kepemilikan, status dan nominal secara atomik. Status needs_review pada order historis juga memblokir transaksi baru walaupun active_bill_id tetap NULL karena slot dipegang order lain. Fase ini belum mengizinkan pembuatan attempt dari antarmuka.

## Status attempt (bukan status tagihan)

- creating: reservasi order, permintaan pembuatan QR akan dibuat.
- pending: QR tersedia, menunggu verifikasi pembayaran.
- unknown: respons atau status tidak pasti (mis. timeout); jangan melepaskan slot atau membuat order lain.
- settled: transaksi terverifikasi; link payment_id dan lepaskan slot dalam satu transaksi DB.
- expired, cancelled, failed: status penutupan benar-benar terkonfirmasi provider, baru lepaskan slot.
- needs_review: nominal/ID tidak cocok, settlement konflik dengan pembayaran lain, refund atau status tidak terduga. Jangan menimpa transaksi atau membuat pembayaran ganda. Bekukan pembuatan attempt baru sampai diselesaikan. Jika attempt historis masuk needs_review ketika attempt lain sudah memegang slot, jangan mengambil slot kedua; service harus memeriksa semua needs_review pada bill, dan menghentikan mutasi manual/QRIS sampai rekonsiliasi.

Status tagihan tetap dihitung dari relasi payments dan due date (lunas, belum lunas, menunggak). Pending bukan pemasukan dan tidak membuat tagihan lunas.

## Urutan transaksi

1. Anggota login, aktif, tagihan miliknya dan belum lunas. Validasi semua persyaratan di server.
2. Transaksi DB memperoleh CashService::acquireMutationLock(), mengunci bill, memeriksa payment dan attempt aktif. Jika sudah ada attempt aktif, kembalikan/lanjutkan order itu, bukan membuat order baru. Simpan amount, order_id dan active_bill_id dalam reservasi.
3. Setelah commit database, backend kirim POST /v2/charge ke endpoint Sandbox dengan payment_type=qris, order_id dan gross_amount. Jangan menahan lock database selama panggilan jaringan. Simpan response terverifikasi; jika timeout, status unknown dan rekonsiliasi order yang sama via GET Status sebelum retry (jangan membuat order baru).
4. Tampilkan QR yang berasal dari Midtrans kepada pemilik tagihan. Browser tidak mengirim nominal atau status lunas. Jangan membocorkan kredensial API.
5. Untuk lokal, tombol "Cek status pembayaran" meminta backend melakukan GET /v2/{order_id}/status. Bisa ditambah polling terbatas/rate-limited. Endpoint web tetap diautentikasi, otorisasi pemilik, CSRF untuk aksi state-changing. Webhook akan dipertimbangkan bila endpoint HTTPS publik sudah tersedia; tidak diperlukan untuk demo localhost.
6. Saat verifikasi, gunakan API Midtrans langsung sebagai sumber kebenaran; cek order_id, ID transaksi, payment_type, merchant jika tersedia, nominal integer tepat, status_code, status settlement, dan fraud_status jika tersedia. Jangan percaya redirect, screenshot atau status dari browser. Tolak mismatch, error dan status tidak dikenal.
7. Settlement yang valid: mulai transaksi DB baru di bawah lock kas dan bill; baca ulang attempt, tagihan, nominal dan payment existing. Idempotent bila order yang sama sudah diproses. Jika kondisi konflik, masuk needs_review tanpa menduplikasi payment. Jika valid dan belum ada payment, buat satu payment dengan method QRIS, amount sesuai bill, paid_at berdasarkan settlement terverifikasi, reference_code internal unik, recorded_by pengguna pemrakarsa (label UI membedakan otomatis), lalu tautkan payment_id; buat audit log dengan actor sistem dan payload aman. Commit atomik. unique(bill_id) pada payments tetap pengaman terakhir.
8. Jika expired/fail/cancel terkonfirmasi, tutup attempt. Verifikasi status terbaru sebelum membuka order baru. Lakukan rekonsiliasi jika notifikasi terlambat, hilang atau bertentangan.

## Integrasi yang harus dikerjakan pada Phase 3-5 (belum diterapkan)

- Midtrans client memakai HTTP Laravel dengan HTTPS dan timeout, autentikasi server key hanya di backend. URL Sandbox harus tetap; tidak menerima URL API dari browser.
- PaymentMethod QRIS dan migration non-destruktif untuk memperluas enum method database (MySQL dan SQLite); uji kompatibilitas, jangan mengubah migration lama.
- Ubah manual PaymentRequest hanya menerima tunai/transfer_bank walaupun enum mengenal QRIS. Service menolak pencatatan manual saat attempt belum terselesaikan. Pembayaran QRIS terverifikasi tidak boleh diedit/dihapus manual. UI CRUD dan filter menyesuaikan.
- BillingService menolak perubahan nominal/penghapusan periode dengan riwayat attempt; perubahan jatuh tempo dipertimbangkan sesuai aturan yang ada. Jangan biarkan FK error menjadi HTTP 500. MemberService tetap menjaga riwayat anggota.
- Kuitansi, DashboardSummary, PaymentController, ReportService/Exporter, semua view terkait harus membedakan QRIS simulasi dari pencatatan manual. Pada Sandbox, nilai pemasukan dan saldo adalah simulasi; tidak boleh dianggap dana nyata atau digabung dengan kas operasional.
- Status reconciliation dan retry harus mempertahankan riwayat order lama. Hindari transaksi ganda saat manual/QRIS beririsan, request bersamaan, status kedaluwarsa yang belum dikonfirmasi provider, atau jaringan putus.
- Untuk integrasi webhook publik nanti: verifikasi signature dengan Signature Secret Key sesuai dokumentasi akun terbaru, bukan asumsi bahwa Server Key adalah signature secret; lakukan GET Status sebelum settlement, idempotency, rate limit dan response sesuai dokumentasi. Catat event secara persisten sebelum mengakui bila asynchronous. Tidak ada webhook publik pada paket ini.
- Production terpisah: persetujuan merchant/PJP, metode QRIS aktif, rekonsiliasi biaya/MDR dan pencairan, mekanisme refund/dispute, keamanan, backup, pengujian concurrency dan penerimaan penyelesaian dana. Tidak ada production toggle dalam fase ini.

## Route rencana

| Method / route | Akses |
|---|---|
| POST /anggota/iuran-saya/{bill}/qris | Anggota aktif, bill milik sendiri, CSRF |
| GET /anggota/qris/{attempt} | Anggota aktif pemilik, status lokal saja |
| POST /anggota/qris/{attempt}/refresh | Anggota aktif pemilik, CSRF, rate limit; GET status dari server Midtrans |
| GET /bendahara/pembayaran/qris | Bendahara, daftar attempt untuk rekonsiliasi |
| POST /webhooks/midtrans | Fase publik nanti, autentikasi signature/provider, tidak bergantung pada session; belum dibuat |

## Kriteria penerimaan Phase 1-2

- Migration baru menambah payment_attempts tanpa mengubah data lama; percobaan pending tidak mempengaruhi kas atau status tagihan.
- Unique order_id dan active_bill_id, nullable riwayat attempt yang ditutup.
- Tidak ada route QRIS yang bertransaksi, tidak ada API request, tidak ada production endpoint.
- Empat test QrisFoundationTest berjalan pada SQLite in-memory. Test baseline sebelumnya diharapkan tetap lulus.
- Akun Sandbox dan credential siap secara lokal. Feature flag tetap false.

## Rencana uji Phase 3-6

- Akses anggota hanya ke tagihan sendiri, guest/nonaktif ditolak; nominal dari tagihan; tidak boleh bayar ulang.
- Charge sukses QRIS, pending, gagal, expired, network timeout dan retry tanpa order duplikat; provider response/order ID/amount manipulatif.
- GET status settlement menambah tepat satu payment dan audit; repeat GET, notifikasi dobel/urutan terbalik, request paralel dan percobaan pembayaran manual/QRIS beririsan.
- Periode dengan attempt tidak dihapus/nominal tidak diubah, QRIS tidak bisa diedit/dihapus secara manual, saldo dan laporan cocok, kuitansi menunjukkan QRIS.
- Simulasi Sandbox di laptop; integrasi produksi tidak menjadi kriteria fase ini.

## Referensi resmi

- Midtrans QRIS Core API: https://docs.midtrans.com/reference/qris
- Get Transaction Status: https://docs.midtrans.com/reference/get-transaction-status
- HTTP Notifications: https://docs.midtrans.com/docs/https-notification-webhooks
- Access Keys (Signature Secret Key terpisah): https://docs.midtrans.com/docs/access-keys
- Simulasi pembayaran: https://docs.midtrans.com/docs/testing-payment-on-sandbox
