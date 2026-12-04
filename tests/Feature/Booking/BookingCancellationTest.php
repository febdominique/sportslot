<?php

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Carbon;

afterEach(function () {
    Carbon::setTestNow();
});

it('allows customer to cancel own pending booking anytime and marks pending payment failed', function () {
    $now = Carbon::parse('2026-11-25 10:00:00', 'Asia/Jakarta');
    Carbon::setTestNow($now);

    $customer = User::factory()->customer()->create();
    $booking = Booking::factory()->pending()->for($customer)->create([
        'booking_date' => '2026-11-25',
        'start_time' => '12:00:00',
        'end_time' => '13:00:00',
    ]);
    $payment = Payment::factory()->pending()->for($booking)->create();

    $this->actingAs($customer)
        ->post(route('bookings.cancel', $booking))
        ->assertRedirect(route('bookings.show', $booking))
        ->assertSessionHas('success');

    expect($booking->fresh()->status)->toBe(BookingStatus::Cancelled)
        ->and($booking->fresh()->cancelled_at)->not->toBeNull()
        ->and($booking->fresh()->needs_review)->toBeFalse()
        ->and($payment->fresh()->status)->toBe(PaymentStatus::Failed);
});

it('allows customer to cancel paid booking more than 24 hours before start and denies within 24 hours', function () {
    $now = Carbon::parse('2026-11-25 10:00:00', 'Asia/Jakarta');
    Carbon::setTestNow($now);

    $customer = User::factory()->customer()->create();

    $allowedPaid = Booking::factory()->paid()->for($customer)->create([
        'booking_date' => '2026-11-26',
        'start_time' => '11:00:00',
        'end_time' => '12:00:00',
    ]);
    Payment::factory()->settlement()->for($allowedPaid)->create();

    $tooLatePaid = Booking::factory()->paid()->for($customer)->create([
        'booking_date' => '2026-11-26',
        'start_time' => '09:00:00',
        'end_time' => '10:00:00',
    ]);
    Payment::factory()->settlement()->for($tooLatePaid)->create();

    $this->actingAs($customer)
        ->post(route('bookings.cancel', $allowedPaid))
        ->assertRedirect(route('bookings.show', $allowedPaid));

    $this->actingAs($customer)
        ->post(route('bookings.cancel', $tooLatePaid))
        ->assertForbidden();

    expect($allowedPaid->fresh()->status)->toBe(BookingStatus::Cancelled)
        ->and($allowedPaid->fresh()->needs_review)->toBeTrue()
        ->and($tooLatePaid->fresh()->status)->toBe(BookingStatus::Paid)
        ->and($tooLatePaid->fresh()->needs_review)->toBeFalse();
});

it('forbids another customer from cancelling someone else booking', function () {
    $owner = User::factory()->customer()->create();
    $other = User::factory()->customer()->create();
    $booking = Booking::factory()->pending()->for($owner)->create();

    $this->actingAs($other)
        ->post(route('bookings.cancel', $booking))
        ->assertForbidden();

    expect($booking->fresh()->status)->toBe(BookingStatus::Pending);
});
