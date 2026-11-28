<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreBlockedSlotRequest;
use App\Models\BlockedSlot;
use App\Models\Field;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BlockedSlotController extends Controller
{
    public function index(Request $request): View
    {
        $fieldId = $request->integer('field_id');
        $date = trim((string) $request->query('date', ''));

        $blockedSlots = BlockedSlot::query()
            ->with(['field', 'creator'])
            ->when($fieldId > 0, fn ($query) => $query->where('field_id', $fieldId))
            ->when($date !== '', fn ($query) => $query->where('date', $date))
            ->orderByDesc('date')
            ->orderBy('start_time')
            ->paginate(10)
            ->withQueryString();

        return view('admin.blocked-slots.index', [
            'blockedSlots' => $blockedSlots,
            'fields' => Field::query()->orderBy('name')->get(),
            'filters' => [
                'field_id' => $fieldId,
                'date' => $date,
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

        BlockedSlot::query()->create([
            'field_id' => (int) $data['field_id'],
            'date' => Carbon::parse($data['date'])->toDateString(),
            'start_time' => Carbon::parse($data['start_time'])->format('H:i:s'),
            'end_time' => Carbon::parse($data['end_time'])->format('H:i:s'),
            'reason' => $data['reason'],
            'created_by' => $request->user()->id,
        ]);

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

        $blockedSlot->update([
            'field_id' => (int) $data['field_id'],
            'date' => Carbon::parse($data['date'])->toDateString(),
            'start_time' => Carbon::parse($data['start_time'])->format('H:i:s'),
            'end_time' => Carbon::parse($data['end_time'])->format('H:i:s'),
            'reason' => $data['reason'],
        ]);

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
}
