# Panduan Deploy Produksi SportSlot (VPS & Railway)

Dokumen ini merangkum konfigurasi produksi untuk **SportSlot** pada **VPS (Ubuntu + Nginx + PHP 8.4-FPM + MySQL 8)** dan **Railway**, termasuk cache Laravel, Supervisor, Cron, HTTPS, serta konfigurasi Midtrans.

---

## 1. Environment Produksi (`.env`)

Gunakan konfigurasi minimum berikut di lingkungan produksi (jangan pernah menyalakan `APP_DEBUG=true` atau menyimpan secret ke Git):

```env
APP_NAME=SportSlot
APP_ENV=production
APP_KEY=base64:<hasil-php-artisan-key-generate>
APP_DEBUG=false
APP_URL=https://sportslot.example.com
# Isi IP reverse proxy/load balancer dipisah koma (mis. 127.0.0.1 atau IP internal Railway/Cloudflare)
TRUSTED_PROXIES=127.0.0.1
APP_TIMEZONE=Asia/Jakarta

APP_LOCALE=id
APP_FALLBACK_LOCALE=en
APP_FAKER_LOCALE=id_ID

LOG_CHANNEL=daily
LOG_LEVEL=info

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=sportslot_prod
DB_USERNAME=sportslot_user
DB_PASSWORD=<password-kuat>

SESSION_DRIVER=database
SESSION_LIFETIME=120
SESSION_ENCRYPT=true
SESSION_SECURE_COOKIE=true

QUEUE_CONNECTION=database
CACHE_STORE=database
FILESYSTEM_DISK=local

MAIL_MAILER=smtp
MAIL_HOST=<smtp-host>
MAIL_PORT=587
MAIL_USERNAME=<smtp-user>
MAIL_PASSWORD=<smtp-password>
MAIL_FROM_ADDRESS="noreply@sportslot.example.com"
MAIL_FROM_NAME="${APP_NAME}"

MIDTRANS_IS_PRODUCTION=true
MIDTRANS_MERCHANT_ID=<merchant-id-prod>
MIDTRANS_CLIENT_KEY=<Mid-client-prod>
MIDTRANS_SERVER_KEY=<Mid-server-prod>
MIDTRANS_SIGNATURE_KEY=
MIDTRANS_IS_SANITIZED=true
MIDTRANS_IS_3DS=true
```

> [!CAUTION]
> Jika aplikasi berada di balik reverse proxy TLS (Nginx, Cloudflare, atau Railway edge proxy), pastikan `TRUSTED_PROXIES` terisi agar Laravel membaca header `X-Forwarded-Proto` dengan benar (lihat `AppServiceProvider::boot()`).

---

## 2. Optimasi Cache & Rilis Kode

Setiap kali deploy kode baru (di VPS maupun Railway release command), jalankan urutan perintah berikut:

```bash
composer install --no-dev --optimize-autoloader --no-interaction
npm ci && npm run build

php artisan migrate --force
php artisan storage:link

php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache

# Wajib dijalankan setelah deploy agar queue worker memuat kode terbaru
php artisan queue:restart
```

Untuk membersihkan cache saat mengubah `.env`:

```bash
php artisan optimize:clear
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

---

## 3. Deploy di VPS (Ubuntu + Nginx + PHP 8.4-FPM + MySQL 8)

### A. Virtual Host Nginx & HTTPS (Certbot)

Buat file `/etc/nginx/sites-available/sportslot`:

```nginx
server {
    listen 80;
    server_name sportslot.example.com;
    root /var/www/sportslot/public;

    index index.php;
    charset utf-8;
    client_max_body_size 10M;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location = /favicon.ico { access_log off; log_not_found off; }
    location = /robots.txt  { access_log off; log_not_found off; }

    error_page 404 /index.php;

    location ~ \.php$ {
        fastcgi_pass unix:/run/php/php8.4-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;
        fastcgi_hide_header X-Powered-By;
    }

    location ~ /\.(?!well-known).* {
        deny all;
    }
}
```

Aktifkan site dan pasang sertifikat HTTPS Let's Encrypt:

```bash
sudo ln -s /etc/nginx/sites-available/sportslot /etc/nginx/sites-enabled/
sudo nginx -t && sudo systemctl reload nginx
sudo apt install -y certbot python3-certbot-nginx
sudo certbot --nginx -d sportslot.example.com --redirect
```

### B. Supervisor untuk Queue Worker

Instal Supervisor (`sudo apt install -y supervisor`), lalu buat `/etc/supervisor/conf.d/sportslot-worker.conf`:

```ini
[program:sportslot-worker]
process_name=%(program_name)s_%(process_num)02d
command=php /var/www/sportslot/artisan queue:work database --sleep=3 --tries=3 --max-time=3600 --timeout=60
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
user=www-data
numprocs=2
redirect_stderr=true
stdout_logfile=/var/www/sportslot/storage/logs/worker.log
stopwaitsecs=3600
```

Aktifkan worker:

```bash
sudo supervisorctl reread
sudo supervisorctl update
sudo supervisorctl start sportslot-worker:*
sudo supervisorctl status
```

### C. Cron untuk Laravel Scheduler

Tambahkan entri crontab milik user `www-data` (`sudo crontab -u www-data -e`):

```cron
* * * * * cd /var/www/sportslot && php artisan schedule:run >> /dev/null 2>&1
```

Command terjadwal di `routes/console.php` yang akan berjalan otomatis:
- `bookings:expire-pending` (tiap menit)
- `bookings:send-reminders` (tiap 10 menit)
- `bookings:complete-finished` (tiap jam)

---

## 4. Deploy di Railway

Railway dapat membangun aplikasi Laravel langsung dari repository Git menggunakan deteksi otomatis PHP/Composer & Node (Railpack/Nixpacks) tanpa Dockerfile, dengan 3 service terpisah dari repo yang sama:

1. **Tambahkan Database MySQL** di project Railway.
2. **Service 1 — `web` (App):**
   - Pre-deploy / Release Command: `php artisan migrate --force && php artisan storage:link && php artisan config:cache && php artisan route:cache && php artisan view:cache && php artisan event:cache`
   - Start Command: `php artisan serve --host=0.0.0.0 --port=${PORT:-8080}` (atau gunakan PHP-FPM/Nginx bawaan buildpack Railway).
   - Healthcheck path: `/up`.
   - HTTPS aktif otomatis pada domain `*.up.railway.app` atau custom domain.
3. **Service 2 — `worker` (Queue):**
   - Source: repo yang sama.
   - Custom Start Command: `php artisan queue:work database --sleep=3 --tries=3 --timeout=60`
4. **Service 3 — `scheduler`:**
   - Source: repo yang sama.
   - Custom Start Command: `php artisan schedule:work`
5. **Environment Variables Shared di Railway:**
   - Set `APP_ENV=production`, `APP_DEBUG=false`, `APP_KEY`, `APP_URL=https://${{RAILWAY_PUBLIC_DOMAIN}}`, `TRUSTED_PROXIES=*`, `APP_TIMEZONE=Asia/Jakarta`, `SESSION_SECURE_COOKIE=true`.
   - Hubungkan `DB_HOST=${{MySQL.MYSQLHOST}}`, `DB_PORT=${{MySQL.MYSQLPORT}}`, `DB_DATABASE=${{MySQL.MYSQLDATABASE}}`, `DB_USERNAME=${{MySQL.MYSQLUSER}}`, `DB_PASSWORD=${{MySQL.MYSQLPASSWORD}}`.
   - Isi `MIDTRANS_*` dan `MAIL_*`.
   - Untuk persistensi gambar lapangan (`fields.image`), pasang **Railway Volume** pada `storage/app/public`.

---

## 5. Pengaturan Midtrans (Production & Sandbox)

Masuk ke **Midtrans Dashboard** ([Production](https://dashboard.midtrans.com) / [Sandbox](https://dashboard.sandbox.midtrans.com)):

1. **Settings → Access Keys**:
   - Salin `Merchant ID`, `Client Key`, dan `Server Key` ke `.env`.
   - Set `MIDTRANS_IS_PRODUCTION=true` untuk production (`false` untuk sandbox).
2. **Settings → Configuration**:
   - **Payment Notification URL:** `https://<domain-anda>/midtrans/notification`
   - **Finish Redirect URL:** `https://<domain-anda>/payments/finish`
   - **Unfinish Redirect URL:** `https://<domain-anda>/payments/unfinish`
   - **Error Redirect URL:** `https://<domain-anda>/payments/error`
3. **Pastikan Keamanan Webhook:**
   - Endpoint `/midtrans/notification` dikecualikan dari CSRF (`bootstrap/app.php`) dan dilindungi `throttle:webhook` (60 req/menit per IP).
   - Verifikasi signature `SHA-512` (`hash_equals`) membandingkan `signature_key` terhadap `order_id . status_code . gross_amount . server_key`.
   - Pantau halaman **Admin → Bookings** (filter `Perlu Review` / `needs_review = true`) secara berkala untuk menangani *late settlement* atau anomali `gross_amount`.
