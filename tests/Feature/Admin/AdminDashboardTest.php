<?php

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Field;
use App\Models\User;
use App\Services\DashboardService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

afterEach(function () {
    Carbon::setTestNow();
});

it('calculates accurate revenue, per-field occupancy, status counts, and 30-day series', function () {
    $now = Carbon::parse('2026-11-28 10:00:00', 'Asia/Jakarta');
    Carbon::setTestNow($now);

    $admin = User::factory()->admin()->create();

    // Active field A: 08:00-18:00 = 10h capacity
    $fieldA = Field::factory()->futsal()->create([
        'name' => 'Lapangan Futsal A',
        'open_time' => '08:00:00',
        'close_time' => '18:00:00',
        'is_active' => true,
    ]);

    // Active field B: 08:00-13:00 = 5h capacity
    $fieldB = Field::factory()->badminton()->create([
        'name' => 'Lapangan Badminton B',
        'open_time' => '08:00:00',
        'close_time' => '13:00:00',
        'is_active' => true,
    ]);

    // Inactive field must not count toward occupancy
    Field::factory()->inactive()->create([
        'name' => 'Lapangan Nonaktif',
        'open_time' => '08:00:00',
        'close_time' => '20:00:00',
    ]);

    // Today paid 2h on A = 200k
    Booking::factory()->paid()->for($fieldA)->create([
        'booking_date' => '2026-11-28',
        'start_time' => '10:00:00',
        'end_time' => '12:00:00',
        'total_price' => 200000,
    ]);

    // Today active pending 1h on A = counts toward occupancy (A: 3/10 = 30%), NOT revenue
    Booking::factory()->pending()->for($fieldA)->create([
        'booking_date' => '2026-11-28',
        'start_time' => '14:00:00',
        'end_time' => '15:00:00',
        'total_price' => 100000,
        'expires_at' => $now->copy()->addMinutes(10),
    ]);

    // Today expired pending 1h on B = must NOT count toward occupancy or revenue
    Booking::factory()->pending()->for($fieldB)->create([
        'booking_date' => '2026-11-28',
        'start_time' => '08:00:00',
        'end_time' => '09:00:00',
        'total_price' => 80000,
        'expires_at' => $now->copy()->subMinute(),
    ]);

    // Today completed 3h on B = 150k (B: 3/5 = 60%) -> total occupancy (3 + 3) / (10 + 5) = 40.0%
    Booking::factory()->completed()->for($fieldB)->create([
        'booking_date' => '2026-11-28',
        'start_time' => '09:00:00',
        'end_time' => '12:00:00',
        'total_price' => 150000,
    ]);

    // Earlier this month completed 2h = 300k
    Booking::factory()->completed()->for($fieldA)->create([
        'booking_date' => '2026-11-10',
        'start_time' => '17:00:00',
        'end_time' => '19:00:00',
        'total_price' => 300000,
        'needs_review' => true,
        'booking_code' => 'SS-REVIEW-01',
    ]);

    // Previous month paid (within 30-day window 2026-10-30..2026-11-28, outside November month_revenue)
    Booking::factory()->paid()->for($fieldA)->create([
        'booking_date' => '2026-10-31',
        'start_time' => '17:00:00',
        'end_time' => '18:00:00',
        'total_price' => 180000,
    ]);

    // Cancelled today = must NOT count toward revenue or occupancy
    Booking::factory()->cancelled()->for($fieldA)->create([
        'booking_date' => '2026-11-28',
        'start_time' => '16:00:00',
        'end_time' => '17:00:00',
        'total_price' => 150000,
    ]);

    // Explicit expired status
    Booking::factory()->expired()->for($fieldB)->create([
        'booking_date' => '2026-11-27',
        'start_time' => '11:00:00',
        'end_time' => '12:00:00',
        'total_price' => 90000,
    ]);

    $summary = app(DashboardService::class)->getSummary();

    expect($summary['today_revenue'])->toBe(350000)
        ->and($summary['month_revenue'])->toBe(650000)
        ->and($summary['occupancy_rate'])->toBe(40.0)
        ->and($summary['total_bookings'])->toBe(8)
        ->and($summary['status_counts'][BookingStatus::Pending->value]['count'])->toBe(2)
        ->and($summary['status_counts'][BookingStatus::Paid->value]['count'])->toBe(2)
        ->and($summary['status_counts'][BookingStatus::Completed->value]['count'])->toBe(2)
        ->and($summary['status_counts'][BookingStatus::Cancelled->value]['count'])->toBe(1)
        ->and($summary['status_counts'][BookingStatus::Expired->value]['count'])->toBe(1)
        ->and($summary['field_occupancies'])->toHaveCount(2)
        ->and(collect($summary['field_occupancies'])->firstWhere('field_id', $fieldA->id)['occupancy_rate'])->toBe(30.0)
        ->and(collect($summary['field_occupancies'])->firstWhere('field_id', $fieldB->id)['occupancy_rate'])->toBe(60.0)
        ->and($summary['revenue_series'])->toHaveCount(30)
        ->and(collect($summary['revenue_series'])->firstWhere('date', '2026-11-28')['revenue'])->toBe(350000)
        ->and(collect($summary['revenue_series'])->firstWhere('date', '2026-11-10')['revenue'])->toBe(300000)
        ->and(collect($summary['revenue_series'])->firstWhere('date', '2026-10-31')['revenue'])->toBe(180000);

    $this->actingAs($admin)
        ->get(route('admin.dashboard'))
        ->assertOk()
        ->assertSee('Rp 350.000')
        ->assertSee('Rp 650.000')
        ->assertSee('40.0%')
        ->assertSee('Lapangan Futsal A')
        ->assertSee('30.0%')
        ->assertSee('Lapangan Badminton B')
        ->assertSee('60.0%')
        ->assertDontSee('Lapangan Nonaktif')
        ->assertSee('id="revenue-chart"', false)
        ->assertSee('id="revenue-chart-data"', false)
        ->assertSee('SS-REVIEW-01');
});

it('executes constant aggregated queries without N+1 when computing dashboard metrics', function () {
    $now = Carbon::parse('2026-11-28 10:00:00', 'Asia/Jakarta');
    Carbon::setTestNow($now);

    $fields = Field::factory()->count(4)->create(['is_active' => true]);
    foreach ($fields as $field) {
        Booking::factory()->paid()->count(5)->for($field)->create([
            'booking_date' => '2026-11-28',
        ]);
    }

    DB::flushQueryLog();
    DB::enableQueryLog();

    $summary = app(DashboardService::class)->getSummary();

    $queries = DB::getQueryLog();
    DB::disableQueryLog();

    expect($summary['total_bookings'])->toBe(20)
        ->and($summary['field_occupancies'])->toHaveCount(4)
        ->and(count($queries))->toBeLessThanOrEqual(10);
});
