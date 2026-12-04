# SportSlot — Sistem Reservasi Lapangan Olahraga Online

SportSlot adalah aplikasi web reservasi lapangan olahraga (Futsal & Badminton) per jam dengan pembayaran online **Midtrans Snap**, pencegahan *double-booking* atomik berbasis *row-locking*, pelepasan slot kedaluwarsa otomatis, notifikasi email antrean, invoice PDF, dan dashboard analitik admin.

## Fitur Utama

- **Customer:**
  - Katalog lapangan aktif dengan filter jenis olahraga & pencarian.
  - Grid jadwal slot per jam (`Tersedia`, `Terisi`, `Diblokir`, `Lewat Waktu`) berzona waktu `Asia/Jakarta`.
  - Pemilihan 1–3 slot berurutan dengan kalkulasi otomatis tarif `weekday`/`weekend` & jam prima.
  - Booking atomik berstatus `pending` dengan batas waktu bayar 15 menit.
  - Pembayaran online via Midtrans Snap popup, riwayat booking, pembatalan (`pending` kapan saja; `paid` maks H-24 jam), dan unduh invoice PDF (`INV-{booking_code}`).
- **Admin:**
  - CRUD lapangan (`open_time`, `close_time`, gambar, aktif/nonaktif), tarif anti-tumpang tindih, dan blokir slot.
  - Manajemen booking (filter status/tanggal/lapangan/`needs_review`, detail `payments.raw_response`, ubah status `completed`/`cancelled`, catat booking walk-in).
  - Dashboard analitik (pendapatan hari ini & bulan ini, okupansi harian, grafik pendapatan 30 hari, alert *late settlement* `needs_review`).
- **Otomasi Scheduler & Queue:**
  - `bookings:expire-pending` (tiap menit) melepaskan slot `pending` kedaluwarsa dan mengirim email `BookingExpired`.
  - `bookings:send-reminders` (tiap 10 menit) mengirim pengingat email H-2 jam secara idempoten.
  - `bookings:complete-finished` (tiap jam) menandai booking `paid` yang telah selesai sebagai `completed`.

## Tech Stack

- **Backend:** Laravel 12, PHP 8.2+, Laravel Breeze (Blade), `barryvdh/laravel-dompdf`
- **Frontend:** Blade, Tailwind CSS, Alpine.js, Vite
- **Database:** MySQL 8 (produksi/lokal Laragon) & SQLite `:memory:` (automated tests)
- **Payment Gateway:** Midtrans Snap API via Laravel `Http` client
- **Testing & Quality:** Pest 4, Laravel Pint, GitHub Actions CI

## Arsitektur & Alur Sistem

```mermaid
flowchart LR
    U[Customer] -->|Pilih 1-3 Slot| B[BookingService<br/>DB::transaction + lockForUpdate]
    B -->|Pending 15m| P[PaymentService<br/>Midtrans Snap API]
    P -->|Webhook SHA-512| W[MidtransWebhookController]
    W -->|Settlement| PAID[Booking Paid + Email Queue + Invoice PDF]
    B -->|Lewat 15m| EXP[bookings:expire-pending<br/>Lepas Slot + Email Expired]
```

## Instalasi Lokal (Laragon)

```bash
composer install
cp .env.example .env
php artisan key:generate
# Sesuaikan konfigurasi DB_* dan MIDTRANS_* di .env
php artisan migrate --seed
php artisan storage:link
npm install && npm run build
```

Jalankan worker queue dan scheduler di terminal terpisah saat pengembangan (lihat panduan lengkap Windows di [docs/AUTOMATION_WINDOWS.md](docs/AUTOMATION_WINDOWS.md)):

```bash
php artisan queue:work
php artisan schedule:work
```

## Akun Demo (`DatabaseSeeder`)

| Peran | Email | Password |
|---|---|---|
| Admin | `admin@sportslot.test` | `password` |
| Customer | `rizky@sportslot.test` | `password` |
| Customer | `budi@sportslot.test` | `password` |
| Customer | `citra@sportslot.test` | `password` |

## Pengujian & Quality Gate

```bash
vendor/bin/pint --test
php artisan test
```

## Keputusan Teknis

1. **Anti Double-Booking:** `BookingService::createBooking()` membungkus pengecekan bentrok (`bookings` aktif + `blocked_slots`) di dalam `DB::transaction` dengan `Field::lockForUpdate()->findOrFail()` agar permintaan paralel pada lapangan yang sama terserialisasi di MySQL.
2. **Integrasi Midtrans Direct HTTP:** Pemanggilan Snap API memakai Laravel `Http` client (tanpa SDK lama) dan webhook memverifikasi signature `SHA-512` secara *timing-safe* (`hash_equals`), idempoten per `order_id` (`Payment::lockForUpdate()`), menolak transisi mundur, serta menandai *late settlement* dengan `needs_review = true`.
3. **Harga Integer IDR & Timezone Konsisten:** Seluruh nominal harga disimpan dan dijumlahkan sebagai `integer` Rupiah; seluruh perhitungan slot dan batas waktu menggunakan `Asia/Jakarta`.
4. **Bebas N+1 Query:** `Model::preventLazyLoading(! app()->isProduction())` aktif di `AppServiceProvider`.
