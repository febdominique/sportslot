<?php

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Models\Booking;
use App\Models\Payment;
use Illuminate\Support\Carbon;

afterEach(function () {
    Carbon::setTestNow();
});

it('expires only overdue pending bookings and leaves active pending and paid bookings untouched', function () {
    $now = Carbon::parse('2026-11-25 14:00:00', 'Asia/Jakarta');
    Carbon::setTestNow($now);

    $overdue = Booking::factory()->pending()->create(['expires_at' => $now->copy()->subMinute()]);
    $overduePayment = Payment::factory()->pending()->for($overdue)->create();

    $stillActive = Booking::factory()->pending()->create(['expires_at' => $now->copy()->addMinutes(5)]);
    $activePayment = Payment::factory()->pending()->for($stillActive)->create();

    $paid = Booking::factory()->paid()->create();

    $this->artisan('bookings:expire-pending')->assertSuccessful();

    expect($overdue->fresh()->status)->toBe(BookingStatus::Expired)
        ->and($overduePayment->fresh()->status)->toBe(PaymentStatus::Expired)
        ->and($stillActive->fresh()->status)->toBe(BookingStatus::Pending)
        ->and($activePayment->fresh()->status)->toBe(PaymentStatus::Pending)
        ->and($paid->fresh()->status)->toBe(BookingStatus::Paid);

    // Running twice is idempotent
    $this->artisan('bookings:expire-pending')->assertSuccessful();
    expect($overdue->fresh()->status)->toBe(BookingStatus::Expired);
});
