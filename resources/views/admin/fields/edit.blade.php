<x-admin-layout title="Edit Lapangan">
    <x-slot name="header">
        Edit Lapangan: {{ $field->name }}
    </x-slot>

    <div class="mx-auto max-w-3xl rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
        <form method="POST" action="{{ route('admin.fields.update', $field) }}" enctype="multipart/form-data">
            @csrf
            @method('PUT')
            @include('admin.fields._form', ['field' => $field])
        </form>
    </div>
</x-admin-layout>
