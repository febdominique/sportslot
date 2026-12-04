<x-mail::message>
# Halo, {{ $customerName }}!

Jadwal main Anda akan dimulai dalam kurang dari 2 jam. Harap datang 10 menit sebelum jadwal dimulai untuk persiapan.

<x-mail::table>
| Detail | Informasi |
| :--- | :--- |
| Kode Booking | **{{ $booking->booking_code }}** |
| Lapangan | {{ $booking->field->name }} |
| Tanggal | {{ $dateLabel }} |
| Jam Main | {{ $timeRange }} |
</x-mail::table>

<x-mail::button :url="$detailUrl">
Lihat Detail Booking
</x-mail::button>

Sampai jumpa di lapangan!<br>
Salam,<br>
Tim {{ config('app.name') }}
</x-mail::message>
