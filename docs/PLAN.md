# PLAN SportSlot

**Rencana Pembangunan Sistem Reservasi Lapangan Olahraga dengan Pembayaran Online**

Versi 1.0 | Pengembang: 1 orang | Target: 4 minggu | Stack: Laravel 12, PHP 8.5.12, MySQL 8.0.30 (Laragon 6.0), Breeze (Blade), Tailwind, Vite, Midtrans Snap (Sandbox), `barryvdh/laravel-dompdf`, Pest (SQLite in-memory) | Zona waktu: `Asia/Jakarta` | Mata uang: IDR (integer)

## Asumsi Default dan Keputusan Teknis

Berdasarkan `docs/PRD.md` Bagian 15 (Pertanyaan Klarifikasi) serta temuan environment (`composer.json` saat ini berisi skeleton Laravel 12; Breeze, Pest, dan DomPDF belum terpasang), asumsi default dan keputusan teknis berikut ditetapkan:

1. **Kebijakan pembatalan:** Booking berstatus `pending` dapat dibatalkan kapan saja; booking berstatus `paid` dapat dibatalkan maksimal H-24 jam sebelum jadwal mulai (`cancelled`) dengan proses refund manual di luar sistem.
2. **Jam operasional dan jam prima:** Jam operasional default `08:00`–`23:00` WIB; rentang jam prima (*prime time*) default `17:00`–`22:00` WIB.
3. **Jenis olahraga:** Multi-olahraga (futsal dan badminton) dikelola dalam satu tabel `fields` menggunakan kolom `sport_type` (`SportType` enum).
4. **Verifikasi email:** Verifikasi email tidak diwajibkan sebelum booking (`POST /bookings` menggunakan middleware `auth` dan `throttle`, tanpa `verified`).
5. **Booking walk-in:** Booking walk-in oleh admin cukup memblokir slot di `blocked_slots` dengan alasan walk-in tanpa membuat invoice PDF maupun transaksi Midtrans.
6. **Integrasi Midtrans untuk PHP 8.5.12:** Pemanggilan Midtrans Snap API menggunakan Laravel `Http` client langsung ke endpoint resmi Midtrans (`https://app.sandbox.midtrans.com/snap/v1/transactions`) dan bukan SDK lama pihak ketiga yang berisiko *deprecation* di PHP 8.5, sehingga mudah diuji secara deterministik lewat `Http::fake()`.

---

## 1. Ringkasan Pemahaman dan Bagian Paling Berisiko

### Ringkasan Pemahaman

SportSlot adalah aplikasi web reservasi lapangan olahraga (futsal dan badminton) per jam dengan pembayaran online yang dibangun di atas Laravel 12 dan MySQL 8 untuk satu pengembang dalam target waktu empat minggu. Sistem ini melayani dua peran utama, yaitu customer yang mencari slot kosong, memesan satu sampai tiga jam berurutan, membayar via Midtrans Snap, serta mengunduh invoice PDF, dan admin yang mengelola lapangan, tarif weekday/weekend/jam prima, blokir slot, booking, serta memantau dashboard analitik. Setiap booking dibuat secara atomik dalam status `pending` berdurasi 15 menit dengan total harga snapshot IDR, lalu otomatis dilepas oleh scheduler bila melewati batas waktu bayar. Pembayaran ditangani melalui Midtrans Snap dan webhook asinkron yang memverifikasi signature `SHA-512` secara idempoten agar notifikasi ganda maupun transisi mundur tidak merusak status booking dan payment. Arsitektur aplikasi memisahkan tanggung jawab secara ketat menggunakan Service class, Enum, Form Request berbahasa Indonesia, Policy, dan database transaction sehingga kode bersih, mudah dirawat, dan layak menjadi proyek portofolio. Kualitas sistem dijaga sejak awal melalui automated testing dengan Pest, formatting via Laravel Pint, pipeline CI GitHub Actions, serta deployment yang dilengkapi queue worker dan scheduler.

### Bagian Paling Berisiko (Urutan Prioritas)

1. **Race condition / double booking pada slot yang sama:** Dua customer yang menekan konfirmasi di detik yang sama dapat membaca slot masih kosong bila tidak diserialisasi dengan `DB::transaction` dan `Field::lockForUpdate()->findOrFail()`, dan mekanisme *row locking* ini hanya teruji nyata di MySQL 8 (SQLite in-memory tidak merepresentasikan *row lock*).
2. **Idempotensi webhook Midtrans, validasi signature, dan *late settlement*:** Notifikasi duplikat, urutan webhook acak, manipulasi payload, maupun pembayaran sukses (`settlement`) yang tiba setelah booking telanjur `expired` berisiko menimbulkan status inkonsisten atau slot ganda jika tidak dikunci per `order_id` (`lockForUpdate`), divalidasi `SHA-512`, dan ditandai `needs_review`.
3. **Bentrok antara scheduler `bookings:expire-pending` dan webhook `settlement`:** Eksekusi auto-expire tepat di detik yang sama dengan webhook masuk dapat meng-expire-kan booking yang baru saja dibayar bila query expiry tidak mengunci baris dan memeriksa ulang status di dalam transaction.
4. **Konsistensi zona waktu `Asia/Jakarta` dan boundary overlap jam:** Kesalahan perbandingan waktu lokal vs UTC serta kondisi batas slot (misalnya booking 09:00–10:00 dan 10:00–11:00 yang tidak boleh dianggap bentrok) dapat menolak booking sah atau meloloskan slot lewat waktu.
5. **Kompatibilitas PHP 8.5.12 dengan package dan akses webhook lokal:** Package eksternal (`barryvdh/laravel-dompdf`, `pestphp/pest`) harus diverifikasi kompatibilitasnya di PHP 8.5.12, sementara uji webhook Midtrans Sandbox dari localhost membutuhkan tunnel aktif (ngrok atau Cloudflare Tunnel).

---

## 2. Daftar Tahap Pembangunan Berurutan

Urutan tahap menggunakan pendekatan **risk-first**: setelah fondasi database dan otorisasi selesai, **Booking Locking (Tahap 5)** dan **Midtrans Webhook + Auto-Expire (Tahap 6)** dikerjakan lebih awal di Minggu 2 menggunakan data seeder sebelum Admin CRUD dan Dashboard dibangun.

### Tahap 1 — Perencanaan Pembangunan
- **Status:** Selesai pada dokumen `docs/PLAN.md` ini.
- **Tujuan:** Menyusun arsitektur tahap, jadwal 4 minggu dengan buffer, matriks keterlacakan FR, strategi Git, quality gate, dan mitigasi risiko.

### Tahap 2 — Setup Lingkungan, Paket, & Quality Tooling
- **Tujuan:** Menyiapkan dependency Laravel Breeze, Pest, DomPDF, konfigurasi environment Laragon (`Asia/Jakarta`, MySQL 8, queue/cache/session database, Mail Catcher), dan tooling kualitas kode.
- **Task:**
  1. Install `laravel/breeze` (Blade stack), jalankan `php artisan breeze:install blade`, dan `npm install && npm run build`.
  2. Install `pestphp/pest`, `pestphp/pest-plugin-laravel`, dan `barryvdh/laravel-dompdf`; verifikasi tidak ada error kompatibilitas PHP 8.5.12 (catatan fallback Laragon PHP 8.4 bila package memblokir).
  3. Konfigurasi `.env` dan `.env.example` (tanpa secret asli): `APP_TIMEZONE=Asia/Jakarta`, koneksi MySQL 8 (`sportslot`), `SESSION_DRIVER=database`, `QUEUE_CONNECTION=database`, `CACHE_STORE=database`, SMTP Mail Catcher Laragon, serta variabel `MIDTRANS_*`.
  4. Buat `config/midtrans.php` dan aktifkan `Model::preventLazyLoading(! app()->isProduction())` di `AppServiceProvider`.
  5. Konfigurasi `phpunit.xml` agar testing memakai `sqlite` `:memory:` dengan `APP_TIMEZONE=Asia/Jakarta`, lalu verifikasi `php artisan test` dan `vendor\bin\pint --test`.
- **Komponen yang Dihasilkan:** `composer.json`, `composer.lock`, `config/midtrans.php`, `.env.example`, `phpunit.xml`, `tests/Pest.php`, `app/Providers/AppServiceProvider.php`, aset Breeze/Tailwind/Vite.
- **Dependensi:** Tahap 1 selesai.
- **Definition of Done (DoD):** Breeze terpasang, `php artisan test` (test bawaan) hijau di SQLite `:memory:`, `vendor\bin\pint --test` lulus, `php artisan migrate` terhubung ke MySQL 8 tanpa error.
- **Estimasi:** 4 jam.

### Tahap 3 — Database Schema, Enums, Models, Factories, & Seeders
- **Tujuan:** Membangun skema relasional lengkap, Enum domain, Model dengan relasi & scope anti-overlap, serta data seeder agar fitur inti dapat diuji lebih awal.
- **Task:**
  1. Buat migrations: tambah `role` (indexed) ke `users`; buat tabel `fields` (`sport_type`, `open_time`, `close_time`, `is_active`), `field_prices` (`day_type`, `start_time`, `end_time`, `price`), `bookings` (`booking_code` unique, `total_price`, `status`, `expires_at`, `cancelled_at`, `needs_review` boolean default false, `reminder_sent_at` nullable, `notes`), `payments` (`order_id` unique, `snap_token`, `payment_type`, `gross_amount`, `status`, `paid_at`, `raw_response` json), dan `blocked_slots` (`date`, `start_time`, `end_time`, `reason`, `created_by`). Pasang seluruh FK (`restrict`/`cascade`) dan composite index sesuai PRD.
  2. Buat Enum PHP 8.1+ (`string` backed): `UserRole`, `BookingStatus`, `PaymentStatus`, `DayType`, `SportType`.
  3. Buat Model (`User`, `Field`, `FieldPrice`, `Booking`, `Payment`, `BlockedSlot`) lengkap dengan `$fillable`, `$casts` ke Enum/datetime/integer, relasi Eloquent, dan local scopes (`scopeOverlapping`, `scopeActiveHoldingSlot`, `scopeExpiredPending`).
  4. Buat Factories untuk semua model dan Seeders (1 admin, 2 customer, 4 lapangan futsal & badminton jam operasional 08:00–23:00, tarif weekday/weekend regular & prime time 17:00–22:00, serta sample bookings & blocked slots).
  5. Tulis Unit/Feature tests untuk relasi Eloquent dan edge-case `scopeOverlapping` (mis. 09:00–10:00 vs 10:00–11:00 tidak bentrok, 09:00–11:00 vs 10:00–12:00 bentrok).
- **Komponen yang Dihasilkan:** 6 file migration, 5 Enum di `app/Enums/`, 6 Model di `app/Models/`, Factories, `DatabaseSeeder` + seeder modular, `tests/Unit/BookingOverlapScopeTest.php`, `tests/Unit/ModelRelationsTest.php`.
- **Dependensi:** Tahap 2 selesai.
- **Definition of Done (DoD):** `php artisan migrate:fresh --seed` sukses di MySQL 8; seluruh test relasi dan boundary overlap hijau; Pint lulus.
- **Estimasi:** 7 jam.

### Tahap 4 — Auth, RBAC, Middleware, Policy, & Base Layout
- **Tujuan:** Mengamankan akses admin vs customer, menerapkan otorisasi resource via Policy, rate limiting endpoint sensitif, dan menyiapkan layout responsif dasar.
- **Task:**
  1. Sesuaikan alur Breeze (`FR-01`): registrasi default role `customer`, login redirect berdasarkan role (`/admin` untuk admin, `/fields` untuk customer), logout, dan reset password.
  2. Buat middleware `EnsureUserIsAdmin` dan daftarkan alias `role` (atau `role:admin`) pada `bootstrap/app.php` (`FR-02`).
  3. Buat `BookingPolicy` (`view`, `cancel`, `pay`, `invoice`) memastikan customer hanya mengakses miliknya dan `invoice` hanya untuk status `paid` (serta admin diizinkan melihat/invoice sesuai kebijakan).
  4. Daftarkan named rate limiters di `AppServiceProvider` untuk `login`, `checkout`, dan `webhook`.
  5. Buat base Blade layouts (`layouts/customer.blade.php` mobile-first dan `layouts/admin.blade.php`) serta landing page publik `/`.
  6. Tulis Feature tests auth, akses `/admin` (customer 403, guest redirect login, admin 200), dan seluruh method `BookingPolicy`.
- **Komponen yang Dihasilkan:** `app/Http/Middleware/EnsureUserIsAdmin.php`, `app/Policies/BookingPolicy.php`, `bootstrap/app.php`, update auth controllers/routes, `resources/views/layouts/customer.blade.php`, `resources/views/layouts/admin.blade.php`, `resources/views/welcome.blade.php`, `tests/Feature/AuthAndRoleTest.php`, `tests/Feature/BookingPolicyTest.php`.
- **Dependensi:** Tahap 3 selesai.
- **Definition of Done (DoD):** Role guard dan `BookingPolicy` teruji lengkap; seluruh test auth & otorisasi hijau; layout tampil rapi di viewport mobile & desktop.
- **Estimasi:** 6 jam.

### Tahap 5 — Core Booking Engine: Availability, Pricing, & Atomic Booking Locking *(High-Risk #1)*
- **Tujuan:** Mengimplementasikan penentuan slot, kalkulasi harga weekday/weekend/jam prima, dan pembuatan booking atomik anti double-booking dengan *row lock*.
- **Task:**
  1. Buat custom exception `SlotNotAvailableException` dengan render pesan ramah pengguna Bahasa Indonesia.
  2. Buat `PricingService`: hitung harga per jam berdasarkan `DayType` (Sabtu/Minggu = `weekend`, lainnya `weekday`) dan `field_prices` pada rentang jam terkait, lalu jumlahkan menjadi snapshot integer IDR.
  3. Buat `AvailabilityService`: hasilkan daftar slot per jam dari `open_time` sampai `close_time` dengan status `available`, `booked` (pending aktif belum expired atau paid), `blocked`, dan `past` (`Asia/Jakarta`), bebas N+1 (< 500 ms).
  4. Buat `BookingService`:
     - `createBooking`: validasi 1–3 jam berurutan, dalam jam operasional, bukan waktu lampau; jalankan `DB::transaction`, kunci baris `Field::lockForUpdate()->findOrFail($fieldId)`, cek ulang bentrok pada `bookings` aktif dan `blocked_slots`, lempar `SlotNotAvailableException` bila bentrok, simpan booking `pending` dengan `expires_at = now()->addMinutes(15)` dan snapshot `total_price`.
     - `cancelBooking`: `pending` boleh dibatalkan kapan saja; `paid` hanya boleh dibatalkan maksimal H-24 jam sebelum waktu mulai (`cancelled` + `cancelled_at`).
  5. Buat `StoreBookingRequest` dengan pesan validasi Bahasa Indonesia.
  6. Buat `FieldController` (`/fields`, `/fields/{field}?date=`) dan `BookingController` (`/bookings`, `POST /bookings`, `/bookings/{booking}`, `POST /bookings/{booking}/cancel`) beserta Blade views (daftar lapangan aktif, grid slot interaktif, konfirmasi booking, riwayat milik sendiri, detail + hitung mundur 15 menit).
  7. Tulis Unit & Feature tests lengkap (`PricingServiceTest`, `AvailabilityServiceTest`, `BookingCreationTest`, `BookingCancellationTest`) serta uji manual konkurensi 2 sesi paralel di MySQL 8.
- **Komponen yang Dihasilkan:** `app/Exceptions/SlotNotAvailableException.php`, `app/Services/PricingService.php`, `app/Services/AvailabilityService.php`, `app/Services/BookingService.php`, `app/Http/Requests/StoreBookingRequest.php`, `app/Http/Controllers/FieldController.php`, `app/Http/Controllers/BookingController.php`, views `fields/*` dan `bookings/*`, test suite Tahap 5.
- **Dependensi:** Tahap 4 selesai.
- **Definition of Done (DoD):** Seluruh aturan slot, harga, pembatalan, dan atomic locking tervalidasi oleh Pest (`Carbon::setTestNow`); uji manual dua transaksi MySQL paralel terbukti hanya meloloskan 1 booking dan menolak yang kedua tanpa error 500.
- **Estimasi:** 13 jam.

### Tahap 6 — Integrasi Midtrans Snap, Webhook Idempoten, & Auto-Expire *(High-Risk #2)*
- **Tujuan:** Mengintegrasikan pembayaran online Midtrans Snap, pemrosesan webhook yang aman & idempoten, serta pelepasan otomatis slot booking kedaluwarsa.
- **Task:**
  1. Buat `InvalidSignatureException` (HTTP 403).
  2. Buat `PaymentService`:
     - `createSnapToken(Booking $booking)`: buat atau gunakan ulang `snap_token` yang masih aktif untuk booking `pending` belum kedaluwarsa melalui Laravel `Http` client ke Midtrans Snap API; simpan record `payments` dengan `order_id` unik (`PAY-{booking_code}-{suffix}`).
     - `handleNotification(array $payload)`: verifikasi `hash('sha512', $orderId.$statusCode.$grossAmount.$serverKey)` terhadap `signature_key`; di dalam `DB::transaction`, kunci `Payment::lockForUpdate()` dan booking terkait; terapkan mapping status Midtrans (`settlement`/`capture`+`accept` -> `settlement` & `paid`; `deny`/`cancel` -> `failed`; `expire` -> `expired`; `pending` -> `pending`); tolak transisi mundur dari status final (`settlement`); pastikan webhook duplikat mengembalikan hasil idempoten tanpa efek samping; deteksi *late settlement* saat booking sudah `expired` -> catat log warning dan tandai `bookings.needs_review = true`; simpan `raw_response`.
  3. Buat `PaymentController` (`POST /bookings/{booking}/pay` dengan `BookingPolicy@pay`) dan `MidtransWebhookController` (`POST /midtrans/notification` dikecualikan dari CSRF + middleware `throttle:webhook`).
  4. Integrasikan Midtrans Snap.js (`snap.pay`) pada halaman detail booking.
  5. Buat command `ExpirePendingBookings` (`bookings:expire-pending`) dan daftarkan di `routes/console.php` setiap menit: ambil kandidat `pending` dengan `expires_at <= now()`, di dalam `DB::transaction` kunci `Booking::lockForUpdate()` dan cek ulang status sebelum mengubah ke `expired` serta menandai `payment` terkait `expired`.
  6. Catat structured log (`Log::info`/`Log::warning`) untuk webhook diterima/ditolak/diproses, kegagalan payment, dan transisi status.
  7. Tulis Pest tests (mock `Http::fake()` untuk Snap API, seluruh status Midtrans, invalid signature 403, idempotensi duplikat, transisi mundur, *late settlement*, dan `ExpirePendingBookings` command + idempotensi command) serta uji manual end-to-end dengan Midtrans Sandbox via ngrok/Cloudflare Tunnel.
- **Komponen yang Dihasilkan:** `app/Exceptions/InvalidSignatureException.php`, `app/Services/PaymentService.php`, `app/Http/Controllers/PaymentController.php`, `app/Http/Controllers/MidtransWebhookController.php`, `app/Console/Commands/ExpirePendingBookings.php`, `routes/console.php`, update `bootstrap/app.php` (CSRF exception), update `bookings/show.blade.php`, `tests/Feature/PaymentSnapTest.php`, `tests/Feature/MidtransWebhookTest.php`, `tests/Feature/ExpirePendingBookingsTest.php`.
- **Dependensi:** Tahap 5 selesai.
- **Definition of Done (DoD):** Pembayaran Midtrans Sandbox (Snap popup -> QRIS/VA simulasi -> webhook -> status `paid`) sukses end-to-end via tunnel; webhook duplikat/invalid/mundur dan auto-expire teruji 100% di Pest.
- **Estimasi:** 13 jam.

### Tahap 7 — Notifikasi Email (Queue) & Invoice PDF
- **Tujuan:** Mengirim notifikasi email konfirmasi & kedaluwarsa secara asinkron tepat sekali dan menyediakan unduhan invoice PDF bernomor unik untuk booking `paid`.
- **Task:**
  1. Buat Queued Notifications `PaymentConfirmed` dan `BookingExpired` (implement `ShouldQueue`, `afterCommit()`), kirim dari `PaymentService` dan `ExpirePendingBookings` hanya saat terjadi transisi status nyata (bukan duplikat webhook).
  2. Buat `InvoiceService` dan template `resources/views/pdf/invoice.blade.php` menggunakan `barryvdh/laravel-dompdf` dengan nomor invoice unik `INV-{booking_code}`, detail customer, lapangan, tanggal/jam, rincian harga IDR, dan status lunas.
  3. Tambahkan endpoint `GET /bookings/{booking}/invoice` (`BookingController@invoice`) dengan otorisasi `BookingPolicy@invoice` (hanya `paid` dan milik sendiri atau admin).
  4. Tulis Pest tests menggunakan `Notification::fake()` (memastikan terkirim tepat sekali untuk `paid` & `expired`, dan tidak terkirim ulang pada webhook duplikat) serta tests unduh PDF (status 200 `application/pdf`, 403 untuk booking milik orang lain atau status selain `paid`).
  5. Uji manual pengiriman email via `php artisan queue:work` dan Mail Catcher Laragon.
- **Komponen yang Dihasilkan:** `app/Notifications/PaymentConfirmed.php`, `app/Notifications/BookingExpired.php`, `app/Services/InvoiceService.php`, `resources/views/pdf/invoice.blade.php`, update `BookingController`, `PaymentService`, `ExpirePendingBookings`, `tests/Feature/BookingNotificationTest.php`, `tests/Feature/InvoicePdfTest.php`.
- **Dependensi:** Tahap 6 selesai.
- **Definition of Done (DoD):** Email konfirmasi dan kedaluwarsa masuk ke Mail Catcher Laragon lewat queue tanpa duplikasi; invoice PDF dapat diunduh hanya pada booking `paid` yang berhak; semua test hijau.
- **Estimasi:** 7 jam.

### Tahap 8 — Admin Panel: CRUD Lapangan, Harga, Blokir Slot, & Kelola Booking
- **Tujuan:** Menyediakan panel manajemen lengkap bagi admin untuk mengelola data master lapangan, tarif tanpa tumpang tindih, blokir slot/walk-in, dan moderasi booking.
- **Task:**
  1. Buat `Admin\FieldController` + `StoreFieldRequest` & `UpdateFieldRequest`: CRUD lapangan (`name`, `sport_type`, `description`, upload `image`, `open_time`, `close_time`, `is_active`).
  2. Buat `Admin\FieldPriceController` + `StorePriceRequest`: CRUD harga per lapangan (`day_type`, `start_time`, `end_time`, `price`) dengan validasi ketat mencegah rentang jam tumpang tindih pada kombinasi `(field_id, day_type)`.
  3. Buat `Admin\BlockedSlotController` + `StoreBlockedSlotRequest`: CRUD blokir slot (`field_id`, `date`, `start_time`, `end_time`, `reason`, `created_by`).
  4. Buat `Admin\BookingController` + `StoreWalkInBookingRequest`/`UpdateAdminBookingStatusRequest`: daftar booking dengan filter (`status`, `date`, `field_id`, `needs_review`), detail transaksi payment (`raw_response`, `order_id`), ubah status (`paid` -> `completed` atau `cancelled`, `pending` -> `cancelled`), dan aksi buat booking walk-in (disimpan sebagai `BlockedSlot` alasan walk-in).
  5. Buat seluruh Blade views di `resources/views/admin/*` yang responsif.
  6. Tulis Feature tests untuk semua CRUD admin, validasi harga tumpang tindih, filter booking, perubahan status, dan blokir walk-in.
- **Komponen yang Dihasilkan:** `app/Http/Controllers/Admin/FieldController.php`, `FieldPriceController.php`, `BlockedSlotController.php`, `BookingController.php`, Form Requests di `app/Http/Requests/Admin/`, views `resources/views/admin/fields/*`, `prices/*`, `blocked-slots/*`, `bookings/*`, `tests/Feature/Admin/`.
- **Dependensi:** Tahap 5 & Tahap 6 selesai.
- **Definition of Done (DoD):** Admin dapat mengelola lapangan, harga (overlap ditolak dengan pesan Bahasa Indonesia), blokir slot, walk-in, dan status booking; seluruh test admin hijau.
- **Estimasi:** 12 jam.

### Tahap 9 — Dashboard Analitik Admin & UI/UX Polish
- **Tujuan:** Menyajikan metrik pendapatan dan okupansi yang akurat pada dashboard admin, melengkapi custom error pages, dan menyempurnakan UX mobile-first.
- **Task:**
  1. Buat `DashboardService` dan `Admin\DashboardController` (`GET /admin`): hitung pendapatan hari ini, bulan ini, total booking per status, persentase okupansi lapangan, data grafik pendapatan 30 hari terakhir, daftar booking terbaru, serta alert booking `needs_review = true`. Pastikan query agregasi teroptimasi dan bebas N+1.
  2. Render grafik 30 hari di `resources/views/admin/dashboard.blade.php` (Chart.js CDN atau SVG/Tailwind bar chart ringan).
  3. Buat custom error pages (`resources/views/errors/403.blade.php`, `404.blade.php`, `500.blade.php`) sesuai tema aplikasi.
  4. Audit dan rapikan UX alur booking customer di layar mobile (pastikan maksimal 5 langkah dari pilih lapangan sampai bayar, countdown timer jelas, feedback validasi dan flash message konsisten).
  5. Tulis Feature test `AdminDashboardTest` yang memverifikasi akurasi perhitungan pendapatan, okupansi, dan deret 30 hari.
- **Komponen yang Dihasilkan:** `app/Services/DashboardService.php`, `app/Http/Controllers/Admin/DashboardController.php`, `resources/views/admin/dashboard.blade.php`, `resources/views/errors/{403,404,500}.blade.php`, `tests/Feature/AdminDashboardTest.php`.
- **Dependensi:** Tahap 7 & Tahap 8 selesai.
- **Definition of Done (DoD):** Angka dashboard identik dengan data database test; error pages kustom aktif; alur mobile <= 5 langkah terverifikasi manual.
- **Estimasi:** 8 jam.

### Tahap 10 — Hardening, CI/CD, README, & Deployment
- **Tujuan:** Memastikan seluruh NFR keamanan & performa terpenuhi, mengotomatiskan CI, melengkapi dokumentasi portofolio, dan merilis aplikasi ke server demo.
- **Task:**
  1. Audit keamanan & NFR: cek CSRF, `Policy` di semua route booking, `$fillable` pada seluruh model, rate limiter (`login`, `checkout`, `webhook`), pastikan tidak ada secret di git history/`.env.example`, dan ukur waktu muat halaman slot (< 500 ms dengan data demo).
  2. Buat workflow GitHub Actions `.github/workflows/ci.yml` menjalankan `composer install`, `vendor/bin/pint --test`, dan `php artisan test`.
  3. Tulis `README.md` komprehensif sesuai PRD Bagian 14: deskripsi, fitur, tech stack, diagram ERD & alur Mermaid, panduan instalasi Laragon, cara menjalankan test & scheduler/queue, daftar akun demo, bagian **Keputusan Teknis**, dan screenshot aplikasi.
  4. *(Opsional — hanya bila seluruh MVP sudah 100% lulus dan sisa buffer Minggu 4 tersedia)*: kerjakan fitur *Could* (`FR-16` command `SendBookingReminders` H-2 jam idempoten dengan `reminder_sent_at`, `FR-21` command auto-complete booking `paid` lewat jam selesai, export CSV).
  5. Deploy ke server staging/produksi (atau VPS/shared-VPS dengan MySQL, queue worker via Supervisor/service, dan cron `* * * * * php artisan schedule:run`), lalu lakukan smoke test Midtrans Sandbox dan Final QA.
- **Komponen yang Dihasilkan:** `.github/workflows/ci.yml`, `README.md`, screenshot di `docs/screenshots/`, (opsional) `app/Console/Commands/SendBookingReminders.php`, tag rilis `v1.0.0`.
- **Dependensi:** Tahap 9 selesai.
- **Definition of Done (DoD):** GitHub Actions CI hijau (`Pint` + `Pest`), `README.md` lengkap, aplikasi live dapat diakses, queue & scheduler berjalan, dan smoke test Midtrans Sandbox berhasil.
- **Estimasi:** 8 jam + 2 jam Final QA.

---

## 3. Pemetaan Tahap ke Minggu dan Hari (4 Minggu, Buffer 10–15%)

**Ringkasan Alokasi Waktu:**
- Total jam kerja inti (Tahap 2 s.d. Tahap 10 + Final QA): **80 jam**
- Total jam buffer cadangan: **12 jam**
- Total kapasitas terencana: **92 jam** (**rasio buffer = 12 / 92 = 13.0%**, memenuhi target **10–15%**)
- Pola mingguan: 6 hari produktif (Senin–Sabtu, ~3–4 jam/hari) + 1 hari istirahat/review mingguan (Minggu).

| Minggu | Hari | Fokus & Tahap | Jam Kerja | Buffer | Milestone / Tag |
|---|---|---|---|---|---|
| **Minggu 1** | Hari 1 | Tahap 2: Setup Breeze, Pest, DomPDF, `.env`, `phpunit.xml`, `config/midtrans.php` | 4 jam | - | |
| | Hari 2 | Tahap 3 (Part 1): Migrations, index/FK, Enums | 3.5 jam | - | |
| | Hari 3 | Tahap 3 (Part 2): Models, scopes, Factories, Seeders, unit tests overlap | 3.5 jam | - | |
| | Hari 4 | Tahap 4 (Part 1): Breeze role redirect, `EnsureUserIsAdmin`, `BookingPolicy`, rate limiter | 3 jam | - | |
| | Hari 5 | Tahap 4 (Part 2): Base layout `customer` & `admin`, landing page, tests auth & policy | 3 jam | - | |
| | Hari 6 | Tahap 5 (Part 1): `PricingService`, `AvailabilityService`, unit tests harga & slot | 4 jam | - | |
| | Hari 7 | **Buffer Minggu 1** (remediation PHP 8.5 / review skema) + Tag rilis | - | 2 jam | `v0.1.0` |
| **Minggu 2** | Hari 8 | Tahap 5 (Part 2): `BookingService` (`DB::transaction` + `lockForUpdate`), `StoreBookingRequest`, `SlotNotAvailableException` | 4.5 jam | - | |
| | Hari 9 | Tahap 5 (Part 3): Customer `FieldController`, `BookingController`, Blade views, Pest tests & uji 2 sesi MySQL | 4.5 jam | - | |
| | Hari 10 | Tahap 6 (Part 1): `PaymentService` (Snap HTTP client + webhook verification & idempotensi) | 4.5 jam | - | |
| | Hari 11 | Tahap 6 (Part 2): `PaymentController`, `MidtransWebhookController`, integrasi Snap.js UI | 4 jam | - | |
| | Hari 12 | Tahap 6 (Part 3): `ExpirePendingBookings` scheduler, *late settlement* guard, Pest webhook & expiry tests | 3 jam | - | |
| | Hari 13 | Tahap 6 (Part 4): Setup ngrok/Cloudflare Tunnel & uji Midtrans Sandbox end-to-end | 1.5 jam | - | |
| | Hari 14 | **Buffer Minggu 2** (debugging webhook/concurrency) + Tag rilis | - | 3 jam | `v0.2.0` |
| **Minggu 3** | Hari 15 | Tahap 7 (Part 1): `PaymentConfirmed` & `BookingExpired` queued notifications + `Notification::fake()` tests | 3.5 jam | - | |
| | Hari 16 | Tahap 7 (Part 2): `InvoiceService`, template PDF, route `/invoice`, Mail Catcher & PDF tests | 3.5 jam | - | |
| | Hari 17 | Tahap 8 (Part 1): `Admin\FieldController` (upload gambar) & `Admin\FieldPriceController` (validasi anti-overlap) | 4 jam | - | |
| | Hari 18 | Tahap 8 (Part 2): `Admin\BlockedSlotController` & walk-in booking | 4 jam | - | |
| | Hari 19 | Tahap 8 (Part 3): `Admin\BookingController` (filter, detail payment, update status) + views | 4 jam | - | |
| | Hari 20 | Tahap 8 (Part 4) / Review: lengkapi Pest tests admin CRUD & validasi overlap harga | (masuk Hari 17-19) | - | |
| | Hari 21 | **Buffer Minggu 3** (perbaikan UX & bug admin) + Tag rilis | - | 3 jam | `v0.3.0` |
| **Minggu 4** | Hari 22 | Tahap 9 (Part 1): `DashboardService` & `Admin\DashboardController` (metrik + chart 30 hari) | 4 jam | - | |
| | Hari 23 | Tahap 9 (Part 2): Custom error pages (`403/404/500`), polish mobile-first, `AdminDashboardTest` | 4 jam | - | |
| | Hari 24 | Tahap 10 (Part 1): Audit keamanan/performa NFR & GitHub Actions `.github/workflows/ci.yml` | 4 jam | - | |
| | Hari 25 | Tahap 10 (Part 2): Penulisan `README.md` lengkap & pengambilan screenshot | 2 jam | - | |
| | Hari 26 | Tahap 10 (Part 3): Deployment, konfigurasi cron scheduler & queue worker, smoke test Sandbox | 2 jam | - | |
| | Hari 27 | **Buffer Minggu 4** (fitur opsional *Could*: `SendBookingReminders` H-2 jam / auto-complete / perapian) | - | 4 jam | |
| | Hari 28 | **Final QA & Release Check** (regresi penuh, verifikasi CI, finalisasi portofolio) | 2 jam | - | `v1.0.0` |

---

## 4. Matriks Keterlacakan (Traceability Matrix FR-01 s.d. FR-21)

| ID | Requirement (Ringkas) | Prioritas | Tahap | Komponen Utama | Test Pest & Verifikasi |
|---|---|---|---|---|---|
| FR-01 | Registrasi, login, logout, reset password (Breeze) | Must | Tahap 4 | Breeze auth controllers & views, `User` model | `AuthAndRoleTest` (register, login, logout, reset password) |
| FR-02 | Role admin & customer; route admin khusus admin | Must | Tahap 4 | `UserRole` enum, `EnsureUserIsAdmin` middleware | `AuthAndRoleTest` (customer 403 `/admin`, admin 200) |
| FR-03 | Admin CRUD lapangan (nama, deskripsi, gambar, jenis, aktif) | Must | Tahap 8 | `Admin\FieldController`, `StoreFieldRequest`, `UpdateFieldRequest` | `AdminFieldTest` (CRUD, upload gambar, filter aktif) |
| FR-04 | Admin atur jam operasional per lapangan | Must | Tahap 8 | `fields.open_time` & `close_time`, `StoreFieldRequest` | `AdminFieldTest` (`close_time > open_time` validation) |
| FR-05 | Admin atur harga per lapangan (weekday/weekend & jam prima) | Must | Tahap 5 & 8 | `PricingService`, `Admin\FieldPriceController`, `StorePriceRequest` | `PricingServiceTest`, `AdminFieldPriceTest` (tolak overlap) |
| FR-06 | Admin CRUD `blocked_slots` dengan alasan | Must | Tahap 8 | `BlockedSlot`, `Admin\BlockedSlotController`, `StoreBlockedSlotRequest` | `AdminBlockedSlotTest` (CRUD & efek ke availability) |
| FR-07 | Tampilkan slot per jam (tersedia, terisi, diblokir, lewat waktu) | Must | Tahap 5 | `AvailabilityService`, `FieldController@show` | `AvailabilityServiceTest` (4 status slot, `Carbon::setTestNow`) |
| FR-08 | Customer booking 1–3 slot berurutan & hitung total harga | Must | Tahap 5 | `StoreBookingRequest`, `BookingService`, `PricingService` | `BookingCreationTest` (tolak >3 jam, non-berurutan, luar jam buka) |
| FR-09 | Pembuatan booking atomik & cegah tumpang tindih | Must | Tahap 3 & 5 | `DB::transaction`, `Field::lockForUpdate()`, `scopeOverlapping` | `BookingOverlapScopeTest`, `BookingCreationTest` + uji manual 2 sesi MySQL |
| FR-10 | Booking dibuat status `pending` dengan `expires_at` +15 menit | Must | Tahap 5 | `BookingService::createBooking`, `BookingStatus::Pending` | `BookingCreationTest` (cek status `pending` & `expires_at` +15m) |
| FR-11 | Pembayaran lewat Midtrans Snap; token disimpan di `payments` | Must | Tahap 6 | `PaymentService::createSnapToken`, `PaymentController` | `PaymentSnapTest` (`Http::fake()` Snap API, reuse token pending) |
| FR-12 | Pembatalan: `pending` kapan saja; `paid` maks H-24 jam (`cancelled`) | Should | Tahap 5 | `BookingService::cancelBooking`, `BookingPolicy@cancel` | `BookingCancellationTest`, `BookingPolicyTest` |
| FR-13 | Webhook Midtrans verifikasi signature, idempoten, update payment & booking | Must | Tahap 6 | `MidtransWebhookController`, `PaymentService::handleNotification` | `MidtransWebhookTest` (signature 403, semua status, duplikat, anti-mundur, *late settlement*) |
| FR-14 | Command terjadwal batalkan otomatis booking `pending` lewat `expires_at` | Must | Tahap 6 | `ExpirePendingBookings` (`bookings:expire-pending`), `routes/console.php` | `ExpirePendingBookingsTest` (expired dilepas, `paid` aman, idempoten) |
| FR-15 | Email konfirmasi pembayaran & notifikasi kedaluwarsa via queue | Must | Tahap 7 | `PaymentConfirmed`, `BookingExpired` (`ShouldQueue`, `afterCommit`) | `BookingNotificationTest` (`Notification::fake()`, tepat sekali) + Mail Catcher |
| FR-16 | Email pengingat 2 jam sebelum jadwal, tidak terkirim ganda | Could | Tahap 10 *(Buffer)* | `SendBookingReminders`, kolom `bookings.reminder_sent_at` | `BookingReminderTest` (`Notification::fake()`, anti-duplikat) |
| FR-17 | Riwayat booking customer dengan status & aksi sesuai policy | Must | Tahap 4 & 5 | `BookingController@index`, `@show`, `BookingPolicy` | `BookingPolicyTest`, `CustomerBookingHistoryTest` (isolasi milik sendiri) |
| FR-18 | Invoice PDF nomor unik, khusus `paid` & pemilik/admin | Should | Tahap 7 | `InvoiceService`, `BookingController@invoice`, `BookingPolicy@invoice` | `InvoicePdfTest` (200 PDF `paid`, 403 `pending`/milik orang lain) |
| FR-19 | Dashboard admin: pendapatan, status, okupansi, grafik 30 hari, terbaru | Must | Tahap 9 | `DashboardService`, `Admin\DashboardController` | `AdminDashboardTest` (akurasi total, okupansi, deret 30 hari) |
| FR-20 | Admin kelola booking: filter, detail payment, ubah status, walk-in | Should | Tahap 8 | `Admin\BookingController`, `BlockedSlot` (walk-in) | `AdminBookingTest` (filter, detail payment, status, walk-in) |
| FR-21 | Admin/command menandai booking `paid` menjadi `completed` pasca jadwal | Could | Tahap 8 & 10 *(Buffer)* | `Admin\BookingController` (manual wajib di Tahap 8; auto-command di Tahap 10 buffer) | `AdminBookingTest` (transisi `paid` -> `completed` tervalidasi) |

---

## 5. Strategi Git

### Branching Model
- `main`: selalu dalam kondisi stabil, seluruh test dan Pint hijau, siap deploy.
- Branch kerja per tahap dari `main`:
  - `feat/tahap-2-setup`
  - `feat/tahap-3-database`
  - `feat/tahap-4-auth-rbac`
  - `feat/tahap-5-booking-engine`
  - `feat/tahap-6-midtrans-expiry`
  - `feat/tahap-7-notifications-invoice`
  - `feat/tahap-8-admin-crud`
  - `feat/tahap-9-dashboard-polish`
  - `chore/tahap-10-hardening-deploy`
- Branch perbaikan cepat: `fix/<scope-singkat>` dan dokumentasi: `docs/<scope-singkat>`.
- Merge ke `main` hanya setelah seluruh **Quality Gate** tahap tersebut terpenuhi (PR / `git merge --no-ff`).

### Conventional Commits
Format: `<type>(<scope>): <subject>` (Bahasa Inggris ringkas, imperative mood, maksimal ~72 karakter).
- Tipe yang digunakan: `feat`, `fix`, `test`, `refactor`, `chore`, `docs`, `ci`, `style`.
- Contoh commit per tahap:
  - `docs(plan): add 4-week development plan and traceability matrix`
  - `chore(setup): install breeze, pest, dompdf and configure midtrans`
  - `feat(database): add migrations, enums, models and seeders`
  - `feat(auth): add admin middleware, booking policy and base layouts`
  - `feat(booking): implement atomic slot locking and pricing service`
  - `feat(payment): integrate midtrans snap, idempotent webhook and auto-expire`
  - `feat(invoice): add queued notifications and pdf invoice download`
  - `feat(admin): add field, price, blocked slot and booking management`
  - `feat(dashboard): add analytics service, 30-day chart and error pages`
  - `ci(github): add pint and pest workflow`

### Tag Rilis per Minggu
- `v0.1.0` (Akhir Minggu 1): Setup, skema database & seeder, Auth/RBAC/Policy, awal Pricing & Availability.
- `v0.2.0` (Akhir Minggu 2): Core Booking Engine dengan row locking + Midtrans Snap + Webhook idempoten + Auto-Expire.
- `v0.3.0` (Akhir Minggu 3): Queued Email Notifications + Invoice PDF + seluruh Admin Panel CRUD & manajemen booking.
- `v1.0.0` (Akhir Minggu 4): Dashboard Analitik, polish mobile-first, CI GitHub Actions, README portofolio, dan rilis produksi/demo.

---

## 6. Quality Gate per Tahap

Setiap tahap **wajib** lolos 4 gerbang kualitas berikut sebelum di-commit/merge ke `main`:

1. **Automated Testing (Pest):**
   - `php artisan test` lulus 100% (0 failure, 0 skipped/relaxed assertion) termasuk unit & feature test baru untuk tahap berjalan.
2. **Code Style & Static Hygiene (Laravel Pint):**
   - `vendor\bin\pint --test` lulus tanpa pelanggaran format.
3. **Integritas Arsitektur & Keamanan:**
   - Logika bisnis tetap di `app/Services/`, status memakai `app/Enums/`, validasi input di `app/Http/Requests/` (pesan Bahasa Indonesia), otorisasi di `app/Policies/` atau middleware.
   - `Model::preventLazyLoading()` aktif di non-production (memastikan bebas N+1).
   - Tidak ada kredensial/API key di-commit (`git diff` bersih dari secret).
   - `storage/logs/laravel.log` tidak mencatat exception tak tertangani saat verifikasi.
4. **Verifikasi Manual Kunci per Tahap:**
   - **Tahap 2:** `php artisan about`, koneksi MySQL, Vite build sukses.
   - **Tahap 3:** `php artisan migrate:fresh --seed`, cek tabel/index/foreign key di MySQL.
   - **Tahap 4:** Uji login admin -> `/admin` (200), login customer -> `/admin` (403), akses booking milik user lain (403).
   - **Tahap 5:** Uji alur booking 1–3 slot di browser, cek `expires_at` +15 menit, dan uji race condition **2 sesi MySQL bersamaan** pada slot yang sama.
   - **Tahap 6:** Uji Snap popup Midtrans Sandbox via ngrok/Cloudflare Tunnel, kirim ulang webhook duplikat (tidak ada efek ganda), dan jalankan `php artisan bookings:expire-pending` pada booking kedaluwarsa.
   - **Tahap 7:** Jalankan `php artisan queue:work --once`, cek email masuk di Mail Catcher Laragon, unduh invoice PDF untuk booking `paid`.
   - **Tahap 8:** Uji CRUD lapangan, upload foto, tolak harga tumpang tindih, buat walk-in booking dan pastikan slot menjadi terblokir di halaman customer.
   - **Tahap 9:** Cocokkan angka dashboard terhadap query MySQL langsung, cek tampilan mobile (375px), dan verifikasi halaman `403`/`404`.
   - **Tahap 10:** Pastikan GitHub Actions CI hijau, verifikasi halaman slot < 500 ms, dan jalankan smoke test live URL dengan Midtrans Sandbox.

---

## 7. Risiko dan Urutan Kerja yang Meminimalkan Risiko

### Mengapa Booking Locking & Webhook Dikerjakan Lebih Awal?
Pada proyek reservasi dengan pembayaran online, **90% kegagalan teknis fatal berada di dua titik**: bentrok slot akibat akses konkuren dan inkonsistensi status akibat webhook asinkron/terlambat. Dengan menempatkan **Tahap 5 (Booking Locking)** dan **Tahap 6 (Midtrans Snap + Webhook + Auto-Expire)** di Minggu 2—segera setelah seeder tersedia di Tahap 3—risiko terbesar diselesaikan dan diverifikasi sejak pertengahan jadwal. Jika terjadi hambatan (misalnya penyesuaian tunnel Midtrans atau debugging *row lock* MySQL), tim masih memiliki buffer Minggu 2–4, sedangkan fitur Admin CRUD (Tahap 8) dan Dashboard (Tahap 9) yang pola teknisnya lebih standar tidak menunda pembuktian arsitektur inti.

### Matriks Risiko dan Mitigasi (Seluruh Risiko PRD Bagian 12)

| No | Risiko | Dampak | Mitigasi Teknis | Tahap Verifikasi |
|---|---|---|---|---|
| 1 | **Race condition / double booking** | Dua customer memesan slot yang sama | `DB::transaction` + `Field::lockForUpdate()->findOrFail()` + cek ulang overlap `bookings` aktif & `blocked_slots` sebelum insert; uji manual 2 sesi MySQL (karena SQLite in-memory tidak mensimulasikan row lock). | Tahap 5 & 10 |
| 2 | **Webhook terlambat atau ganda** | Status booking/payment inkonsisten atau email terkirim dua kali | Verifikasi `SHA-512` signature (403 jika gagal), kunci baris `Payment::lockForUpdate()` per `order_id`, tolak transisi mundur dari `settlement`, respons 200 idempoten tanpa efek samping untuk duplikat, simpan `raw_response`. | Tahap 6 & 7 |
| 3 | **Webhook `settlement` datang setelah `expired`** | Customer sudah membayar tetapi slot sudah dilepas atau dipesan orang lain | Deteksi saat `handleNotification` melihat booking berstatus `expired`; catat log warning, set `bookings.needs_review = true`, tampilkan alert di dashboard admin untuk proses refund manual. | Tahap 6 & 9 |
| 4 | **URL lokal tidak bisa dijangkau Midtrans** | Tidak bisa menguji webhook dari Midtrans Sandbox di localhost Laragon | Gunakan ngrok atau Cloudflare Tunnel untuk mengekspos localhost sementara dan daftarkan URL webhook di Midtrans Sandbox dashboard. | Tahap 6 |
| 5 | **Kompatibilitas PHP 8.5.12 dengan package** | Error instalasi atau deprecation warning pada package pihak ketiga | Verifikasi semua package di Tahap 2; integrasi Midtrans memakai Laravel `Http` client (tanpa SDK lama); fallback ke PHP 8.4 di Laragon jika DomPDF/Pest memblokir. | Tahap 2 |
| 6 | **Scope membengkak (*scope creep*)** | Target 4 minggu gagal tercapai | Disiplin mengunci MVP (`FR-01` s.d. `FR-15`, `FR-17` s.d. `FR-20`); fitur *Could* (`FR-16`, `FR-21` auto-command, CSV, Docker) ditunda ke slot buffer Minggu 4 hanya bila MVP lulus 100%. | Semua Tahap |
| 7 | **Queue / scheduler berhenti di lokal & produksi** | Email konfirmasi dan auto-expire 15 menit tidak berjalan | Jalankan `php artisan queue:work` dan `php artisan schedule:work` saat pengembangan lokal; gunakan Supervisor dan cron server saat deployment. | Tahap 6, 7, 10 |
| 8 | **Kebocoran Midtrans Server Key** | Penyalahgunaan otorisasi pembayaran | Simpan `MIDTRANS_SERVER_KEY` hanya di `.env`, pastikan `.env` ada di `.gitignore`, kosongkan nilai sensitif di `.env.example`, dan cek `git diff` di setiap quality gate. | Tahap 2, 6, 10 |
