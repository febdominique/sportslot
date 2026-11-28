<x-admin-layout :title="$section ?? 'Dashboard Admin'">
    <x-slot name="header">
        {{ $section ?? 'Dashboard Admin' }}
    </x-slot>

    <div class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
        <h2 class="text-base font-semibold text-slate-900">{{ $section ?? 'Ringkasan Panel Admin' }}</h2>
        <p class="mt-1 text-sm text-slate-600">
            Area kerja admin SportSlot siap digunakan. Fitur CRUD dan analitik akan ditambahkan pada Tahap 8 &amp; 9.
        </p>
    </div>
</x-admin-layout>
