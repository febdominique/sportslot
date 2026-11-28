@php
    $alerts = [
        'success' => [
            'bg' => 'bg-emerald-50 border-emerald-200 text-emerald-800',
            'label' => 'Berhasil',
        ],
        'error' => [
            'bg' => 'bg-rose-50 border-rose-200 text-rose-800',
            'label' => 'Gagal',
        ],
        'warning' => [
            'bg' => 'bg-amber-50 border-amber-200 text-amber-800',
            'label' => 'Perhatian',
        ],
        'status' => [
            'bg' => 'bg-sky-50 border-sky-200 text-sky-800',
            'label' => 'Informasi',
        ],
    ];
@endphp

<div class="space-y-3">
    @foreach ($alerts as $key => $style)
        @if (session($key))
            <div x-data="{ show: true }" x-show="show" role="alert"
                class="flex items-start justify-between gap-3 rounded-lg border px-4 py-3 text-sm {{ $style['bg'] }}">
                <div>
                    <span class="font-semibold">{{ $style['label'] }}:</span>
                    <span>{{ session($key) }}</span>
                </div>
                <button type="button" @click="show = false" aria-label="Tutup notifikasi"
                    class="shrink-0 rounded p-0.5 opacity-70 hover:opacity-100">
                    &times;
                </button>
            </div>
        @endif
    @endforeach

    @if ($errors->any())
        <div role="alert" class="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">
            <p class="font-semibold">Terdapat kesalahan pada input:</p>
            <ul class="mt-1 list-disc space-y-0.5 ps-5">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif
</div>
