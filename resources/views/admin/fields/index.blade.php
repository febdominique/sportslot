<x-admin-layout title="Kelola Lapangan">
    <x-slot name="header">
        Kelola Lapangan
    </x-slot>

    <div class="space-y-5">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <form method="GET" action="{{ route('admin.fields.index') }}" class="flex flex-wrap items-center gap-2">
                <input type="text" name="search" value="{{ $filters['search'] }}"
                    placeholder="Cari nama lapangan..."
                    class="w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-emerald-500 focus:ring-emerald-500 sm:w-56">

                <select name="sport_type"
                    class="rounded-lg border-slate-300 text-sm shadow-sm focus:border-emerald-500 focus:ring-emerald-500">
                    <option value="">Semua Olahraga</option>
                    @foreach ($sportTypes as $type)
                        <option value="{{ $type->value }}" @selected($filters['sport_type'] === $type->value)>
                            {{ $type->label() }}
                        </option>
                    @endforeach
                </select>

                <select name="status"
                    class="rounded-lg border-slate-300 text-sm shadow-sm focus:border-emerald-500 focus:ring-emerald-500">
                    <option value="">Semua Status</option>
                    <option value="active" @selected($filters['status'] === 'active')>Aktif</option>
                    <option value="inactive" @selected($filters['status'] === 'inactive')>Nonaktif</option>
                </select>

                <button type="submit"
                    class="rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">
                    Filter
                </button>
                @if ($filters['search'] !== '' || $filters['sport_type'] !== '' || $filters['status'] !== '')
                    <a href="{{ route('admin.fields.index') }}" class="text-sm text-slate-500 hover:text-slate-800">
                        Reset
                    </a>
                @endif
            </form>

            <a href="{{ route('admin.fields.create') }}"
               class="inline-flex items-center justify-center rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700">
                + Tambah Lapangan
            </a>
        </div>

        <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-4 py-3">Lapangan</th>
                            <th class="px-4 py-3">Olahraga</th>
                            <th class="px-4 py-3">Jam Operasional</th>
                            <th class="px-4 py-3">Tarif</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200 bg-white">
                        @forelse ($fields as $field)
                            <tr class="hover:bg-slate-50/75">
                                <td class="px-4 py-3">
                                    <div class="flex items-center gap-3">
                                        @if ($field->image)
                                            <img src="{{ Storage::url($field->image) }}" alt="{{ $field->name }}"
                                                class="h-11 w-16 shrink-0 rounded-lg border border-slate-200 object-cover">
                                        @else
                                            <div class="flex h-11 w-16 shrink-0 items-center justify-center rounded-lg bg-slate-100 text-xs text-slate-400">
                                                No Foto
                                            </div>
                                        @endif
                                        <div>
                                            <div class="font-semibold text-slate-900">{{ $field->name }}</div>
                                            @if ($field->description)
                                                <div class="max-w-xs truncate text-xs text-slate-500">{{ $field->description }}</div>
                                            @endif
                                        </div>
                                    </div>
                                </td>
                                <td class="px-4 py-3 text-slate-700">{{ $field->sport_type->label() }}</td>
                                <td class="px-4 py-3 font-mono text-xs text-slate-700">
                                    {{ substr($field->open_time, 0, 5) }} – {{ substr($field->close_time, 0, 5) }} WIB
                                </td>
                                <td class="px-4 py-3">
                                    <a href="{{ route('admin.fields.prices.index', $field) }}"
                                       class="inline-flex items-center rounded-full bg-sky-50 px-2.5 py-1 text-xs font-medium text-sky-700 hover:bg-sky-100">
                                        {{ $field->prices_count }} rentang tarif
                                    </a>
                                </td>
                                <td class="px-4 py-3">
                                    <form method="POST" action="{{ route('admin.fields.toggle', $field) }}">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit"
                                            class="inline-flex items-center rounded-full px-2.5 py-1 text-xs font-semibold {{ $field->is_active ? 'bg-emerald-100 text-emerald-800 hover:bg-emerald-200' : 'bg-slate-200 text-slate-700 hover:bg-slate-300' }}">
                                            {{ $field->is_active ? 'Aktif' : 'Nonaktif' }}
                                        </button>
                                    </form>
                                </td>
                                <td class="px-4 py-3">
                                    <div class="flex items-center justify-end gap-2">
                                        <a href="{{ route('admin.fields.prices.index', $field) }}"
                                           class="rounded-md border border-slate-200 px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-100">
                                            Harga
                                        </a>
                                        <a href="{{ route('admin.fields.edit', $field) }}"
                                           class="rounded-md border border-slate-200 px-2.5 py-1 text-xs font-medium text-indigo-700 hover:bg-indigo-50">
                                            Edit
                                        </a>
                                        <form method="POST" action="{{ route('admin.fields.destroy', $field) }}"
                                            onsubmit="return confirm('Yakin ingin menghapus lapangan {{ addslashes($field->name) }}?')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit"
                                                class="rounded-md border border-rose-200 px-2.5 py-1 text-xs font-medium text-rose-700 hover:bg-rose-50">
                                                Hapus
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-4 py-8 text-center text-slate-500">
                                    Belum ada data lapangan yang sesuai filter.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($fields->hasPages())
                <div class="border-t border-slate-200 px-4 py-3">
                    {{ $fields->links() }}
                </div>
            @endif
        </div>
    </div>
</x-admin-layout>
