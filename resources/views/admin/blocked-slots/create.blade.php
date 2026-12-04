<x-admin-layout title="Tambah Blokir Slot">
    <x-slot name="header">
        Tambah Blokir Slot
    </x-slot>

    <div class="mx-auto max-w-3xl rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
        <form method="POST" action="{{ route('admin.blocked-slots.store') }}">
            @csrf
            @include('admin.blocked-slots._form')
        </form>
    </div>
</x-admin-layout>
