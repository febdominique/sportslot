# Panduan Uji Konkurensi Manual (MySQL 8)

## Mengapa SQLite `:memory:` Tidak Cukup?

1. **Tidak ada row-level locking:** SQLite hanya mengunci keseluruhan file database (atau tabel pada mode tertentu), dan pada SQLite `:memory:` setiap koneksi tidak merepresentasikan dua transaksi terpisah yang saling menunggu *row lock* InnoDB.
2. **Perilaku `SELECT ... FOR UPDATE` berbeda:** Di MySQL 8 (InnoDB), `Field::query()->lockForUpdate()->findOrFail($id)` menerjemahkan query menjadi `SELECT * FROM fields WHERE id = ? LIMIT 1 FOR UPDATE`. Sesi kedua yang mencoba mengunci baris `field` yang sama akan **memblokir (menunggu)** hingga Sesi 1 `COMMIT` atau `ROLLBACK`. Di SQLite, `FOR UPDATE` tidak memicu *row-level serialization* seperti InnoDB.

---

## Langkah Uji Manual dengan 2 Sesi MySQL

Pastikan database MySQL sudah termigrasi dan ter-seed (`php artisan migrate:fresh --seed`). Buka **dua terminal terpisah**, masing-masing masuk ke MySQL CLI (`mysql -u root sportslot`).

### Persiapan Data Target
Gunakan `field_id = 1`, `booking_date = '2026-12-20'`, slot `19:00:00` – `20:00:00`. Pastikan belum ada booking aktif maupun `blocked_slots` pada slot tersebut.

### Eksekusi Paralel (2 Terminal)

| Urutan | Terminal 1 (Sesi A — User 1) | Terminal 2 (Sesi B — User 2) |
|---|---|---|
| 1 | `SET autocommit = 0; START TRANSACTION;` | `SET autocommit = 0; START TRANSACTION;` |
| 2 | `SELECT id, is_active FROM fields WHERE id = 1 FOR UPDATE;` *(berhasil langsung)* | |
| 3 | | `SELECT id, is_active FROM fields WHERE id = 1 FOR UPDATE;` *(**MENUNGGU / BLOCKED** oleh lock Sesi A)* |
| 4 | Cek overlap:<br>`SELECT COUNT(*) FROM bookings WHERE field_id = 1 AND booking_date = '2026-12-20' AND start_time < '20:00:00' AND end_time > '19:00:00' AND (status = 'paid' OR (status = 'pending' AND expires_at > NOW()));` *(hasil = `0`)* | *(masih menunggu lock)* |
| 5 | `INSERT INTO bookings (booking_code, user_id, field_id, booking_date, start_time, end_time, total_price, status, expires_at, created_at, updated_at) VALUES ('SS-RACE-001', 2, 1, '2026-12-20', '19:00:00', '20:00:00', 180000, 'pending', DATE_ADD(NOW(), INTERVAL 15 MINUTE), NOW(), NOW());` | *(masih menunggu lock)* |
| 6 | `COMMIT;` *(melepas lock `fields.id = 1`)* | *(langsung lanjut setelah Sesi A `COMMIT`!)* |
| 7 | | Cek overlap:<br>`SELECT COUNT(*) FROM bookings WHERE field_id = 1 AND booking_date = '2026-12-20' AND start_time < '20:00:00' AND end_time > '19:00:00' AND (status = 'paid' OR (status = 'pending' AND expires_at > NOW()));` *(hasil = `1` -> **BENTROK TERDETEKSI!**)* |
| 8 | | `ROLLBACK;` *(di aplikasi melempar `SlotNotAvailableException`)* |

### Hasil yang Diharapkan
- Hanya **1 baris** booking (`SS-RACE-001`) tersimpan untuk `field_id = 1`, `2026-12-20`, `19:00:00–20:00:00`.
- Sesi B tidak bisa membaca kondisi "slot kosong" sebelum Sesi A selesai `COMMIT`, sehingga *double booking* tercegah 100%.

### Bersihkan Data Uji
```sql
DELETE FROM bookings WHERE booking_code = 'SS-RACE-001';
```
