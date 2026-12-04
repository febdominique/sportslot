<x-admin-layout title="Edit Blokir Slot">
    <x-slot name="header">
        Edit Blokir Slot
    </x-slot>

    <div class="mx-auto max-w-3xl rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
        <form method="POST" action="{{ route('admin.blocked-slots.update', $blockedSlot) }}">
            @csrf
            @method('PUT')
            @include('admin.blocked-slots._form', ['blockedSlot' => $blockedSlot])
        </form>
    </div>
</x-admin-layout>
