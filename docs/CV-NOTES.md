# Materi Portofolio, CV, & Persiapan Interview — SportSlot

Dokumen ini berisi ringkasan pencapaian terukur, deskripsi profil LinkedIn, serta daftar pertanyaan interview teknis beserta jawaban ringkas berdasarkan implementasi aktual **SportSlot**.

---

## 1. Empat Bullet Pencapaian Terukur (CV)

### Versi Bahasa Indonesia
- **Membangun engine reservasi lapangan anti *double-booking* di Laravel 12 & MySQL 8** menggunakan `DB::transaction`, *pessimistic row-locking* (`Field::lockForUpdate()`), dan tabel pengunci atomik `booking_slots` (`UNIQUE(field_id, booking_date, start_time)`), menjaga integritas data 100% terhadap *race condition* pemesanan paralel.
- **Mengintegrasikan payment gateway Midtrans Snap dengan handler webhook idempoten & *timing-safe*** (`SHA-512` via `hash_equals`), validasi `gross_amount`, proteksi transisi mundur *state machine*, *rate limiting* (60 req/menit webhook, 20 req/menit checkout), serta deteksi otomatis *late settlement* (`needs_review`) untuk audit admin.
- **Merancang 3 otomasi latar belakang berbasis Laravel Scheduler & Database Queue** (pelepasan slot kedaluwarsa 15 menit tiap menit, pengingat email H-2 jam idempoten via `reminder_sent_at` tiap 10 menit, dan penyelesaian booking otomatis tiap jam) lengkap dengan invoice PDF otomatis (`DomPDF`).
- **Menjaga kualitas dan reliabilitas kode dengan 126 automated tests (945 assertions) di Pest 4**—termasuk pencegahan N+1 query (`Model::preventLazyLoading()`), dashboard analitik 30 hari ber-index komposit, dan pipeline CI GitHub Actions (Laravel Pint + Pest).

### Versi Bahasa Inggris
- **Engineered a race-condition-free sports court reservation engine in Laravel 12 & MySQL 8** combining `DB::transaction`, pessimistic row-locking (`Field::lockForUpdate()`), and a database-level `booking_slots` unique constraint (`UNIQUE(field_id, booking_date, start_time)`), preventing concurrent double-bookings across parallel requests.
- **Integrated Midtrans Snap payments with an idempotent, timing-safe webhook processor** (`SHA-512` via `hash_equals`), `gross_amount` integrity checks, monotonic state-machine transitions, endpoint rate limiting, and automated `needs_review` flagging for late settlements.
- **Implemented 3 scheduled background automations on Laravel Scheduler & Database Queue** (1-minute pending expiry & slot release, idempotent H-2h email reminders, and hourly booking completion) alongside on-demand PDF invoicing (`barryvdh/laravel-dompdf`).
- **Maintained production code quality with 126 Pest automated tests (945 assertions)**, strict N+1 prevention (`Model::preventLazyLoading()`), composite-indexed 30-day revenue/occupancy analytics, and automated GitHub Actions CI (Pint + Pest).

---

## 2. Deskripsi Proyek untuk LinkedIn

**SportSlot — Online Sports Court Reservation & Payment Platform (Laravel 12, MySQL 8, Midtrans Snap)**

SportSlot adalah aplikasi web reservasi lapangan olahraga (Futsal & Badminton) per jam yang dirancang dengan fokus pada reliabilitas transaksi dan arsitektur backend bersih.

Fitur dan implementasi utama:
- **Atomic Booking & Anti Double-Booking:** Pengecekan ketersediaan berbasis zona waktu `Asia/Jakarta`, kalkulasi tarif dinamis (`weekday`/`weekend` + *prime time* dalam integer IDR), serta proteksi ganda memakai `Field::lockForUpdate()` dan unique index `booking_slots`.
- **Midtrans Snap & Idempotent Webhook:** Pembuatan `snap_token` terproteksi `Cache::lock`, verifikasi webhook `SHA-512`, proteksi status mundur, dan flagging otomatis `needs_review` untuk *late settlement*.
- **Otomasi & Operasional:** 3 scheduled commands (`expire-pending`, `send-reminders`, `complete-finished`), antrean email asinkron, invoice PDF, dashboard analitik Chart.js 30 hari dengan okupansi per lapangan, serta pipeline CI (Pint & Pest) dan panduan deployment produksi (VPS/Railway).

**Tech Stack:** PHP 8.4/8.5, Laravel 12, MySQL 8, Blade, Tailwind CSS, Alpine.js, Chart.js, Midtrans Snap, DomPDF, Pest 4, Laravel Pint, GitHub Actions.

---

## 3. Delapan Pertanyaan Interview Teknis & Jawaban Singkat

### 1. Bagaimana cara mencegah *double-booking* jika dua user menekan tombol pesan di milidetik yang sama?
Saya menggabungkan dua lapis pertahanan di dalam `DB::transaction` (`BookingService::create()`): pertama, *pessimistic row lock* `Field::query()->lockForUpdate()->findOrFail($fieldId)` agar transaksi pada lapangan yang sama dieksekusi secara serial oleh InnoDB; kedua, tabel `booking_slots` dengan `UNIQUE(field_id, booking_date, start_time)` sehingga kalaupun dua proses lolos pengecekan query, database akan menolak sisipan kedua dengan `UniqueConstraintViolationException` yang ditangkap menjadi `SlotNotAvailableException`.

### 2. Mengapa tidak cukup hanya mengecek tabel `bookings` dengan query `WHERE start_time < end AND end_time > start`?
Query `SELECT` biasa rentan terhadap *phantom read* / *TOCTOU race condition* pada isolasi default `REPEATABLE READ` jika tidak ada baris spesifik yang dikunci. Mengunci baris induk `fields` (`lockForUpdate`) memaksa antrean serial per lapangan, sementara tabel `booking_slots` (satu baris per jam) memberikan jaminan unik mutlak di level storage engine tanpa bergantung pada logika aplikasi saja.

### 3. Bagaimana desain idempotensi webhook Midtrans di SportSlot?
Di `PaymentService::handleNotification()`:
1. Validasi signature `SHA-512` memakai `hash_equals()` (*timing-safe*).
2. Kunci `Field`, `Payment` (`where('order_id', ...)->lockForUpdate()`), dan `Booking` dalam `DB::transaction`.
3. Validasi `gross_amount` agar tidak dimanipulasi.
4. Jika `payment->status === targetStatus`, webhook duplikat diabaikan (kecuali memperbarui metadata `pending`).
5. Transisi status divalidasi lewat enum `PaymentStatus::canTransitionTo()` sehingga status final (`settlement`) tidak pernah mundur oleh webhook terlambat.

### 4. Apa yang terjadi jika webhook `settlement` datang terlambat setelah booking kedaluwarsa (*late settlement*)?
Sistem tidak boleh diam-diam mengaktifkan slot yang mungkin sudah dipesan orang lain. `PaymentService` memeriksa apakah booking sudah berstatus `expired`/`cancelled`, atau `expires_at` lewat dan sudah ada booking/blokir lain yang bentrok. Jika ya, `payment` tetap dicatat `settlement` (sebagai bukti uang masuk), tetapi `booking.needs_review` diubah ke `true` dan slot tidak direbut kembali, lalu muncul di alert dashboard admin untuk tindak lanjut manual/refund.

### 5. Bagaimana mencegah bentrok antara cron `bookings:expire-pending` dengan webhook `settlement` yang tiba bersamaan?
`ExpirePendingBookings` mengunci baris `Booking::lockForUpdate()->find($id)` di dalam `DB::transaction` dan memeriksa ulang kondisi (`status === Pending` dan `expires_at <= now()`) setelah lock diperoleh. Karena `PaymentService::handleNotification()` juga mengunci `Booking` yang sama, kedua proses saling menunggu; siapa yang masuk duluan menyelesaikan transisinya, dan yang kedua membaca state terbaru sehingga tidak menimpa status `paid` menjadi `expired`.

### 6. Mengapa menyimpan harga dalam `unsignedInteger` (IDR) dan bukan `decimal` atau `float`?
Rupiah tidak menggunakan pecahan desimal untuk tarif sewa lapangan, dan aritmetika floating-point berisiko menghasilkan galat pembulatan saat kalkulasi multi-slot dan perbandingan `gross_amount` Midtrans. Menyimpan integer IDR membuat penjumlahan tarif reguler + *prime time* eksak 100%, lebih ringkas di database, dan cocok langsung dengan requirement `gross_amount` integer milik Midtrans Snap.

### 7. Bagaimana memastikan halaman jadwal dan dashboard admin bebas dari N+1 query dan cepat?
Di `AppServiceProvider`, saya mengaktifkan `Model::preventLazyLoading(! app()->isProduction())` sehingga setiap akses relasi tanpa *eager loading* langsung melempar exception saat pengembangan dan testing. `AvailabilityService` memuat booking dan `blocked_slots` dalam jumlah query konstan untuk seluruh jam operasional. `DashboardService` memakai agregasi SQL `SUM`/`COUNT` terkelompok dengan composite index (`bookings_status_date_idx`, `bookings_date_status_idx`) yang teruji dalam `AdminDashboardTest`.

### 8. Apa tantangan operasional menjalankan queue dan scheduler di produksi, dan bagaimana mengatasinya?
Proses `queue:work` dan `schedule:work` bisa berhenti jika terjadi *OOM*, deploy baru, atau restart server. Di produksi VPS, `queue:work` dijalankan di bawah **Supervisor** (`autorestart=true`, `--max-time=3600`) dan di-restart via `php artisan queue:restart` setiap deploy, sedangkan scheduler dijalankan lewat **Cron** per menit (`php artisan schedule:run`) dengan proteksi `withoutOverlapping()` pada setiap jadwal di `routes/console.php` serta `reminder_sent_at` agar email pengingat tidak pernah terkirim ganda.
