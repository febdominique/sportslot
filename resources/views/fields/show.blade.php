<x-customer-layout :title="$field->name">
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <a href="{{ route('fields.index') }}" class="text-xs font-medium text-emerald-700 hover:underline">
                    &larr; Kembali ke Daftar Lapangan
                </a>
                <h1 class="mt-1 text-xl font-bold text-slate-900">{{ $field->name }}</h1>
            </div>

            <span class="inline-flex items-center rounded-full bg-emerald-50 px-3 py-1 text-xs font-semibold text-emerald-700">
                {{ $field->sport_type->label() }} &bull; {{ substr($field->open_time, 0, 5) }} – {{ substr($field->close_time, 0, 5) }} WIB
            </span>
        </div>
    </x-slot>

    <div class="grid gap-6 pb-24 lg:grid-cols-3 lg:pb-0">
        <div class="space-y-6 lg:col-span-2">
            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                <div class="grid sm:grid-cols-3">
                    <div class="aspect-video bg-slate-100 sm:aspect-auto">
                        @if ($field->image)
                            <img src="{{ Storage::url($field->image) }}" alt="{{ $field->name }}"
                                class="h-full w-full object-cover">
                        @else
                            <div class="flex h-full min-h-40 w-full items-center justify-center bg-gradient-to-br from-emerald-50 to-slate-100 text-sm font-semibold text-emerald-700">
                                {{ $field->sport_type->label() }}
                            </div>
                        @endif
                    </div>
                    <div class="p-5 sm:col-span-2">
                        <h2 class="text-base font-semibold text-slate-900">Informasi Lapangan</h2>
                        <p class="mt-1.5 text-sm text-slate-600">
                            {{ $field->description ?: 'Lapangan siap digunakan sesuai jam operasional.' }}
                        </p>

                        @if ($field->prices->isNotEmpty())
                            <div class="mt-4 flex flex-wrap gap-2">
                                @foreach ($field->prices->sortBy(['day_type', 'start_time']) as $price)
                                    <span class="rounded-lg border border-slate-200 bg-slate-50 px-2.5 py-1 text-xs text-slate-700">
                                        {{ $price->day_type === \App\Enums\DayType::Weekend ? 'Weekend' : 'Weekday' }}
                                        {{ substr($price->start_time, 0, 5) }}–{{ substr($price->end_time, 0, 5) }}:
                                        <strong class="text-slate-900">Rp {{ number_format($price->price, 0, ',', '.') }}</strong>
                                    </span>
                                @endforeach
                            </div>
                        @endif
                    </div>
                </div>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                <div class="flex flex-col gap-3 border-b border-slate-200 pb-4 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h2 class="text-base font-semibold text-slate-900">Pilih Tanggal &amp; Slot Jam</h2>
                        <p class="text-xs text-slate-500">
                            Tarif aktif: <span class="font-semibold text-slate-700">{{ $dayType->label() }}</span>. Pilih 1 sampai 3 slot berurutan.
                        </p>
                    </div>

                    <form method="GET" action="{{ route('fields.show', $field) }}" class="flex w-full items-center gap-2 sm:w-auto">
                        <label for="date" class="sr-only">Tanggal</label>
                        <input id="date" type="date" name="date" value="{{ $selectedDate }}" min="{{ $minDate }}"
                            onchange="this.form.submit()"
                            class="w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-emerald-500 focus:ring-emerald-500 sm:w-auto">
                        <button type="submit"
                            class="shrink-0 rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500">
                            Cek
                        </button>
                    </form>
                </div>

                <div class="mt-4 flex flex-wrap gap-3 text-xs text-slate-600">
                    <span class="inline-flex items-center gap-1.5">
                        <span class="h-3 w-3 rounded border border-emerald-300 bg-white"></span> Tersedia
                    </span>
                    <span class="inline-flex items-center gap-1.5">
                        <span class="h-3 w-3 rounded bg-emerald-600"></span> Dipilih
                    </span>
                    <span class="inline-flex items-center gap-1.5">
                        <span class="h-3 w-3 rounded bg-rose-100 border border-rose-200"></span> Terisi
                    </span>
                    <span class="inline-flex items-center gap-1.5">
                        <span class="h-3 w-3 rounded bg-amber-100 border border-amber-200"></span> Diblokir
                    </span>
                    <span class="inline-flex items-center gap-1.5">
                        <span class="h-3 w-3 rounded bg-slate-200"></span> Lewat Waktu
                    </span>
                </div>

                <p id="slot-feedback" role="alert" aria-live="polite" class="mt-3 hidden rounded-lg bg-amber-50 px-3 py-2 text-xs font-medium text-amber-800"></p>

                <div id="slot-grid" class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-3 md:grid-cols-4">
                    @forelse ($slots as $index => $slot)
                        @php
                            $canSelect = $slot['is_available'] && $slot['price'] !== null;
                            $statusStyle = match ($slot['status']) {
                                'available' => $canSelect
                                    ? 'border-slate-200 bg-white text-slate-900 hover:border-emerald-500 hover:bg-emerald-50/50 cursor-pointer'
                                    : 'border-slate-200 bg-slate-100 text-slate-400 cursor-not-allowed',
                                'booked' => 'border-rose-200 bg-rose-50 text-rose-700 cursor-not-allowed',
                                'blocked' => 'border-amber-200 bg-amber-50 text-amber-800 cursor-not-allowed',
                                default => 'border-slate-200 bg-slate-100 text-slate-400 cursor-not-allowed',
                            };
                        @endphp
                        <button type="button"
                            data-slot-btn
                            data-index="{{ $index }}"
                            data-start="{{ $slot['start_time'] }}"
                            data-end="{{ $slot['end_time'] }}"
                            data-price="{{ $slot['price'] ?? 0 }}"
                            data-available="{{ $canSelect ? '1' : '0' }}"
                            aria-pressed="false"
                            @disabled(! $canSelect)
                            class="flex flex-col items-start rounded-xl border p-3 text-left transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:ring-offset-1 {{ $statusStyle }}">
                            <span class="font-mono text-sm font-bold">{{ $slot['label'] }}</span>
                            <span class="mt-1 text-xs font-semibold">
                                @if ($slot['price'] !== null)
                                    Rp {{ number_format($slot['price'], 0, ',', '.') }}
                                @else
                                    Tarif belum diatur
                                @endif
                            </span>
                            <span data-slot-status class="mt-2 inline-flex rounded-full px-2 py-0.5 text-[11px] font-medium
                                {{ $slot['status'] === 'available' ? 'bg-emerald-100 text-emerald-800' : '' }}
                                {{ $slot['status'] === 'booked' ? 'bg-rose-100 text-rose-800' : '' }}
                                {{ $slot['status'] === 'blocked' ? 'bg-amber-100 text-amber-800' : '' }}
                                {{ $slot['status'] === 'past' ? 'bg-slate-200 text-slate-600' : '' }}">
                                {{ $slot['status_label'] }}
                            </span>
                        </button>
                    @empty
                        <p class="col-span-full text-sm text-slate-500">Tidak ada slot operasional tersedia.</p>
                    @endforelse
                </div>
            </div>
        </div>

        <div>
            <form id="booking-form" method="POST" action="{{ route('bookings.store') }}" class="sticky top-20 rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                @csrf
                <input type="hidden" name="field_id" value="{{ $field->id }}">
                <input type="hidden" name="booking_date" value="{{ $selectedDate }}">
                <input type="hidden" id="selected-start-time" name="start_time" value="">
                <input type="hidden" id="selected-end-time" name="end_time" value="">

                <h2 class="text-base font-semibold text-slate-900">Ringkasan Booking</h2>

                @if ($errors->any())
                    <div role="alert" class="mt-3 rounded-lg border border-rose-200 bg-rose-50 p-3 text-xs text-rose-700">
                        <ul class="list-disc pl-4 space-y-1">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <dl aria-live="polite" class="mt-4 space-y-2.5 text-sm">
                    <div class="flex justify-between gap-2">
                        <dt class="text-slate-500">Tanggal</dt>
                        <dd class="font-medium text-slate-900">{{ \Carbon\Carbon::parse($selectedDate)->translatedFormat('d M Y') }}</dd>
                    </div>
                    <div class="flex justify-between gap-2">
                        <dt class="text-slate-500">Jam Main</dt>
                        <dd id="summary-range" class="font-mono font-medium text-slate-900">-</dd>
                    </div>
                    <div class="flex justify-between gap-2">
                        <dt class="text-slate-500">Durasi</dt>
                        <dd id="summary-duration" class="font-medium text-slate-900">0 jam</dd>
                    </div>
                    <div class="flex justify-between gap-2 border-t border-slate-200 pt-3">
                        <dt class="font-semibold text-slate-900">Total Harga</dt>
                        <dd id="summary-total" class="text-base font-bold text-emerald-700">Rp 0</dd>
                    </div>
                </dl>

                <div class="mt-4">
                    <label for="notes" class="block text-xs font-medium text-slate-700">Catatan (opsional)</label>
                    <textarea id="notes" name="notes" rows="2" maxlength="500"
                        placeholder="Contoh: minta rompi atau shuttlecock tambahan"
                        class="mt-1 block w-full rounded-lg border-slate-300 text-xs shadow-sm focus:border-emerald-500 focus:ring-emerald-500">{{ old('notes') }}</textarea>
                </div>

                <p id="summary-hint" class="mt-3 text-xs text-slate-500">
                    Pilih minimal 1 slot jam yang tersedia untuk melanjutkan.
                </p>

                <div class="mt-4 space-y-2">
                    <button type="submit" id="submit-booking" disabled
                        class="w-full rounded-lg bg-emerald-600 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-emerald-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:bg-slate-300">
                        Buat Booking
                    </button>
                    <button type="button" id="reset-selection" disabled
                        class="w-full rounded-lg border border-slate-300 bg-white px-4 py-2 text-xs font-semibold text-slate-700 transition hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 disabled:cursor-not-allowed disabled:opacity-50">
                        Reset Pilihan
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div id="mobile-booking-bar"
        class="fixed inset-x-0 bottom-0 z-20 hidden border-t border-slate-200 bg-white/95 px-4 py-3 shadow-[0_-4px_16px_rgba(15,23,42,0.08)] backdrop-blur lg:hidden">
        <div class="mx-auto flex max-w-7xl items-center justify-between gap-3">
            <div class="min-w-0">
                <p id="mobile-summary-range" class="truncate font-mono text-xs font-medium text-slate-600">-</p>
                <p id="mobile-summary-total" class="text-base font-bold text-emerald-700">Rp 0</p>
            </div>
            <button type="submit" form="booking-form" id="mobile-submit-booking"
                class="shrink-0 rounded-lg bg-emerald-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-emerald-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500">
                Buat Booking
            </button>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const buttons = Array.from(document.querySelectorAll('[data-slot-btn]'));
            const feedbackEl = document.getElementById('slot-feedback');
            const rangeEl = document.getElementById('summary-range');
            const durationEl = document.getElementById('summary-duration');
            const totalEl = document.getElementById('summary-total');
            const startInput = document.getElementById('selected-start-time');
            const endInput = document.getElementById('selected-end-time');
            const submitBtn = document.getElementById('submit-booking');
            const resetBtn = document.getElementById('reset-selection');
            const summaryHint = document.getElementById('summary-hint');
            const mobileBar = document.getElementById('mobile-booking-bar');
            const mobileRangeEl = document.getElementById('mobile-summary-range');
            const mobileTotalEl = document.getElementById('mobile-summary-total');

            let selectedIndices = [];

            const formatRupiah = (amount) => 'Rp ' + amount.toLocaleString('id-ID');

            const showFeedback = (message) => {
                if (!message) {
                    feedbackEl.classList.add('hidden');
                    feedbackEl.textContent = '';
                    return;
                }
                feedbackEl.textContent = message;
                feedbackEl.classList.remove('hidden');
            };

            const render = () => {
                buttons.forEach((btn) => {
                    if (btn.dataset.available !== '1') return;
                    const idx = Number(btn.dataset.index);
                    const isSelected = selectedIndices.includes(idx);

                    btn.setAttribute('aria-pressed', isSelected ? 'true' : 'false');
                    btn.classList.toggle('border-emerald-600', isSelected);
                    btn.classList.toggle('bg-emerald-600', isSelected);
                    btn.classList.toggle('text-white', isSelected);
                    btn.classList.toggle('hover:bg-emerald-700', isSelected);
                    btn.classList.toggle('border-slate-200', !isSelected);
                    btn.classList.toggle('bg-white', !isSelected);
                    btn.classList.toggle('text-slate-900', !isSelected);
                    btn.classList.toggle('hover:border-emerald-500', !isSelected);
                    btn.classList.toggle('hover:bg-emerald-50/50', !isSelected);

                    const badge = btn.querySelector('[data-slot-status]');
                    if (badge) {
                        badge.textContent = isSelected ? 'Dipilih' : 'Tersedia';
                        badge.className = isSelected
                            ? 'mt-2 inline-flex rounded-full px-2 py-0.5 text-[11px] font-medium bg-white/20 text-white'
                            : 'mt-2 inline-flex rounded-full px-2 py-0.5 text-[11px] font-medium bg-emerald-100 text-emerald-800';
                    }
                });

                if (selectedIndices.length === 0) {
                    rangeEl.textContent = '-';
                    durationEl.textContent = '0 jam';
                    totalEl.textContent = 'Rp 0';
                    startInput.value = '';
                    endInput.value = '';
                    submitBtn.disabled = true;
                    resetBtn.disabled = true;
                    if (summaryHint) summaryHint.classList.remove('hidden');
                    if (mobileBar) mobileBar.classList.add('hidden');
                    return;
                }

                const selectedBtns = selectedIndices.map((i) => buttons[i]);
                const startTime = selectedBtns[0].dataset.start;
                const endTime = selectedBtns[selectedBtns.length - 1].dataset.end;
                const total = selectedBtns.reduce((sum, btn) => sum + Number(btn.dataset.price), 0);

                rangeEl.textContent = `${startTime} – ${endTime} WIB`;
                durationEl.textContent = `${selectedBtns.length} jam`;
                totalEl.textContent = formatRupiah(total);
                startInput.value = startTime;
                endInput.value = endTime;
                submitBtn.disabled = false;
                resetBtn.disabled = false;
                if (summaryHint) summaryHint.classList.add('hidden');
                if (mobileBar && mobileRangeEl && mobileTotalEl) {
                    mobileRangeEl.textContent = `${startTime} – ${endTime} WIB (${selectedBtns.length} jam)`;
                    mobileTotalEl.textContent = formatRupiah(total);
                    mobileBar.classList.remove('hidden');
                }
            };

            buttons.forEach((btn) => {
                if (btn.dataset.available !== '1') return;

                btn.addEventListener('click', () => {
                    const idx = Number(btn.dataset.index);
                    showFeedback('');

                    if (selectedIndices.includes(idx)) {
                        if (selectedIndices.length === 1) {
                            selectedIndices = [];
                        } else if (idx === selectedIndices[0]) {
                            selectedIndices = selectedIndices.slice(1);
                        } else if (idx === selectedIndices[selectedIndices.length - 1]) {
                            selectedIndices = selectedIndices.slice(0, -1);
                        } else {
                            selectedIndices = [idx];
                        }
                        render();
                        return;
                    }

                    if (selectedIndices.length === 0) {
                        selectedIndices = [idx];
                        render();
                        return;
                    }

                    const min = selectedIndices[0];
                    const max = selectedIndices[selectedIndices.length - 1];

                    if (idx === min - 1 || idx === max + 1) {
                        if (selectedIndices.length >= 3) {
                            showFeedback('Maksimal 3 slot berurutan dalam satu pilihan.');
                            return;
                        }
                        selectedIndices = [...selectedIndices, idx].sort((a, b) => a - b);
                    } else {
                        showFeedback('Pilihan harus berurutan. Pilihan diperbarui ke slot baru.');
                        selectedIndices = [idx];
                    }

                    render();
                });
            });

            resetBtn.addEventListener('click', () => {
                selectedIndices = [];
                showFeedback('');
                render();
            });
        });
    </script>
</x-customer-layout>
