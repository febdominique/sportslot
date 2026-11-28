<?php

use App\Enums\PaymentStatus;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

afterEach(function () {
    Carbon::setTestNow();
});

it('creates and stores a snap token via Midtrans API and reuses pending token', function () {
    config()->set('midtrans.server_key', 'SB-Mid-server-test-key');
    config()->set('midtrans.snap_url', 'https://app.sandbox.midtrans.com/snap/v1/transactions');

    Http::fake([
        'https://app.sandbox.midtrans.com/snap/v1/transactions' => Http::response([
            'token' => 'snap-token-12345',
            'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v2/vtweb/snap-token-12345',
        ], 201),
    ]);

    $customer = User::factory()->customer()->create();
    $booking = Booking::factory()->pending()->for($customer)->create([
        'total_price' => 240000,
        'expires_at' => now()->addMinutes(12),
    ]);

    $this->actingAs($customer)
        ->postJson(route('bookings.pay', $booking))
        ->assertOk()
        ->assertJson([
            'snap_token' => 'snap-token-12345',
        ]);

    expect(Payment::query()->where('booking_id', $booking->id)->count())->toBe(1);

    $payment = Payment::query()->first();
    expect($payment->status)->toBe(PaymentStatus::Pending)
        ->and($payment->gross_amount)->toBe(240000);

    // Second request reuses existing pending snap_token without calling Midtrans again
    $this->actingAs($customer)
        ->postJson(route('bookings.pay', $booking))
        ->assertOk()
        ->assertJson([
            'snap_token' => 'snap-token-12345',
            'order_id' => $payment->order_id,
        ]);

    Http::assertSentCount(1);
});

it('forbids paying another user booking or expired pending booking', function () {
    $owner = User::factory()->customer()->create();
    $other = User::factory()->customer()->create();

    $activeBooking = Booking::factory()->pending()->for($owner)->create([
        'expires_at' => now()->addMinutes(10),
    ]);
    $expiredBooking = Booking::factory()->pending()->for($owner)->create([
        'expires_at' => now()->subMinute(),
    ]);

    $this->actingAs($other)
        ->postJson(route('bookings.pay', $activeBooking))
        ->assertForbidden();

    $this->actingAs($owner)
        ->postJson(route('bookings.pay', $expiredBooking))
        ->assertForbidden();
});
