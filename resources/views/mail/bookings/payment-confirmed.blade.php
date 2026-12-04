<x-mail::message>
# Halo, {{ $customerName }}!

Pembayaran Anda untuk reservasi lapangan telah berhasil dikonfirmasi. Berikut ringkasan booking Anda:

<x-mail::table>
| Detail | Informasi |
| :--- | :--- |
| Kode Booking | **{{ $booking->booking_code }}** |
| Lapangan | {{ $booking->field->name }} |
| Tanggal | {{ $dateLabel }} |
| Jam Main | {{ $timeRange }} |
| Total Dibayar | **{{ $formattedTotal }}** |
| Status | Lunas |
</x-mail::table>

<x-mail::button :url="$detailUrl">
Lihat Detail & Unduh Invoice
</x-mail::button>

Terima kasih telah menggunakan {{ config('app.name') }}.

Salam,<br>
Tim {{ config('app.name') }}
</x-mail::message>
