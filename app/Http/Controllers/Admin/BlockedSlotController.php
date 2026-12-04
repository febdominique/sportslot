<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreBlockedSlotRequest;
use App\Models\BlockedSlot;
use App\Models\Booking;
use App\Models\Field;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Throwable;

class BlockedSlotController extends Controller
{
    public function index(Request $request): View
    {
        $fieldId = $request->integer('field_id');
        $rawDate = trim((string) $request->query('date', ''));
        $date = $this->parseValidDate($rawDate);

        $blockedSlots = BlockedSlot::query()
            ->with(['field', 'creator'])
            ->when($fieldId > 0, fn ($query) => $query->where('field_id', $fieldId))
            ->when($date !== null, fn ($query) => $query->where('date', $date))
            ->orderByDesc('date')
            ->orderBy('start_time')
            ->paginate(10)
            ->withQueryString();

        return view('admin.blocked-slots.index', [
            'blockedSlots' => $blockedSlots,
            'fields' => Field::query()->orderBy('name')->get(),
            'filters' => [
                'field_id' => $fieldId,
                'date' => $date ?? '',
            ],
        ]);
    }

    public function create(): View
    {
        return view('admin.blocked-slots.create', [
            'fields' => Field::query()->orderBy('name')->get(),
        ]);
    }

    public function store(StoreBlockedSlotRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $fieldId = (int) $data['field_id'];
        $date = Carbon::parse($data['date'])->toDateString();
        $startTime = Carbon::parse($data['start_time'])->format('H:i:s');
        $endTime = Carbon::parse($data['end_time'])->format('H:i:s');

        $conflictMessage = DB::transaction(function () use ($request, $data, $fieldId, $date, $startTime, $endTime): ?string {
            Field::query()->lockForUpdate()->findOrFail($fieldId);

            $hasOverlap = BlockedSlot::query()
                ->where('field_id', $fieldId)
                ->overlapping($date, $startTime, $endTime)
                ->exists();

            if ($hasOverlap) {
                return 'Rentang jam tersebut bertumpang tindih dengan slot blokir yang sudah ada.';
            }

            $hasBookingOverlap = Booking::query()
                ->where('field_id', $fieldId)
                ->holdingSlot()
                ->overlapping($date, $startTime, $endTime)
                ->exists();

            if ($hasBookingOverlap) {
                return 'Slot sedang terisi oleh booking aktif. Batalkan booking terlebih dahulu sebelum memblokir slot.';
            }

            BlockedSlot::query()->create([
                'field_id' => $fieldId,
                'date' => $date,
                'start_time' => $startTime,
                'end_time' => $endTime,
                'reason' => $data['reason'],
                'created_by' => $request->user()->id,
            ]);

            return null;
        });

        if ($conflictMessage !== null) {
            return back()
                ->withErrors(['start_time' => $conflictMessage])
                ->withInput();
        }

        return redirect()
            ->route('admin.blocked-slots.index')
            ->with('success', 'Slot berhasil diblokir.');
    }

    public function edit(BlockedSlot $blockedSlot): View
    {
        return view('admin.blocked-slots.edit', [
            'blockedSlot' => $blockedSlot,
            'fields' => Field::query()->orderBy('name')->get(),
        ]);
    }

    public function update(StoreBlockedSlotRequest $request, BlockedSlot $blockedSlot): RedirectResponse
    {
        $data = $request->validated();
        $fieldId = (int) $data['field_id'];
        $date = Carbon::parse($data['date'])->toDateString();
        $startTime = Carbon::parse($data['start_time'])->format('H:i:s');
        $endTime = Carbon::parse($data['end_time'])->format('H:i:s');

        $conflictMessage = DB::transaction(function () use ($blockedSlot, $data, $fieldId, $date, $startTime, $endTime): ?string {
            Field::query()->lockForUpdate()->findOrFail($fieldId);

            $hasOverlap = BlockedSlot::query()
                ->where('field_id', $fieldId)
                ->overlapping($date, $startTime, $endTime)
                ->whereKeyNot($blockedSlot->id)
                ->exists();

            if ($hasOverlap) {
                return 'Rentang jam tersebut bertumpang tindih dengan slot blokir yang sudah ada.';
            }

            $hasBookingOverlap = Booking::query()
                ->where('field_id', $fieldId)
                ->holdingSlot()
                ->overlapping($date, $startTime, $endTime)
                ->exists();

            if ($hasBookingOverlap) {
                return 'Slot sedang terisi oleh booking aktif. Batalkan booking terlebih dahulu sebelum memblokir slot.';
            }

            $blockedSlot->update([
                'field_id' => $fieldId,
                'date' => $date,
                'start_time' => $startTime,
                'end_time' => $endTime,
                'reason' => $data['reason'],
            ]);

            return null;
        });

        if ($conflictMessage !== null) {
            return back()
                ->withErrors(['start_time' => $conflictMessage])
                ->withInput();
        }

        return redirect()
            ->route('admin.blocked-slots.index')
            ->with('success', 'Data blokir slot berhasil diperbarui.');
    }

    public function destroy(BlockedSlot $blockedSlot): RedirectResponse
    {
        $blockedSlot->delete();

        return redirect()
            ->route('admin.blocked-slots.index')
            ->with('success', 'Blokir slot berhasil dihapus.');
    }

    private function parseValidDate(string $date): ?string
    {
        if ($date === '') {
            return null;
        }

        try {
            $parsed = Carbon::createFromFormat('Y-m-d', $date);

            if ($parsed === false || $parsed->toDateString() !== $date) {
                return null;
            }

            return $parsed->toDateString();
        } catch (Throwable) {
            return null;
        }
    }
}
