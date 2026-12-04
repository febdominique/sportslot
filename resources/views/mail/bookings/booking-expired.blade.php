<x-mail::message>
# Halo, {{ $customerName }}

Booking Anda telah kedaluwarsa karena melewati batas waktu pembayaran 15 menit. Slot waktu terkait telah dilepas kembali agar dapat dipesan oleh pengguna lain.

<x-mail::table>
| Detail | Informasi |
| :--- | :--- |
| Kode Booking | **{{ $booking->booking_code }}** |
| Lapangan | {{ $booking->field->name }} |
| Tanggal | {{ $dateLabel }} |
| Jam Main | {{ $timeRange }} |
| Status | Kedaluwarsa |
</x-mail::table>

<x-mail::button :url="$fieldsUrl">
Cari Jadwal Lain
</x-mail::button>

Salam,<br>
Tim {{ config('app.name') }}
</x-mail::message>
