![Logo PNJ PRIME](public/assets/logo.PNG)

# PNJ PRIME

**Product Research Innovation and Market Excellence** adalah platform marketplace digital Politeknik Negeri Jakarta untuk hilirisasi produk, jasa, dan fasilitas PNJ.

## Daftar Isi

- [Tentang dan fitur](#tentang-dan-fitur)
- [Tim pengembang](#tim-pengembang)
- [Tampilan aplikasi](#tampilan-aplikasi)
- [Teknologi dan arsitektur](#teknologi-dan-arsitektur)
- [Struktur folder](#struktur-folder)
- [Dokumentasi kode](#dokumentasi-kode)
- [Instalasi](#instalasi)
- [Akun dan hak akses](#akun-dan-hak-akses)
- [User Guide](#user-guide)
- [API](#api)
- [Pengujian](#pengujian)
- [Lisensi](#lisensi)

## Tentang dan fitur

PNJ PRIME menghubungkan pengguna dengan produk dan layanan unit PNJ: katalog dan kurasi, pengajuan dan pemesanan, penjadwalan fasilitas, verifikasi dan persetujuan, pembayaran, pengiriman, laporan, pajak, serta audit administratif.

### Latar Belakang

Produk inovasi, jasa, dan fasilitas yang dihasilkan unit PNJ memerlukan sarana yang mudah diakses oleh calon pengguna. Proses yang tersebar antara komunikasi, pengajuan, verifikasi, pembayaran, dan pencatatan juga memerlukan koordinasi agar perkembangan setiap permintaan dapat dipantau.

### Solusi yang Ditawarkan

PNJ PRIME menyediakan satu aplikasi web untuk menampilkan katalog dan mendukung alur dari pengajuan hingga pemantauan pesanan. Pengguna dapat menelusuri layanan dan mengajukan kebutuhan, sementara petugas dan pengelola memperoleh akses ke fungsi verifikasi, pengelolaan katalog, dan pemantauan sesuai haknya.

### Tujuan Proyek

- Memudahkan masyarakat, industri, mitra, dan sivitas akademika menemukan produk, jasa, dan fasilitas PNJ.
- Mendukung pengelola unit dan RTPU dalam pengelolaan katalog, pengajuan, transaksi, serta pelaporan.
- Memberikan informasi status yang dapat dipantau oleh pengguna dan pihak yang berwenang.

### Fitur Unggulan

| Fitur | Deskripsi |
| --- | --- |
| Autentikasi & keamanan | Login lokal dan OTP melalui email. |
| Kontrol akses | Pembatasan berdasarkan role, fitur, dan permission. |
| Katalog terintegrasi | Produk, jasa, dan fasilitas dalam satu katalog. |
| Pengajuan & verifikasi | Customer mengajukan kebutuhan dan Admin RTPU melakukan verifikasi. |
| Pembayaran fleksibel | Midtrans dan transfer manual sesuai alur transaksi. |
| Notifikasi | Notifikasi in-app dan email. |
| Konflik jadwal sewa | Pemeriksaan benturan jadwal reservasi fasilitas. |
| Pickup/pengambilan | Proses pengambilan dengan foto. |
| Laporan & monitoring | Pemantauan dan laporan untuk Direktur sesuai hak akses. |
| Manajemen data master | Pengelolaan data master sesuai kewenangan. |
| Verifikasi akun pengelola | Pemeriksaan akun pengelola oleh pihak berwenang. |
| Kelola pengguna | Pengelolaan pengguna oleh Super Admin. |
| API v1 | Autentikasi, katalog, dan pengajuan melalui API. |

Ketersediaan integrasi eksternal bergantung pada konfigurasi dan layanan penyedia; data simulasi bukan bukti transaksi nyata.

### Integrasi Eksternal

| Integrasi | Status berdasarkan audit |
| --- | --- |
| Midtrans (pembayaran) | Terimplementasi; aktivasi bergantung pada konfigurasi. |
| RajaOngkir (ongkir JNE) | Terimplementasi; aktivasi bergantung pada konfigurasi. |
| Google OAuth | Bersyarat pada konfigurasi. |
| SSO PNJ | Belum aktif. |
| Email (Laravel Notification) | Terimplementasi; pengiriman bergantung pada konfigurasi. |
| Excel (PhpSpreadsheet) | Terimplementasi. |
| Puppeteer | Tercantum sebagai dependensi; penggunaan operasional belum diverifikasi. |

Status implementasi tidak membuktikan bahwa layanan aktif atau telah diuji pada lingkungan produksi.

### Rencana Pengembangan

| Prioritas | Fitur |
| --- | --- |
| Tinggi | Pemeriksaan keunikan NIK/NPWP. |
| Tinggi | Antrean verifikasi prioritas. |
| Sedang | Detail permohonan pengelola. |
| Sedang | Riwayat status. |
| Sedang | Kalender jadwal. |
| Rendah | Ulasan & evaluasi layanan. |

Rencana ini tidak memerlukan API berbayar baru; rincian dan cakupan pengembangannya perlu ditetapkan.

## Tim pengembang

1. Muhammad Irzaldi Alamsyah
2. Muhammad Fatih Ammario Seno Riyadi
3. Hari Bernardo
4. Ahmad Raihan
5. Christino Hirasdo Wiryawan

Pembagian peran berikut mengacu pada SDPLN proyek:

| Nama | Peran |
| --- | --- |
| Muhammad Irzaldi Alamsyah | Team Leader, Integrator & Frontend Programmer |
| Muhammad Fatih Ammario Seno Riyadi | System Analyst |
| Hari Bernardo | Backend Programmer |
| Ahmad Raihan | UI/UX Designer & Frontend Programmer |
| Christino Hirasdo Wiryawan | Business Analyst & Tester |

## Tampilan aplikasi

1. [Login](Image%20Tampilan%20Aplikasi/01_login.png)
2. [Katalog customer](Image%20Tampilan%20Aplikasi/02_katalog_customer.png)
3. [Pengajuan customer](Image%20Tampilan%20Aplikasi/03_pengajuan_customer.png)
4. [Dashboard RTPU](Image%20Tampilan%20Aplikasi/04_dashboard_rtpu.png)
5. [Antrean persetujuan katalog](Image%20Tampilan%20Aplikasi/07_antrean_persetujuan_katalog.png)
6. [Dashboard direktur](Image%20Tampilan%20Aplikasi/09_dashboard_direktur.png)
7. [Kelola akun](Image%20Tampilan%20Aplikasi/10_kelola_akun.png)

### Cuplikan tampilan

![Katalog customer](Image%20Tampilan%20Aplikasi/02_katalog_customer.png)

*Katalog customer — penelusuran produk dan layanan.*

![Dashboard Admin RTPU](Image%20Tampilan%20Aplikasi/04_dashboard_rtpu.png)

*Dashboard Admin RTPU — ringkasan aktivitas operasional.*

![Kelola akun](Image%20Tampilan%20Aplikasi/10_kelola_akun.png)

*Kelola akun — tampilan manajemen pengguna.*

Screenshot merupakan dokumentasi tampilan; kesesuaiannya dengan versi aplikasi yang sedang dijalankan perlu diperiksa kembali.

### Video Demo

📹 **[Demo PNJ PRIME](https://youtu.be/dFBPmj64Zck?si=JCyRYGXxXFUNnAI1)**

## Teknologi dan arsitektur

| Komponen | Teknologi |
| --- | --- |
| Backend | PHP, Laravel 13, Laravel Sanctum |
| Frontend | React 18, Inertia.js 2, Tailwind CSS 3, Vite 8 |
| Database | PostgreSQL dengan ekstensi `btree_gist` |
| Pembayaran dan pengiriman | Midtrans Snap dan RajaOngkir |
| Pengujian | PHPUnit dan Vitest |

Aplikasi berbentuk monolit Laravel dengan antarmuka React melalui Inertia. Alur backend mengikuti route → middleware → controller → FormRequest/policy → service → model. Middleware dan policy membatasi akses; service menangani aturan bisnis dan transisi status. Data transaksi menyimpan snapshot nilai terkait. PostgreSQL digunakan untuk integritas data termasuk constraint jadwal berbasis `btree_gist`.

Direktori utama: `app/` untuk backend, `routes/` untuk route, `database/` untuk migrasi dan seeder, `resources/js/` untuk frontend, dan `tests/` untuk pengujian. Lihat `composer.json`, `composer.lock`, `package.json`, dan lockfile npm untuk dependensi.

### Alasan penggunaan teknologi

| Teknologi | Peran dalam proyek |
| --- | --- |
| Laravel dan Eloquent | Menyediakan kerangka aplikasi, autentikasi, validasi, akses data, dan fasilitas pengujian dalam satu monolit. |
| React dan Inertia | Menyusun antarmuka interaktif sambil menggunakan routing dan controller Laravel. |
| Tailwind CSS dan Vite | Mendukung penyusunan antarmuka berbasis utility dan pengelolaan aset frontend. |
| PostgreSQL dan `btree_gist` | Menyediakan penyimpanan relasional dan constraint untuk mendukung integritas jadwal. |
| PHPUnit dan Vitest | Mendukung pengujian backend dan komponen frontend secara terpisah. |

### System Architecture

```text
Browser
  │
  ▼
React + Inertia ──► Laravel: route, middleware, controller
                         │
                         ▼
                    Policy dan service
                    │              │
                    ▼              ▼
                 Eloquent     Midtrans / RajaOngkir
                    │          (sesuai konfigurasi)
                    ▼
                PostgreSQL

Scheduler dan queue worker Laravel menjalankan tugas latar belakang.
```

### Database Schema

Ringkasan berikut menggambarkan entitas utama, bukan seluruh tabel atau diagram fisik lengkap:

| Entitas | Relasi dan fungsi utama |
| --- | --- |
| `users` | Menyimpan pengguna; terkait sebagai pemilik katalog atau pembeli pengajuan/pesanan. |
| `product_categories` dan `products` | Kategori dapat memiliki induk; produk terhubung ke kategori dan pemilik. |
| `pengajuan` | Menghubungkan pembeli dengan produk atau layanan yang diajukan. |
| `orders` dan `order_items` | Menyimpan pesanan terkait pengajuan serta rincian item dan snapshot harga. |
| `invoices` dan `invoice_lines` | Menyimpan tagihan/kuitansi dan baris rinciannya; invoice dapat terkait pesanan. |
| `payments` dan `payment_proofs` | Mencatat pembayaran gateway dan bukti transfer pada alur terkait. |
| `room_bookings` | Menyimpan reservasi fasilitas yang terkait produk dan pengajuan. |
| `tax_rates` dan `audit_logs` | Menyimpan tarif pajak serta catatan aktivitas sesuai alur aplikasi. |

Definisi kolom, constraint, dan relasi lengkap terdapat pada migrasi dan model di repositori.

## Image Diagram

### Database Schema (Entity Relationship Diagram)

![ERD](Image%20Tampilan%20Aplikasi/ERD.png)

*Gambar 1: Entity Relationship Diagram (ERD) PNJ PRIME*

### Class Diagram

![Class Diagram](Image%20Tampilan%20Aplikasi/ClassDiagram.png)

*Gambar 2: Class Diagram PNJ PRIME*

## Struktur folder

```text
pnj-prime/
├── app/
│   ├── Enums/                 # Nilai dan status domain
│   ├── Http/
│   │   ├── Controllers/       # Controller web dan API
│   │   ├── Middleware/        # Pemeriksaan role, fitur, dan permission
│   │   ├── Requests/          # Validasi permintaan
│   │   └── Resources/         # Transformasi respons API
│   ├── Models/                # Model dan relasi Eloquent
│   ├── Policies/              # Otorisasi tingkat objek
│   └── Services/              # Aturan bisnis dan integrasi
├── bootstrap/app.php          # Registrasi middleware dan penanganan exception
├── config/                    # Konfigurasi layanan
├── database/migrations/       # Migrasi skema
├── database/seeders/          # Data awal dan simulasi
├── resources/js/              # Antarmuka React/Inertia
├── resources/css/             # Stylesheet
├── routes/                    # Route web, API, dan scheduler
├── tests/                     # Pengujian backend dan frontend
├── composer.json              # Dependensi PHP
├── package.json               # Dependensi dan skrip frontend
└── phpunit.xml                # Konfigurasi pengujian PHPUnit
```

## Dokumentasi kode

### Modul utama backend

| File | Fungsi utama |
| --- | --- |
| `app/Http/Controllers/Api/V1/AuthController.php` | Login API, profil pengguna, dan pencabutan token Sanctum. |
| `app/Http/Controllers/Api/V1/CatalogController.php` | Menyediakan daftar dan detail katalog API. |
| `app/Http/Controllers/Api/V1/PengajuanController.php` | Menghitung quote dan mengelola pengajuan melalui API. |
| `app/Http/Controllers/Api/MidtransWebhookController.php` | Memvalidasi dan memproses notifikasi pembayaran Midtrans. |
| `app/Models/User.php` | Model pengguna, peran, dan pemeriksaan hak akses. |
| `app/Models/Product.php` | Model katalog dan logika tipe layanan serta ketersediaan. |
| `app/Models/Pengajuan.php` | Model pengajuan dan informasi statusnya. |
| `app/Models/Order.php` | Model pesanan dan relasi transaksi. |
| `app/Services/PricingService.php` | Perhitungan harga dan snapshot rincian pengajuan. |
| `app/Services/TaxService.php` | Perhitungan pajak. |
| `app/Services/RoomBookingService.php` | Reservasi fasilitas dan penanganan bentrok jadwal. |
| `app/Services/PengajuanWorkflow.php` | Transisi status pengajuan dan sinkronisasi terkait. |
| `app/Services/InvoiceService.php` | Penerbitan invoice dan kuitansi sesuai alur transaksi. |

### Contoh cuplikan kode controller

Cuplikan berikut berasal dari `app/Http/Controllers/Api/V1/AuthController.php`, metode `me()`. Metode ini mengembalikan pengguna terautentikasi melalui `UserResource`:

```php
public function me(Request $request): JsonResponse
{
    return response()->json([
        'success' => true,
        'user' => new UserResource($request->user()),
    ], Response::HTTP_OK);
}
```

### Middleware autentikasi dan otorisasi

- `auth` memerlukan pengguna terautentikasi; route API yang ditandai `auth:sanctum` menggunakan autentikasi Sanctum.
- `EnsureRole` (`role:`) membandingkan role pengguna dengan daftar role yang diizinkan. Penolakan dicatat dalam audit dan menghasilkan respons 403; pengguna tanpa sesi diarahkan ke login.
- `EnsurePermission` (`permission:`) memeriksa kombinasi fitur dan aksi melalui `User::canDo()`. Penolakan diaudit; Super Admin memiliki bypass pada pemeriksaan granular.
- `EnsureFitur` (`fitur:`) menolak fitur yang secara eksplisit dinonaktifkan, termasuk untuk Super Admin. Jika baris fitur tidak ditemukan, implementasi saat ini mengizinkan permintaan lewat; middleware ini bukan pengganti autentikasi atau permission.
- Policy menangani izin tingkat objek, seperti kepemilikan atau cakupan data. Middleware yang berlaku berbeda menurut route; lihat `routes/web.php`, `routes/api.php`, dan `bootstrap/app.php`.

## Pedoman Kode

### PHP (Laravel 13, PHP 8.4)

| Aturan | Contoh / Perintah |
| --- | --- |
| **Strict types** | `declare(strict_types=1);` tiap file |
| **Return types** | Wajib semua fungsi/metode |
| **Constructor promotion** | `public function __construct(private Service $service) {}` |
| **Blok kontrol** | `if (...) { }` selalu pakai kurung kurawal |
| **PHPDoc array shape** | `/** @param array{id: int, name: string} $data */` |
| **Enum** | Backed enum `app/Enums/`, key TitleCase: `PengajuanStatus::Pending` |
| **Format** | `vendor/bin/pint --dirty --format agent` |
| **Static analysis** | `vendor/bin/phpstan analyse` (Level 1) |

### Konvensi Penamaan

| Konteks | Konvensi | Contoh |
| --- | --- | --- |
| **PHP: Model `$fillable` / DB kolom** | `snake_case` | `is_active`, `ktp_number`, `email_verified_at`, `tax_rate` |
| **PHP: Enum backed values** | `snake_case` (key `TitleCase`) | `PengajuanStatus::MenungguVerifikasi` |
| **PHP: Variabel / method / property** | `camelCase` | `$fillable`, `casts()`, `normalizeRole()` |
| **PHP: Class / Interface** | `PascalCase` | `User`, `PengajuanWorkflow`, `TaxService` |
| **PHP: Konstanta** | `SCREAMING_SNAKE_CASE` | `ROLES`, `ROLE_KEYS`, `MENUS` |
| **JS/React: Variabel / fungsi / props** | `camelCase` | `filterMenuByFitur`, `activeKeys`, `roleLabel` |
| **JS/React: Component file** | `PascalCase` | `DashboardLayout.jsx`, `Button.jsx` |
| **JS/React: Config object keys** | `camelCase` | `{ key: 'dashboard', label: 'Dashboard' }` |
| **Route / page key** | `dot.notation` | `rtpu.dashboard`, `pengelola.produk.index` |
| **DB: Tabel** | `snake_case` plural | `users`, `product_categories`, `room_bookings` |
| **DB: Kolom** | `snake_case` | `shipping_fee`, `payment_track`, `unit_price` |

### Arsitektur Backend (Wajib)

```
Route → Middleware (auth·role·fitur·permission)
      → Controller (<60 baris) → FormRequest → Policy → Service → Model
```

| Komponen | Aturan | Lokasi |
| --- | --- | --- |
| Controller | Hanya delegasikan, tanpa logika bisnis | `app/Http/Controllers/` |
| Validasi | FormRequest | `app/Http/Requests/` |
| Otorisasi objek | Policy | `app/Policies/` |
| Logika bisnis | Service | `app/Services/` |
| Respons API | Eloquent API Resource | `app/Http/Resources/Api/V1/` |
| Exception | Terpusat, no try/catch di controller | `bootstrap/app.php` |

### Keuangan & Konkuren (Kritis)

| Aturan | Implementasi |
| --- | --- |
| **Uang** | `unsignedBigInteger` (integer Rupiah), no float/decimal |
| **Snapshot** | Simpan `tax_rate`, `shipping_fee`, `payment_track`, `unit_price` di order/invoice |
| **Transaksi** | `DB::transaction()` bungkus multi-step state change |
| **Audit** | `AuditLogger` dalam transaksi yg sama |
| **Stok** | `UPDATE ... WHERE stock >= qty` (atomic, no read-modify-write) |
| **Booking** | `btree_gist` exclusion constraint; catch `SQLSTATE 23P01` → validasi ID |

### Frontend (Inertia v2 + React 18 + Tailwind v3)

| Area | Standar |
| --- | --- |
| **Primitif UI** | `resources/js/Components/ui/` (Button, Card, Badge, Table, Modal, Tabs) |
| **Design token** | `DESIGN.md`, `tailwind.config.js`, `resources/css/app.css` — variabel CSS semantik only |
| **Pola** | Ziggy `route()`, Inertia `useForm`/`router`, shared props (`auth`, `flash`, `active_fitur`) |
| **Helper** | `resources/js/lib/` (`money.js`, `statuses.js`, `roles.js`, `sso.js`) |
| **Lokalisasi** | Indonesia di UI & `lang/id/` via `__()` |

### Database & Migrasi

- **PostgreSQL only** — no SQLite/MySQL branch
- **Forward-only** — jangan edit migrasi applied
- **PK/FK**: `bigint` (`$table->id()` / `foreignId()`), no `uuid` FK → `bigint`
- **Draft migrasi** (`2026_10_13_*`) blokir `migrate:fresh` → arsipkan ke `draft_schema/`
- **Search**: `ILIKE` atau `whereLike(..., caseSensitive: false)`

### Keamanan

| Layer | Implementasi |
| --- | --- |
| **1. Auth** | `auth` middleware |
| **2. RBAC** | `role:` / `fitur:` / `permission:` middleware (`EnsureRole`, `EnsureFitur`, `EnsurePermission`) |
| **3. Policy** | Object-level (ownership/unit scope), `User::canDo()` — Super Admin bypass |
| **File privat** | Disk `local` (`storage/app/private`), `'serve' => false`, akses via `berkas.show` |
| **PII** | Jangan ekspos `ktp_number`, `npwp_number`, `nik_npwp`, phone di API/export; cast `encrypted` |
| **Secrets** | No log OTP/token/OAuth; `dontFlash` di `bootstrap/app.php` |

### Gerbang Verifikasi (Pre-commit)

```bash
vendor/bin/pint --dirty --format agent && vendor/bin/phpstan analyse && php artisan test --compact && npx vitest run && npm run build
```

## Instalasi

### Prasyarat

- PHP 8.4 dengan ekstensi yang diperlukan Composer dan PostgreSQL, termasuk `pdo_pgsql`.
- Composer 2, Node.js dan npm yang kompatibel dengan lockfile.
- PostgreSQL dan izin untuk menggunakan ekstensi `btree_gist`.

### Penyiapan

1. Clone repositori, masuk ke direktori proyek, dan pasang dependensi:

   ```bash
   composer install
   npm ci
   ```

2. **Hanya jika `.env` belum ada**, buat dari contoh dan buat kunci aplikasi:

   ```bash
   if [ ! -f .env ]; then cp .env.example .env && php artisan key:generate; fi
   ```

   Jangan menimpa `.env` atau mengganti `APP_KEY` pada instalasi yang sudah memiliki data terenkripsi. Jangan memasukkan kredensial ke repositori.

3. Buat database PostgreSQL khusus pengembangan dan atur `DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, dan `DB_PASSWORD` di `.env`. Pastikan database yang dipilih benar dan buat cadangan sebelum migrasi terhadap database yang sudah berisi data.

4. Tinjau status dan kompatibilitas migrasi sebelum menjalankannya:

   ```bash
   php artisan migrate:status
   php artisan migrate
   ```

   **Perhatian:** migrasi draft `2026_10_13_*` diketahui dapat menghambat instalasi baru PostgreSQL karena ketidakcocokan tipe kunci. Selesaikan masalah migrasi sesuai kebijakan proyek sebelum melanjutkan; jangan menjalankan perintah destruktif pada database yang berisi data. Tinjau dan setujui seeder sebelum dijalankan.

5. Untuk integrasi, konfigurasikan `MIDTRANS_SERVER_KEY`, `MIDTRANS_CLIENT_KEY`, `MIDTRANS_IS_PRODUCTION`, `RAJAONGKIR_API_KEY`, dan `RAJAONGKIR_ORIGIN_CITY` sesuai lingkungan. Gunakan kredensial sandbox untuk pengembangan; webhook Midtrans memerlukan URL HTTPS publik.

Jalankan pada terminal terpisah:

```bash
php artisan serve
npm run dev
```

Buka `http://localhost:8000`. Untuk tugas terjadwal gunakan `php artisan schedule:work` setelah meninjau tugas dan database. Untuk membangun aset produksi jalankan `npm run build`.

## Akun dan hak akses

PNJ PRIME memiliki enam kelompok aktor dengan hak akses utama sebagai berikut:

| Aktor | Hak akses utama |
| --- | --- |
| Customer | Menelusuri katalog, membuat dan memantau pengajuan, serta melakukan pembayaran sesuai alur yang tersedia. |
| Admin Pengelola | Mengelola katalog dan pesanan sesuai cakupan akun; varian P3M juga mengelola arsip produk unggulan. |
| Admin RTPU | Mengelola layanan dan metode pembayaran, memverifikasi akun pengelola, katalog, pesanan dan pembayaran, serta memantau status dan laporan. |
| Pimpinan RTPU | Memverifikasi akun pengelola dan produk sesuai antrean, serta mengakses pemantauan, riwayat, dan laporan. |
| Direktur | Memantau dashboard, katalog, pesanan, dan riwayat. |
| Super Admin | Mengelola pengguna, hak akses, fitur, dan kategori. |

Admin Pengelola merupakan kelompok aktor yang mencakup role `admin_pengelola`, `admin_jurusan`, dan `admin_p3m`; implementasi menyimpan delapan nilai role secara keseluruhan. Hak akses aktual bergantung pada role, fitur aktif, permission, dan policy.

## User Guide

Menu yang tersedia bergantung pada role, fitur aktif, permission, dan kepemilikan data. Gunakan akun sesuai kewenangan dan periksa rincian sebelum melakukan tindakan yang mengubah status.

### Customer

1. Buka katalog, pilih produk, jasa, atau fasilitas, lalu masuk ke akun untuk mengajukan pemesanan.
2. Lengkapi kebutuhan dan, jika diperlukan, jadwal serta informasi pengiriman; periksa ringkasan sebelum mengirim.
3. Pantau perkembangan melalui menu **Pengajuan Saya** dan ikuti instruksi pembayaran yang ditampilkan.

### Admin Pengelola

1. Masuk dengan akun pengelola yang telah memiliki akses, lalu buka **Kelola Produk** untuk mengelola katalog unit.
2. Lengkapi informasi produk atau layanan dan ikuti alur kurasi yang tersedia.
3. Gunakan menu pesanan atau kalender sesuai cakupan akun; Admin P3M memiliki menu arsip produk unggulan.

### Admin RTPU

1. Buka dashboard dan antrean verifikasi yang sesuai untuk memeriksa akun pengelola, produk, pengajuan, atau pembayaran.
2. Tinjau rincian sebelum menyetujui atau menolak sesuai kewenangan.
3. Kelola layanan, metode pembayaran, status, dan laporan melalui menu yang tersedia.

### Pimpinan RTPU

1. Buka antrean persetujuan produk atau verifikasi akun pengelola dari dashboard.
2. Periksa rincian dan lakukan keputusan sesuai kewenangan.
3. Gunakan menu pemantauan, riwayat, dan laporan untuk meninjau aktivitas.

### Super Admin

1. Buka menu **Kelola User**, **Hak Akses**, **Kelola Fitur**, atau **Kelola Kategori** sesuai kebutuhan.
2. Periksa dampak perubahan akun, permission, atau fitur sebelum menyimpannya.

### Direktur

1. Buka dashboard dan menu pemantauan atau monitoring pesanan untuk melihat ringkasan.
2. Gunakan menu riwayat dan katalog untuk meninjau informasi yang tersedia bagi peran Direktur.

## Akun Demo

| Role | Email | Password |
|:---|:---|:---|
| Super Admin | `superadminprimepnj@gmail.com` | `@Password123` |
| Direktur | `direkturpnjprime@gmail.com` | `@Password123` |
| Pimpinan RTPU | `pimpinanrtpu@gmail.com` | `@Password123` |
| Admin RTPU | `adminrtpu@gmail.com` | `@Password123` |
| Admin P3M | `adminp3m1@gmail.com` | `@Password123` |
| Admin Jurusan | `jurusanadmin@gmail.com` | `@Password123` |
| Admin Jurusan | `adminjurisan@gmail.com` | `@Password123` |
| Customer | `muhammadirzaldi@gmail.com` | `@Password123` |
| Customer | `saklar3900@gmail.com` | `@Password123` |
| Customer | `muhammad.irzaldi.alamsyah.tik24@stu.pnj.ac.id` | `@Password123` |

Password untuk semua akun demo adalah `@Password123`. Gunakan akun sesuai role untuk menguji fitur.

## API

Route berikut didefinisikan dalam `routes/api.php` dan menggunakan prefix `/api`. Endpoint bertanda Sanctum memerlukan autentikasi; validasi dan otorisasi tambahan tetap berlaku.

| Metode | Endpoint | Akses |
| --- | --- | --- |
| GET | `/api/v1/health` | Publik |
| GET | `/api/v1/catalog` | Publik |
| GET | `/api/v1/catalog/{slug}` | Publik |
| POST | `/api/v1/pengajuan/quote` | Publik |
| POST | `/api/v1/auth/login` | Publik |
| GET | `/api/v1/auth/me` | Sanctum |
| POST | `/api/v1/auth/logout` | Sanctum |
| GET | `/api/v1/pengajuan` | Sanctum |
| POST | `/api/v1/pengajuan` | Sanctum |
| GET | `/api/v1/pengajuan/{id}` | Sanctum |
| POST | `/api/midtrans/notification` | Webhook Midtrans publik; diverifikasi aplikasi |

Gunakan `php artisan route:list --path=api` untuk memeriksa route aktif.

### Base URL dan autentikasi

Untuk server lokal dengan port default, base URL adalah `http://127.0.0.1:8000/api`; endpoint versi 1 diawali `/v1`. Nilai host dan port menyesuaikan server yang sedang berjalan. Kirim header `Accept: application/json` agar kesalahan validasi ditampilkan sebagai JSON.

Login dengan email, password, dan nama perangkat opsional ke `/v1/auth/login`. Respons sukses memuat token Sanctum plaintext sekali saat dibuat. Simpan token dengan aman dan kirim sebagai `Authorization: Bearer <TOKEN>` pada route terproteksi. `GET /v1/auth/me` membaca identitas; `POST /v1/auth/logout` mencabut token saat ini. Jangan memasukkan token nyata ke dokumentasi atau repositori.

Contoh payload dan respons berikut adalah ilustrasi bentuk data, bukan hasil eksekusi atau jaminan ID tersedia. Gunakan data uji yang sesuai di lingkungan terisolasi.

### Login — POST `/v1/auth/login`

Parameter JSON: `email` dan `password` wajib; `device_name` opsional (maksimum 255 karakter).

```json
{"email":"pengguna@example.test","password":"<PASSWORD>","device_name":"client-uji"}
```

Respons 200 mencakup `success`, `message`, `token`, `token_type` dan objek `user`:

```json
{"success":true,"message":"Autentikasi berhasil.","token":"<TOKEN>","token_type":"Bearer","user":{"id":1}}
```

Contoh hanya menampilkan sebagian objek `user`. Kredensial salah menghasilkan 401; akun nonaktif 403; input tidak valid 422 untuk permintaan JSON.

### Katalog — GET `/v1/catalog` dan `/v1/catalog/{slug}`

Daftar menerima query opsional `category` (slug kategori), `tipe`, `search`, `per_page` (dibatasi 1–50; default 12), dan `page`. Produk harus aktif dan disetujui; akses berdasarkan sasaran pengguna tetap berlaku.

Contoh request: `GET /api/v1/catalog?search=alat&per_page=10`.

```json
{"success":true,"data":[],"meta":{"current_page":1,"last_page":1,"per_page":10,"total":0}}
```

Respons 200 memuat array `data` dan metadata halaman. Detail memuat `success` dan `data`; slug tidak ditemukan atau belum disetujui menghasilkan 404, dan akses internal yang ditolak menghasilkan 403.

### Quote — POST `/v1/pengajuan/quote`

`product_id` wajib dan harus ada; `tanggal_mulai`, `tanggal_selesai`, `jumlah_peserta`, dan array `opsi_ids` opsional sesuai validasi. Quote dihitung server; jangan menganggap nilai klien sebagai total final.

```json
{"product_id":1,"jumlah_peserta":2,"opsi_ids":[]}
```

Respons 200 berbentuk `{"success":true,"data":{"quote":{...},"tax":{...}}}`; ellipsis menandakan isi diringkas, bukan JSON yang dapat dipakai langsung. Input tidak valid menghasilkan 422. Lihat `CalculateQuoteApiRequest` dan `PricingService` untuk aturan lengkap.

### Pengajuan — `/v1/pengajuan`

`GET` memerlukan token dan mengembalikan pengajuan pengguna dengan `data` serta `meta`; parameter `per_page` opsional. `GET /v1/pengajuan/{id}` mengembalikan detail jika diizinkan.

`POST` memerlukan token. Field wajib adalah `tipe` (`produk`, `jasa`, atau `ruangan`) dan `product_id` yang memenuhi aturan katalog. Untuk `ruangan`, `rental_start` dan `rental_end` wajib; jadwal dan opsi tunduk pada validasi tambahan. Contoh untuk produk:

```json
{"tipe":"produk","product_id":1,"jumlah":"1","keperluan":"Contoh pengajuan"}
```

Respons 201 berbentuk `{"success":true,"message":"Pengajuan berhasil dibuat.","data":{...}}`; isi `data` diringkas. Tanpa autentikasi: 401; data tidak valid atau tidak sesuai aturan: 422; detail tidak ditemukan: 404; detail yang tidak diizinkan: 403. Lihat `StorePengajuanApiRequest` dan `PengajuanResource` untuk field lengkap.

### Notifikasi pembayaran — POST `/api/midtrans/notification`

Endpoint ini adalah webhook server-ke-server Midtrans, bukan endpoint untuk menginisiasi pembayaran. Controller membaca `order_id`, `status_code`, `gross_amount`, dan `signature_key`, memverifikasi signature, memeriksa status melalui API Midtrans, serta mencocokkan nominal. Jangan mempublikasikan signature atau kredensial.

Respons sukses 200 dapat berisi `{"message":"Webhook handled successfully."}` atau `{"message":"Payment already paid."}`. Signature salah menghasilkan 403, pembayaran tidak ditemukan 404, nominal/order tidak cocok 400, dan kegagalan verifikasi ke Midtrans 500. Contoh ini mendokumentasikan kode; pengiriman webhook nyata memerlukan konfigurasi dan pengujian tersendiri.

## Pengujian

```bash
php artisan test --compact
npx vitest run
vendor/bin/pint --test
vendor/bin/phpstan analyse
npm run build
```

`phpunit.xml` mengatur SQLite in-memory secara default; hasilnya tidak memverifikasi fitur khusus PostgreSQL dan beberapa tes dapat gagal karenanya. Untuk pengujian PostgreSQL, gunakan **database uji terpisah yang boleh dikosongkan**, periksa konfigurasi dan migrasi terlebih dahulu, lalu jalankan misalnya:

```bash
DB_CONNECTION=pgsql DB_DATABASE=pnj_prime_test php artisan test --compact
```

Pastikan variabel koneksi lainnya juga menunjuk ke server uji. Tes dapat menjalankan migrasi atau mengubah data; jangan mengarahkannya ke database produksi atau database pengembangan yang berisi data penting. Masalah migrasi draft dapat memengaruhi hasil.

### Cakupan kelompok pengujian

- **Unit backend (`tests/Unit`)**: pengujian logika atau komponen backend secara terisolasi.
- **Feature backend (`tests/Feature`)**: pengujian perilaku aplikasi seperti autentikasi, katalog, pengajuan, pembayaran, akses peran, dan alur terkait, sesuai kasus yang tersedia di repositori.
- **Unit frontend (`resources/js/__tests__`)**: pengujian komponen dan perilaku antarmuka menggunakan Vitest.
- **End-to-end (`tests/e2e`)**: skrip pengujian alur melalui browser; periksa prasyarat, target, dan potensi perubahan data sebelum menjalankannya.

Daftar ini menunjukkan kelompok pengujian, bukan hasil eksekusi atau jaminan bahwa seluruh alur telah diuji. Fitur database khusus PostgreSQL, layanan eksternal, serta pengiriman email nyata perlu diverifikasi secara terpisah pada lingkungan yang sesuai.

## Lisensi

Metadata `composer.json` menyatakan lisensi **MIT**. Periksa ketentuan distribusi dan hak atas aset atau dependensi pihak ketiga secara terpisah.
