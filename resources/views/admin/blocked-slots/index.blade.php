<x-admin-layout title="Blokir Slot">
    <x-slot name="header">
        Blokir Slot Lapangan
    </x-slot>

    <div class="space-y-5">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <form method="GET" action="{{ route('admin.blocked-slots.index') }}" class="flex flex-wrap items-center gap-2">
                <select name="field_id"
                    class="rounded-lg border-slate-300 text-sm shadow-sm focus:border-emerald-500 focus:ring-emerald-500">
                    <option value="">Semua Lapangan</option>
                    @foreach ($fields as $field)
                        <option value="{{ $field->id }}" @selected($filters['field_id'] === $field->id)>
                            {{ $field->name }}
                        </option>
                    @endforeach
                </select>

                <input type="date" name="date" value="{{ $filters['date'] }}"
                    class="rounded-lg border-slate-300 text-sm shadow-sm focus:border-emerald-500 focus:ring-emerald-500">

                <button type="submit"
                    class="rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">
                    Filter
                </button>
                @if ($filters['field_id'] > 0 || $filters['date'] !== '')
                    <a href="{{ route('admin.blocked-slots.index') }}" class="text-sm text-slate-500 hover:text-slate-800">
                        Reset
                    </a>
                @endif
            </form>

            <a href="{{ route('admin.blocked-slots.create') }}"
               class="inline-flex items-center justify-center rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700">
                + Tambah Blokir Slot
            </a>
        </div>

        <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-4 py-3">Lapangan</th>
                            <th class="px-4 py-3">Tanggal</th>
                            <th class="px-4 py-3">Jam</th>
                            <th class="px-4 py-3">Alasan</th>
                            <th class="px-4 py-3">Dibuat Oleh</th>
                            <th class="px-4 py-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200 bg-white">
                        @forelse ($blockedSlots as $slot)
                            <tr class="hover:bg-slate-50/75">
                                <td class="px-4 py-3 font-medium text-slate-900">{{ $slot->field->name }}</td>
                                <td class="px-4 py-3 text-slate-700">{{ $slot->date->format('d M Y') }}</td>
                                <td class="px-4 py-3 font-mono text-xs text-slate-700">
                                    {{ substr($slot->start_time, 0, 5) }} – {{ substr($slot->end_time, 0, 5) }} WIB
                                </td>
                                <td class="px-4 py-3 text-slate-700">{{ $slot->reason }}</td>
                                <td class="px-4 py-3 text-slate-600">{{ $slot->creator->name }}</td>
                                <td class="px-4 py-3">
                                    <div class="flex items-center justify-end gap-2">
                                        <a href="{{ route('admin.blocked-slots.edit', $slot) }}"
                                           class="rounded-md border border-slate-200 px-2.5 py-1 text-xs font-medium text-indigo-700 hover:bg-indigo-50">
                                            Edit
                                        </a>
                                        <form method="POST" action="{{ route('admin.blocked-slots.destroy', $slot) }}"
                                            onsubmit="return confirm('Yakin ingin menghapus blokir slot ini?')">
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
                                    Belum ada slot yang diblokir.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($blockedSlots->hasPages())
                <div class="border-t border-slate-200 px-4 py-3">
                    {{ $blockedSlots->links() }}
                </div>
            @endif
        </div>
    </div>
</x-admin-layout>
