<?php

use App\Models\Booking;
use App\Models\Field;
use App\Models\User;
use App\Services\DashboardService;
use Illuminate\Support\Carbon;

afterEach(function () {
    Carbon::setTestNow();
});

it('calculates accurate revenue, occupancy, status counts, and 30-day series', function () {
    $now = Carbon::parse('2026-11-28 10:00:00', 'Asia/Jakarta');
    Carbon::setTestNow($now);

    $admin = User::factory()->admin()->create();
    // 1 active field open 08:00-18:00 = 10 hours capacity today
    $field = Field::factory()->create([
        'open_time' => '08:00:00',
        'close_time' => '18:00:00',
        'is_active' => true,
    ]);

    // Today paid 2h = 200k
    Booking::factory()->paid()->for($field)->create([
        'booking_date' => '2026-11-28',
        'start_time' => '10:00:00',
        'end_time' => '12:00:00',
        'total_price' => 200000,
    ]);

    // Today active pending 1h = counts toward occupancy (total 3/10 = 30%), NOT revenue
    Booking::factory()->pending()->for($field)->create([
        'booking_date' => '2026-11-28',
        'start_time' => '14:00:00',
        'end_time' => '15:00:00',
        'total_price' => 100000,
        'expires_at' => $now->copy()->addMinutes(10),
    ]);

    // Earlier this month completed 2h = 300k
    Booking::factory()->completed()->for($field)->create([
        'booking_date' => '2026-11-10',
        'start_time' => '17:00:00',
        'end_time' => '19:00:00',
        'total_price' => 300000,
        'needs_review' => true,
        'booking_code' => 'SS-REVIEW-01',
    ]);

    // Cancelled should not count toward revenue or occupancy
    Booking::factory()->cancelled()->for($field)->create([
        'booking_date' => '2026-11-28',
        'start_time' => '16:00:00',
        'end_time' => '17:00:00',
        'total_price' => 150000,
    ]);

    $summary = app(DashboardService::class)->getSummary();

    expect($summary['today_revenue'])->toBe(200000)
        ->and($summary['month_revenue'])->toBe(500000)
        ->and($summary['occupancy_rate'])->toBe(30.0)
        ->and($summary['total_bookings'])->toBe(4)
        ->and($summary['revenue_series'])->toHaveCount(30)
        ->and(collect($summary['revenue_series'])->firstWhere('date', '2026-11-28')['revenue'])->toBe(200000)
        ->and(collect($summary['revenue_series'])->firstWhere('date', '2026-11-10')['revenue'])->toBe(300000);

    $this->actingAs($admin)
        ->get(route('admin.dashboard'))
        ->assertOk()
        ->assertSee('Rp 200.000')
        ->assertSee('Rp 500.000')
        ->assertSee('30.0%')
        ->assertSee('SS-REVIEW-01');
});
