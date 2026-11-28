<?php

use App\Models\Booking;
use App\Models\User;
use Carbon\Carbon;

afterEach(function () {
    Carbon::setTestNow();
});

test('BookingPolicy view allows owner and admin but denies other customer', function () {
    $owner = User::factory()->customer()->create();
    $other = User::factory()->customer()->create();
    $admin = User::factory()->admin()->create();
    $booking = Booking::factory()->for($owner)->create();

    expect($owner->can('view', $booking))->toBeTrue()
        ->and($admin->can('view', $booking))->toBeTrue()
        ->and($other->can('view', $booking))->toBeFalse();
});

test('BookingPolicy pay allows only owner of unexpired pending booking', function () {
    $owner = User::factory()->customer()->create();
    $other = User::factory()->customer()->create();
    $admin = User::factory()->admin()->create();

    $pendingActive = Booking::factory()->for($owner)->pending()->create([
        'expires_at' => now()->addMinutes(10),
    ]);
    $pendingExpired = Booking::factory()->for($owner)->pending()->create([
        'expires_at' => now()->subMinute(),
    ]);
    $paid = Booking::factory()->for($owner)->paid()->create();

    expect($owner->can('pay', $pendingActive))->toBeTrue()
        ->and($other->can('pay', $pendingActive))->toBeFalse()
        ->and($admin->can('pay', $pendingActive))->toBeFalse()
        ->and($owner->can('pay', $pendingExpired))->toBeFalse()
        ->and($owner->can('pay', $paid))->toBeFalse();
});

test('BookingPolicy cancel enforces pending anytime and paid max H-24 hours for customer', function () {
    Carbon::setTestNow(Carbon::parse('2026-12-01 10:00:00', 'Asia/Jakarta'));

    $owner = User::factory()->customer()->create();
    $other = User::factory()->customer()->create();
    $admin = User::factory()->admin()->create();

    $pending = Booking::factory()->for($owner)->pending()->create();
    $paidMoreThan24h = Booking::factory()->for($owner)->paid()->create([
        'booking_date' => '2026-12-02',
        'start_time' => '10:00:00',
        'end_time' => '11:00:00',
    ]);
    $paidLessThan24h = Booking::factory()->for($owner)->paid()->create([
        'booking_date' => '2026-12-02',
        'start_time' => '09:00:00',
        'end_time' => '10:00:00',
    ]);
    $cancelled = Booking::factory()->for($owner)->cancelled()->create();

    expect($owner->can('cancel', $pending))->toBeTrue()
        ->and($owner->can('cancel', $paidMoreThan24h))->toBeTrue()
        ->and($owner->can('cancel', $paidLessThan24h))->toBeFalse()
        ->and($owner->can('cancel', $cancelled))->toBeFalse()
        ->and($other->can('cancel', $pending))->toBeFalse()
        ->and($other->can('cancel', $paidMoreThan24h))->toBeFalse()
        ->and($admin->can('cancel', $paidLessThan24h))->toBeTrue()
        ->and($admin->can('cancel', $cancelled))->toBeFalse();
});

test('BookingPolicy invoice allows only paid bookings for owner or admin', function () {
    $owner = User::factory()->customer()->create();
    $other = User::factory()->customer()->create();
    $admin = User::factory()->admin()->create();

    $paid = Booking::factory()->for($owner)->paid()->create();
    $pending = Booking::factory()->for($owner)->pending()->create();
    $completed = Booking::factory()->for($owner)->completed()->create();

    expect($owner->can('invoice', $paid))->toBeTrue()
        ->and($admin->can('invoice', $paid))->toBeTrue()
        ->and($other->can('invoice', $paid))->toBeFalse()
        ->and($owner->can('invoice', $pending))->toBeFalse()
        ->and($owner->can('invoice', $completed))->toBeFalse();
});
