<x-admin-layout title="Kelola Booking">
    <x-slot name="header">
        Kelola Booking
    </x-slot>

    <div class="space-y-6">
        <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="text-base font-semibold text-slate-900">Catat Booking Walk-In</h2>
                    <p class="mt-0.5 text-xs text-slate-500">Booking walk-in memblokir slot di jadwal agar tidak dipesan online.</p>
                </div>
                <a href="{{ route('admin.blocked-slots.index') }}" class="text-xs font-semibold text-emerald-700 hover:underline">
                    Lihat Blokir Slot &rarr;
                </a>
            </div>

            @if ($errors->any())
                <div class="mt-3 rounded-lg border border-rose-200 bg-rose-50 p-3 text-xs text-rose-700">
                    <ul class="list-disc pl-4 space-y-1">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <form method="POST" action="{{ route('admin.bookings.walk-in') }}" class="mt-4 grid gap-3 sm:grid-cols-6 sm:items-end">
                @csrf
                <div class="sm:col-span-2">
                    <label for="walkin-field" class="block text-xs font-medium text-slate-700">Lapangan</label>
                    <select id="walkin-field" name="field_id" required
                        class="mt-1 block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-emerald-500 focus:ring-emerald-500">
                        @foreach ($fields as $field)
                            <option value="{{ $field->id }}" @selected(old('field_id') == $field->id)>{{ $field->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="walkin-date" class="block text-xs font-medium text-slate-700">Tanggal</label>
                    <input id="walkin-date" type="date" name="date" required value="{{ old('date', now()->toDateString()) }}"
                        class="mt-1 block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-emerald-500 focus:ring-emerald-500">
                </div>

                <div>
                    <label for="walkin-start" class="block text-xs font-medium text-slate-700">Mulai</label>
                    <input id="walkin-start" type="time" name="start_time" required value="{{ old('start_time', '18:00') }}"
                        class="mt-1 block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-emerald-500 focus:ring-emerald-500">
                </div>

                <div>
                    <label for="walkin-end" class="block text-xs font-medium text-slate-700">Selesai</label>
                    <input id="walkin-end" type="time" name="end_time" required value="{{ old('end_time', '19:00') }}"
                        class="mt-1 block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-emerald-500 focus:ring-emerald-500">
                </div>

                <div>
                    <label for="walkin-customer" class="block text-xs font-medium text-slate-700">Nama Pelanggan</label>
                    <input id="walkin-customer" type="text" name="customer_name" required value="{{ old('customer_name') }}"
                        placeholder="Contoh: Pak Budi"
                        class="mt-1 block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-emerald-500 focus:ring-emerald-500">
                </div>

                <div class="sm:col-span-6 flex justify-end">
                    <button type="submit"
                        class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700">
                        + Simpan Walk-In
                    </button>
                </div>
            </form>
        </div>

        <form method="GET" action="{{ route('admin.bookings.index') }}" class="flex flex-wrap items-center gap-2 rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
            <input type="text" name="search" value="{{ $filters['search'] }}"
                placeholder="Cari kode / customer..."
                class="w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-emerald-500 focus:ring-emerald-500 sm:w-52">

            <select name="field_id"
                class="rounded-lg border-slate-300 text-sm shadow-sm focus:border-emerald-500 focus:ring-emerald-500">
                <option value="">Semua Lapangan</option>
                @foreach ($fields as $field)
                    <option value="{{ $field->id }}" @selected($filters['field_id'] == $field->id)>{{ $field->name }}</option>
                @endforeach
            </select>

            <select name="status"
                class="rounded-lg border-slate-300 text-sm shadow-sm focus:border-emerald-500 focus:ring-emerald-500">
                <option value="">Semua Status</option>
                @foreach ($statuses as $status)
                    <option value="{{ $status->value }}" @selected($filters['status'] === $status->value)>{{ $status->label() }}</option>
                @endforeach
            </select>

            <input type="date" name="date" value="{{ $filters['date'] }}"
                class="rounded-lg border-slate-300 text-sm shadow-sm focus:border-emerald-500 focus:ring-emerald-500">

            <label class="inline-flex items-center gap-1.5 px-2 text-sm text-slate-700">
                <input type="checkbox" name="needs_review" value="1" @checked($filters['needs_review'])
                    class="rounded border-slate-300 text-emerald-600 focus:ring-emerald-500">
                Perlu Review
            </label>

            <button type="submit"
                class="rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">
                Filter
            </button>

            @if ($filters['search'] !== '' || $filters['field_id'] !== '' || $filters['status'] !== '' || $filters['date'] !== '' || $filters['needs_review'])
                <a href="{{ route('admin.bookings.index') }}" class="text-sm text-slate-500 hover:text-slate-800">Reset</a>
            @endif
        </form>

        <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-4 py-3">Kode</th>
                            <th class="px-4 py-3">Customer</th>
                            <th class="px-4 py-3">Lapangan &amp; Jadwal</th>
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
                                    @if ($booking->needs_review)
                                        <span class="mt-1 block w-fit rounded bg-rose-100 px-1.5 py-0.5 text-[10px] font-semibold text-rose-700">
                                            PERLU REVIEW
                                        </span>
                                    @endif
                                </td>
                                <td class="px-4 py-3">
                                    <div class="font-medium text-slate-900">{{ $booking->user->name }}</div>
                                    <div class="text-xs text-slate-500">{{ $booking->user->email }}</div>
                                </td>
                                <td class="px-4 py-3">
                                    <div class="font-medium text-slate-900">{{ $booking->field->name }}</div>
                                    <div class="font-mono text-xs text-slate-500">
                                        {{ $booking->booking_date->format('d M Y') }} &bull; {{ substr($booking->start_time, 0, 5) }}–{{ substr($booking->end_time, 0, 5) }}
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
                                    <a href="{{ route('admin.bookings.show', $booking) }}"
                                       class="inline-flex rounded-md border border-slate-200 px-3 py-1 text-xs font-medium text-slate-700 hover:bg-slate-100">
                                        Detail
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-4 py-8 text-center text-slate-500">
                                    Belum ada data booking yang sesuai filter.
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
    </div>
</x-admin-layout>
