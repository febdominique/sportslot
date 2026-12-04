<?php

use App\Enums\DayType;
use App\Models\BlockedSlot;
use App\Models\Booking;
use App\Models\Field;
use App\Models\FieldPrice;
use App\Services\AvailabilityService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

afterEach(function () {
    Carbon::setTestNow();
});

it('marks past, blocked, active pending, expired pending, and paid slots accurately', function () {
    $now = Carbon::parse('2026-11-28 10:30:00', 'Asia/Jakarta');
    Carbon::setTestNow($now);

    $field = Field::factory()->create([
        'open_time' => '08:00:00',
        'close_time' => '17:00:00',
    ]);

    FieldPrice::factory()->for($field)->create([
        'day_type' => DayType::Weekend,
        'start_time' => '08:00:00',
        'end_time' => '17:00:00',
        'price' => 150000,
    ]);

    $date = '2026-11-28';

    // 11:00-12:00 blocked by admin
    BlockedSlot::factory()->for($field)->create([
        'date' => $date,
        'start_time' => '11:00:00',
        'end_time' => '12:00:00',
    ]);

    // 12:00-13:00 active pending (expires in 10 minutes) -> booked
    Booking::factory()->pending()->for($field)->create([
        'booking_date' => $date,
        'start_time' => '12:00:00',
        'end_time' => '13:00:00',
        'expires_at' => $now->copy()->addMinutes(10),
    ]);

    // 13:00-14:00 expired pending (expires_at <= now) -> available
    Booking::factory()->pending()->for($field)->create([
        'booking_date' => $date,
        'start_time' => '13:00:00',
        'end_time' => '14:00:00',
        'expires_at' => $now->copy()->subSecond(),
    ]);

    // 14:00-15:00 paid -> booked
    Booking::factory()->paid()->for($field)->create([
        'booking_date' => $date,
        'start_time' => '14:00:00',
        'end_time' => '15:00:00',
    ]);

    // 15:00-16:00 cancelled -> available
    Booking::factory()->cancelled()->for($field)->create([
        'booking_date' => $date,
        'start_time' => '15:00:00',
        'end_time' => '16:00:00',
    ]);

    $slots = collect(app(AvailabilityService::class)->getSlotsForDate($field, $date))
        ->keyBy('start_time');

    expect($slots['08:00']['status'])->toBe(AvailabilityService::STATUS_PAST)
        ->and($slots['08:00']['is_available'])->toBeFalse()
        ->and($slots['10:00']['status'])->toBe(AvailabilityService::STATUS_PAST)
        ->and($slots['10:00']['is_available'])->toBeFalse()
        ->and($slots['11:00']['status'])->toBe(AvailabilityService::STATUS_BLOCKED)
        ->and($slots['11:00']['is_available'])->toBeFalse()
        ->and($slots['12:00']['status'])->toBe(AvailabilityService::STATUS_BOOKED)
        ->and($slots['12:00']['is_available'])->toBeFalse()
        ->and($slots['13:00']['status'])->toBe(AvailabilityService::STATUS_AVAILABLE)
        ->and($slots['13:00']['is_available'])->toBeTrue()
        ->and($slots['14:00']['status'])->toBe(AvailabilityService::STATUS_BOOKED)
        ->and($slots['14:00']['is_available'])->toBeFalse()
        ->and($slots['15:00']['status'])->toBe(AvailabilityService::STATUS_AVAILABLE)
        ->and($slots['15:00']['is_available'])->toBeTrue()
        ->and($slots['16:00']['status'])->toBe(AvailabilityService::STATUS_AVAILABLE)
        ->and($slots['16:00']['price'])->toBe(150000);
});

it('loads field availability in constant queries without N+1 across all operational hours', function () {
    Carbon::setTestNow(Carbon::parse('2026-11-28 07:00:00', 'Asia/Jakarta'));

    $field = Field::factory()->create([
        'open_time' => '08:00:00',
        'close_time' => '23:00:00',
    ]);

    FieldPrice::factory()->for($field)->create([
        'day_type' => DayType::Weekend,
        'start_time' => '08:00:00',
        'end_time' => '23:00:00',
        'price' => 150000,
    ]);

    $field->load('prices');

    DB::flushQueryLog();
    DB::enableQueryLog();

    $slots = app(AvailabilityService::class)->getSlotsForDate($field, '2026-11-28');

    expect($slots)->toHaveCount(15)
        ->and(DB::getQueryLog())->toHaveCount(2);
});
