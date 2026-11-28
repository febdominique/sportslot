@php
    $isEdit = isset($field);
@endphp

<div class="grid gap-5 sm:grid-cols-2">
    <div>
        <label for="name" class="block text-sm font-medium text-slate-700">Nama Lapangan</label>
        <input id="name" name="name" type="text" required
            value="{{ old('name', $field->name ?? '') }}"
            placeholder="Contoh: Futsal Arena A"
            class="mt-1 block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-emerald-500 focus:ring-emerald-500">
    </div>

    <div>
        <label for="sport_type" class="block text-sm font-medium text-slate-700">Jenis Olahraga</label>
        <select id="sport_type" name="sport_type" required
            class="mt-1 block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-emerald-500 focus:ring-emerald-500">
            @foreach ($sportTypes as $type)
                <option value="{{ $type->value }}"
                    @selected(old('sport_type', $field->sport_type?->value ?? '') === $type->value)>
                    {{ $type->label() }}
                </option>
            @endforeach
        </select>
    </div>

    <div>
        <label for="open_time" class="block text-sm font-medium text-slate-700">Jam Buka</label>
        <input id="open_time" name="open_time" type="time" required
            value="{{ old('open_time', isset($field) ? substr($field->open_time, 0, 5) : '08:00') }}"
            class="mt-1 block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-emerald-500 focus:ring-emerald-500">
    </div>

    <div>
        <label for="close_time" class="block text-sm font-medium text-slate-700">Jam Tutup</label>
        <input id="close_time" name="close_time" type="time" required
            value="{{ old('close_time', isset($field) ? substr($field->close_time, 0, 5) : '23:00') }}"
            class="mt-1 block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-emerald-500 focus:ring-emerald-500">
    </div>

    <div class="sm:col-span-2">
        <label for="description" class="block text-sm font-medium text-slate-700">Deskripsi</label>
        <textarea id="description" name="description" rows="3"
            placeholder="Fasilitas, jenis lantai, ukuran lapangan..."
            class="mt-1 block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-emerald-500 focus:ring-emerald-500">{{ old('description', $field->description ?? '') }}</textarea>
    </div>

    <div class="sm:col-span-2">
        <label for="image" class="block text-sm font-medium text-slate-700">Foto Lapangan (Opsional, maks 2 MB)</label>
        <input id="image" name="image" type="file" accept=".jpg,.jpeg,.png,.webp"
            class="mt-1 block w-full text-sm text-slate-600 file:mr-4 file:rounded-lg file:border-0 file:bg-emerald-50 file:px-4 file:py-2 file:text-sm file:font-semibold file:text-emerald-700 hover:file:bg-emerald-100">

        @if ($isEdit && $field->image)
            <div class="mt-3 flex items-center gap-4">
                <img src="{{ Storage::url($field->image) }}" alt="{{ $field->name }}"
                    class="h-20 w-28 rounded-lg border border-slate-200 object-cover">
                <label class="inline-flex items-center gap-2 text-sm text-rose-600">
                    <input type="checkbox" name="remove_image" value="1"
                        class="rounded border-slate-300 text-rose-600 focus:ring-rose-500">
                    <span>Hapus foto saat ini</span>
                </label>
            </div>
        @endif
    </div>

    <div class="sm:col-span-2">
        <label class="inline-flex items-center gap-2">
            <input type="checkbox" name="is_active" value="1"
                @checked(old('is_active', $field->is_active ?? true))
                class="rounded border-slate-300 text-emerald-600 focus:ring-emerald-500">
            <span class="text-sm font-medium text-slate-700">Lapangan aktif dan tampil untuk booking customer</span>
        </label>
    </div>
</div>

<div class="mt-6 flex items-center justify-end gap-3 border-t border-slate-200 pt-4">
    <a href="{{ route('admin.fields.index') }}"
       class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">
        Batal
    </a>
    <button type="submit"
        class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700">
        {{ $isEdit ? 'Simpan Perubahan' : 'Simpan Lapangan' }}
    </button>
</div>
