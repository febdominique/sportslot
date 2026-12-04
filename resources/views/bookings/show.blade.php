<x-customer-layout :title="'Detail Booking ' . $booking->booking_code">
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <a href="{{ route('bookings.index') }}" class="text-xs font-medium text-emerald-700 hover:underline">
                    &larr; Kembali ke Booking Saya
                </a>
                <h1 class="mt-1 text-xl font-bold text-slate-900">Booking {{ $booking->booking_code }}</h1>
            </div>

            @php
                $badgeClasses = match ($booking->status->badgeColor()) {
                    'amber' => 'bg-amber-100 text-amber-800',
                    'emerald' => 'bg-emerald-100 text-emerald-800',
                    'rose' => 'bg-rose-100 text-rose-800',
                    'sky' => 'bg-sky-100 text-sky-800',
                    default => 'bg-slate-100 text-slate-700',
                };
            @endphp
            <span class="inline-flex rounded-full px-3 py-1 text-xs font-semibold {{ $badgeClasses }}">
                {{ $booking->status->label() }}
            </span>
        </div>
    </x-slot>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            @if ($booking->status === \App\Enums\BookingStatus::Pending && $booking->expires_at)
                <div class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span class="font-semibold">Batas Waktu Pembayaran</span>
                        <span id="booking-countdown"
                            data-expires-at="{{ $booking->expires_at->toIso8601String() }}"
                            class="font-mono text-base font-bold text-amber-800">
                            {{ $booking->expires_at->isFuture() ? 'Menghitung...' : 'Kedaluwarsa' }}
                        </span>
                    </div>
                    <p class="mt-1 text-xs text-amber-800">
                        Selesaikan pembayaran sebelum {{ $booking->expires_at->timezone('Asia/Jakarta')->format('d M Y H:i') }} WIB agar slot tidak dilepas otomatis.
                    </p>
                </div>
            @endif

            <div class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
                <h2 class="text-base font-semibold text-slate-900">Rincian Reservasi</h2>
                <dl class="mt-4 grid gap-4 text-sm sm:grid-cols-2">
                    <div>
                        <dt class="text-slate-500">Kode Booking</dt>
                        <dd class="mt-0.5 font-mono font-semibold text-slate-900">{{ $booking->booking_code }}</dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">Lapangan</dt>
                        <dd class="mt-0.5 font-semibold text-slate-900">
                            {{ $booking->field->name }} ({{ $booking->field->sport_type->label() }})
                        </dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">Tanggal Main</dt>
                        <dd class="mt-0.5 font-medium text-slate-900">{{ $booking->booking_date->translatedFormat('l, d M Y') }}</dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">Jam Main</dt>
                        <dd class="mt-0.5 font-mono font-medium text-slate-900">
                            {{ substr($booking->start_time, 0, 5) }} – {{ substr($booking->end_time, 0, 5) }} WIB
                        </dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">Total Tagihan</dt>
                        <dd class="mt-0.5 text-lg font-bold text-emerald-700">
                            Rp {{ number_format($booking->total_price, 0, ',', '.') }}
                        </dd>
                    </div>
                    @if ($booking->latestPayment)
                        <div>
                            <dt class="text-slate-500">Status Pembayaran</dt>
                            <dd class="mt-0.5 font-medium text-slate-900">
                                {{ $booking->latestPayment->status->label() }}
                                @if ($booking->latestPayment->payment_type)
                                    ({{ strtoupper($booking->latestPayment->payment_type) }})
                                @endif
                            </dd>
                        </div>
                    @endif
                    @if ($booking->notes)
                        <div class="sm:col-span-2">
                            <dt class="text-slate-500">Catatan</dt>
                            <dd class="mt-0.5 text-slate-800">{{ $booking->notes }}</dd>
                        </div>
                    @endif
                </dl>
            </div>
        </div>

        <div class="space-y-4">
            <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm space-y-3">
                <h2 class="text-base font-semibold text-slate-900">Aksi Booking</h2>

                @can('pay', $booking)
                    <button type="button" id="pay-now-btn"
                        data-pay-url="{{ route('bookings.pay', $booking) }}"
                        data-finish-url="{{ route('payments.finish') }}"
                        data-unfinish-url="{{ route('payments.unfinish') }}"
                        data-error-url="{{ route('payments.error') }}"
                        class="w-full rounded-lg bg-emerald-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-emerald-700 disabled:cursor-not-allowed disabled:opacity-60">
                        Bayar Sekarang
                    </button>
                    <a href="{{ route('bookings.pay.show', $booking) }}"
                       class="block w-full rounded-lg border border-emerald-300 bg-white px-4 py-2 text-center text-xs font-semibold text-emerald-700 hover:bg-emerald-50">
                        Buka Halaman Pembayaran
                    </a>
                    <p id="payment-error" role="alert" class="hidden rounded-lg bg-rose-50 p-2.5 text-xs text-rose-700"></p>
                @endcan

                @can('invoice', $booking)
                    <a href="{{ route('bookings.invoice', $booking) }}"
                       class="block w-full rounded-lg bg-slate-900 px-4 py-2.5 text-center text-sm font-semibold text-white hover:bg-slate-800">
                        Unduh Invoice PDF
                    </a>
                @endcan

                @can('cancel', $booking)
                    <form method="POST" action="{{ route('bookings.cancel', $booking) }}"
                        onsubmit="return confirm('Yakin ingin membatalkan booking ini?')">
                        @csrf
                        <button type="submit"
                            class="w-full rounded-lg border border-rose-300 bg-white px-4 py-2.5 text-sm font-semibold text-rose-700 hover:bg-rose-50">
                            Batalkan Booking
                        </button>
                    </form>
                @endcan
            </div>
        </div>
    </div>

    @can('pay', $booking)
        @if (config('midtrans.client_key'))
            <script src="{{ config('midtrans.snap_js_url') }}" data-client-key="{{ config('midtrans.client_key') }}"></script>
        @endif
        <script>
            document.addEventListener('DOMContentLoaded', () => {
                const payBtn = document.getElementById('pay-now-btn');
                const errorEl = document.getElementById('payment-error');
                if (!payBtn) return;

                payBtn.addEventListener('click', async () => {
                    errorEl.classList.add('hidden');
                    payBtn.disabled = true;
                    const originalText = payBtn.textContent;
                    payBtn.textContent = 'Memuat pembayaran...';

                    try {
                        const response = await fetch(payBtn.dataset.payUrl, {
                            method: 'POST',
                            headers: {
                                'Accept': 'application/json',
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                            },
                        });

                        const data = await response.json();
                        if (!response.ok || !data.snap_token) {
                            throw new Error(data.message || 'Gagal memulai pembayaran.');
                        }

                        if (!window.snap) {
                            throw new Error('Midtrans Snap belum siap. Periksa koneksi atau konfigurasi client key.');
                        }

                        const orderQuery = data.order_id ? `?order_id=${encodeURIComponent(data.order_id)}` : '';

                        window.snap.pay(data.snap_token, {
                            onSuccess: () => {
                                window.location.href = `${payBtn.dataset.finishUrl}${orderQuery}`;
                            },
                            onPending: () => {
                                window.location.href = `${payBtn.dataset.unfinishUrl}${orderQuery}`;
                            },
                            onError: () => {
                                window.location.href = `${payBtn.dataset.errorUrl}${orderQuery}`;
                            },
                            onClose: () => {
                                payBtn.disabled = false;
                                payBtn.textContent = originalText;
                            },
                        });
                    } catch (err) {
                        errorEl.textContent = err.message || 'Terjadi kesalahan saat memproses pembayaran.';
                        errorEl.classList.remove('hidden');
                        payBtn.disabled = false;
                        payBtn.textContent = originalText;
                    }
                });
            });
        </script>
    @endcan

    @if ($booking->status === \App\Enums\BookingStatus::Pending && $booking->expires_at)
        <script>
            document.addEventListener('DOMContentLoaded', () => {
                const el = document.getElementById('booking-countdown');
                if (!el) return;

                const expiresAt = new Date(el.dataset.expiresAt).getTime();

                const tick = () => {
                    const diff = Math.max(0, Math.floor((expiresAt - Date.now()) / 1000));
                    if (diff <= 0) {
                        el.textContent = 'Kedaluwarsa';
                        return;
                    }
                    const mins = String(Math.floor(diff / 60)).padStart(2, '0');
                    const secs = String(diff % 60).padStart(2, '0');
                    el.textContent = `${mins}:${secs}`;
                    setTimeout(tick, 1000);
                };

                tick();
            });
        </script>
    @endif
</x-customer-layout>
