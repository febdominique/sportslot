<?php

namespace App\Http\Controllers\Admin;

use App\Enums\DayType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreFieldPriceRequest;
use App\Models\Field;
use App\Models\FieldPrice;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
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

        $field->prices()->create([
            'day_type' => $data['day_type'],
            'start_time' => Carbon::parse($data['start_time'])->format('H:i:s'),
            'end_time' => Carbon::parse($data['end_time'])->format('H:i:s'),
            'price' => (int) $data['price'],
        ]);

        return redirect()
            ->route('admin.fields.prices.index', $field)
            ->with('success', 'Tarif lapangan berhasil ditambahkan.');
    }

    public function update(StoreFieldPriceRequest $request, Field $field, FieldPrice $price): RedirectResponse
    {
        abort_if($price->field_id !== $field->id, 404);

        $data = $request->validated();

        $price->update([
            'day_type' => $data['day_type'],
            'start_time' => Carbon::parse($data['start_time'])->format('H:i:s'),
            'end_time' => Carbon::parse($data['end_time'])->format('H:i:s'),
            'price' => (int) $data['price'],
        ]);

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
