# Panduan Uji Midtrans Snap Sandbox (Windows)

Dokumen ini menjelaskan cara menghubungkan aplikasi lokal SportSlot di Windows/Laragon dengan **Midtrans Sandbox** agar webhook `POST /midtrans/notification` dapat diterima secara langsung.

> [!CAUTION]
> **Jangan pernah** menuliskan `MIDTRANS_SERVER_KEY` asli ke `.env.example`, file konfigurasi, dokumentasi, atau commit Git. Simpan key asli hanya di file `.env` lokal (yang sudah masuk `.gitignore`).

---

## 1. Konfigurasi Key Midtrans Sandbox di `.env`

1. Masuk ke [Midtrans Sandbox Dashboard](https://dashboard.sandbox.midtrans.com).
2. Buka menu **Settings → Access Keys**.
3. Salin **Merchant ID**, **Client Key**, dan **Server Key** ke file `.env`:

```env
MIDTRANS_IS_PRODUCTION=false
MIDTRANS_MERCHANT_ID=GXXXXXXXXX
MIDTRANS_CLIENT_KEY=SB-Mid-client-xxxxxxxxxxxxxxxx
MIDTRANS_SERVER_KEY=SB-Mid-server-xxxxxxxxxxxxxxxx
MIDTRANS_IS_SANITIZED=true
MIDTRANS_IS_3DS=true
```

4. Jalankan `php artisan config:clear` setiap kali mengubah `.env`.

---

## 2. Jalankan Tunnel Publik di Windows

Midtrans Sandbox membutuhkan URL HTTPS publik agar dapat mengirim webhook ke `POST /midtrans/notification`. Pilih salah satu tunnel berikut:

### Opsi A — Cloudflare Tunnel (`cloudflared`) *(Direkomendasikan, tanpa batas sesi)*

1. Instal `cloudflared` via winget di PowerShell:
   ```powershell
   winget install Cloudflare.cloudflared
   ```
2. Jalankan server Laravel lokal (terminal 1):
   ```powershell
   php artisan serve --host=127.0.0.1 --port=8000
   ```
3. Jalankan tunnel (terminal 2):
   ```powershell
   cloudflared tunnel --url http://127.0.0.1:8000
   ```
   *(Jika memakai Laragon Virtual Host `http://sportslot.test:80`, gunakan: `cloudflared tunnel --url http://127.0.0.1:80 --http-host-header sportslot.test`)*
4. Salin URL HTTPS acak yang muncul, misalnya: `https://example-random-name.trycloudflare.com`.

### Opsi B — ngrok

1. Instal `ngrok` via winget di PowerShell:
   ```powershell
   winget install Ngrok.Ngrok
   ```
2. Daftarkan authtoken dari dashboard ngrok:
   ```powershell
   ngrok config add-authtoken <NGROK_AUTHTOKEN>
   ```
3. Jalankan server Laravel (`php artisan serve --port=8000`) lalu buka tunnel:
   ```powershell
   ngrok http 8000
   ```
   *(Jika memakai Laragon Virtual Host `sportslot.test`, gunakan: `ngrok http --host-header=rewrite sportslot.test:80`)*
4. Salin URL HTTPS forwarding yang muncul, misalnya: `https://abcd-1234.ngrok-free.app`.

---

## 3. Pengisian URL di Dashboard Midtrans Sandbox

Buka [Midtrans Sandbox Dashboard](https://dashboard.sandbox.midtrans.com) → **Settings → Configuration**, lalu isi URL berikut (ganti `<tunnel-domain>` dengan domain dari Cloudflare Tunnel atau ngrok):

| Kolom di Dashboard Midtrans | URL |
|---|---|
| **Payment Notification URL** | `https://<tunnel-domain>/midtrans/notification` |
| **Recurring Notification URL** | *(kosongkan / tidak dipakai)* |
| **Pay Account Notification URL** | *(kosongkan / tidak dipakai)* |
| **Finish Redirect URL** | `https://<tunnel-domain>/payments/finish` |
| **Unfinish Redirect URL** | `https://<tunnel-domain>/payments/unfinish` |
| **Error Redirect URL** | `https://<tunnel-domain>/payments/error` |

> [!NOTE]
> Pastikan `APP_URL` di `.env` juga disesuaikan sementara dengan `https://<tunnel-domain>` bila menguji redirect langsung melalui browser di URL tunnel, atau akses aplikasi langsung melalui `https://<tunnel-domain>` agar session/cookie tetap konsisten saat redirect balik dari Snap.

---

## 4. Uji Pembayaran dengan Midtrans Simulator

1. Jalankan queue worker agar email `PaymentConfirmed` / `BookingExpired` ikut teruji:
   ```powershell
   php artisan queue:work
   ```
2. Buka aplikasi lewat URL tunnel → login sebagai customer → buat booking baru (status `pending`, batas bayar 15 menit).
3. Klik **Bayar Sekarang** (atau buka `/bookings/{id}/pay`) → popup Snap muncul → pilih metode pembayaran (misalnya **QRIS** atau **BCA Virtual Account**).
4. Salin nomor VA / URL QRIS dari Snap, lalu selesaikan pembayaran di [Midtrans Payment Simulator](https://simulator.sandbox.midtrans.com).
5. Pantau log aplikasi secara real-time di PowerShell:
   ```powershell
   Get-Content storage\logs\laravel.log -Wait -Tail 30
   ```
   Pastikan muncul log `Midtrans webhook received` dan `Midtrans webhook processed`, status payment berubah menjadi `settlement`, dan status booking menjadi `paid`.
