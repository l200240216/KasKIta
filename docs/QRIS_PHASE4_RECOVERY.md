# Phase 4 — Recovery QRIS Sandbox

Recovery manual yang aman untuk HTTP 200 dengan status_code 404 dari GET Status
setelah charge awal tidak mendapat respons valid (misalnya HTTP 401).

- Khusus order unknown yang belum pernah memperoleh transaction ID, provider
  status, QR URL, pembayaran atau settlement. Slot tagihan aktif tetap ditahan.
- Endpoint POST /anggota/qris/{attempt}/recover: autentikasi, role Anggota,
  kepemilikan tagihan, CSRF, rate limit terpisah. GET status dicek ulang sebelum
  charge. Jika provider menemukan transaksi, gunakan status provider tersebut.
- Jika masih 404 yang valid, mutation lock + lock tagihan/attempt mengklaim
  record yang sama. Tidak ada HTTP request di dalam lock. Nominal dan order
  asli tidak dapat diubah oleh input form. Unique order ID provider adalah
  lapisan tambahan. Respons gagal/duplikat tidak melepaskan slot atau menambah kas.
- Transaksi settled tetap harus diverifikasi lewat Status API dengan identity,
  nominal, dan settlement time yang valid. Unique bill_id mencegah pencatatan ganda.
- Diagnostik singkat hanya menyimpan kode HTTP/API, bukan body atau credentials.
- Tidak ada migration/seed baru. Jangan menjalankan migrate:fresh.
- QA: QrisRecoveryTest (8 skenario), seluruh suite Qris (target 31), lalu full suite.
  HTTP real tidak dipanggil oleh test; validasi end-to-end tetap diperlukan.
- Lihat BACA_DULU.txt pada paket untuk langkah Windows.
