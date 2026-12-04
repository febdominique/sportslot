<?php

namespace App\Http\Controllers\Admin;

use App\Enums\DayType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreFieldPriceRequest;
use App\Models\Field;
use App\Models\FieldPrice;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class FieldPriceController extends Controller
{
    public function index(Field $field): View
    {
        $prices = $field->prices()
            ->orderBy('day_type')
            ->orderBy('start_time')
            ->get();

        return view('admin.fields.prices', [
            'field' => $field,
            'prices' => $prices,
            'dayTypes' => DayType::cases(),
        ]);
    }

    public function store(StoreFieldPriceRequest $request, Field $field): RedirectResponse
    {
        $data = $request->validated();
        $dayType = DayType::from((string) $data['day_type']);
        $startTime = Carbon::parse($data['start_time'])->format('H:i:s');
        $endTime = Carbon::parse($data['end_time'])->format('H:i:s');

        $saved = DB::transaction(function () use ($field, $dayType, $startTime, $endTime, $data): bool {
            $lockedField = Field::query()->lockForUpdate()->findOrFail($field->id);

            $hasOverlap = $lockedField->prices()
                ->forDayType($dayType)
                ->overlappingTime($startTime, $endTime)
                ->exists();

            if ($hasOverlap) {
                return false;
            }

            $lockedField->prices()->create([
                'day_type' => $dayType,
                'start_time' => $startTime,
                'end_time' => $endTime,
                'price' => (int) $data['price'],
            ]);

            return true;
        });

        if (! $saved) {
            return back()
                ->withErrors(['start_time' => 'Rentang jam harga bertumpang tindih dengan tarif yang sudah ada untuk tipe hari ini.'])
                ->withInput();
        }

        return redirect()
            ->route('admin.fields.prices.index', $field)
            ->with('success', 'Tarif lapangan berhasil ditambahkan.');
    }

    public function update(StoreFieldPriceRequest $request, Field $field, FieldPrice $price): RedirectResponse
    {
        abort_if($price->field_id !== $field->id, 404);

        $data = $request->validated();
        $dayType = DayType::from((string) $data['day_type']);
        $startTime = Carbon::parse($data['start_time'])->format('H:i:s');
        $endTime = Carbon::parse($data['end_time'])->format('H:i:s');

        $saved = DB::transaction(function () use ($field, $price, $dayType, $startTime, $endTime, $data): bool {
            $lockedField = Field::query()->lockForUpdate()->findOrFail($field->id);

            $hasOverlap = $lockedField->prices()
                ->forDayType($dayType)
                ->overlappingTime($startTime, $endTime)
                ->whereKeyNot($price->id)
                ->exists();

            if ($hasOverlap) {
                return false;
            }

            $price->update([
                'day_type' => $dayType,
                'start_time' => $startTime,
                'end_time' => $endTime,
                'price' => (int) $data['price'],
            ]);

            return true;
        });

        if (! $saved) {
            return back()
                ->withErrors(['start_time' => 'Rentang jam harga bertumpang tindih dengan tarif yang sudah ada untuk tipe hari ini.'])
                ->withInput();
        }

        return redirect()
            ->route('admin.fields.prices.index', $field)
            ->with('success', 'Tarif lapangan berhasil diperbarui.');
    }

    public function destroy(Field $field, FieldPrice $price): RedirectResponse
    {
        abort_if($price->field_id !== $field->id, 404);

        $price->delete();

        return redirect()
            ->route('admin.fields.prices.index', $field)
            ->with('success', 'Tarif lapangan berhasil dihapus.');
    }
}
