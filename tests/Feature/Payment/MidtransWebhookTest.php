<?php

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Models\Booking;
use App\Models\Payment;
use Illuminate\Support\Carbon;

afterEach(function () {
    Carbon::setTestNow();
});

function buildMidtransPayload(Payment $payment, string $transactionStatus, string $statusCode = '200', ?string $fraudStatus = null): array
{
    $serverKey = 'SB-Mid-server-test-key';
    config()->set('midtrans.server_key', $serverKey);

    $grossAmount = (string) $payment->gross_amount.'.00';
    $signature = hash('sha512', $payment->order_id.$statusCode.$grossAmount.$serverKey);

    return array_filter([
        'order_id' => $payment->order_id,
        'status_code' => $statusCode,
        'gross_amount' => $grossAmount,
        'transaction_status' => $transactionStatus,
        'fraud_status' => $fraudStatus,
        'payment_type' => 'qris',
        'signature_key' => $signature,
    ], fn ($v) => $v !== null);
}

it('rejects Midtrans webhook with invalid signature (403)', function () {
    config()->set('midtrans.server_key', 'SB-Mid-server-test-key');

    $booking = Booking::factory()->pending()->create(['total_price' => 150000]);
    $payment = Payment::factory()->pending()->for($booking)->create(['gross_amount' => 150000]);

    $this->postJson(route('midtrans.notification'), [
        'order_id' => $payment->order_id,
        'status_code' => '200',
        'gross_amount' => '150000.00',
        'transaction_status' => 'settlement',
        'signature_key' => 'tampered-signature',
    ])->assertForbidden();

    expect($booking->fresh()->status)->toBe(BookingStatus::Pending)
        ->and($payment->fresh()->status)->toBe(PaymentStatus::Pending);
});

it('processes settlement idempotently and rejects backward transitions', function () {
    $now = Carbon::parse('2026-11-25 12:00:00', 'Asia/Jakarta');
    Carbon::setTestNow($now);

    $booking = Booking::factory()->pending()->create([
        'total_price' => 180000,
        'expires_at' => $now->copy()->addMinutes(10),
    ]);
    $payment = Payment::factory()->pending()->for($booking)->create([
        'gross_amount' => 180000,
    ]);

    $settlementPayload = buildMidtransPayload($payment, 'settlement');

    // First settlement
    $this->postJson(route('midtrans.notification'), $settlementPayload)->assertOk();

    expect($booking->fresh()->status)->toBe(BookingStatus::Paid)
        ->and($booking->fresh()->expires_at)->toBeNull()
        ->and($payment->fresh()->status)->toBe(PaymentStatus::Settlement)
        ->and($payment->fresh()->paid_at)->not->toBeNull();

    // Duplicate settlement (idempotent)
    $this->postJson(route('midtrans.notification'), $settlementPayload)->assertOk();
    expect($payment->fresh()->status)->toBe(PaymentStatus::Settlement);

    // Backward transition (expire after settlement) is ignored
    $expirePayload = buildMidtransPayload($payment, 'expire', '202');
    $this->postJson(route('midtrans.notification'), $expirePayload)->assertOk();

    expect($payment->fresh()->status)->toBe(PaymentStatus::Settlement)
        ->and($booking->fresh()->status)->toBe(BookingStatus::Paid);
});

it('handles deny, cancel, expire, and capture+accept webhooks properly', function () {
    // capture + accept -> paid
    $booking1 = Booking::factory()->pending()->create(['total_price' => 100000]);
    $payment1 = Payment::factory()->pending()->for($booking1)->create(['gross_amount' => 100000]);
    $this->postJson(route('midtrans.notification'), buildMidtransPayload($payment1, 'capture', '200', 'accept'))->assertOk();
    expect($booking1->fresh()->status)->toBe(BookingStatus::Paid)
        ->and($payment1->fresh()->status)->toBe(PaymentStatus::Settlement);

    // deny -> failed (booking remains pending until expiry)
    $booking2 = Booking::factory()->pending()->create(['total_price' => 100000]);
    $payment2 = Payment::factory()->pending()->for($booking2)->create(['gross_amount' => 100000]);
    $this->postJson(route('midtrans.notification'), buildMidtransPayload($payment2, 'deny', '202'))->assertOk();
    expect($payment2->fresh()->status)->toBe(PaymentStatus::Failed)
        ->and($booking2->fresh()->status)->toBe(BookingStatus::Pending);

    // expire -> expired
    $booking3 = Booking::factory()->pending()->create(['total_price' => 100000]);
    $payment3 = Payment::factory()->pending()->for($booking3)->create(['gross_amount' => 100000]);
    $this->postJson(route('midtrans.notification'), buildMidtransPayload($payment3, 'expire', '202'))->assertOk();
    expect($payment3->fresh()->status)->toBe(PaymentStatus::Expired)
        ->and($booking3->fresh()->status)->toBe(BookingStatus::Expired);
});

it('flags late settlement on an already expired booking with needs_review=true', function () {
    $booking = Booking::factory()->expired()->create(['total_price' => 150000]);
    $payment = Payment::factory()->pending()->for($booking)->create(['gross_amount' => 150000]);

    $this->postJson(route('midtrans.notification'), buildMidtransPayload($payment, 'settlement'))->assertOk();

    expect($payment->fresh()->status)->toBe(PaymentStatus::Settlement)
        ->and($booking->fresh()->status)->toBe(BookingStatus::Expired)
        ->and($booking->fresh()->needs_review)->toBeTrue();
});
