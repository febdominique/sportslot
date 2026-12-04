<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Field;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class DashboardService
{
    /**
     * @return array<string, mixed>
     */
    public function getSummary(): array
    {
        $timezone = config('app.timezone', 'Asia/Jakarta');
        $now = now($timezone);
        $today = $now->toDateString();
        $monthStart = $now->copy()->startOfMonth()->toDateString();
        $monthEnd = $now->copy()->endOfMonth()->toDateString();
        $chartStart = $now->copy()->subDays(29)->toDateString();

        $paidStatuses = [BookingStatus::Paid->value, BookingStatus::Completed->value];
        $rangeStart = $chartStart < $monthStart ? $chartStart : $monthStart;

        /** @var Collection<string, int> $dailyTotals */
        $dailyTotals = Booking::query()
            ->whereIn('status', $paidStatuses)
            ->whereBetween('booking_date', [$rangeStart, $monthEnd])
            ->selectRaw('booking_date, SUM(total_price) as aggregate')
            ->groupBy('booking_date')
            ->pluck('aggregate', 'booking_date')
            ->mapWithKeys(fn ($value, $key) => [Carbon::parse((string) $key, $timezone)->toDateString() => (int) $value]);

        $todayRevenue = (int) $dailyTotals->get($today, 0);
        $monthRevenue = (int) $dailyTotals
            ->filter(fn (int $amount, string $date) => $date >= $monthStart && $date <= $monthEnd)
            ->sum();

        $rawCounts = Booking::query()
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $statusCounts = [];
        foreach (BookingStatus::cases() as $status) {
            $statusCounts[$status->value] = [
                'label' => $status->label(),
                'badge_color' => $status->badgeColor(),
                'count' => (int) ($rawCounts[$status->value] ?? 0),
            ];
        }

        $occupancy = $this->calculateTodayOccupancy($today, $now);
        $revenueSeries = $this->buildRevenueSeries($chartStart, $today, $dailyTotals, $timezone);

        $recentBookings = Booking::query()
            ->with(['user:id,name,email', 'field:id,name'])
            ->latest('id')
            ->limit(8)
            ->get();

        $needsReviewBookings = Booking::query()
            ->with(['user:id,name,email', 'field:id,name'])
            ->where('needs_review', true)
            ->latest('id')
            ->get();

        return [
            'today_revenue' => $todayRevenue,
            'month_revenue' => $monthRevenue,
            'occupancy_rate' => $occupancy['overall_rate'],
            'field_occupancies' => $occupancy['per_field'],
            'total_bookings' => array_sum(array_column($statusCounts, 'count')),
            'status_counts' => $statusCounts,
            'revenue_series' => $revenueSeries,
            'recent_bookings' => $recentBookings,
            'needs_review_bookings' => $needsReviewBookings,
        ];
    }

    /**
     * @return array{
     *     overall_rate: float,
     *     per_field: list<array{
     *         field_id: int,
     *         field_name: string,
     *         sport_type: string,
     *         booked_hours: int,
     *         capacity_hours: int,
     *         occupancy_rate: float,
     *     }>
     * }
     */
    private function calculateTodayOccupancy(string $today, Carbon $now): array
    {
        $activeFields = Field::query()
            ->active()
            ->orderBy('name')
            ->get(['id', 'name', 'sport_type', 'open_time', 'close_time']);

        if ($activeFields->isEmpty()) {
            return [
                'overall_rate' => 0.0,
                'per_field' => [],
            ];
        }

        $todayBookings = Booking::query()
            ->where('booking_date', $today)
            ->whereIn('field_id', $activeFields->pluck('id'))
            ->where(function ($query) use ($now): void {
                $query->whereIn('status', [BookingStatus::Paid->value, BookingStatus::Completed->value])
                    ->orWhere(function ($pending) use ($now): void {
                        $pending->where('status', BookingStatus::Pending->value)
                            ->where('expires_at', '>', $now);
                    });
            })
            ->get(['field_id', 'start_time', 'end_time']);

        $bookedHoursByField = [];
        foreach ($todayBookings as $booking) {
            $start = Carbon::parse($today.' '.$booking->start_time);
            $end = Carbon::parse($today.' '.$booking->end_time);
            $hours = max(0, (int) $start->diffInHours($end));
            $bookedHoursByField[$booking->field_id] = ($bookedHoursByField[$booking->field_id] ?? 0) + $hours;
        }

        $totalCapacityHours = 0;
        $totalBookedHours = 0;
        $perField = [];

        foreach ($activeFields as $field) {
            $open = Carbon::parse($today.' '.$field->open_time);
            $close = Carbon::parse($today.' '.$field->close_time);
            $capacityHours = max(0, (int) $open->diffInHours($close));
            $bookedHours = min($capacityHours, $bookedHoursByField[$field->id] ?? 0);

            $totalCapacityHours += $capacityHours;
            $totalBookedHours += $bookedHours;

            $perField[] = [
                'field_id' => $field->id,
                'field_name' => $field->name,
                'sport_type' => $field->sport_type->label(),
                'booked_hours' => $bookedHours,
                'capacity_hours' => $capacityHours,
                'occupancy_rate' => $capacityHours > 0
                    ? min(100.0, round(($bookedHours / $capacityHours) * 100, 1))
                    : 0.0,
            ];
        }

        $overallRate = $totalCapacityHours > 0
            ? min(100.0, round(($totalBookedHours / $totalCapacityHours) * 100, 1))
            : 0.0;

        return [
            'overall_rate' => $overallRate,
            'per_field' => $perField,
        ];
    }

    /**
     * @param  Collection<string, int>  $dailyTotals
     * @return list<array{date: string, label: string, revenue: int}>
     */
    private function buildRevenueSeries(string $startDate, string $endDate, Collection $dailyTotals, string $timezone): array
    {
        $series = [];
        $cursor = Carbon::parse($startDate, $timezone);
        $end = Carbon::parse($endDate, $timezone);

        while ($cursor->lte($end)) {
            $dateKey = $cursor->toDateString();
            $series[] = [
                'date' => $dateKey,
                'label' => $cursor->format('d M'),
                'revenue' => $dailyTotals->get($dateKey, 0),
            ];
            $cursor->addDay();
        }

        return $series;
    }
}
