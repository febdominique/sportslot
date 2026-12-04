<?php

use App\Models\Booking;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\BookingExpired;
use App\Notifications\PaymentConfirmed;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;

afterEach(function () {
    Carbon::setTestNow();
});

it('sends PaymentConfirmed notification once on settlement and ignores duplicate webhooks', function () {
    Notification::fake();
    config()->set('midtrans.server_key', 'SB-Mid-server-test-key');
    config()->set('midtrans.signature_key', null);

    $customer = User::factory()->customer()->create();
    $booking = Booking::factory()->pending()->for($customer)->create(['total_price' => 150000]);
    $payment = Payment::factory()->pending()->for($booking)->create(['gross_amount' => 150000]);

    $grossAmount = '150000.00';
    $signature = hash('sha512', $payment->order_id.'200'.$grossAmount.'SB-Mid-server-test-key');

    $payload = [
        'order_id' => $payment->order_id,
        'status_code' => '200',
        'gross_amount' => $grossAmount,
        'transaction_status' => 'settlement',
        'payment_type' => 'qris',
        'signature_key' => $signature,
    ];

    $this->postJson(route('midtrans.notification'), $payload)->assertOk();
    $this->postJson(route('midtrans.notification'), $payload)->assertOk();

    Notification::assertSentToTimes($customer, PaymentConfirmed::class, 1);
});

it('sends BookingExpired notification once when pending booking expires', function () {
    Notification::fake();

    $now = Carbon::parse('2026-11-25 14:00:00', 'Asia/Jakarta');
    Carbon::setTestNow($now);

    $customer = User::factory()->customer()->create();
    Booking::factory()->pending()->for($customer)->create(['expires_at' => $now->copy()->subMinute()]);

    $this->artisan('bookings:expire-pending')->assertSuccessful();
    $this->artisan('bookings:expire-pending')->assertSuccessful();

    Notification::assertSentToTimes($customer, BookingExpired::class, 1);
});
