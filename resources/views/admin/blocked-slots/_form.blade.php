@php
    $isEdit = isset($blockedSlot);
@endphp

<div class="grid gap-5 sm:grid-cols-2">
    <div>
        <label for="field_id" class="block text-sm font-medium text-slate-700">Lapangan</label>
        <select id="field_id" name="field_id" required
            class="mt-1 block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-emerald-500 focus:ring-emerald-500">
            <option value="">Pilih Lapangan</option>
            @foreach ($fields as $field)
                <option value="{{ $field->id }}"
                    @selected((int) old('field_id', $blockedSlot->field_id ?? 0) === $field->id)>
                    {{ $field->name }}
                </option>
            @endforeach
        </select>
    </div>

    <div>
        <label for="date" class="block text-sm font-medium text-slate-700">Tanggal</label>
        <input id="date" name="date" type="date" required
            value="{{ old('date', isset($blockedSlot) && $blockedSlot->date ? $blockedSlot->date->toDateString() : now()->toDateString()) }}"
            class="mt-1 block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-emerald-500 focus:ring-emerald-500">
    </div>

    <div>
        <label for="start_time" class="block text-sm font-medium text-slate-700">Jam Mulai</label>
        <input id="start_time" name="start_time" type="time" required
            value="{{ old('start_time', isset($blockedSlot) ? substr($blockedSlot->start_time, 0, 5) : '08:00') }}"
            class="mt-1 block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-emerald-500 focus:ring-emerald-500">
    </div>

    <div>
        <label for="end_time" class="block text-sm font-medium text-slate-700">Jam Selesai</label>
        <input id="end_time" name="end_time" type="time" required
            value="{{ old('end_time', isset($blockedSlot) ? substr($blockedSlot->end_time, 0, 5) : '10:00') }}"
            class="mt-1 block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-emerald-500 focus:ring-emerald-500">
    </div>

    <div class="sm:col-span-2">
        <label for="reason" class="block text-sm font-medium text-slate-700">Alasan Pemblokiran</label>
        <input id="reason" name="reason" type="text" required
            value="{{ old('reason', $blockedSlot->reason ?? '') }}"
            placeholder="Contoh: Perawatan rumput sintetis / Turnamen internal / Walk-in"
            class="mt-1 block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-emerald-500 focus:ring-emerald-500">
    </div>
</div>

<div class="mt-6 flex items-center justify-end gap-3 border-t border-slate-200 pt-4">
    <a href="{{ route('admin.blocked-slots.index') }}"
       class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">
        Batal
    </a>
    <button type="submit"
        class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700">
        {{ $isEdit ? 'Simpan Perubahan' : 'Simpan Blokir Slot' }}
    </button>
</div>
