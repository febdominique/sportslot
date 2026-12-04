<x-admin-layout title="Tambah Lapangan">
    <x-slot name="header">
        Tambah Lapangan
    </x-slot>

    <div class="mx-auto max-w-3xl rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
        <form method="POST" action="{{ route('admin.fields.store') }}" enctype="multipart/form-data">
            @csrf
            @include('admin.fields._form')
        </form>
    </div>
</x-admin-layout>
