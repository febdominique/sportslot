<?php

use App\Enums\BookingStatus;
use App\Enums\DayType;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Models\BlockedSlot;
use App\Models\Booking;
use App\Models\Field;
use App\Models\FieldPrice;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Database\QueryException;

it('links User, Field, FieldPrice, Booking, Payment, and BlockedSlot relationships correctly', function () {
    $admin = User::factory()->admin()->create();
    $customer = User::factory()->customer()->create();
    $field = Field::factory()->futsal()->create();

    $price = FieldPrice::factory()->weekday()->for($field)->create([
        'start_time' => '08:00:00',
        'end_time' => '17:00:00',
        'price' => 120000,
    ]);

    $booking = Booking::factory()->paid()->for($customer)->for($field)->create();
    $olderPayment = Payment::factory()->expired()->for($booking)->create([
        'created_at' => now()->subMinutes(10),
    ]);
    $latestPayment = Payment::factory()->settlement()->for($booking)->create([
        'created_at' => now(),
    ]);

    $blockedSlot = BlockedSlot::factory()->for($field)->create([
        'created_by' => $admin->id,
    ]);

    expect($admin->role)->toBe(UserRole::Admin)
        ->and($admin->isAdmin())->toBeTrue()
        ->and($customer->bookings)->toHaveCount(1)
        ->and($admin->blockedSlots)->toHaveCount(1)
        ->and($field->prices->pluck('id'))->toContain($price->id)
        ->and($field->bookings->pluck('id'))->toContain($booking->id)
        ->and($field->blockedSlots->pluck('id'))->toContain($blockedSlot->id)
        ->and($price->field->is($field))->toBeTrue()
        ->and($price->day_type)->toBe(DayType::Weekday)
        ->and($booking->user->is($customer))->toBeTrue()
        ->and($booking->field->is($field))->toBeTrue()
        ->and($booking->status)->toBe(BookingStatus::Paid)
        ->and($booking->payments)->toHaveCount(2)
        ->and($booking->latestPayment->id)->toBe($latestPayment->id)
        ->and($latestPayment->booking->is($booking))->toBeTrue()
        ->and($latestPayment->status)->toBe(PaymentStatus::Settlement)
        ->and($olderPayment->status)->toBe(PaymentStatus::Expired)
        ->and($blockedSlot->field->is($field))->toBeTrue()
        ->and($blockedSlot->creator->is($admin))->toBeTrue();
});

it('filters only active fields via Field::active() scope', function () {
    $activeField = Field::factory()->create(['is_active' => true]);
    Field::factory()->inactive()->create();

    $activeIds = Field::query()->active()->pluck('id')->all();

    expect($activeIds)->toBe([$activeField->id]);
});

it('enforces unique booking_code and unique order_id at database level', function () {
    $first = Booking::factory()->create(['booking_code' => 'SS-UNIQUE-001']);

    expect(fn () => Booking::factory()->create(['booking_code' => 'SS-UNIQUE-001']))
        ->toThrow(QueryException::class);

    Payment::factory()->for($first)->create(['order_id' => 'PAY-UNIQUE-001']);

    expect(fn () => Payment::factory()->for($first)->create(['order_id' => 'PAY-UNIQUE-001']))
        ->toThrow(QueryException::class);
});
