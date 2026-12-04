<x-customer-layout title="Booking Saya">
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-xl font-bold text-slate-900">Riwayat Booking Saya</h1>
                <p class="text-sm text-slate-500">Pantau status reservasi, batas waktu bayar, dan invoice Anda.</p>
            </div>
            <a href="{{ route('fields.index') }}"
               class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700">
                + Booking Lapangan
            </a>
        </div>
    </x-slot>

    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
        <div class="divide-y divide-slate-200 sm:hidden">
            @forelse ($bookings as $booking)
                @php
                    $badgeClasses = match ($booking->status->badgeColor()) {
                        'amber' => 'bg-amber-100 text-amber-800',
                        'emerald' => 'bg-emerald-100 text-emerald-800',
                        'rose' => 'bg-rose-100 text-rose-800',
                        'sky' => 'bg-sky-100 text-sky-800',
                        default => 'bg-slate-100 text-slate-700',
                    };
                @endphp
                <div class="space-y-3 p-4">
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <div class="font-mono text-xs font-semibold text-slate-500">{{ $booking->booking_code }}</div>
                            <div class="mt-0.5 font-semibold text-slate-900">{{ $booking->field->name }}</div>
                            <div class="text-xs text-slate-500">{{ $booking->field->sport_type->label() }}</div>
                        </div>
                        <span class="inline-flex shrink-0 rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $badgeClasses }}">
                            {{ $booking->status->label() }}
                        </span>
                    </div>

                    <div class="flex items-center justify-between text-sm">
                        <div>
                            <div class="text-slate-900">{{ $booking->booking_date->translatedFormat('d M Y') }}</div>
                            <div class="font-mono text-xs text-slate-500">
                                {{ substr($booking->start_time, 0, 5) }} – {{ substr($booking->end_time, 0, 5) }} WIB
                            </div>
                        </div>
                        <div class="font-bold text-emerald-700">
                            Rp {{ number_format($booking->total_price, 0, ',', '.') }}
                        </div>
                    </div>

                    <a href="{{ route('bookings.show', $booking) }}"
                       class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-center text-xs font-semibold text-slate-700 hover:bg-slate-50">
                        Lihat Detail
                    </a>
                </div>
            @empty
                <div class="px-4 py-10 text-center text-sm text-slate-500">
                    Anda belum memiliki riwayat booking.
                    <a href="{{ route('fields.index') }}" class="font-semibold text-emerald-700 hover:underline">Cari lapangan sekarang</a>.
                </div>
            @endforelse
        </div>

        <div class="hidden overflow-x-auto sm:block">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">
                    <tr>
                        <th class="px-4 py-3">Kode</th>
                        <th class="px-4 py-3">Lapangan</th>
                        <th class="px-4 py-3">Jadwal</th>
                        <th class="px-4 py-3">Total</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200 bg-white">
                    @forelse ($bookings as $booking)
                        @php
                            $badgeClasses = match ($booking->status->badgeColor()) {
                                'amber' => 'bg-amber-100 text-amber-800',
                                'emerald' => 'bg-emerald-100 text-emerald-800',
                                'rose' => 'bg-rose-100 text-rose-800',
                                'sky' => 'bg-sky-100 text-sky-800',
                                default => 'bg-slate-100 text-slate-700',
                            };
                        @endphp
                        <tr class="hover:bg-slate-50/75">
                            <td class="px-4 py-3 font-mono text-xs font-semibold text-slate-900">
                                {{ $booking->booking_code }}
                            </td>
                            <td class="px-4 py-3">
                                <div class="font-medium text-slate-900">{{ $booking->field->name }}</div>
                                <div class="text-xs text-slate-500">{{ $booking->field->sport_type->label() }}</div>
                            </td>
                            <td class="px-4 py-3">
                                <div class="text-slate-900">{{ $booking->booking_date->translatedFormat('d M Y') }}</div>
                                <div class="font-mono text-xs text-slate-500">
                                    {{ substr($booking->start_time, 0, 5) }} – {{ substr($booking->end_time, 0, 5) }} WIB
                                </div>
                            </td>
                            <td class="px-4 py-3 font-semibold text-emerald-700">
                                Rp {{ number_format($booking->total_price, 0, ',', '.') }}
                            </td>
                            <td class="px-4 py-3">
                                <span class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $badgeClasses }}">
                                    {{ $booking->status->label() }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-right">
                                <a href="{{ route('bookings.show', $booking) }}"
                                   class="inline-flex rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-100">
                                    Detail
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-10 text-center text-slate-500">
                                Anda belum memiliki riwayat booking.
                                <a href="{{ route('fields.index') }}" class="font-semibold text-emerald-700 hover:underline">Cari lapangan sekarang</a>.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($bookings->hasPages())
            <div class="border-t border-slate-200 px-4 py-3">
                {{ $bookings->links() }}
            </div>
        @endif
    </div>
</x-customer-layout>
