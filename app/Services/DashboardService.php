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

        $todayRevenue = (int) Booking::query()
            ->whereIn('status', $paidStatuses)
            ->where('booking_date', $today)
            ->sum('total_price');

        $monthRevenue = (int) Booking::query()
            ->whereIn('status', $paidStatuses)
            ->whereBetween('booking_date', [$monthStart, $monthEnd])
            ->sum('total_price');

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

        $occupancyRate = $this->calculateTodayOccupancy($today, $now);
        $revenueSeries = $this->buildRevenueSeries($chartStart, $today, $paidStatuses, $timezone);

        $recentBookings = Booking::query()
            ->with(['user', 'field'])
            ->latest('id')
            ->limit(8)
            ->get();

        $needsReviewBookings = Booking::query()
            ->with(['user', 'field'])
            ->where('needs_review', true)
            ->latest('id')
            ->get();

        return [
            'today_revenue' => $todayRevenue,
            'month_revenue' => $monthRevenue,
            'occupancy_rate' => $occupancyRate,
            'total_bookings' => array_sum(array_column($statusCounts, 'count')),
            'status_counts' => $statusCounts,
            'revenue_series' => $revenueSeries,
            'recent_bookings' => $recentBookings,
            'needs_review_bookings' => $needsReviewBookings,
        ];
    }

    private function calculateTodayOccupancy(string $today, Carbon $now): float
    {
        $activeFields = Field::query()->active()->get(['id', 'open_time', 'close_time']);
        $totalCapacityHours = 0;

        foreach ($activeFields as $field) {
            $open = Carbon::parse($today.' '.$field->open_time);
            $close = Carbon::parse($today.' '.$field->close_time);
            $totalCapacityHours += max(0, (int) $open->diffInHours($close));
        }

        if ($totalCapacityHours === 0) {
            return 0.0;
        }

        $todayBookings = Booking::query()
            ->where('booking_date', $today)
            ->where(function ($query) use ($now): void {
                $query->whereIn('status', [BookingStatus::Paid->value, BookingStatus::Completed->value])
                    ->orWhere(function ($pending) use ($now): void {
                        $pending->where('status', BookingStatus::Pending->value)
                            ->where('expires_at', '>', $now);
                    });
            })
            ->get(['start_time', 'end_time']);

        $bookedHours = 0;
        foreach ($todayBookings as $booking) {
            $start = Carbon::parse($today.' '.$booking->start_time);
            $end = Carbon::parse($today.' '.$booking->end_time);
            $bookedHours += max(0, (int) $start->diffInHours($end));
        }

        return min(100.0, round(($bookedHours / $totalCapacityHours) * 100, 1));
    }

    /**
     * @param  list<string>  $paidStatuses
     * @return list<array{date: string, label: string, revenue: int}>
     */
    private function buildRevenueSeries(string $startDate, string $endDate, array $paidStatuses, string $timezone): array
    {
        /** @var Collection<string, int> $dailyTotals */
        $dailyTotals = Booking::query()
            ->whereIn('status', $paidStatuses)
            ->whereBetween('booking_date', [$startDate, $endDate])
            ->selectRaw('booking_date, SUM(total_price) as aggregate')
            ->groupBy('booking_date')
            ->pluck('aggregate', 'booking_date')
            ->mapWithKeys(fn ($value, $key) => [Carbon::parse((string) $key, $timezone)->toDateString() => (int) $value]);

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
