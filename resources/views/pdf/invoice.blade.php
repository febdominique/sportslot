<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ $invoiceNumber }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; color: #0f172a; font-size: 12px; margin: 32px; }
        .header { border-bottom: 2px solid #059669; padding-bottom: 14px; margin-bottom: 20px; }
        .brand { font-size: 20px; font-weight: bold; color: #059669; }
        .meta { margin-top: 6px; color: #475569; font-size: 11px; }
        .badge { display: inline-block; background: #d1fae5; color: #065f46; padding: 4px 10px; border-radius: 4px; font-weight: bold; font-size: 11px; }
        .grid { width: 100%; border-collapse: collapse; margin-bottom: 20px; }
        .grid td { vertical-align: top; padding: 4px 0; }
        .table { width: 100%; border-collapse: collapse; margin-top: 12px; }
        .table th { background: #f1f5f9; text-align: left; padding: 10px; border-bottom: 1px solid #cbd5e1; font-size: 11px; text-transform: uppercase; }
        .table td { padding: 10px; border-bottom: 1px solid #e2e8f0; }
        .text-right { text-align: right; }
        .total-row td { font-weight: bold; font-size: 14px; border-top: 2px solid #0f172a; border-bottom: none; }
        .footer { margin-top: 32px; padding-top: 12px; border-top: 1px solid #e2e8f0; color: #64748b; font-size: 10px; }
    </style>
</head>
<body>
    <div class="header">
        <table class="grid">
            <tr>
                <td>
                    <div class="brand">SportSlot</div>
                    <div class="meta">Sistem Reservasi Lapangan Olahraga</div>
                </td>
                <td class="text-right">
                    <div style="font-size: 16px; font-weight: bold;">INVOICE</div>
                    <div class="meta">{{ $invoiceNumber }}</div>
                    <div style="margin-top: 6px;"><span class="badge">LUNAS</span></div>
                </td>
            </tr>
        </table>
    </div>

    <table class="grid">
        <tr>
            <td style="width: 55%;">
                <strong>Ditagihkan Kepada:</strong><br>
                {{ $booking->user->name }}<br>
                {{ $booking->user->email }}
            </td>
            <td>
                <strong>Detail Transaksi:</strong><br>
                Kode Booking: {{ $booking->booking_code }}<br>
                @if ($booking->latestPayment)
                    Order ID: {{ $booking->latestPayment->order_id }}<br>
                    Metode: {{ strtoupper($booking->latestPayment->payment_type ?? '-') }}<br>
                    Dibayar: {{ $booking->latestPayment->paid_at?->timezone('Asia/Jakarta')->format('d M Y H:i') ?? '-' }} WIB
                @endif
            </td>
        </tr>
    </table>

    <table class="table">
        <thead>
            <tr>
                <th>Lapangan</th>
                <th>Tanggal</th>
                <th>Jam Main</th>
                <th class="text-right">Total</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>
                    <strong>{{ $booking->field->name }}</strong><br>
                    <span style="color: #64748b; font-size: 11px;">{{ $booking->field->sport_type->label() }}</span>
                </td>
                <td>{{ $booking->booking_date->format('d M Y') }}</td>
                <td>{{ substr($booking->start_time, 0, 5) }} – {{ substr($booking->end_time, 0, 5) }} WIB</td>
                <td class="text-right">Rp {{ number_format($booking->total_price, 0, ',', '.') }}</td>
            </tr>
            <tr class="total-row">
                <td colspan="3" class="text-right">Total Pembayaran</td>
                <td class="text-right">Rp {{ number_format($booking->total_price, 0, ',', '.') }}</td>
            </tr>
        </tbody>
    </table>

    <div class="footer">
        Invoice ini diterbitkan secara otomatis oleh SportSlot dan sah tanpa tanda tangan basah.
    </div>
</body>
</html>
