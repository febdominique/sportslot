<x-customer-layout title="Daftar Lapangan">
    <x-slot name="header">
        <div class="flex flex-col gap-1 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h1 class="text-xl font-bold text-slate-900">Daftar Lapangan</h1>
                <p class="text-sm text-slate-500">Pilih lapangan aktif untuk melihat jadwal slot per jam dan tarif berlaku.</p>
            </div>
        </div>
    </x-slot>

    <div class="space-y-6">
        <form method="GET" action="{{ route('fields.index') }}" class="flex flex-col gap-2 rounded-xl border border-slate-200 bg-white p-4 shadow-sm sm:flex-row sm:flex-wrap sm:items-center">
            <label for="field-search" class="sr-only">Cari nama lapangan</label>
            <input id="field-search" type="text" name="search" value="{{ $filters['search'] }}"
                placeholder="Cari nama lapangan..."
                class="w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-emerald-500 focus:ring-emerald-500 sm:w-64">

            <label for="field-sport-type" class="sr-only">Jenis olahraga</label>
            <select id="field-sport-type" name="sport_type"
                class="w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-emerald-500 focus:ring-emerald-500 sm:w-48">
                <option value="">Semua Olahraga</option>
                @foreach ($sportTypes as $type)
                    <option value="{{ $type->value }}" @selected($filters['sport_type'] === $type->value)>
                        {{ $type->label() }}
                    </option>
                @endforeach
            </select>

            <div class="flex items-center gap-2">
                <button type="submit"
                    class="flex-1 rounded-lg bg-emerald-600 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-emerald-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:ring-offset-2 sm:flex-none">
                    Cari
                </button>

                @if ($filters['search'] !== '' || $filters['sport_type'] !== '')
                    <a href="{{ route('fields.index') }}" class="rounded-lg px-3 py-2.5 text-sm font-medium text-slate-600 hover:bg-slate-100 hover:text-slate-900">
                        Reset
                    </a>
                @endif
            </div>
        </form>

        <div class="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
            @forelse ($fields as $field)
                @php
                    $minPrice = $field->prices->min('price');
                @endphp
                <article class="flex flex-col overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm transition hover:border-emerald-300 hover:shadow-md">
                    <div class="aspect-video w-full bg-slate-100">
                        @if ($field->image)
                            <img src="{{ Storage::url($field->image) }}" alt="{{ $field->name }}"
                                class="h-full w-full object-cover">
                        @else
                            <div class="flex h-full w-full items-center justify-center bg-gradient-to-br from-emerald-50 to-slate-100 text-sm font-semibold text-emerald-700">
                                {{ $field->sport_type->label() }}
                            </div>
                        @endif
                    </div>

                    <div class="flex flex-1 flex-col p-5">
                        <div class="flex items-start justify-between gap-2">
                            <span class="inline-flex rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700">
                                {{ $field->sport_type->label() }}
                            </span>
                            <span class="font-mono text-xs text-slate-500">
                                {{ substr($field->open_time, 0, 5) }} – {{ substr($field->close_time, 0, 5) }} WIB
                            </span>
                        </div>

                        <h2 class="mt-3 text-base font-bold text-slate-900">{{ $field->name }}</h2>

                        @if ($field->description)
                            <p class="mt-1.5 line-clamp-2 text-sm text-slate-600">{{ $field->description }}</p>
                        @endif

                        <div class="mt-auto pt-4">
                            <div class="flex items-center justify-between border-t border-slate-100 pt-4">
                                <div>
                                    <span class="block text-xs text-slate-500">Mulai dari</span>
                                    @if ($minPrice !== null)
                                        <span class="text-sm font-bold text-emerald-700">
                                            Rp {{ number_format($minPrice, 0, ',', '.') }} / jam
                                        </span>
                                    @else
                                        <span class="text-xs font-medium text-slate-400">Tarif belum diatur</span>
                                    @endif
                                </div>

                                <a href="{{ route('fields.show', $field) }}"
                                   class="rounded-lg bg-emerald-600 px-4 py-2.5 text-xs font-semibold text-white transition hover:bg-emerald-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:ring-offset-2 sm:text-sm">
                                    Lihat Jadwal
                                </a>
                            </div>
                        </div>
                    </div>
                </article>
            @empty
                <div class="col-span-full rounded-xl border border-slate-200 bg-white p-8 text-center text-sm text-slate-500 shadow-sm">
                    Tidak ada lapangan aktif yang sesuai filter pencarian.
                </div>
            @endforelse
        </div>

        @if ($fields->hasPages())
            <div>
                {{ $fields->links() }}
            </div>
        @endif
    </div>
</x-customer-layout>
