<x-admin-layout title="Dashboard Admin">
    <x-slot name="header">
        Dashboard Analitik
    </x-slot>

    <div class="space-y-6">
        @if ($metrics['needs_review_bookings']->isNotEmpty())
            <div class="rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-900">
                <div class="font-semibold">
                    Perhatian: {{ $metrics['needs_review_bookings']->count() }} booking memerlukan review manual (late settlement / refund)
                </div>
                <ul class="mt-2 space-y-1 text-xs">
                    @foreach ($metrics['needs_review_bookings'] as $reviewBooking)
                        <li>
                            <a href="{{ route('admin.bookings.show', $reviewBooking) }}" class="font-mono font-semibold underline">
                                {{ $reviewBooking->booking_code }}
                            </a>
                            — {{ $reviewBooking->user->name }} ({{ $reviewBooking->field->name }}, Rp {{ number_format($reviewBooking->total_price, 0, ',', '.') }})
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                <span class="text-xs font-medium text-slate-500">Pendapatan Hari Ini</span>
                <div class="mt-2 text-2xl font-bold text-emerald-700">
                    Rp {{ number_format($metrics['today_revenue'], 0, ',', '.') }}
                </div>
            </div>
            <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                <span class="text-xs font-medium text-slate-500">Pendapatan Bulan Ini</span>
                <div class="mt-2 text-2xl font-bold text-slate-900">
                    Rp {{ number_format($metrics['month_revenue'], 0, ',', '.') }}
                </div>
            </div>
            <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                <span class="text-xs font-medium text-slate-500">Okupansi Hari Ini</span>
                <div class="mt-2 text-2xl font-bold text-sky-700">
                    {{ number_format($metrics['occupancy_rate'], 1) }}%
                </div>
            </div>
            <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                <span class="text-xs font-medium text-slate-500">Total Semua Booking</span>
                <div class="mt-2 text-2xl font-bold text-slate-900">
                    {{ number_format($metrics['total_bookings'], 0, ',', '.') }}
                </div>
            </div>
        </div>

        <div class="flex flex-wrap gap-3 rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
            @foreach ($metrics['status_counts'] as $item)
                @php
                    $pillClass = match ($item['badge_color']) {
                        'amber' => 'bg-amber-100 text-amber-800',
                        'emerald' => 'bg-emerald-100 text-emerald-800',
                        'rose' => 'bg-rose-100 text-rose-800',
                        'sky' => 'bg-sky-100 text-sky-800',
                        default => 'bg-slate-100 text-slate-700',
                    };
                @endphp
                <span class="inline-flex items-center gap-2 rounded-full px-3 py-1 text-xs font-semibold {{ $pillClass }}">
                    <span>{{ $item['label'] }}</span>
                    <span class="rounded-full bg-white/70 px-1.5 py-0.5 text-[11px]">{{ $item['count'] }}</span>
                </span>
            @endforeach
        </div>

        <div class="grid gap-6 lg:grid-cols-3">
            <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm lg:col-span-2">
                <div class="flex items-center justify-between">
                    <div>
                        <h2 class="text-base font-semibold text-slate-900">Grafik Pendapatan 30 Hari Terakhir</h2>
                        <p class="text-xs text-slate-500">Booking berstatus Dibayar dan Selesai.</p>
                    </div>
                </div>

                <div class="mt-4 h-64">
                    <canvas id="revenue-chart" aria-label="Grafik pendapatan 30 hari terakhir"></canvas>
                </div>
                <script id="revenue-chart-data" type="application/json">@json($metrics['revenue_series'])</script>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                <h2 class="text-base font-semibold text-slate-900">Okupansi per Lapangan (Hari Ini)</h2>
                <p class="text-xs text-slate-500">Slot terbayar, selesai, dan pending aktif.</p>

                <div class="mt-4 space-y-4">
                    @forelse ($metrics['field_occupancies'] as $fieldOccupancy)
                        <div>
                            <div class="flex items-center justify-between text-xs">
                                <div>
                                    <span class="font-semibold text-slate-900">{{ $fieldOccupancy['field_name'] }}</span>
                                    <span class="ml-1 text-slate-500">({{ $fieldOccupancy['sport_type'] }})</span>
                                </div>
                                <span class="font-mono font-semibold text-sky-700">
                                    {{ number_format($fieldOccupancy['occupancy_rate'], 1) }}%
                                </span>
                            </div>
                            <div class="mt-1.5 h-2 w-full overflow-hidden rounded-full bg-slate-100">
                                <div class="h-full rounded-full bg-sky-500"
                                     style="width: {{ min(100, $fieldOccupancy['occupancy_rate']) }}%;"></div>
                            </div>
                            <div class="mt-1 text-[11px] text-slate-500">
                                {{ $fieldOccupancy['booked_hours'] }} / {{ $fieldOccupancy['capacity_hours'] }} jam terisi
                            </div>
                        </div>
                    @empty
                        <p class="text-sm text-slate-500">Belum ada lapangan aktif.</p>
                    @endforelse
                </div>
            </div>
        </div>

        <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
            <div class="flex items-center justify-between border-b border-slate-200 px-5 py-4">
                <h2 class="text-base font-semibold text-slate-900">Booking Terbaru</h2>
                <a href="{{ route('admin.bookings.index') }}" class="text-xs font-semibold text-emerald-700 hover:underline">
                    Lihat Semua &rarr;
                </a>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-4 py-3">Kode</th>
                            <th class="px-4 py-3">Customer</th>
                            <th class="px-4 py-3">Lapangan</th>
                            <th class="px-4 py-3">Jadwal</th>
                            <th class="px-4 py-3">Total</th>
                            <th class="px-4 py-3">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200 bg-white">
                        @forelse ($metrics['recent_bookings'] as $booking)
                            <tr class="hover:bg-slate-50/75">
                                <td class="px-4 py-3 font-mono text-xs font-semibold">
                                    <a href="{{ route('admin.bookings.show', $booking) }}" class="text-emerald-700 hover:underline">
                                        {{ $booking->booking_code }}
                                    </a>
                                </td>
                                <td class="px-4 py-3 text-slate-900">{{ $booking->user->name }}</td>
                                <td class="px-4 py-3 text-slate-700">{{ $booking->field->name }}</td>
                                <td class="px-4 py-3 font-mono text-xs text-slate-500">
                                    {{ $booking->booking_date->format('d M Y') }} {{ substr($booking->start_time, 0, 5) }}–{{ substr($booking->end_time, 0, 5) }}
                                </td>
                                <td class="px-4 py-3 font-semibold text-emerald-700">
                                    Rp {{ number_format($booking->total_price, 0, ',', '.') }}
                                </td>
                                <td class="px-4 py-3 text-xs font-medium text-slate-700">
                                    {{ $booking->status->label() }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-4 py-8 text-center text-slate-500">Belum ada data booking.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-admin-layout>
