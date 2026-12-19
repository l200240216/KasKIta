# Panduan demo / presentasi final project KasKita (7–10 menit)

Gunakan data fiktif dan database demo. Siapkan dua akun (Bendahara dan Anggota aktif), satu tagihan belum lunas, dan sebuah gambar nota ilustrasi JPG/PNG <2 MiB. Pastikan MySQL aktif. Jangan seed ulang database lama.

## Pembukaan (1 menit)

"KasKita dibuat untuk membantu pengelolaan kas kelompok yang semula tersebar di catatan atau spreadsheet. Bendahara dapat mencatat iuran dan pengeluaran secara terstruktur; anggota dapat melihat status kewajiban pribadi dan bukti penggunaan kas."

Tujuan: tertib administrasi, pelacakan tunggakan, dan transparansi. Bukan aplikasi pembayaran online.

## Urutan demo

| Waktu | Aksi pada layar | Poin yang dijelaskan |
|---|---|---|
| 0:00–1:00 | Landing page → login Bendahara | Dua role, tanpa registrasi publik. |
| 1:00–2:00 | Dashboard Bendahara | Saldo, pemasukan, pengeluaran, status tagihan; angka dari DB. |
| 2:00–3:00 | Data Anggota → buat anggota fiktif | Akun dan profil dibuat bersamaan; nonaktif mempertahankan history. |
| 3:00–4:00 | Tagihan Iuran → periode | Tagihan bagi anggota aktif; jangan terbitkan periode yang sudah ada. Bila tidak ingin mengubah DB demo, tampilkan detail periode yang ada. |
| 4:00–5:00 | Catat pembayaran tagihan belum lunas | Nominal otomatis, pelunasan penuh, kode referensi unik; saldo bertambah. |
| 5:00–6:00 | Pengeluaran → nota fiktif → preview | Nota wajib dan privat, saldo berkurang sesuai nominal. |
| 6:00–7:00 | Laporan → PDF dan Excel | Filter bulan transaksi, saldo awal/akhir, ekspor seluruh transaksi. |
| 7:00–8:00 | Logout → login Anggota | Riwayat sendiri, nota kelompok, tampilan read-only. |
| 8:00–9:00 | F12 → toggle device toolbar, 390x844 | Responsive; navigasi bawah mobile. |
| 9:00–10:00 | Tampilkan hasil final test dan ERD | Bukti pengujian, kesimpulan dan keterbatasan. |

Jangan mengubah data sungguhan demi presentasi. Jika waktu singkat, lakukan pembayaran dan pengeluaran saja; tunjukkan detail modul lain tanpa mutasi.

## Penjelasan teknis singkat

- MVC: route mengarahkan request; middleware memeriksa akses; FormRequest memvalidasi input; controller menyusun respons; service mengatur bisnis; model berhubungan dengan MySQL; Blade menampilkan hasil.
- ERD: users berelasi dengan members, members dan billing_periods membentuk bills, setiap bill maksimal satu payment. expenses dan audit_logs menyimpan penggunaan kas dan histori.
- Keamanan: login dengan password hash, session, CSRF, middleware role, policy akses kuitansi/nota, validasi di server. Tidak mengandalkan menu yang disembunyikan saja.
- Konsistensi: nominal integer, status turunan, transaksi DB/lock kas bersama dan constraint. CashService sebagai sumber hitungan; ReportService memakai tanggal transaksi.
- Responsivitas: layout desktop/sidebar dan mobile/bottom navigation memakai Blade/Tailwind.

## Pertanyaan yang mungkin ditanya dosen

**Mengapa Laravel?** Struktur MVC, Eloquent, middleware, FormRequest, migration, dan fasilitas test memisahkan concern sehingga pengembangan tim lebih teratur.

**Mengapa status tidak disimpan?** Agar status tidak basi atau bertentangan dengan bukti pembayaran; status dihitung saat dibutuhkan dari pembayaran dan jatuh tempo.

**Mengapa tidak ada kolom saldo manual?** Saldo merupakan hasil penjumlahan transaksi valid. Mengedit saldo terpisah akan menimbulkan sumber angka ganda.

**Bagaimana mencegah pembayaran dua kali?** Pembatasan satu payment per bill pada skema database, validasi serta lock dalam transaksi service. Nominal berasal dari tagihan.

**Mengapa anggota nonaktif tidak langsung dihapus?** Histori transaksi tidak boleh hilang hanya karena keanggotaan berakhir.

**Bagaimana mencegah anggota melihat kuitansi orang lain?** Otorisasi di server melalui PaymentPolicy; URL yang ditulis manual juga harus ditolak bila bukan pemilik.

**Apa beda PDF kuitansi dan laporan?** MVP menampilkan kuitansi dalam modal, laporan bulanan Bendahara diekspor ke PDF dan XLSX.

**Apa kekurangannya?** Pencatatan masih manual, belum multi-kelompok, belum payment gateway, dan belum ada backup otomatis maupun deployment produksi yang terverifikasi.

**Bagaimana kontribusi tim?** Jelaskan modul yang benar-benar dikerjakan dan tunjukkan riwayat commit. Sebagai Anggota 1, Farel berada pada fondasi, autentikasi, anggota, pengeluaran, dan dashboard; pembagian aktual perlu disesuaikan.

## Penutup

"KasKita menyediakan pencatatan kas terpusat dengan dua peran, validasi transaksi dan transparansi bukti pengeluaran. MVP dapat digunakan untuk demonstrasi proses pengelolaan kas; pengujian serta pengamanan server produksi menjadi tahap lanjutan."

## Persiapan sebelum presentasi

- [ ] Buka dan tes semua akun demo.
- [ ] Sediakan satu nota ilustrasi dan laporan hasil ekspor pada bulan demonstrasi.
- [ ] Pastikan PHP, MySQL, npm build, server berjalan.
- [ ] Screenshot hasil php artisan test.
- [ ] Buka docs/ui sebagai acuan, bukan klaim screenshot aplikasi.
- [ ] Siapkan backup luar repository, dan alternatif screenshot anonim jika demo offline gagal.
