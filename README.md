# SportSlot — Sistem Reservasi Lapangan Olahraga Online

**SportSlot** adalah aplikasi web reservasi lapangan olahraga (**Futsal & Badminton**) per jam berbasis Laravel 12 dan MySQL 8 dengan pembayaran online **Midtrans Snap**, pencegahan *double-booking* atomik berbasis *row-locking* dan constraint database, pelepasan slot kedaluwarsa otomatis, notifikasi email antrean, invoice PDF, serta dashboard analitik admin.

---

## Fitur Utama

### Customer
- **Katalog Lapangan Aktif:** Pencarian nama lapangan dan filter berdasarkan jenis olahraga (`Futsal`, `Badminton`).
- **Grid Jadwal Slot Real-Time (`Asia/Jakarta`):** Menampilkan status tiap jam (`Tersedia`, `Terisi`, `Diblokir`, `Lewat Waktu`) sesuai jam operasional lapangan.
- **Pemesanan 1–3 Jam Berurutan:** Kalkulasi otomatis tarif dinamis (`weekday`/`weekend` serta jam prima `17:00–22:00`) dalam integer IDR.
- **Pembayaran Midtrans Snap:** Booking berstatus `pending` berlaku 15 menit dengan countdown real-time, halaman pembayaran khusus Snap.js, dan reuse `snap_token` aktif.
- **Riwayat, Pembatalan, & Invoice PDF:** Pembatalan `pending` kapan saja, pembatalan `paid` maksimal H-24 jam sebelum jadwal mulai, dan unduh invoice PDF (`INV-{booking_code}`).

### Admin
- **Manajemen Lapangan & Tarif:** CRUD lapangan (`open_time`, `close_time`, upload gambar, toggle aktif/nonaktif) dan konfigurasi tarif anti-tumpang tindih per `day_type`.
- **Blokir Slot & Walk-In:** Pemblokiran jam tertentu untuk perawatan/turnamen serta pencatatan booking *walk-in* (tervalidasi agar tidak menabrak booking aktif).
- **Manajemen Booking:** Filter status, tanggal, lapangan, pencarian kode/customer, filter `needs_review`, inspeksi `payments.raw_response`, ubah status manual, serta resolusi review.
- **Dashboard Analitik:** Pendapatan hari ini & bulan ini, tingkat okupansi harian keseluruhan dan per lapangan, grafik pendapatan 30 hari (`Chart.js`), ringkasan status, serta panel alert *late settlement*.

### Otomasi Latar Belakang (Scheduler & Queue)
- `bookings:expire-pending` *(tiap menit)*: Mengubah booking `pending` melewati `expires_at` menjadi `expired`, melepas `booking_slots`, menandai payment kedaluwarsa, mengirim email `BookingExpired`, serta memanggil `Transaction::expire` ke Midtrans secara *best-effort*.
- `bookings:send-reminders` *(tiap 10 menit)*: Mengirim pengingat email `BookingReminder` H-2 jam untuk booking `paid` secara idempoten (kolom `reminder_sent_at`).
- `bookings:complete-finished` *(tiap jam)*: Menandai booking `paid` yang telah melewati jam selesai menjadi `completed` dan melepas entri `booking_slots`.

---

## Tech Stack

| Lapisan | Teknologi |
|---|---|
| **Backend** | PHP 8.2+ (teruji di PHP 8.4 CI & 8.5 lokal), Laravel 12, Laravel Breeze (Blade) |
| **Frontend** | Blade Components, Tailwind CSS v3, Alpine.js, Chart.js 4, Vite 7 |
| **Database** | MySQL 8 (produksi & Laragon), SQLite `:memory:` (automated tests) |
| **Payment Gateway** | Midtrans Snap (`midtrans/midtrans-php` v2.6+) |
| **Dokumen PDF** | `barryvdh/laravel-dompdf` v3.1 |
| **Testing & CI** | Pest 4 (`pestphp/pest`), Laravel Pint, GitHub Actions |
| **Deployment & Ops** | VPS (Nginx, PHP-FPM, Supervisor, Cron) & Railway |

---

## Diagram ERD

```mermaid
erDiagram
    users ||--o{ bookings : creates
    users ||--o{ blocked_slots : blocks
    fields ||--o{ field_prices : has
    fields ||--o{ bookings : receives
    fields ||--o{ booking_slots : holds
    fields ||--o{ blocked_slots : has
    bookings ||--o{ payments : has
    bookings ||--o{ booking_slots : reserves

    users {
        bigint id PK
        string name
        string email UK
        string role
        timestamp email_verified_at
        string password
    }

    fields {
        bigint id PK
        string name
        string sport_type
        text description
        string image
        time open_time
        time close_time
        boolean is_active
    }

    field_prices {
        bigint id PK
        bigint field_id FK
        string day_type
        time start_time
        time end_time
        int price
    }

    bookings {
        bigint id PK
        string booking_code UK
        bigint user_id FK
        bigint field_id FK
        date booking_date
        time start_time
        time end_time
        int total_price
        string status
        datetime expires_at
        datetime cancelled_at
        boolean needs_review
        datetime reminder_sent_at
        text notes
    }

    booking_slots {
        bigint id PK
        bigint booking_id FK
        bigint field_id FK
        date booking_date
        time start_time
    }

    payments {
        bigint id PK
        bigint booking_id FK
        string order_id UK
        string snap_token
        string payment_type
        int gross_amount
        string status
        datetime paid_at
        json raw_response
    }

    blocked_slots {
        bigint id PK
        bigint field_id FK
        date date
        time start_time
        time end_time
        string reason
        bigint created_by FK
    }
```

---

## Diagram Alur Sistem (Booking, Pembayaran, & Auto-Expire)

```mermaid
flowchart TD
    A[Customer pilih tanggal & 1-3 slot berurutan] --> B[POST /bookings]
    B --> C[DB::transaction + Field::lockForUpdate]
    C --> D{Bentrok slot aktif / blocked_slots?}
    D -->|Ya| E[Tolak: SlotNotAvailableException]
    D -->|Tidak| F[Simpan Booking pending 15m + insert booking_slots UNIQUE]
    F --> G[POST /bookings/id/pay]
    G --> H[Cache::lock + Snap::createTransaction]
    H --> I[Customer bayar via Midtrans Snap.js]

    I -->|Webhook POST /midtrans/notification| J[Verifikasi SHA-512 & Lock Payment/Booking]
    J --> K{Status Midtrans}
    K -->|settlement / capture accept| L{Masih pending & tidak konflik?}
    L -->|Ya| M[Booking paid + Queue Email PaymentConfirmed + Invoice PDF]
    L -->|Sudah expired / konflik| N[Tandai needs_review = true untuk Admin]
    K -->|expire| O[Booking expired + lepas booking_slots + Email BookingExpired]

    F -->|Lewat 15 menit tanpa bayar| P[Scheduler bookings:expire-pending]
    P --> O
```

---

## Instalasi Lokal (Laragon / Windows)

1. **Clone & install dependensi:**
   ```powershell
   git clone <repository-url> sportslot
   cd sportslot
   composer install
   npm install && npm run build
   ```
2. **Siapkan environment:**
   ```powershell
   copy .env.example .env
   php artisan key:generate
   ```
   Sesuaikan kredensial MySQL (`DB_DATABASE=sportslot`, `DB_USERNAME=root`, `DB_PASSWORD=`) dan key Midtrans Sandbox (`MIDTRANS_CLIENT_KEY`, `MIDTRANS_SERVER_KEY`, `MIDTRANS_MERCHANT_ID`) di `.env`.
3. **Migrasi & seeder:**
   ```powershell
   php artisan migrate --seed
   php artisan storage:link
   ```
   > Untuk dataset analitik demo 30 hari penuh (grafik & alert `needs_review`), jalankan `php artisan db:seed --class=DemoSeeder`.
4. **Jalankan Queue Worker & Scheduler** (di dua terminal PowerShell terpisah; panduan lengkap lihat [docs/AUTOMATION_WINDOWS.md](docs/AUTOMATION_WINDOWS.md)):
   ```powershell
   php artisan queue:work --tries=3 --timeout=60
   ```
   ```powershell
   php artisan schedule:work
   ```
5. **Uji Midtrans Sandbox lokal via HTTPS tunnel:** lihat [docs/MIDTRANS_SANDBOX.md](docs/MIDTRANS_SANDBOX.md).

---

## Menjalankan Pengujian & Quality Gate

Seluruh automated tests berjalan pada SQLite `:memory:` sesuai konfigurasi [phpunit.xml](phpunit.xml):

```bash
# Cek style kode (PSR-12 / Laravel Pint)
vendor/bin/pint --test

# Jalankan seluruh Pest test suite (126 tests, 945 assertions)
php artisan test
```

Untuk verifikasi *row-level locking* InnoDB secara paralel pada 2 transaksi MySQL 8 nyata, ikuti panduan [docs/CONCURRENCY_TEST.md](docs/CONCURRENCY_TEST.md).

---

## Akun Demo

Seluruh akun bawaan dari `DatabaseSeeder` (`UserSeeder`) maupun `DemoSeeder` memakai password **`password`**:

| Peran | Nama | Email | Tujuan |
|---|---|---|---|
| **Admin** | Admin SportSlot | `admin@sportslot.test` | Dashboard analitik, CRUD lapangan/tarif/blokir slot, kelola booking |
| **Customer** | Rizky Pratama | `rizky@sportslot.test` | Cari lapangan, booking slot, bayar via Snap, unduh invoice |
| **Customer** | Budi Santoso | `budi@sportslot.test` | Uji isolasi akses antar-customer (`BookingPolicy`) |
| **Customer** | Citra Lestari | `citra@sportslot.test` | Akun customer tambahan |

*(Jika menjalankan `DemoSeeder`, tersedia juga akun customer tambahan: `dimas@sportslot.test`, `nadia@sportslot.test`, `fajar@sportslot.test`, `putri@sportslot.test`, `hendra@sportslot.test`.)*

---

## Keputusan Teknis

1. **Pencegahan *Double-Booking* Berlapis (Locking + Unique Slot Constraint):**
   `BookingService::create()` mengeksekusi validasi bentrok di dalam `DB::transaction` sambil mengunci baris induk lapangan via `Field::query()->lockForUpdate()->findOrFail($fieldId)` sehingga permintaan paralel pada lapangan yang sama terserialisasi di MySQL InnoDB. Sebagai pertahanan tingkat database, setiap jam yang dipesan disimpan ke tabel `booking_slots` dengan constraint `UNIQUE(field_id, booking_date, start_time)`. Sebelum pengecekan bentrok, *lazy cleanup* juga menghapus `booking_slots` milik booking `pending` yang sudah melewati `expires_at`.
2. **Idempotensi & Keamanan Webhook Midtrans:**
   `PaymentService::handleNotification()` memverifikasi `signature_key` (`SHA-512`) memakai `hash_equals()`, memvalidasi `gross_amount`, dan mengunci baris `Field`, `Payment` (berdasarkan `order_id`), serta `Booking` dengan `lockForUpdate()`. Notifikasi duplikat dengan status sama diabaikan secara idempoten, transisi mundur dari status final ditolak oleh `PaymentStatus::canTransitionTo()`, dan *late settlement* (pembayaran sukses setelah booking kedaluwarsa/batal/bentrok) dicatat pada `payments` sambil menandai `bookings.needs_review = true` tanpa merebut slot aktif pengguna lain.
3. **Auto-Expire Konsisten & Aman dari Race Condition:**
   Command `bookings:expire-pending` (dijadwalkan tiap menit dengan `withoutOverlapping()`) mengunci tiap kandidat booking menggunakan `Booking::lockForUpdate()` dan memverifikasi ulang `status === Pending` serta `expires_at <= now()` di dalam transaksi sebelum mengubah status ke `expired`, melepas `booking_slots`, memicu notifikasi `BookingExpired`, dan mengirim `Transaction::expire` ke Midtrans secara *best-effort*.
4. **Integritas Nominal, Zona Waktu, & Performa Query:**
   Seluruh harga disimpan sebagai `unsignedInteger` Rupiah untuk menghindari galat *floating-point*; seluruh kalkulasi slot dan batas waktu konsisten memakai `Asia/Jakarta`; dan `Model::preventLazyLoading(! app()->isProduction())` aktif di `AppServiceProvider` untuk mendeteksi N+1 query sejak tahap pengembangan.

---

## Deploy Produksi

Panduan lengkap deployment ke **VPS (Ubuntu, Nginx, PHP-FPM, Supervisor, Cron, Certbot HTTPS)** dan **Railway** tersedia di [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md).

---

## Screenshot Aplikasi

> Letakkan tangkapan layar aplikasi pada direktori `docs/screenshots/` sesuai nama file di bawah untuk menampilkannya langsung di README.

| Halaman | Placeholder |
|---|---|
| Landing Page & Katalog Lapangan | `![Katalog Lapangan](docs/screenshots/fields-catalog.png)` |
| Grid Jadwal Slot & Kalkulator Harga | `![Detail Lapangan & Pilih Slot](docs/screenshots/field-schedule.png)` |
| Checkout & Popup Midtrans Snap | `![Pembayaran Midtrans Snap](docs/screenshots/midtrans-snap.png)` |
| Invoice PDF (`INV-{booking_code}`) | `![Invoice PDF](docs/screenshots/invoice-pdf.png)` |
| Dashboard Analitik Admin (Chart.js) | `![Dashboard Admin](docs/screenshots/admin-dashboard.png)` |
