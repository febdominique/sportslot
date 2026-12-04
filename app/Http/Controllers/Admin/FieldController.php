<?php

namespace App\Http\Controllers\Admin;

use App\Enums\SportType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreFieldRequest;
use App\Http\Requests\Admin\UpdateFieldRequest;
use App\Models\Field;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class FieldController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search', ''));
        $sportType = (string) $request->query('sport_type', '');
        $status = (string) $request->query('status', '');

        $fields = Field::query()
            ->withCount('prices')
            ->when($search !== '', fn ($query) => $query->where('name', 'like', '%'.$search.'%'))
            ->when(in_array($sportType, SportType::values(), true), fn ($query) => $query->where('sport_type', $sportType))
            ->when($status === 'active', fn ($query) => $query->where('is_active', true))
            ->when($status === 'inactive', fn ($query) => $query->where('is_active', false))
            ->latest('id')
            ->paginate(10)
            ->withQueryString();

        return view('admin.fields.index', [
            'fields' => $fields,
            'sportTypes' => SportType::cases(),
            'filters' => [
                'search' => $search,
                'sport_type' => $sportType,
                'status' => $status,
            ],
        ]);
    }

    public function create(): View
    {
        return view('admin.fields.create', [
            'sportTypes' => SportType::cases(),
        ]);
    }

    public function store(StoreFieldRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $imagePath = $request->hasFile('image')
            ? $request->file('image')->store('fields', 'public')
            : null;

        Field::query()->create([
            'name' => $data['name'],
            'sport_type' => $data['sport_type'],
            'description' => $data['description'] ?? null,
            'image' => $imagePath,
            'open_time' => Carbon::parse($data['open_time'])->format('H:i:s'),
            'close_time' => Carbon::parse($data['close_time'])->format('H:i:s'),
            'is_active' => $request->boolean('is_active'),
        ]);

        return redirect()
            ->route('admin.fields.index')
            ->with('success', 'Lapangan berhasil ditambahkan.');
    }

    public function edit(Field $field): View
    {
        return view('admin.fields.edit', [
            'field' => $field,
            'sportTypes' => SportType::cases(),
        ]);
    }

    public function update(UpdateFieldRequest $request, Field $field): RedirectResponse
    {
        $data = $request->validated();
        $imagePath = $field->image;

        if ($request->boolean('remove_image') && $imagePath) {
            Storage::disk('public')->delete($imagePath);
            $imagePath = null;
        }

        if ($request->hasFile('image')) {
            if ($imagePath) {
                Storage::disk('public')->delete($imagePath);
            }

            $imagePath = $request->file('image')->store('fields', 'public');
        }

        $field->update([
            'name' => $data['name'],
            'sport_type' => $data['sport_type'],
            'description' => $data['description'] ?? null,
            'image' => $imagePath,
            'open_time' => Carbon::parse($data['open_time'])->format('H:i:s'),
            'close_time' => Carbon::parse($data['close_time'])->format('H:i:s'),
            'is_active' => $request->boolean('is_active'),
        ]);

        return redirect()
            ->route('admin.fields.index')
            ->with('success', 'Data lapangan berhasil diperbarui.');
    }

    public function toggle(Field $field): RedirectResponse
    {
        $field->update([
            'is_active' => ! $field->is_active,
        ]);

        $statusLabel = $field->is_active ? 'diaktifkan' : 'dinonaktifkan';

        return back()->with('success', "Lapangan {$field->name} berhasil {$statusLabel}.");
    }

    public function destroy(Field $field): RedirectResponse
    {
        $result = DB::transaction(function () use ($field): array {
            $lockedField = Field::query()->lockForUpdate()->findOrFail($field->id);

            if ($lockedField->bookings()->holdingSlot()->exists()) {
                return ['deleted' => false, 'message' => 'Lapangan tidak dapat dihapus karena masih memiliki booking aktif. Nonaktifkan lapangan saja.', 'image' => null];
            }

            if ($lockedField->bookings()->exists()) {
                return ['deleted' => false, 'message' => 'Lapangan tidak dapat dihapus karena memiliki riwayat booking. Nonaktifkan lapangan saja.', 'image' => null];
            }

            $imagePath = $lockedField->image;
            $lockedField->delete();

            return ['deleted' => true, 'message' => 'Lapangan berhasil dihapus.', 'image' => $imagePath];
        });

        if (! $result['deleted']) {
            return back()->with('error', $result['message']);
        }

        if ($result['image']) {
            Storage::disk('public')->delete($result['image']);
        }

        return redirect()
            ->route('admin.fields.index')
            ->with('success', $result['message']);
    }
}
