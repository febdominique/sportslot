<x-admin-layout title="Kelola Harga Lapangan">
    <x-slot name="header">
        Tarif Lapangan: {{ $field->name }}
    </x-slot>

    <div class="space-y-6">
        <div class="flex items-center justify-between">
            <p class="text-sm text-slate-600">
                Jam operasional lapangan:
                <span class="font-semibold text-slate-900">{{ substr($field->open_time, 0, 5) }} – {{ substr($field->close_time, 0, 5) }} WIB</span>
            </p>
            <a href="{{ route('admin.fields.index') }}"
               class="rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">
                &larr; Kembali ke Lapangan
            </a>
        </div>

        <div class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
            <h2 class="text-base font-semibold text-slate-900">Tambah Rentang Tarif</h2>
            <form method="POST" action="{{ route('admin.fields.prices.store', $field) }}" class="mt-4 grid gap-4 sm:grid-cols-5 sm:items-end">
                @csrf
                <div>
                    <label for="day_type" class="block text-sm font-medium text-slate-700">Tipe Hari</label>
                    <select id="day_type" name="day_type" required
                        class="mt-1 block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-emerald-500 focus:ring-emerald-500">
                        @foreach ($dayTypes as $dayType)
                            <option value="{{ $dayType->value }}" @selected(old('day_type') === $dayType->value)>
                                {{ $dayType->label() }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="start_time" class="block text-sm font-medium text-slate-700">Jam Mulai</label>
                    <input id="start_time" name="start_time" type="time" required value="{{ old('start_time', '08:00') }}"
                        class="mt-1 block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-emerald-500 focus:ring-emerald-500">
                </div>

                <div>
                    <label for="end_time" class="block text-sm font-medium text-slate-700">Jam Selesai</label>
                    <input id="end_time" name="end_time" type="time" required value="{{ old('end_time', '17:00') }}"
                        class="mt-1 block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-emerald-500 focus:ring-emerald-500">
                </div>

                <div>
                    <label for="price" class="block text-sm font-medium text-slate-700">Harga / Jam (Rp)</label>
                    <input id="price" name="price" type="number" min="1000" step="1000" required
                        value="{{ old('price', 100000) }}"
                        class="mt-1 block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-emerald-500 focus:ring-emerald-500">
                </div>

                <div>
                    <button type="submit"
                        class="w-full rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700">
                        Tambah Tarif
                    </button>
                </div>
            </form>
        </div>

        <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-4 py-3">Tipe Hari</th>
                            <th class="px-4 py-3">Rentang Jam</th>
                            <th class="px-4 py-3">Harga per Jam</th>
                            <th class="px-4 py-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200 bg-white">
                        @forelse ($prices as $price)
                            <tr class="hover:bg-slate-50/75">
                                <td class="px-4 py-3 font-medium text-slate-900">{{ $price->day_type->label() }}</td>
                                <td class="px-4 py-3 font-mono text-xs text-slate-700">
                                    {{ substr($price->start_time, 0, 5) }} – {{ substr($price->end_time, 0, 5) }} WIB
                                </td>
                                <td class="px-4 py-3 font-semibold text-emerald-700">
                                    Rp {{ number_format($price->price, 0, ',', '.') }}
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <form method="POST" action="{{ route('admin.fields.prices.destroy', [$field, $price]) }}"
                                        onsubmit="return confirm('Hapus rentang tarif ini?')" class="inline">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit"
                                            class="rounded-md border border-rose-200 px-2.5 py-1 text-xs font-medium text-rose-700 hover:bg-rose-50">
                                            Hapus
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="px-4 py-8 text-center text-slate-500">
                                    Belum ada tarif yang dikonfigurasi untuk lapangan ini.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-admin-layout>
