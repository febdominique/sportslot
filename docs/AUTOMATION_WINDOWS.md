# Panduan Queue Worker & Scheduler di Windows (Laragon)

Dokumen ini menjelaskan cara menjalankan pemrosesan antrean email (`queue:work`) dan penjadwalan otomatis (`schedule:work`) untuk SportSlot di Windows dalam dua terminal PowerShell terpisah.

---

## 1. Prasyarat `.env` dan Database

Pastikan konfigurasi berikut aktif di file `.env`:

```env
APP_TIMEZONE=Asia/Jakarta
APP_LOCALE=id
QUEUE_CONNECTION=database

MAIL_MAILER=smtp
MAIL_HOST=127.0.0.1
MAIL_PORT=1025
MAIL_USERNAME=null
MAIL_PASSWORD=null
MAIL_FROM_ADDRESS="noreply@sportslot.test"
MAIL_FROM_NAME="${APP_NAME}"
```

Pastikan migrasi sudah dijalankan (termasuk tabel `jobs`, `failed_jobs`, dan kolom `bookings.reminder_sent_at`):

```powershell
php artisan migrate
php artisan config:clear
```

> [!NOTE]
> Jika Anda menggunakan **Laragon Mail Catcher**, pastikan fitur **Mail Catcher** di Laragon aktif (atau jalankan **Mailpit** di `127.0.0.1:1025` dengan UI `http://localhost:8025`).

---

## 2. Jalankan di 2 Terminal PowerShell Terpisah

### Terminal 1 — Queue Worker (Notifikasi Email)

Jalankan worker untuk memproses `PaymentConfirmed`, `BookingExpired`, dan `BookingReminder`:

```powershell
cd C:\laragon\www\sportslot
php artisan queue:work --tries=3 --timeout=60
```

Perintah tambahan yang sering dipakai:

- Proses 1 job saja lalu berhenti (berguna saat uji manual):
  ```powershell
  php artisan queue:work --once
  ```
- Muat ulang worker setelah mengubah kode Notification atau template email:
  ```powershell
  php artisan queue:restart
  ```

### Terminal 2 — Scheduler (Otomasi Berkala)

Jalankan scheduler agar command terdaftar dieksekusi sesuai jadwal (`routes/console.php`):

```powershell
cd C:\laragon\www\sportslot
php artisan schedule:work
```

Daftar jadwal yang aktif:

| Command | Jadwal | Fungsi |
|---|---|---|
| `bookings:expire-pending` | Tiap menit | Kedaluwarsakan booking `pending` lewat `expires_at` & kirim `BookingExpired` |
| `bookings:send-reminders` | Tiap 10 menit | Kirim `BookingReminder` H-2 jam untuk booking `paid` (anti-duplikat via `reminder_sent_at`) |
| `bookings:complete-finished` | Tiap jam | Ubah booking `paid` yang telah lewat jam selesai menjadi `completed` |

Verifikasi daftar jadwal atau uji manual satu kali:

```powershell
php artisan schedule:list
php artisan bookings:expire-pending
php artisan bookings:send-reminders
```

---

## 3. Cek Email & Troubleshooting

- **Laragon Mail Catcher:** Buka **Laragon → Menu → Mail Catcher** (atau klik tombol **Mail Catcher**). Jika menggunakan Mailpit, buka `http://localhost:8025`.
- **Cek job gagal:**
  ```powershell
  php artisan queue:failed
  php artisan queue:retry all
  ```
- **Pantau log aplikasi secara real-time:**
  ```powershell
  Get-Content storage\logs\laravel.log -Wait -Tail 30
  ```
- **Catatan produksi (Linux/VPS):** Jalankan `php artisan queue:work` di bawah Supervisor dan tambahkan cron `* * * * * cd /path/to/sportslot && php artisan schedule:run >> /dev/null 2>&1`.
