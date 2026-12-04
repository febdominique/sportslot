<?php

use App\Enums\DayType;
use App\Models\Field;
use App\Models\FieldPrice;
use App\Services\PricingService;
use Illuminate\Support\Facades\DB;

it('calculates weekday and weekend slot prices in integer rupiah', function () {
    $field = Field::factory()->create();

    FieldPrice::factory()->for($field)->create([
        'day_type' => DayType::Weekday,
        'start_time' => '08:00:00',
        'end_time' => '17:00:00',
        'price' => 120000,
    ]);
    FieldPrice::factory()->for($field)->create([
        'day_type' => DayType::Weekend,
        'start_time' => '08:00:00',
        'end_time' => '17:00:00',
        'price' => 150000,
    ]);

    $service = app(PricingService::class);

    // 2026-11-25 is Wednesday (weekday), 2026-11-28 is Saturday (weekend)
    $weekdayPrice = $service->getSlotPrice($field, '2026-11-25', '09:00');
    $weekendPrice = $service->getSlotPrice($field, '2026-11-28', '09:00');

    expect($weekdayPrice)->toBeInt()->toBe(120000)
        ->and($weekendPrice)->toBeInt()->toBe(150000);
});

it('calculates total across regular and prime time slots accurately in integer rupiah', function () {
    $field = Field::factory()->create();

    FieldPrice::factory()->for($field)->create([
        'day_type' => DayType::Weekday,
        'start_time' => '08:00:00',
        'end_time' => '17:00:00',
        'price' => 120000,
    ]);
    FieldPrice::factory()->for($field)->create([
        'day_type' => DayType::Weekday,
        'start_time' => '17:00:00',
        'end_time' => '22:00:00',
        'price' => 180000,
    ]);
    FieldPrice::factory()->for($field)->create([
        'day_type' => DayType::Weekend,
        'start_time' => '17:00:00',
        'end_time' => '22:00:00',
        'price' => 220000,
    ]);

    $service = app(PricingService::class);

    // 16:00-17:00 (120k) + 17:00-18:00 (180k) + 18:00-19:00 (180k) = 480.000
    $weekdayCrossPrime = $service->calculateTotal($field, '2026-11-25', '16:00', '19:00');
    // Saturday 17:00-19:00 (2 x 220k) = 440.000
    $weekendPrime = $service->calculateTotal($field, '2026-11-28', '17:00', '19:00');

    expect($weekdayCrossPrime)->toBeInt()->toBe(480000)
        ->and($weekendPrime)->toBeInt()->toBe(440000);
});

it('avoids N+1 queries when calculating multi-slot total', function () {
    $field = Field::factory()->create();

    FieldPrice::factory()->for($field)->create([
        'day_type' => DayType::Weekday,
        'start_time' => '08:00:00',
        'end_time' => '23:00:00',
        'price' => 100000,
    ]);

    $field->load('prices');

    DB::flushQueryLog();
    DB::enableQueryLog();

    $total = app(PricingService::class)->calculateTotal($field, '2026-11-25', '08:00', '11:00');

    expect($total)->toBe(300000)
        ->and(DB::getQueryLog())->toHaveCount(0);
});

it('rejects non-hourly or unconfigured price ranges', function () {
    $field = Field::factory()->create();
    $service = app(PricingService::class);

    expect(fn () => $service->calculateTotal($field, '2026-11-25', '08:30', '09:30'))
        ->toThrow(InvalidArgumentException::class)
        ->and(fn () => $service->calculateTotal($field, '2026-11-25', '08:00', '09:00'))
        ->toThrow(InvalidArgumentException::class);
});
