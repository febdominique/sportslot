<?php

namespace App\Http\Controllers;

use App\Enums\DayType;
use App\Enums\SportType;
use App\Models\Field;
use App\Services\AvailabilityService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

class FieldController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search', ''));
        $sportType = (string) $request->query('sport_type', '');

        $fields = Field::query()
            ->active()
            ->with('prices')
            ->when($search !== '', fn ($query) => $query->where('name', 'like', '%'.$search.'%'))
            ->when(in_array($sportType, SportType::values(), true), fn ($query) => $query->where('sport_type', $sportType))
            ->orderBy('name')
            ->paginate(12)
            ->withQueryString();

        return view('fields.index', [
            'fields' => $fields,
            'sportTypes' => SportType::cases(),
            'filters' => [
                'search' => $search,
                'sport_type' => $sportType,
            ],
        ]);
    }

    public function show(Request $request, Field $field, AvailabilityService $availabilityService): View
    {
        abort_unless($field->is_active, 404);

        $timezone = config('app.timezone', 'Asia/Jakarta');
        $today = now($timezone)->toDateString();
        $selectedDate = $this->resolveSelectedDate((string) $request->query('date', ''), $today, $timezone);

        $field->loadMissing('prices');

        $slots = $availabilityService->getSlotsForDate($field, $selectedDate);
        $dayType = DayType::fromDate(Carbon::parse($selectedDate, $timezone));

        return view('fields.show', [
            'field' => $field,
            'slots' => $slots,
            'selectedDate' => $selectedDate,
            'minDate' => $today,
            'dayType' => $dayType,
        ]);
    }

    private function resolveSelectedDate(string $inputDate, string $fallbackDate, string $timezone): string
    {
        if ($inputDate === '') {
            return $fallbackDate;
        }

        try {
            $parsed = Carbon::createFromFormat('Y-m-d', $inputDate, $timezone);

            if ($parsed === false || $parsed->toDateString() !== $inputDate) {
                return $fallbackDate;
            }

            return $parsed->toDateString();
        } catch (Throwable) {
            return $fallbackDate;
        }
    }
}
