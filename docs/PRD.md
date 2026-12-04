# PRD SportSlot

**Sistem Reservasi Lapangan Olahraga dengan Pembayaran Online**

Versi 1.0 | Pengembang: 1 orang | Target: 4 minggu | Stack: Laravel 12, MySQL 8, Breeze (Blade), Tailwind, Midtrans Snap (sandbox), Pest

## 1. Ringkasan Produk

**Tujuan.** SportSlot memungkinkan pelanggan memesan lapangan futsal/badminton per jam secara online, membayar langsung, dan menerima konfirmasi otomatis. Admin mengelola lapangan, harga, jadwal, dan memantau pendapatan.

**Masalah yang diselesaikan.**
- Pemesanan manual lewat chat rawan double booking dan lupa mencatat.
- Pembayaran dan konfirmasi dilakukan manual sehingga lambat.
- Pemilik tidak punya data okupansi dan pendapatan yang rapi.

**Target pengguna.** Pelanggan (individu atau tim yang ingin main), dan pengelola lapangan (admin).

**Success metrics.**

| Metrik | Target |
|---|---|
| Double booking pada slot yang sama | 0 kasus (dibuktikan test) |
| Booking pending yang kedaluwarsa dilepas otomatis | 100% dalam maksimal 1 menit setelah expires_at |
| Webhook ganda menghasilkan efek ganda | 0 kasus (idempoten) |
| Alur booking sampai bayar | Maksimal 5 langkah |
| Cakupan test pada alur kritis | Booking, konflik slot, webhook, expiry semuanya tercakup |

## 2. Persona dan User Stories

**Persona.**
- **Rizky (Customer, 24 th)**: ingin cepat melihat jam kosong dan bayar lewat QRIS tanpa chat panjang.
- **Bu Sari (Admin, 45 th)**: mengelola 4 lapangan, ingin tahu pendapatan harian dan mencegah bentrok jadwal.

**User stories dan acceptance criteria.**

| ID | User story | Acceptance criteria |
|---|---|---|
| US-01 | Sebagai customer, saya ingin mendaftar dan login, agar bisa memesan. | Register dengan nama, email, password tervalidasi; login berhasil mengarah ke daftar lapangan. |
| US-02 | Sebagai customer, saya ingin melihat daftar lapangan, agar bisa memilih. | Hanya lapangan aktif tampil dengan gambar, nama, harga mulai. |
| US-03 | Sebagai customer, saya ingin melihat slot jam per tanggal, agar tahu yang kosong. | Slot terisi, diblokir, atau sudah lewat tampil nonaktif; tanggal lampau tidak bisa dipilih. |
| US-04 | Sebagai customer, saya ingin memesan 1 sampai 3 jam berurutan, agar bisa main lebih lama. | Slot tidak berurutan ditolak; total harga dihitung benar. |
| US-05 | Sebagai customer, saya ingin membayar online, agar pesanan terkonfirmasi cepat. | Snap popup muncul; setelah bayar sukses status menjadi paid otomatis. |
| US-06 | Sebagai customer, saya ingin batas waktu bayar jelas, agar tidak menahan slot orang lain. | Booking pending berlaku 15 menit, hitung mundur tampil, lewat batas menjadi expired. |
| US-07 | Sebagai customer, saya ingin melihat riwayat dan mengunduh invoice, agar punya bukti. | Riwayat hanya milik sendiri; invoice PDF hanya untuk booking paid. |
| US-08 | Sebagai customer, saya ingin membatalkan booking, agar fleksibel. | Aturan pembatalan pada FR-12 berlaku. |
| US-09 | Sebagai admin, saya ingin mengelola lapangan, harga, dan jam operasional. | CRUD berfungsi; harga tidak boleh tumpang tindih. |
| US-10 | Sebagai admin, saya ingin memblokir slot, agar bisa maintenance atau booking walk-in. | Slot terblokir tidak bisa dipesan customer. |
| US-11 | Sebagai admin, saya ingin dashboard pendapatan dan okupansi. | Statistik harian/bulanan dan grafik 30 hari akurat. |
| US-12 | Sebagai admin, saya ingin memfilter dan mengelola semua booking. | Filter status, tanggal, lapangan; ubah status manual yang diizinkan. |

## 3. Scope

**MVP (wajib).** Auth dan role, CRUD lapangan dan harga, blokir slot, ketersediaan slot, booking anti double-booking, pembayaran Midtrans dan webhook, auto-expire, email notifikasi, riwayat, invoice PDF, dashboard admin.

**Nice-to-have.** Pengingat 2 jam sebelum main, booking manual walk-in oleh admin, export laporan CSV, Docker, GitHub Actions.

**Di luar scope.** Refund otomatis lewat API, multi-cabang/multi-tenant, aplikasi mobile, chat, sistem poin/voucher, pembayaran selain Midtrans, booking berulang (membership).

## 4. Functional Requirements

| ID | Requirement | Prioritas |
|---|---|---|
| FR-01 | Registrasi, login, logout, reset password (Breeze). | Must |
| FR-02 | Role admin dan customer; route admin hanya untuk admin. | Must |
| FR-03 | Admin CRUD lapangan (nama, deskripsi, gambar, jenis, status aktif). | Must |
| FR-04 | Admin mengatur jam operasional per lapangan (jam buka dan tutup). | Must |
| FR-05 | Admin mengatur harga per lapangan berdasarkan tipe hari (weekday/weekend) dan rentang jam (termasuk jam prima). | Must |
| FR-06 | Admin CRUD blocked_slots dengan alasan. | Must |
| FR-07 | Sistem menampilkan slot per jam dengan status: tersedia, terisi, diblokir, lewat waktu. | Must |
| FR-08 | Customer membuat booking 1 sampai 3 slot berurutan; sistem menghitung total harga. | Must |
| FR-09 | Pembuatan booking atomik dan mencegah tumpang tindih (transaction + lock). | Must |
| FR-10 | Booking dibuat berstatus pending dengan expires_at 15 menit. | Must |
| FR-11 | Pembayaran lewat Midtrans Snap; token disimpan di payments. | Must |
| FR-12 | Pembatalan: pending boleh dibatalkan kapan saja; paid boleh dibatalkan maksimal H-24 jam dan ditandai cancelled (refund diproses manual di luar sistem). | Should |
| FR-13 | Webhook Midtrans memverifikasi signature dan idempoten, lalu memperbarui payment dan booking. | Must |
| FR-14 | Command terjadwal membatalkan otomatis booking pending yang melewati expires_at. | Must |
| FR-15 | Email konfirmasi pembayaran dan notifikasi kedaluwarsa via queue. | Must |
| FR-16 | Email pengingat 2 jam sebelum jadwal, tidak terkirim ganda. | Could |
| FR-17 | Riwayat booking customer dengan status dan aksi sesuai policy. | Must |
| FR-18 | Invoice PDF dengan nomor unik, hanya untuk booking paid dan milik sendiri (atau admin). | Should |
| FR-19 | Dashboard admin: pendapatan, booking per status, okupansi, grafik 30 hari, booking terbaru. | Must |
| FR-20 | Admin mengelola booking: filter, lihat detail pembayaran, ubah status ke completed/cancelled, buat booking walk-in. | Should |
| FR-21 | Admin dapat menandai booking paid menjadi completed setelah jadwal selesai (manual atau otomatis lewat command). | Could |

**Aturan bisnis tambahan.**
- Slot berdurasi tetap 1 jam, dimulai tepat di jam penuh.
- Booking pending aktif (belum expired) dan paid menahan slot.
- Booking tidak boleh melewati jam tutup dan tidak boleh di waktu yang sudah lewat.
- Harga dihitung per slot lalu dijumlahkan; harga disimpan sebagai snapshot di booking agar tidak berubah jika tarif diubah kemudian.

## 5. Non-Functional Requirements

| Aspek | Requirement |
|---|---|
| Keamanan | CSRF aktif (kecuali webhook yang diverifikasi signature); Policy di semua resource; mass assignment dikontrol; password di-hash; rate limiting pada login, checkout, dan webhook; server key hanya di .env. |
| Integritas data | Foreign key, unique constraint, transaksi pada operasi multi-tabel. |
| Performa | Halaman slot memuat dalam kurang dari 500 ms pada data demo; eager loading dan index wajib; tidak ada N+1. |
| Validasi | Semua input melalui Form Request; pesan error berbahasa Indonesia. |
| Error handling | Exception khusus (SlotNotAvailableException, InvalidSignatureException); halaman 403/404/500 kustom; pesan ramah untuk pengguna. |
| Logging | Log webhook (diterima, ditolak, diproses), kegagalan pembayaran, dan perubahan status booking. |
| Zona waktu | Aplikasi memakai Asia/Jakarta; semua perbandingan waktu lewat Carbon pada zona yang sama. |
| Kualitas | Laravel Pint, Pest, CI GitHub Actions. |
| Kompatibilitas | Responsif (mobile-first) karena mayoritas pelanggan memakai ponsel. |

## 6. Alur Bisnis dan State Machine

**Alur booking customer.**

```mermaid
flowchart TD
  A[Login] --> B[Pilih lapangan]
  B --> C[Pilih tanggal dan slot]
  C --> D[Konfirmasi booking]
  D --> E{Slot masih tersedia?}
  E -- Tidak --> C
  E -- Ya --> F[Booking pending, expires_at +15 menit]
  F --> G[Bayar via Midtrans Snap]
  G --> H{Pembayaran}
  H -- Sukses --> I[Booking paid + email + invoice]
  H -- Gagal/Timeout --> J[Booking expired, slot dilepas]
```

**Status booking.**

```mermaid
stateDiagram-v2
  [*] --> pending
  pending --> paid: webhook settlement/capture
  pending --> expired: lewat expires_at
  pending --> cancelled: dibatalkan customer/admin
  paid --> completed: jadwal selesai
  paid --> cancelled: batal (syarat H-24)
  expired --> [*]
  cancelled --> [*]
  completed --> [*]
```

**Status payment.**

```mermaid
stateDiagram-v2
  [*] --> pending
  pending --> settlement
  pending --> failed: deny/cancel
  pending --> expired
  settlement --> refunded: manual
```

**Pemetaan status Midtrans.** settlement atau capture (fraud accept) menjadi payment settlement dan booking paid; pending tetap pending; deny dan cancel menjadi failed; expire menjadi expired. Transisi mundur (mis. dari paid ke pending) ditolak.

## 7. Desain Database

```mermaid
erDiagram
  users ||--o{ bookings : membuat
  fields ||--o{ bookings : dipesan
  fields ||--o{ field_prices : memiliki
  fields ||--o{ blocked_slots : memiliki
  bookings ||--o{ payments : dibayar
  users {
    bigint id PK
    string name
    string email UK
    string password
    string role
  }
  fields {
    bigint id PK
    string name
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
    unsigned_int price
  }
  bookings {
    bigint id PK
    string booking_code UK
    bigint user_id FK
    bigint field_id FK
    date booking_date
    time start_time
    time end_time
    unsigned_int total_price
    string status
    datetime expires_at
  }
  payments {
    bigint id PK
    bigint booking_id FK
    string order_id UK
    string snap_token
    string payment_type
    unsigned_int gross_amount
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
  }
```

**Detail tabel, index, dan constraint.**

| Tabel | Kolom penting dan tipe | Index / Constraint |
|---|---|---|
| users | id, name (string), email (string), password, role (string, default customer), timestamps | UNIQUE email; index role |
| fields | id, name, description (text null), image (string null), open_time (time), close_time (time), is_active (bool) | index is_active |
| field_prices | id, field_id, day_type (weekday/weekend), start_time, end_time, price (unsigned int) | FK field_id cascade; index (field_id, day_type) |
| bookings | id, booking_code, user_id, field_id, booking_date (date), start_time, end_time, total_price, status, expires_at (null), cancelled_at (null), notes (null) | UNIQUE booking_code; FK user_id (restrict) dan field_id (restrict); index komposit (field_id, booking_date, status); index (status, expires_at) |
| payments | id, booking_id, order_id, snap_token (null), payment_type (null), gross_amount, status, paid_at (null), raw_response (json null) | UNIQUE order_id; FK booking_id; index status |
| blocked_slots | id, field_id, date, start_time, end_time, reason (null), created_by | FK field_id cascade; index (field_id, date) |

**Catatan constraint.** MySQL tidak punya exclusion constraint untuk rentang waktu, jadi pencegahan tumpang tindih dilakukan di level aplikasi dengan transaction dan row lock (bagian 10). Unique order_id memastikan satu notifikasi mengacu ke satu pembayaran.

## 8. Desain Route dan Endpoint

| Method | URI | Aksi | Middleware / Policy |
|---|---|---|---|
| GET | / | Landing page | publik |
| GET | /fields | Daftar lapangan | auth |
| GET | /fields/{field} | Detail dan grid slot (query: date) | auth |
| POST | /bookings | Buat booking | auth, verified, throttle |
| GET | /bookings | Riwayat milik sendiri | auth |
| GET | /bookings/{booking} | Detail dan pembayaran | auth, BookingPolicy@view |
| POST | /bookings/{booking}/cancel | Batalkan | auth, BookingPolicy@cancel |
| POST | /bookings/{booking}/pay | Buat/ambil Snap token | auth, BookingPolicy@pay |
| GET | /bookings/{booking}/invoice | Unduh PDF | auth, BookingPolicy@invoice |
| POST | /midtrans/notification | Webhook | tanpa CSRF, verifikasi signature, throttle |
| GET | /admin | Dashboard | auth, role:admin |
| Resource | /admin/fields | CRUD lapangan | auth, role:admin |
| Resource | /admin/fields/{field}/prices | Harga | auth, role:admin |
| Resource | /admin/blocked-slots | Blokir slot | auth, role:admin |
| GET/PATCH | /admin/bookings | Kelola booking | auth, role:admin |
| POST | /admin/bookings | Booking walk-in | auth, role:admin |

## 9. Arsitektur Aplikasi

```
app/
  Enums/        UserRole, BookingStatus, PaymentStatus, DayType
  Models/       User, Field, FieldPrice, Booking, Payment, BlockedSlot
  Services/     AvailabilityService, PricingService, BookingService, PaymentService
  Exceptions/   SlotNotAvailableException, InvalidSignatureException
  Http/
    Controllers/        Customer: Field, Booking, Payment
    Controllers/Admin/  Dashboard, Field, FieldPrice, BlockedSlot, Booking
    Controllers/        MidtransWebhookController
    Middleware/         EnsureUserIsAdmin
    Requests/           StoreBookingRequest, StoreFieldRequest, StorePriceRequest, StoreBlockedSlotRequest
  Policies/     BookingPolicy
  Console/Commands/  ExpirePendingBookings, SendBookingReminders
  Notifications/     PaymentConfirmed, BookingExpired, BookingReminder
  Jobs/              (opsional) ProcessMidtransNotification
resources/views/  layouts (customer, admin), fields, bookings, admin/*, pdf/invoice
tests/Feature, tests/Unit
```

**Tanggung jawab layer.** Controller tipis (validasi dan respons); logika bisnis di Service; status memakai Enum; otorisasi di Policy; validasi di Form Request.

## 10. Strategi Teknis

**a. Locking slot (anti double-booking).**
1. Mulai `DB::transaction`.
2. Kunci baris lapangan dengan `Field::lockForUpdate()->findOrFail()` sebagai titik serialisasi untuk lapangan dan tanggal tersebut (juga mencakup kasus tanpa baris booking yang bisa dikunci).
3. Cek tumpang tindih pada bookings aktif dengan kondisi `start_time < :end AND end_time > :start` dan status pending belum expired atau paid, serta pada blocked_slots.
4. Jika bentrok, lempar SlotNotAvailableException (transaction rollback).
5. Jika aman, simpan booking pending, expires_at = now + 15 menit, dan total harga snapshot.

Pengujian konkurensi sungguhan dilakukan manual di MySQL (dua sesi), karena SQLite in-memory tidak merepresentasikan row locking.

**b. Idempotensi webhook.**
- Verifikasi `sha512(order_id + status_code + gross_amount + server_key)` terhadap signature_key; tolak jika salah (HTTP 403).
- Di dalam transaction, kunci baris payment berdasarkan order_id (`lockForUpdate`).
- Terapkan transisi hanya jika status baru valid dan berbeda dari status saat ini; status final (settlement) tidak diubah mundur.
- Notifikasi duplikat menghasilkan respons 200 tanpa efek samping (email tidak dikirim dua kali).
- Simpan raw_response untuk audit.

**c. Auto-expire.**
- Command `bookings:expire-pending` dijadwalkan tiap menit.
- Query: pending dengan expires_at lewat; di dalam transaction kunci dan cek ulang status sebelum mengubah ke expired, agar tidak bentrok dengan webhook yang masuk bersamaan.
- Payment terkait ditandai expired; notifikasi dikirim lewat queue.
- Jika webhook settlement datang terlambat setelah expired, tangani sesuai kebijakan: tandai untuk review admin dan catat di log (slot mungkin sudah dipesan orang lain).

**d. Zona waktu.** `APP_TIMEZONE=Asia/Jakarta`; seluruh kolom datetime disimpan dan dibandingkan dalam zona yang sama; test memakai `Carbon::setTestNow()`.

**e. Harga.** Integer rupiah; pemetaan hari (Sabtu dan Minggu = weekend) dan jam prima dicari dari field_prices per slot; booking menyimpan total_price sebagai snapshot.

## 11. Strategi Testing (Pest)

| Area | Skenario |
|---|---|
| Model | Relasi benar; scope overlapping akurat pada batas jam (selesai 10:00 dan mulai 10:00 tidak bentrok). |
| Availability | Slot booking pending aktif = terisi; pending expired = tersedia; blocked = diblokir; jam lampau nonaktif. |
| Pricing | Weekday vs weekend; lintas jam prima; total beberapa slot. |
| Booking | Berhasil membuat; bentrok ditolak; tanggal lampau ditolak; di luar jam operasional ditolak; lebih dari 3 jam ditolak; slot tidak berurutan ditolak. |
| Otorisasi | Customer 403 pada /admin; customer tidak bisa lihat/bayar/batalkan booking orang lain; invoice hanya untuk paid. |
| Webhook | Signature valid/invalid; notifikasi ganda tidak menggandakan efek; semua status Midtrans; transisi mundur ditolak. |
| Expiry | Pending lewat batas menjadi expired; paid tidak disentuh; berjalan ulang tidak mengubah apa pun. |
| Notifikasi | Notification::fake: terkirim tepat sekali untuk konfirmasi dan kedaluwarsa. |
| Admin | CRUD dan validasi harga tumpang tindih; statistik dashboard akurat. |
| Manual | Uji dua sesi MySQL untuk race condition; uji Snap sandbox end-to-end dengan ngrok. |

## 12. Risiko dan Mitigasi

| Risiko | Dampak | Mitigasi |
|---|---|---|
| Race condition booking | Double booking | Transaction + lock pada baris lapangan; uji manual dua sesi. |
| Webhook terlambat atau ganda | Status tidak konsisten | Idempotensi, lock payment, validasi transisi status. |
| Webhook settlement setelah expired | Pelanggan bayar tapi slot hilang | Deteksi, log, tandai untuk review admin, kebijakan refund manual terdokumentasi. |
| URL lokal tidak bisa dijangkau Midtrans | Tidak bisa uji webhook | ngrok atau Cloudflare Tunnel. |
| Kompatibilitas PHP 8.5 dengan package | Error saat instalasi | Jalankan composer update; fallback ke PHP 8.4 via Laragon. |
| Scope membengkak | Gagal selesai 4 minggu | Disiplin MVP; fitur Could dikerjakan hanya jika waktu tersisa. |
| Queue/scheduler berhenti di lokal | Email dan expiry tidak jalan | Jalankan queue:work dan schedule:work; supervisor/cron di produksi. |
| Kebocoran server key | Keamanan pembayaran | Hanya di .env, tidak di-commit, .env.example tanpa nilai asli. |

## 13. Rencana Kerja 4 Minggu (ringkas)

| Minggu | Fokus | Definition of done |
|---|---|---|
| 1 | Setup, database, model, enum, seeder, auth, role, policy | migrate:fresh --seed sukses; test role hijau |
| 2 | CRUD admin, availability, pricing, BookingService, riwayat | Booking aman dari konflik; test hijau |
| 3 | Midtrans, webhook, auto-expire, notifikasi email | Pembayaran sandbox end-to-end berhasil |
| 4 | Invoice, dashboard, hardening, README, deploy, CI | Demo online dan dokumentasi lengkap |

## 14. Rencana README dan Materi CV

**README.** Deskripsi, fitur, tech stack, diagram ERD dan alur, instalasi (Laragon dan Docker), menjalankan test, akun demo, bagian Keputusan Teknis, dan screenshot.

**Poin CV.**
- Membangun sistem reservasi lapangan dengan Laravel 12 dan Midtrans, mencakup pembayaran online, webhook idempoten, dan auto-expiry booking via scheduler.
- Mencegah double booking dengan database transaction dan row locking, divalidasi lewat automated test (Pest).
- Menerapkan role-based access (admin/customer) dengan Policy dan Form Request, serta dashboard analitik pendapatan dan okupansi.

## 15. Pertanyaan Klarifikasi

1. Apakah kebijakan pembatalan booking yang sudah dibayar (H-24 jam, refund manual) sesuai, atau ingin tanpa pembatalan setelah paid?
2. Apakah jam operasional default 08:00 sampai 23:00 dan jam prima 17:00 sampai 22:00 cocok?
3. Apakah satu proyek mendukung beberapa jenis olahraga (futsal dan badminton) dengan satu tabel fields, atau cukup satu jenis?
4. Apakah verifikasi email wajib sebelum booking, atau cukup login saja?
5. Apakah booking walk-in oleh admin perlu menghasilkan invoice, atau hanya memblokir slot?

**Asumsi default (jika pertanyaan di atas belum dijawab):** pembatalan paid maksimal H-24 jam dengan refund manual; jam operasional 08:00 sampai 23:00 dan jam prima 17:00 sampai 22:00; beberapa jenis olahraga dalam satu tabel fields; verifikasi email tidak wajib; booking walk-in hanya memblokir slot tanpa invoice.
