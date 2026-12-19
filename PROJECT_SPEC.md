# PROJECT_SPEC — KasKita

Aplikasi Web Pencatatan Iuran dan Pengeluaran Kelompok.
Status dokumen: **Phase 1 — Hasil review dan revisi teknis, menunggu persetujuan pengguna; fondasi Phase 2 disiapkan sebagai paket lokal.**

Sumber: hasil Phase 1 Claude, master prompt dan UI/UX KasKita terbaru. Revisi ini tidak mengubah dokumen asli.

## 1. Stack

Laravel (MVC monolith), PHP, MySQL, Blade, Tailwind CSS, Vite, Eloquent, Composer, Git/GitHub, PHPUnit/Pest.
Target Laravel 13, PHP 8.5 (dikonfirmasi pengguna), MySQL, Tailwind CSS 4 + Vite. Versi dependency yang benar-benar terpasang dicatat setelah setup lokal.
Timezone `Asia/Jakarta`, locale `id`, mata uang Rupiah (integer).

## 2. Keputusan yang berlaku

Sumber utama: dokumen final project, keputusan pada master prompt terbaru, dan design board. Revisi dokumen kuliah hanya dilakukan setelah disetujui.

| # | Keputusan |
|---|---|
| K1 | Dua role: `bendahara` dan `anggota`. Tanpa registrasi publik. Akun bendahara dibuat via seeder, akun anggota dibuat bendahara. |
| K2 | Pembayaran lunas dalam satu transaksi. Satu tagihan punya 0..1 pembayaran (`unique(bill_id)`). Tidak ada cicilan, tidak ada status "sebagian". |
| K3 | Status tagihan **dihitung**, tidak disimpan: Lunas (ada pembayaran), Menunggak (tanpa pembayaran dan `due_date < hari ini`), Belum Lunas (selain itu). Pada tanggal jatuh tempo statusnya masih Belum Lunas. |
| K4 | Saldo kas = total pembayaran − total pengeluaran, kumulatif, tanpa saldo awal manual. Saldo awal bulanan = saldo kumulatif sebelum tanggal 1 bulan tersebut. Laporan memakai `paid_at` dan `spent_at`. |
| K5 | Dashboard: saldo kas kumulatif. Pemasukan, pengeluaran, persentase pelunasan mengikuti filter periode. "Belum dibayar" dan "Tunggakan" dihitung per hari ini untuk semua periode. Kartu "Total Tunggakan" = tagihan menunggak saja. |
| K6 | Pengeluaran tidak boleh melebihi saldo. Menghapus atau mengubah pembayaran tidak boleh membuat saldo negatif. |
| K7 | Tabel ke-7 `audit_logs` untuk riwayat perubahan. Pembayaran/pengeluaran dapat dihapus dari tabel utama dalam transaksi yang juga mencatat snapshot audit. Bukti nota lama dipertahankan secara privat untuk audit; jangan hapus bukti yang diperlukan untuk riwayat. |
| K8 | Edit pembayaran: hanya `paid_at` dan `method`; nominal, tagihan, dan kode referensi otomatis terkunci. |
| K9 | Periode yang sudah punya pembayaran tidak dapat dihapus dan nominalnya tidak dapat diubah. Jatuh tempo dapat diubah jika valid, dengan audit log. Jika nominal periode tanpa pembayaran diubah, semua nominal tagihan periode ikut diperbarui secara atomik. Periode yang pernah memiliki pembayaran (termasuk yang kemudian dihapus) tidak dihapus atau diubah nominalnya. |
| K10 | Anggota dengan riwayat tagihan atau pembayaran tidak dapat dihapus permanen, hanya dinonaktifkan. Anggota tanpa riwayat boleh dihapus. |
| K11 | Anggota nonaktif tidak dapat login dan tidak menerima tagihan baru. Tagihan lamanya tetap ada dan bisa dilunasi bendahara. |
| K12 | Bendahara tidak ditagih (tidak punya baris `members`). |
| K13 | Tagihan dibuat untuk semua anggota berstatus aktif saat periode dibuat. Anggota baru tidak menerima tagihan periode lampau. |
| K14 | Kode referensi otomatis: `REF-YYYYMMDD-INISIAL-NN` (NN nomor urut per tanggal dan inisial); unique, immutable, tidak digunakan kembali setelah penghapusan. Alokasi nomor dilakukan di bawah lock kas bersama sambil memperhitungkan referensi lama pada audit log. |
| K15 | Nota pengeluaran wajib saat tambah. Kolom `vendor_name` dan `invoice_number` opsional. Label "Terverifikasi Bendahara" tidak dipakai. |
| K16 | Kuitansi tampil sebagai modal sesuai desain, tanpa unduh PDF kuitansi individual pada MVP. Isi: data transaksi, nama anggota, nama bendahara pencatat. |
| K17 | Tombol Simulasi Prototype di login dihapus. Modal hapus anggota menyesuaikan K10. |
| K18 | Layar tanpa desain (detail, edit periode, edit pengeluaran) memakai pola modal yang sama. Navigasi mobile Bendahara: Beranda, Anggota, Tagihan, Bayar; Pengeluaran, Laporan, dan Keluar lewat hamburger menu. Anggota: Beranda, Iuran, Riwayat, Pengeluaran. |

## 3. Use case

**Publik:** melihat landing page, login.

**Bendahara:** kelola anggota (CRUD, nonaktifkan, cari, filter status); buat dan kelola periode tagihan; lihat tagihan dan tunggakan; catat, edit, hapus pembayaran; lihat kuitansi; kelola pengeluaran dan nota; dashboard keuangan dengan filter periode; laporan bulanan dengan ekspor PDF dan Excel.

**Anggota:** dashboard; iuran saya; riwayat pembayaran dan kuitansi pribadi; saldo kas; daftar pengeluaran dan nota. Read-only.

## 4. User flow utama

1. **Login:** isi email dan kata sandi → validasi → cek akun aktif → redirect `/dashboard` → diarahkan sesuai role.
2. **Tambah anggota:** modal → validasi → transaksi DB: buat `users` + `members` → catat audit → flash message.
3. **Buat periode:** pilih bulan, tahun, nominal, jatuh tempo → validasi unik bulan-tahun → transaksi DB: buat `billing_periods` + satu `bills` per anggota aktif; tolak penerbitan jika tidak terdapat anggota aktif.
4. **Catat pembayaran:** pilih tagihan belum bayar (termasuk menunggak) → nominal otomatis, tanggal, metode → transaksi DB dengan `lockForUpdate` pada tagihan → ambil lock kas bersama sebelum lock tagihan → cek belum ada pembayaran → buat kode referensi → simpan → status tagihan berubah otomatis.
5. **Catat pengeluaran:** isi form + unggah nota → validasi (tipe, MIME, ukuran ≤ 2 MB) → simpan file secara privat → transaksi dengan lock kas bersama → cek saldo mencukupi → simpan record dan audit; bersihkan file baru jika transaksi gagal.
6. **Lihat nota atau kuitansi:** route terautentikasi → policy → stream file atau modal.
7. **Laporan:** pilih bulan dan tahun → pratinjau → ekspor PDF atau Excel dari data yang sama (`ReportService`).

## 5. ERD

```mermaid
erDiagram
    users ||--o| members : "punya profil anggota"
    members ||--o{ bills : "memiliki"
    billing_periods ||--o{ bills : "menghasilkan"
    bills ||--o| payments : "dilunasi oleh"
    users ||--o{ payments : "mencatat"
    users ||--o{ expenses : "mencatat"
    users ||--o{ billing_periods : "membuat"
    users ||--o{ audit_logs : "melakukan"

    users {
        bigint id PK
        string name
        string email UK
        string password
        enum role
        string remember_token
    }
    members {
        bigint id PK
        bigint user_id FK,UK
        string phone
        date joined_at
        enum status
    }
    billing_periods {
        bigint id PK
        tinyint month
        smallint year
        bigint amount
        date due_date
        bigint created_by FK
    }
    bills {
        bigint id PK
        bigint billing_period_id FK
        bigint member_id FK
        bigint amount
    }
    payments {
        bigint id PK
        bigint bill_id FK,UK
        bigint amount
        date paid_at
        enum method
        string reference_code UK
        bigint recorded_by FK
    }
    expenses {
        bigint id PK
        date spent_at
        enum category
        string description
        bigint amount
        string vendor_name
        string invoice_number
        string receipt_path
        string receipt_original_name
        bigint recorded_by FK
    }
    audit_logs {
        bigint id PK
        bigint user_id FK
        string action
        string auditable_type
        bigint auditable_id
        json old_values
        json new_values
        timestamp created_at
    }
```

### Kardinalitas

| Relasi | Kardinalitas |
|---|---|
| users – members | 1 : 0..1 (bendahara tidak punya member) |
| members – bills | 1 : 0..N |
| billing_periods – bills | 1 : 1..N |
| bills – payments | 1 : 0..1 |
| users – payments / expenses / billing_periods | 1 : 0..N |
| users – audit_logs | 1 : 0..N |

## 6. Data dictionary

Semua tabel punya `created_at` dan `updated_at` kecuali `audit_logs` (hanya `created_at`). Tujuh tabel domain ini tidak menghitung tabel internal Laravel (session, cache, job, migration, password reset).
Nominal memakai integer Rupiah (`unsignedBigInteger`), tanpa float. Batasi input nominal agar aman dalam rentang integer PHP dan valid (> 0).

### users
| Kolom | Tipe | Null | Keterangan |
|---|---|---|---|
| id | bigint unsigned | tidak | PK |
| name | string(100) | tidak | Nama lengkap |
| email | string(150) | tidak | **UNIQUE**, email login |
| password | string | tidak | Hash bcrypt |
| role | enum(bendahara, anggota) | tidak | |
| remember_token | string(100) | ya | |

### members
| Kolom | Tipe | Null | Keterangan |
|---|---|---|---|
| id | bigint unsigned | tidak | PK |
| user_id | bigint unsigned | tidak | FK → users.id, **UNIQUE**, ON DELETE CASCADE |
| phone | string(20) | ya | |
| joined_at | date | tidak | Default hari ini |
| status | enum(aktif, nonaktif) | tidak | Default aktif; index |

### billing_periods
| Kolom | Tipe | Null | Keterangan |
|---|---|---|---|
| id | bigint unsigned | tidak | PK |
| month | tinyint unsigned | tidak | 1–12 |
| year | smallint unsigned | tidak | |
| amount | bigint unsigned | tidak | Harus > 0 (validasi) |
| due_date | date | tidak | |
| created_by | bigint unsigned | tidak | FK → users.id, RESTRICT |
|  |  |  | **UNIQUE (month, year)** |

### bills
| Kolom | Tipe | Null | Keterangan |
|---|---|---|---|
| id | bigint unsigned | tidak | PK |
| billing_period_id | bigint unsigned | tidak | FK → billing_periods.id, RESTRICT |
| member_id | bigint unsigned | tidak | FK → members.id, RESTRICT |
| amount | bigint unsigned | tidak | Salinan nominal periode (nominal historis) |
|  |  |  | **UNIQUE (billing_period_id, member_id)** |

Jatuh tempo diambil dari `billing_periods.due_date` (satu sumber, tidak diduplikasi). Status tidak punya kolom.

### payments
| Kolom | Tipe | Null | Keterangan |
|---|---|---|---|
| id | bigint unsigned | tidak | PK |
| bill_id | bigint unsigned | tidak | FK → bills.id, RESTRICT, **UNIQUE** (anti pembayaran ganda) |
| amount | bigint unsigned | tidak | Selalu = bills.amount |
| paid_at | date | tidak | Dasar laporan; index |
| method | enum(tunai, transfer_bank) | tidak | |
| reference_code | string(40) | tidak | **UNIQUE** |
| recorded_by | bigint unsigned | tidak | FK → users.id, RESTRICT |

### expenses
| Kolom | Tipe | Null | Keterangan |
|---|---|---|---|
| id | bigint unsigned | tidak | PK |
| spent_at | date | tidak | Index |
| category | enum(konsumsi, operasional, kegiatan, lainnya) | tidak | |
| description | string(255) | tidak | |
| amount | bigint unsigned | tidak | > 0 |
| vendor_name | string(150) | ya | |
| invoice_number | string(60) | ya | |
| receipt_path | string | tidak | Path di disk privat |
| receipt_original_name | string | tidak | Nama asli untuk tampilan |
| recorded_by | bigint unsigned | tidak | FK → users.id, RESTRICT |

### audit_logs
| Kolom | Tipe | Null | Keterangan |
|---|---|---|---|
| id | bigint unsigned | tidak | PK |
| user_id | bigint unsigned | ya | FK → users.id, SET NULL |
| action | string(20) | tidak | created / updated / deleted |
| auditable_type | string(50) | tidak | payment / expense / billing_period / member |
| auditable_id | bigint unsigned | tidak | Tanpa FK (record bisa sudah terhapus) |
| old_values | json | ya | |
| new_values | json | ya | |
| created_at | timestamp | tidak | |

### Urutan migration
1. users (bawaan Laravel, tambah `role`) → 2. members → 3. billing_periods → 4. bills → 5. payments → 6. expenses → 7. audit_logs.

## 7. Eloquent relationships

- `User`: hasOne `Member`; hasMany `Payment` (recorded_by), `Expense` (recorded_by).
- `Member`: belongsTo `User`; hasMany `Bill`; hasManyThrough `Payment` via `Bill`.
- `BillingPeriod`: hasMany `Bill`; belongsTo `User` (creator).
- `Bill`: belongsTo `BillingPeriod`, `Member`; hasOne `Payment`. Scope `lunas()`, `belumLunas()`, `menunggak()`, accessor `status`.
- `Payment`: belongsTo `Bill`, `User` (recorder).
- `Expense`: belongsTo `User` (recorder).

## 8. Kebijakan penghapusan

| Data | Aturan |
|---|---|
| Anggota | Hapus hanya jika tanpa tagihan dan pembayaran; selain itu nonaktifkan |
| Periode | Hapus hanya jika tidak ada pembayaran pada tagihan periode itu (tagihan ikut dihapus dalam transaksi) |
| Pembayaran | Boleh dihapus bendahara (dengan audit log, saldo tidak boleh negatif); tagihan kembali Belum Lunas atau Menunggak otomatis |
| Pengeluaran | Boleh dihapus (audit log); file nota historis disimpan privat untuk kebutuhan audit |
| Akun bendahara | Tidak ada fitur hapus |

## 9. Satu sumber perhitungan keuangan (`CashService`)

| Metode | Rumus |
|---|---|
| `totalIncome(from?, to?)` | SUM payments.amount menurut `paid_at` |
| `totalExpense(from?, to?)` | SUM expenses.amount menurut `spent_at` |
| `balance(asOf?)` | income − expense, kumulatif |
| `openingBalance(month, year)` | balance sebelum tanggal 1 bulan itu |
| `unpaidTotal()` | SUM bills.amount tanpa pembayaran |
| `overdueTotal()` | SUM bills.amount tanpa pembayaran dengan `due_date < today` |
| `statusCounts(period)` | jumlah Lunas / Belum Lunas / Menunggak |

Dashboard, halaman laporan, PDF, dan Excel memakai service ini (serta ReportService untuk rincian transaksi). Saat membaca laporan, kalkulasikan detail dan ringkasan pada snapshot transaksi baca yang konsisten. Semua operasi yang mengubah kas (pembayaran, pengeluaran, koreksi/penghapusan) menggunakan DB transaction dan satu lock bersama pada baris akun Bendahara tunggal yang tidak dapat dihapus; lock kas diambil sebelum lock record terkait. Validasi saldo setelah lock. Tolak pembayaran/pengeluaran bertanggal masa depan; untuk koreksi bertanggal lampau, saldo saat ini tidak boleh negatif. Jika diperlukan larangan saldo negatif historis per tanggal, konfirmasi kebijakan tambahan sebelum rilis produksi.

## 10. Arsitektur MVC dan struktur folder

```
app/
├── Enums/            Role, MemberStatus, PaymentMethod, ExpenseCategory, BillStatus
├── Http/
│   ├── Controllers/
│   │   ├── LandingController.php
│   │   ├── Auth/LoginController.php
│   │   ├── DashboardRedirectController.php
│   │   ├── ReceiptController.php          (kuitansi + nota, dipakai kedua role)
│   │   ├── Bendahara/   DashboardController, MemberController, BillController,
│   │   │                BillingPeriodController, PaymentController,
│   │   │                ExpenseController, ReportController
│   │   └── Anggota/     DashboardController, MyBillController,
│   │                    PaymentHistoryController, ExpenseController
│   ├── Middleware/      EnsureRole, EnsureActiveMember
│   └── Requests/        StoreMemberRequest, UpdateMemberRequest, StorePeriodRequest,
│                        StorePaymentRequest, UpdatePaymentRequest,
│                        StoreExpenseRequest, UpdateExpenseRequest
├── Models/              User, Member, BillingPeriod, Bill, Payment, Expense, AuditLog
├── Policies/            PaymentPolicy, ExpensePolicy
├── Services/            BillingService, PaymentService, ExpenseService,
│                        CashService, ReportService, AuditLogger
└── Exports/             MonthlyReportExport
database/
├── migrations/
└── seeders/             DatabaseSeeder, UserSeeder, DemoDataSeeder
resources/
├── css/app.css          (Tailwind + design tokens)
├── js/app.js
└── views/
    ├── layouts/         app.blade.php (sidebar + topbar + bottom nav pada Phase 3), guest.blade.php (fondasi Phase 2)
    ├── components/      ui/ (button, card, badge, modal, table, input, stat-card, empty-state, flash)
    ├── landing/
    ├── auth/
    ├── bendahara/       dashboard, members, bills, payments, expenses, reports
    ├── anggota/         dashboard, bills, payments, expenses
    └── pdf/             report.blade.php
routes/                  web.php, bendahara.php, anggota.php
tests/Feature/           Auth, Member, Billing, Payment, Expense, Cash, Report
```

Alur: **Route → Middleware → FormRequest (validasi) → Controller (tipis) → Service (logika bisnis + transaksi) → Model (Eloquent) → View (Blade)**.

## 11. Struktur route

Route privat dalam auth + EnsureActiveMember; route publik tidak memakai middleware tersebut. Logout tetap bisa diakses pengguna yang terautentikasi agar akun yang dinonaktifkan bisa keluar. Prefix dan role:

**Publik:** `GET /` landing · `GET /login` · `POST /login` (guest). **Terautentikasi:** `POST /logout` · `GET /dashboard` (redirect sesuai role).

**Bendahara** (`/bendahara`, middleware `role:bendahara`, nama `bendahara.*`):

| Method | URI | Aksi |
|---|---|---|
| GET | /dashboard?periode=YYYY-MM | dashboard |
| GET, POST | /anggota | index (cari, filter, paginate), store |
| GET, PUT, DELETE | /anggota/{member} | show, update, destroy |
| PATCH | /anggota/{member}/status | nonaktifkan / aktifkan |
| GET | /tagihan?bulan&tahun&status&q | daftar tagihan per periode |
| GET | /tagihan/{bill} | detail tagihan |
| POST | /periode-tagihan | buat periode + tagihan |
| PUT, DELETE | /periode-tagihan/{period} | ubah jatuh tempo/nominal, hapus |
| GET, POST | /pembayaran | index, store |
| GET, PUT, DELETE | /pembayaran/{payment} | show, update, destroy |
| GET, POST | /pengeluaran | index, store |
| GET, PUT, DELETE | /pengeluaran/{expense} | show, update, destroy |
| GET | /laporan?bulan&tahun | pratinjau |
| GET | /laporan/pdf, /laporan/excel | ekspor |

**Anggota** (`/anggota`, middleware `role:anggota`, nama `anggota.*`): `GET /dashboard`, `/iuran-saya`, `/riwayat-pembayaran`, `/pengeluaran`.

**Bersama** (policy): `GET /kuitansi/{payment}` (modal), `GET /nota/{expense}` (stream file privat).

Edit memakai modal yang sama dengan tambah, data diisi dari record, tanpa route `create`/`edit` terpisah.

## 12. Keamanan ringkas

Hash password, regenerasi session saat login, invalidate session dan regenerasi CSRF saat logout, pembatasan percobaan login, verifikasi status member aktif pada setiap request privat, sesi + CSRF, FormRequest, `$fillable`, Blade escaping, parameter binding Eloquent, middleware role + policy di server, upload divalidasi (ekstensi, MIME, ukuran) dan disimpan di `storage/app/private` dengan nama acak, `.env` tidak masuk Git, `.env.example` disediakan.

## 13. Pembagian tugas dan Git

**Branch:** `main` (stabil, untuk demo) ← `develop` (integrasi) ← `feature/<modul>`. Aturan: PR ke `develop`, minimal direview pasangan, `develop` → `main` saat akhir tiap phase.

| Urutan | Branch | Pemilik | Bergantung pada |
|---|---|---|---|
| 1 | `feature/foundation` (setup Laravel, semua migration, model, enum, seeder, layout, komponen UI dasar) | Anggota 1 | — |
| 2 | `feature/auth-rbac` | Anggota 1 | foundation |
| 3a | `feature/members` | Anggota 1 | auth |
| 3b | `feature/billing` | Anggota 2 | foundation (seeder anggota) |
| 4a | `feature/expenses` | Anggota 1 | auth |
| 4b | `feature/payments` | Anggota 2 | billing |
| 5 | `feature/cash-dashboard` (`CashService`, dashboard) | Anggota 1 (bendahara) + Anggota 2 (halaman anggota) | payments, expenses |
| 6 | `feature/reports` | bersama (Anggota 2 utama) | `CashService` |
| 7 | `feature/landing-page` | bersama | foundation (bisa paralel kapan saja) |
| 8 | `feature/testing-docs` | bersama | semua |

**Menghindari konflik:** semua migration, model, dan enum dibuat sekali di `foundation` sehingga tidak ada yang mengubah skema bersamaan. Menu sidebar dan bottom nav sudah memuat semua item sejak awal. Setiap modul punya controller, request, service, dan folder view sendiri. `routes/bendahara.php` dibagi blok berlabel per modul. `CashService` dan audit logger dasar dibuat di `foundation` agar dashboard dan laporan memanggil nama metode yang sama.

## 14. Rencana seeder (lokal)

- Seeder opsional khusus development lokal, aktif hanya jika `APP_ENV=local` dan `KASKITA_DEMO=true`, dengan password demo ditentukan pengguna melalui .env (tidak masuk Git).
- 1 akun bendahara dan 30 akun anggota fiktif. Asumsi hanya satu Bendahara untuk satu kelompok.
- Dua periode dengan tanggal jatuh tempo yang berbeda. Bulan lalu: 28 lunas, 2 menunggak (Rp300.000). Bulan ini: 26 lunas, 4 belum lunas (Rp600.000), jatuh tempo akhir bulan. Total belum dibayar lintas periode Rp900.000 dan menunggak Rp300.000.
- Pendapatan bulan ini Rp3.900.000; pendapatan bulan lalu Rp4.200.000; tiga pengeluaran demo bulan ini Rp450.000, Rp225.000 dan Rp575.000 dengan bukti nota ilustrasi (Rp1.250.000). Saldo kumulatif Rp6.850.000.
- Snapshot dashboard contoh pada Figma adalah ilustrasi; tidak mengharuskan angka hardcoded. Persentase pelunasan bulan ini 26/30 = 86,67%, bukan 80%.
- Dilarang menjalankan data seeder demo pada database produksi atau database yang telah memiliki data pengguna. Seeder tidak menghapus data yang telah ada.

## 15. Rencana acceptance test

| ID | Skenario | Expected result |
|---|---|---|
| F-01 | Migration database kosong | 7 tabel domain, plus tabel internal Laravel |
| F-02 | Seeder lokal aktif dan password disediakan | 31 akun, 30 anggota, 2 periode, 60 tagihan, 54 pembayaran, 3 pengeluaran |
| F-03 | Saldo dan perhitungan status seeder | Rp6.850.000, total belum dibayar Rp900.000, tunggakan Rp300.000 |
| A-01 | Anggota mengakses route Bendahara/riwayat orang lain | Ditolak di server |
| A-02 | Anggota dinonaktifkan saat masih login | Request privat berikutnya ditolak; riwayat tetap |
| B-01 | Periode ganda / pembayaran ganda | Ditolak melalui constraint dan validasi |
| B-02 | Status pada hari jatuh tempo dan H+1 | Belum Lunas lalu Menunggak jika tanpa pembayaran |
| P-01 | Pembayaran sebagian atau berlebih | Ditolak |
| P-02 | Dua pencatatan kas bersamaan | Lock dan transaksi mencegah duplikasi atau saldo negatif |
| P-03 | Hapus pembayaran | Audit tersimpan, status berubah otomatis, saldo diverifikasi |
| E-01 | Bukti nota tidak ada atau tipe/ukuran salah | Ditolak |
| E-02 | Akses nota tanpa login | Ditolak |
| R-01 | Tagihan bulan lalu dibayar bulan ini | Pemasukan masuk bulan transaksi aktual |
| R-02 | Laporan web, PDF, Excel | Angka sama untuk snapshot/parameter yang sama |
| U-01 | Desktop dan mobile | Semua menu dan fungsi terjangkau tanpa overflow |

## 16. Keputusan teknis yang perlu diverifikasi saat setup

Versi PHP pengguna 8.5; Laravel 13 menjadi target. Cek hasil Composer dan npm pada laptop sebelum menggunakan package laporan. Kebutuhan ekstensi: PDO MySQL, SQLite untuk tes terisolasi, mbstring, fileinfo, zip, gd, curl, dom/xml. Jangan menggunakan database utama untuk RefreshDatabase test.

Package tahap ini menyediakan code foundation dan installer skeleton resmi Laravel. Authentication/RBAC, CRUD, dashboard riil, laporan, dan landing page final dilanjutkan pada phase berikutnya; label fitur Phase 2 tidak berarti modul telah diimplementasikan atau diuji runtime.

