<x-admin-layout :title="'Detail Booking ' . $booking->booking_code">
    <x-slot name="header">
        Detail Booking {{ $booking->booking_code }}
    </x-slot>

    <div class="space-y-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <a href="{{ route('admin.bookings.index') }}"
               class="rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">
                &larr; Kembali ke Kelola Booking
            </a>

            @if ($booking->needs_review)
                <form method="POST" action="{{ route('admin.bookings.resolve-review', $booking) }}">
                    @csrf
                    @method('PATCH')
                    <button type="submit"
                        class="rounded-lg bg-amber-600 px-3.5 py-2 text-xs font-semibold text-white hover:bg-amber-700">
                        Tandai Review Selesai
                    </button>
                </form>
            @endif
        </div>

        <div class="grid gap-6 lg:grid-cols-3">
            <div class="space-y-6 lg:col-span-2">
                <div class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
                    <h2 class="text-base font-semibold text-slate-900">Informasi Booking</h2>
                    <dl class="mt-4 grid gap-4 text-sm sm:grid-cols-2">
                        <div>
                            <dt class="text-slate-500">Customer</dt>
                            <dd class="mt-0.5 font-medium text-slate-900">{{ $booking->user->name }} ({{ $booking->user->email }})</dd>
                        </div>
                        <div>
                            <dt class="text-slate-500">Lapangan</dt>
                            <dd class="mt-0.5 font-medium text-slate-900">{{ $booking->field->name }}</dd>
                        </div>
                        <div>
                            <dt class="text-slate-500">Jadwal</dt>
                            <dd class="mt-0.5 font-mono font-medium text-slate-900">
                                {{ $booking->booking_date->format('d M Y') }} &bull; {{ substr($booking->start_time, 0, 5) }}–{{ substr($booking->end_time, 0, 5) }} WIB
                            </dd>
                        </div>
                        <div>
                            <dt class="text-slate-500">Total Harga</dt>
                            <dd class="mt-0.5 text-base font-bold text-emerald-700">
                                Rp {{ number_format($booking->total_price, 0, ',', '.') }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-slate-500">Status</dt>
                            <dd class="mt-0.5 font-semibold text-slate-900">{{ $booking->status->label() }}</dd>
                        </div>
                        @if ($booking->notes)
                            <div class="sm:col-span-2">
                                <dt class="text-slate-500">Catatan Customer</dt>
                                <dd class="mt-0.5 text-slate-800">{{ $booking->notes }}</dd>
                            </div>
                        @endif
                    </dl>
                </div>

                <div class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
                    <h2 class="text-base font-semibold text-slate-900">Riwayat Pembayaran</h2>
                    <div class="mt-4 space-y-4">
                        @forelse ($booking->payments as $payment)
                            <div class="rounded-lg border border-slate-200 p-4 text-sm">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <span class="font-mono text-xs font-semibold text-slate-900">{{ $payment->order_id }}</span>
                                    <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-700">
                                        {{ $payment->status->label() }}
                                    </span>
                                </div>
                                <div class="mt-2 grid gap-2 text-xs text-slate-600 sm:grid-cols-3">
                                    <div>Nominal: <strong>Rp {{ number_format($payment->gross_amount, 0, ',', '.') }}</strong></div>
                                    <div>Metode: <strong>{{ strtoupper($payment->payment_type ?? '-') }}</strong></div>
                                    <div>Paid At: <strong>{{ $payment->paid_at?->timezone('Asia/Jakarta')->format('d M Y H:i') ?? '-' }}</strong></div>
                                </div>
                                @if ($payment->raw_response)
                                    <pre class="mt-3 max-h-48 overflow-auto rounded bg-slate-900 p-3 text-[11px] text-slate-100">{{ json_encode($payment->raw_response, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>
                                @endif
                            </div>
                        @empty
                            <p class="text-sm text-slate-500">Belum ada transaksi pembayaran untuk booking ini.</p>
                        @endforelse
                    </div>
                </div>
            </div>

            <div>
                <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm space-y-3">
                    <h2 class="text-base font-semibold text-slate-900">Ubah Status Booking</h2>

                    @if ($errors->has('status'))
                        <p class="rounded-lg bg-rose-50 p-2.5 text-xs text-rose-700">{{ $errors->first('status') }}</p>
                    @endif

                    @if ($booking->status->canTransitionTo(\App\Enums\BookingStatus::Completed))
                        @if ($canMarkCompleted)
                            <form method="POST" action="{{ route('admin.bookings.status', $booking) }}">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="status" value="completed">
                                <button type="submit"
                                    class="w-full rounded-lg bg-sky-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-sky-700">
                                    Tandai Selesai
                                </button>
                            </form>
                        @else
                            <div class="space-y-1">
                                <button type="button" disabled
                                    class="w-full cursor-not-allowed rounded-lg bg-sky-600/50 px-4 py-2.5 text-sm font-semibold text-white">
                                    Tandai Selesai
                                </button>
                                <p class="text-[11px] text-slate-500">Tersedia setelah jadwal main selesai.</p>
                            </div>
                        @endif
                    @endif

                    @if ($booking->status->canTransitionTo(\App\Enums\BookingStatus::Cancelled))
                        <form method="POST" action="{{ route('admin.bookings.status', $booking) }}"
                            onsubmit="return confirm('Batalkan booking ini?')">
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="status" value="cancelled">
                            <button type="submit"
                                class="w-full rounded-lg border border-rose-300 bg-white px-4 py-2.5 text-sm font-semibold text-rose-700 hover:bg-rose-50">
                                Batalkan Booking
                            </button>
                        </form>
                    @endif

                    @can('invoice', $booking)
                        <a href="{{ route('bookings.invoice', $booking) }}"
                           class="block w-full rounded-lg bg-slate-900 px-4 py-2.5 text-center text-sm font-semibold text-white hover:bg-slate-800">
                            Unduh Invoice PDF
                        </a>
                    @endcan
                </div>
            </div>
        </div>
    </div>
</x-admin-layout>
