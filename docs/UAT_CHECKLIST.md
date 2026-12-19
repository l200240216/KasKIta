# KasKita — Pengujian akhir / User Acceptance Test

**Status:** Pengembang melaporkan seluruh alur hingga Phase 10 berhasil. Hasil final berikut harus diisi sesuai pengujian lokal, bukan data yang diinventasi. Gunakan database development/demo dengan data fiktif, tidak ada kas sungguhan. Simpan bukti screenshot yang tidak berisi password atau informasi pribadi riil di luar repo apabila sensitif.

Tanggal: __________ | Penguji: __________ | Commit: __________

## A. Environment dan acceptance gate

| Item | Hasil aktual |
|---|---|
| PHP / Laravel | |
| Composer / MySQL | |
| Node / npm | |
| OS/browser | |
| Hasil build Vite | |
| php artisan test: jumlah pass / fail / assertions | |
| php artisan migrate:status (cek MySQL demo) | |
| UAT: jumlah pass / fail / belum diuji | |
| Commit hash | |

Target test Laravel: 95 apabila dua ExampleTest standar tetap ada.

| Suite | Target jumlah |
|---|---:|
| ExampleTest (Unit + Feature) | 2 |
| FoundationTest | 5 |
| AuthenticationTest | 11 |
| MemberManagementTest | 12 |
| BillingManagementTest | 13 |
| PaymentManagementTest | 14 |
| ExpenseManagementTest | 12 |
| DashboardIntegrationTest | 10 |
| FinancialReportTest | 10 |
| ResponsiveUiTest | 6 |
| Total | 95 |

Jangan ubah phpunit.xml untuk menjalankan RefreshDatabase terhadap MySQL aktif. Pengujian otomatis menggunakan SQLite :memory:. Tes UI HTTP memeriksa markup/akses, bukan visual perangkat aktual.

## B. UAT fungsional

Isi kolom terakhir dengan **PASS / FAIL / N/A** + bukti atau catatan singkat. Semua skenario transaksi harus memakai data demo. Jangan membuat skenario kegagalan dengan mengubah DB manual.

| ID | Skenario | Hasil yang diharapkan | Hasil aktual |
|---|---|---|---|
| U01 | Landing, menu, link login | Navigasi aktif, tidak ada registrasi publik | |
| U02 | Login Bendahara benar | Redirect ke dashboard Bendahara | |
| U03 | Login Anggota aktif | Redirect ke dashboard Anggota, tidak ada aksi mutasi | |
| U04 | Password salah / akun tak terdaftar | Login ditolak, pesan generik | |
| U05 | Logout lalu masuk URL privat | Diarahkan ke login | |
| U06 | Anggota mencoba URL Bendahara | 403; tidak ada data Bendahara bocor | |
| U07 | Tambah anggota fiktif dengan email unik | Akun/profil aktif; login berfungsi | |
| U08 | Tambah anggota dengan email duplikat | Ditolak validasi, tidak ada akun ganda | |
| U09 | Edit nama/telepon/email | Profil berubah, history tetap | |
| U10 | Nonaktifkan anggota | Login berikutnya ditolak, history tetap | |
| U11 | Hapus anggota dengan histori tagihan | Ditolak; tersedia nonaktifkan | |
| U12 | Terbitkan periode baru yang kosong | Satu tagihan per anggota aktif, nominal sesuai | |
| U13 | Terbitkan bulan/tahun sama | Ditolak, jumlah tagihan tidak bertambah | |
| U14 | Lihat status sebelum/pada/jauh sesudah batas | Belum Lunas pada tanggal jatuh tempo; Menunggak jika lewat; Lunas bila dibayar | |
| U15 | Catat satu pembayaran penuh untuk tagihan belum lunas | Nominal mengikuti tagihan, status Lunas, saldo bertambah persis nominal | |
| U16 | Coba bayar tagihan yang sudah lunas | Tidak tersedia / ditolak; saldo tidak bertambah lagi | |
| U17 | Koreksi tanggal/metode pembayaran | Referensi dan nominal tetap, audit tercatat | |
| U18 | Hapus pembayaran demo yang aman bagi saldo | Status dihitung ulang; saldo berkurang; audit tidak hilang | |
| U19 | Coba ubah nominal periode pernah dibayar | Ditolak meski pembayaran pernah dihapus | |
| U20 | Tambah pengeluaran valid + JPG/PNG/PDF <=2 MiB | Tersimpan, saldo berkurang, nota dapat dilihat | |
| U21 | Pengeluaran tanpa nota / file salah format / >2 MiB | Ditolak, saldo dan data tidak berubah | |
| U22 | Pengeluaran melebihi saldo | Ditolak, tidak ada transaksi atau file baru yang tidak perlu | |
| U23 | Edit pengeluaran valid | Saldo berubah sesuai selisih, nota lama tetap jika tidak diganti | |
| U24 | Hapus pengeluaran demo | Saldo kembali sebesar nominal, audit tetap ada | |
| U25 | Filter periode dashboard | Pemasukan/pengeluaran sesuai tanggal transaksi; saldo kumulatif tidak berubah akibat filter | |
| U26 | Bandingkan dashboard dengan laporan bulan sama | Pemasukan dan pengeluaran cocok; saldo akhir historis menggunakan tanggal periode | |
| U27 | Ekspor PDF | File PDF dapat dibuka, periode dan seluruh transaksi benar | |
| U28 | Ekspor Excel | File XLSX dapat dibuka, nominal numerik, nilai cocok dengan preview | |
| U29 | Laporan bulan kosong | Angka awal/akhir benar, ekspor tetap bisa dibuka | |
| U30 | Anggota lihat iuran/riwayat sendiri | Hanya data sendiri; kuitansi berfungsi | |
| U31 | Anggota A dengan URL kuitansi transaksi anggota B (ID valid milik akun lain) | Ditolak 403; tidak bocor konten | |
| U32 | Anggota lihat nota kelompok; logout, buka URL nota lagi | Aktif dapat lihat, guest diarahkan login | |
| U33 | Anggota nonaktif mencoba akses nota/kuitansi | Akses privat ditolak | |
| U34 | Ukuran layar 320/390/768/1024/1440; klik menu dan modal | Tidak terpotong secara keseluruhan; tombol dapat dijangkau, tabel boleh scroll | |
| U35 | Tab, Escape, validasi form | Fokus terlihat, menu/dialog dapat ditutup, error terbaca | |
| U36 | Cari/filter daftar atau periode kosong | Hasil sesuai pencarian, empty state muncul | |

U14 dapat dibuktikan dengan FoundationTest dan BillingManagementTest yang mengatur tanggal uji; jangan memundurkan waktu laptop atau mengubah data riil.

## C. Perhitungan kas uji terkontrol

Ambil snapshot dari data demo saat ini, pilih satu tagihan **belum lunas** yang nominalnya P dan pengeluaran baru sebesar E (E <= saldo setelah pembayaran). Catat:

| Langkah | Rumus | Hasil aktual |
|---|---|---|
| Saldo sebelum, S | Semua pembayaran - semua pengeluaran | |
| Catat pembayaran P | S + P | |
| Catat pengeluaran E | S + P - E | |
| Hapus pengeluaran demo E | S + P | |
| Bila aman, koreksi/hapus pembayaran demo P | S | |

Contoh S=1.000.000, P=150.000, E=50.000, saldo akhir sebelum koreksi =1.100.000. Jangan memasukkan angka contoh sebagai hasil nyata. Penghapusan transaksi masih menghasilkan audit log; data demo tidak identik dengan snapshot awal secara historis.

## D. Keamanan dan readiness

- [ ] Config testing memakai SQLite :memory: dengan force; output suite dilampirkan.
- [ ] Password tidak muncul di UI, log debug, audit snapshot, Git.
- [ ] Tidak ada dd()/dump() debugging yang tertinggal pada request.
- [ ] Akses langsung Bendahara dan kuitansi orang lain ditolak.
- [ ] File nota di storage/app/private, tidak exposed melalui public storage.
- [ ] php.ini temp directory yang digunakan proses PHP writable dan privat.
- [ ] composer check-platform-reqs lulus; cek audit dependency dan catat hasil.
- [ ] Backup schema demo dan nota dapat dibuat dan rencana restore diuji terpisah.
- [ ] Git tidak melacak file sensitif termasuk riwayat commit.
- [ ] Uji dua request bersamaan untuk transaksi di staging MySQL jika hendak dipakai produksi; hasil SQLite tidak menjadi bukti concurrency produksi.
- [ ] Catat setiap risiko yang tersisa dan persetujuan penguji.

## E. Defect log

| ID | Skenario / gejala | Tingkat (blokir/tinggi/sedang/rendah) | Perbaikan / hasil retest |
|---|---|---|---|
| | | | |

## F. Keputusan akhir

[ ] Layak demo (lokal)  [ ] Perlu revisi  [ ] Belum diuji

Nama penguji: __________ | Tanggal: __________

Syarat layak demo: suite target lulus atau selisih dijelaskan, alur login/tagihan/bayar/pengeluaran/laporan dan akses anggota lulus, tidak ada defect penghambat. Siap produksi memerlukan evaluasi tambahan; jangan menyamakan layak demo dengan siap produksi.
