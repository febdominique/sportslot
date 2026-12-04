@php
    $isFinish = $state === 'finish';
    $isUnfinish = $state === 'unfinish';

    $meta = match ($state) {
        'finish' => [
            'title' => 'Pembayaran Diproses',
            'badge' => 'Selesai di Midtrans',
            'badgeClass' => 'bg-emerald-100 text-emerald-800',
            'boxClass' => 'border-emerald-200 bg-emerald-50 text-emerald-900',
            'heading' => 'Terima kasih, pembayaran Anda telah dikirim',
            'description' => $booking?->status === \App\Enums\BookingStatus::Paid
                ? 'Pembayaran telah dikonfirmasi sistem dan booking Anda berstatus Dibayar.'
                : 'Konfirmasi akhir sedang disinkronkan melalui webhook Midtrans. Jika status belum berubah dalam beberapa detik, muat ulang halaman detail booking.',
        ],
        'unfinish' => [
            'title' => 'Pembayaran Belum Selesai',
            'badge' => 'Menunggu Penyelesaian',
            'badgeClass' => 'bg-amber-100 text-amber-800',
            'boxClass' => 'border-amber-200 bg-amber-50 text-amber-900',
            'heading' => 'Pembayaran Anda belum diselesaikan',
            'description' => 'Silakan selesaikan instruksi pembayaran (VA/QRIS) atau buka kembali halaman pembayaran sebelum batas waktu berakhir.',
        ],
        default => [
            'title' => 'Pembayaran Gagal',
            'badge' => 'Terjadi Kendala',
            'badgeClass' => 'bg-rose-100 text-rose-800',
            'boxClass' => 'border-rose-200 bg-rose-50 text-rose-900',
            'heading' => 'Pembayaran tidak dapat diproses',
            'description' => 'Transaksi mengalami kegagalan atau ditolak. Anda masih dapat mencoba membayar ulang selama booking belum kedaluwarsa.',
        ],
    };
@endphp

<x-customer-layout :title="$meta['title']">
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h1 class="text-xl font-bold text-slate-900">{{ $meta['title'] }}</h1>
            <span class="inline-flex rounded-full px-3 py-1 text-xs font-semibold {{ $meta['badgeClass'] }}">
                {{ $meta['badge'] }}
            </span>
        </div>
    </x-slot>

    <div class="mx-auto max-w-2xl space-y-6">
        <div class="rounded-xl border p-5 {{ $meta['boxClass'] }}">
            <h2 class="text-base font-semibold">{{ $meta['heading'] }}</h2>
            <p class="mt-1 text-sm">{{ $meta['description'] }}</p>
        </div>

        @if ($booking && $payment)
            <div class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
                <h3 class="text-base font-semibold text-slate-900">Ringkasan Transaksi</h3>
                <dl class="mt-4 grid gap-4 text-sm sm:grid-cols-2">
                    <div>
                        <dt class="text-slate-500">Kode Booking</dt>
                        <dd class="mt-0.5 font-mono font-semibold text-slate-900">{{ $booking->booking_code }}</dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">Order ID</dt>
                        <dd class="mt-0.5 font-mono font-medium text-slate-900">{{ $payment->order_id }}</dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">Lapangan</dt>
                        <dd class="mt-0.5 font-medium text-slate-900">{{ $booking->field->name }}</dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">Jadwal Main</dt>
                        <dd class="mt-0.5 font-mono font-medium text-slate-900">
                            {{ $booking->booking_date->translatedFormat('d M Y') }} &bull; {{ substr($booking->start_time, 0, 5) }}–{{ substr($booking->end_time, 0, 5) }} WIB
                        </dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">Total Tagihan</dt>
                        <dd class="mt-0.5 font-bold text-emerald-700">
                            Rp {{ number_format($payment->gross_amount, 0, ',', '.') }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">Status Saat Ini</dt>
                        <dd class="mt-0.5 font-semibold text-slate-900">
                            {{ $booking->status->label() }} (Pembayaran: {{ $payment->status->label() }})
                        </dd>
                    </div>
                </dl>
            </div>
        @endif

        <div class="flex flex-wrap gap-3">
            @if ($booking)
                <a href="{{ route('bookings.show', $booking) }}"
                   class="rounded-lg bg-slate-900 px-4 py-2.5 text-sm font-semibold text-white hover:bg-slate-800">
                    Lihat Detail Booking
                </a>

                @can('pay', $booking)
                    <a href="{{ route('bookings.pay.show', $booking) }}"
                       class="rounded-lg bg-emerald-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-emerald-700">
                        {{ $isUnfinish ? 'Lanjutkan Pembayaran' : 'Bayar Sekarang' }}
                    </a>
                @endcan

                @can('invoice', $booking)
                    <a href="{{ route('bookings.invoice', $booking) }}"
                       class="rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">
                        Unduh Invoice PDF
                    </a>
                @endcan
            @endif

            <a href="{{ route('bookings.index') }}"
               class="rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-medium text-slate-700 hover:bg-slate-50">
                Kembali ke Booking Saya
            </a>
        </div>
    </div>
</x-customer-layout>
