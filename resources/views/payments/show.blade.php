<x-customer-layout :title="'Pembayaran Booking ' . $booking->booking_code">
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <a href="{{ route('bookings.show', $booking) }}" class="text-xs font-medium text-emerald-700 hover:underline">
                    &larr; Kembali ke Detail Booking
                </a>
                <h1 class="mt-1 text-xl font-bold text-slate-900">Pembayaran {{ $booking->booking_code }}</h1>
            </div>

            <span class="inline-flex rounded-full bg-amber-100 px-3 py-1 text-xs font-semibold text-amber-800">
                {{ $booking->status->label() }}
            </span>
        </div>
    </x-slot>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            @if ($booking->expires_at)
                <div class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span class="font-semibold">Batas Waktu Pembayaran</span>
                        <span id="payment-countdown"
                            data-expires-at="{{ $booking->expires_at->toIso8601String() }}"
                            class="font-mono text-base font-bold text-amber-800">
                            {{ $booking->expires_at->isFuture() ? 'Menghitung...' : 'Kedaluwarsa' }}
                        </span>
                    </div>
                    <p class="mt-1 text-xs text-amber-800">
                        Selesaikan pembayaran sebelum {{ $booking->expires_at->timezone('Asia/Jakarta')->format('d M Y H:i') }} WIB.
                    </p>
                </div>
            @endif

            <div class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
                <h2 class="text-base font-semibold text-slate-900">Ringkasan Pembayaran</h2>
                <dl class="mt-4 grid gap-4 text-sm sm:grid-cols-2">
                    <div>
                        <dt class="text-slate-500">Order ID Midtrans</dt>
                        <dd class="mt-0.5 font-mono font-semibold text-slate-900">{{ $payment->order_id }}</dd>
                    </div>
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
                        <dt class="text-slate-500">Jadwal Main</dt>
                        <dd class="mt-0.5 font-mono font-medium text-slate-900">
                            {{ $booking->booking_date->translatedFormat('d M Y') }} &bull; {{ substr($booking->start_time, 0, 5) }}–{{ substr($booking->end_time, 0, 5) }} WIB
                        </dd>
                    </div>
                    <div class="sm:col-span-2 border-t border-slate-100 pt-4">
                        <dt class="text-slate-500">Total Pembayaran</dt>
                        <dd class="mt-0.5 text-2xl font-bold text-emerald-700">
                            Rp {{ number_format($payment->gross_amount, 0, ',', '.') }}
                        </dd>
                    </div>
                </dl>
            </div>
        </div>

        <div class="space-y-4">
            <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm space-y-3">
                <h2 class="text-base font-semibold text-slate-900">Midtrans Snap</h2>
                <p class="text-xs text-slate-600">
                    Klik tombol di bawah untuk membuka popup pembayaran Midtrans (QRIS, Virtual Account, e-Wallet, atau Kartu).
                </p>

                @if (! config('midtrans.client_key'))
                    <p class="rounded-lg border border-amber-200 bg-amber-50 p-3 text-xs text-amber-800">
                        Client Key Midtrans belum dikonfigurasi pada <code>.env</code>. Isi <code>MIDTRANS_CLIENT_KEY</code> untuk memunculkan Snap.js.
                    </p>
                @endif

                <button type="button" id="snap-pay-btn"
                    class="w-full rounded-lg bg-emerald-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-emerald-700 disabled:cursor-not-allowed disabled:opacity-60">
                    Bayar dengan Midtrans
                </button>

                <p id="snap-payment-error" role="alert" class="hidden rounded-lg bg-rose-50 p-2.5 text-xs text-rose-700"></p>

                <a href="{{ route('bookings.show', $booking) }}"
                   class="block w-full rounded-lg border border-slate-300 bg-white px-4 py-2 text-center text-sm font-medium text-slate-700 hover:bg-slate-50">
                    Kembali ke Detail Booking
                </a>
            </div>
        </div>
    </div>

    @if (config('midtrans.client_key'))
        <script src="{{ config('midtrans.snap_js_url') }}" data-client-key="{{ config('midtrans.client_key') }}"></script>
    @endif

    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const btn = document.getElementById('snap-pay-btn');
            const errorEl = document.getElementById('snap-payment-error');
            const snapToken = @js($payment->snap_token);
            const finishUrl = @js(route('payments.finish', ['order_id' => $payment->order_id]));
            const unfinishUrl = @js(route('payments.unfinish', ['order_id' => $payment->order_id]));
            const errorUrl = @js(route('payments.error', ['order_id' => $payment->order_id]));

            if (btn) {
                btn.addEventListener('click', () => {
                    errorEl.classList.add('hidden');

                    if (!window.snap) {
                        errorEl.textContent = 'Midtrans Snap.js belum siap. Periksa koneksi atau MIDTRANS_CLIENT_KEY.';
                        errorEl.classList.remove('hidden');
                        return;
                    }

                    btn.disabled = true;
                    const originalText = btn.textContent;
                    btn.textContent = 'Membuka Midtrans...';

                    window.snap.pay(snapToken, {
                        onSuccess: () => {
                            window.location.href = finishUrl;
                        },
                        onPending: () => {
                            window.location.href = unfinishUrl;
                        },
                        onError: () => {
                            window.location.href = errorUrl;
                        },
                        onClose: () => {
                            btn.disabled = false;
                            btn.textContent = originalText;
                        },
                    });
                });
            }

            const countdownEl = document.getElementById('payment-countdown');
            if (countdownEl) {
                const expiresAt = new Date(countdownEl.dataset.expiresAt).getTime();

                const tick = () => {
                    const diff = Math.max(0, Math.floor((expiresAt - Date.now()) / 1000));
                    if (diff <= 0) {
                        countdownEl.textContent = 'Kedaluwarsa';
                        return;
                    }
                    const mins = String(Math.floor(diff / 60)).padStart(2, '0');
                    const secs = String(diff % 60).padStart(2, '0');
                    countdownEl.textContent = `${mins}:${secs}`;
                    setTimeout(tick, 1000);
                };

                tick();
            }
        });
    </script>
</x-customer-layout>
