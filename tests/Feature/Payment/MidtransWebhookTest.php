<?php

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Models\Booking;
use App\Models\Payment;
use App\Notifications\PaymentConfirmed;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

afterEach(function () {
    Carbon::setTestNow();
});

function buildMidtransPayload(
    Payment $payment,
    string $transactionStatus,
    string $statusCode = '200',
    ?string $fraudStatus = null,
    string $paymentType = 'qris',
): array {
    $serverKey = 'SB-Mid-server-test-key';
    config()->set('midtrans.server_key', $serverKey);
    config()->set('midtrans.signature_key', $serverKey);

    $grossAmount = (string) $payment->gross_amount.'.00';
    $signature = hash('sha512', $payment->order_id.$statusCode.$grossAmount.$serverKey);

    return array_filter([
        'order_id' => $payment->order_id,
        'status_code' => $statusCode,
        'gross_amount' => $grossAmount,
        'transaction_status' => $transactionStatus,
        'fraud_status' => $fraudStatus,
        'payment_type' => $paymentType,
        'signature_key' => $signature,
    ], fn ($v) => $v !== null);
}

it('accepts valid Midtrans signature without CSRF token', function () {
    Notification::fake();

    $booking = Booking::factory()->pending()->create(['total_price' => 150000]);
    $payment = Payment::factory()->pending()->for($booking)->create(['gross_amount' => 150000]);

    $payload = buildMidtransPayload($payment, 'settlement');

    $this->withMiddleware([ValidateCsrfToken::class])
        ->post(route('midtrans.notification'), $payload)
        ->assertOk()
        ->assertJson(['status' => 'ok']);

    expect($payment->fresh()->status)->toBe(PaymentStatus::Settlement)
        ->and($booking->fresh()->status)->toBe(BookingStatus::Paid);
});

it('rejects Midtrans webhook with invalid, tampered, or missing server key signature (403)', function () {
    config()->set('midtrans.server_key', 'SB-Mid-server-test-key');

    $booking = Booking::factory()->pending()->create(['total_price' => 150000]);
    $payment = Payment::factory()->pending()->for($booking)->create(['gross_amount' => 150000]);

    // Tampered signature
    $this->postJson(route('midtrans.notification'), [
        'order_id' => $payment->order_id,
        'status_code' => '200',
        'gross_amount' => '150000.00',
        'transaction_status' => 'settlement',
        'signature_key' => 'tampered-signature',
    ])->assertForbidden();

    // Empty signature
    $this->postJson(route('midtrans.notification'), [
        'order_id' => $payment->order_id,
        'status_code' => '200',
        'gross_amount' => '150000.00',
        'transaction_status' => 'settlement',
    ])->assertForbidden();

    // Valid signature for 150000.00, but gross_amount tampered
    $validPayload = buildMidtransPayload($payment, 'settlement');
    $validPayload['gross_amount'] = '1000.00';
    $this->postJson(route('midtrans.notification'), $validPayload)->assertForbidden();

    // Empty server key configured
    $validPayload = buildMidtransPayload($payment, 'settlement');
    config()->set('midtrans.server_key', '');
    config()->set('midtrans.signature_key', '');
    $this->postJson(route('midtrans.notification'), $validPayload)->assertForbidden();

    expect($booking->fresh()->status)->toBe(BookingStatus::Pending)
        ->and($payment->fresh()->status)->toBe(PaymentStatus::Pending);
});

it('processes duplicate settlement notifications idempotently', function () {
    Notification::fake();

    $now = Carbon::parse('2026-11-25 12:00:00', 'Asia/Jakarta');
    Carbon::setTestNow($now);

    $booking = Booking::factory()->pending()->create([
        'total_price' => 180000,
        'expires_at' => $now->copy()->addMinutes(10),
    ]);
    $payment = Payment::factory()->pending()->for($booking)->create([
        'gross_amount' => 180000,
    ]);

    $settlementPayload = buildMidtransPayload($payment, 'settlement', '200', null, 'bank_transfer');

    $this->postJson(route('midtrans.notification'), $settlementPayload)->assertOk();

    $firstPaidAt = $payment->fresh()->paid_at;
    expect($booking->fresh()->status)->toBe(BookingStatus::Paid)
        ->and($booking->fresh()->expires_at)->toBeNull()
        ->and($payment->fresh()->status)->toBe(PaymentStatus::Settlement)
        ->and($payment->fresh()->payment_type)->toBe('bank_transfer')
        ->and($payment->fresh()->raw_response)->toMatchArray(['transaction_status' => 'settlement'])
        ->and($firstPaidAt)->not->toBeNull();

    // Advance clock and send duplicate webhook
    Carbon::setTestNow($now->copy()->addMinutes(3));
    $this->postJson(route('midtrans.notification'), $settlementPayload)->assertOk();

    expect($payment->fresh()->status)->toBe(PaymentStatus::Settlement)
        ->and($payment->fresh()->paid_at->eq($firstPaidAt))->toBeTrue();

    Notification::assertSentToTimes($booking->user, PaymentConfirmed::class, 1);
});

it('maps settlement, capture (accept/challenge/deny), pending, deny, cancel, and expire statuses properly', function () {
    Notification::fake();

    // capture + accept -> settlement / paid
    $booking1 = Booking::factory()->pending()->create(['total_price' => 100000]);
    $payment1 = Payment::factory()->pending()->for($booking1)->create(['gross_amount' => 100000]);
    $this->postJson(route('midtrans.notification'), buildMidtransPayload($payment1, 'capture', '200', 'accept', 'credit_card'))->assertOk();
    expect($booking1->fresh()->status)->toBe(BookingStatus::Paid)
        ->and($payment1->fresh()->status)->toBe(PaymentStatus::Settlement)
        ->and($payment1->fresh()->payment_type)->toBe('credit_card');

    // capture + challenge -> pending
    $bookingChallenge = Booking::factory()->pending()->create(['total_price' => 100000]);
    $paymentChallenge = Payment::factory()->pending()->for($bookingChallenge)->create(['gross_amount' => 100000]);
    $this->postJson(route('midtrans.notification'), buildMidtransPayload($paymentChallenge, 'capture', '201', 'challenge', 'credit_card'))->assertOk();
    expect($paymentChallenge->fresh()->status)->toBe(PaymentStatus::Pending)
        ->and($bookingChallenge->fresh()->status)->toBe(BookingStatus::Pending);

    // capture + deny -> failed
    $bookingCaptureDeny = Booking::factory()->pending()->create(['total_price' => 100000]);
    $paymentCaptureDeny = Payment::factory()->pending()->for($bookingCaptureDeny)->create(['gross_amount' => 100000]);
    $this->postJson(route('midtrans.notification'), buildMidtransPayload($paymentCaptureDeny, 'capture', '202', 'deny', 'credit_card'))->assertOk();
    expect($paymentCaptureDeny->fresh()->status)->toBe(PaymentStatus::Failed)
        ->and($bookingCaptureDeny->fresh()->status)->toBe(BookingStatus::Pending);

    // pending -> records payment_type & raw_response while staying pending
    $bookingPending = Booking::factory()->pending()->create(['total_price' => 100000]);
    $paymentPending = Payment::factory()->pending()->for($bookingPending)->create(['gross_amount' => 100000]);
    $this->postJson(route('midtrans.notification'), buildMidtransPayload($paymentPending, 'pending', '201', null, 'gopay'))->assertOk();
    expect($paymentPending->fresh()->status)->toBe(PaymentStatus::Pending)
        ->and($paymentPending->fresh()->payment_type)->toBe('gopay')
        ->and($paymentPending->fresh()->raw_response)->toMatchArray(['transaction_status' => 'pending'])
        ->and($bookingPending->fresh()->status)->toBe(BookingStatus::Pending);

    // deny -> failed (booking remains pending until expiry)
    $booking2 = Booking::factory()->pending()->create(['total_price' => 100000]);
    $payment2 = Payment::factory()->pending()->for($booking2)->create(['gross_amount' => 100000]);
    $this->postJson(route('midtrans.notification'), buildMidtransPayload($payment2, 'deny', '202'))->assertOk();
    expect($payment2->fresh()->status)->toBe(PaymentStatus::Failed)
        ->and($booking2->fresh()->status)->toBe(BookingStatus::Pending);

    // cancel -> failed (booking remains pending until expiry)
    $bookingCancel = Booking::factory()->pending()->create(['total_price' => 100000]);
    $paymentCancel = Payment::factory()->pending()->for($bookingCancel)->create(['gross_amount' => 100000]);
    $this->postJson(route('midtrans.notification'), buildMidtransPayload($paymentCancel, 'cancel', '202'))->assertOk();
    expect($paymentCancel->fresh()->status)->toBe(PaymentStatus::Failed)
        ->and($bookingCancel->fresh()->status)->toBe(BookingStatus::Pending);

    // expire -> expired
    $booking3 = Booking::factory()->pending()->create(['total_price' => 100000]);
    $payment3 = Payment::factory()->pending()->for($booking3)->create(['gross_amount' => 100000]);
    $this->postJson(route('midtrans.notification'), buildMidtransPayload($payment3, 'expire', '202'))->assertOk();
    expect($payment3->fresh()->status)->toBe(PaymentStatus::Expired)
        ->and($booking3->fresh()->status)->toBe(BookingStatus::Expired);
});

it('rejects backward status transitions from settlement, failed, and expired', function () {
    Notification::fake();

    // Settlement -> pending / expire / deny / cancel must be rejected
    $paidBooking = Booking::factory()->pending()->create(['total_price' => 120000]);
    $paidPayment = Payment::factory()->pending()->for($paidBooking)->create(['gross_amount' => 120000]);

    $this->postJson(route('midtrans.notification'), buildMidtransPayload($paidPayment, 'settlement'))->assertOk();
    foreach (['pending', 'expire', 'deny', 'cancel'] as $backwardStatus) {
        $this->postJson(route('midtrans.notification'), buildMidtransPayload($paidPayment, $backwardStatus, '202'))->assertOk();
        expect($paidPayment->fresh()->status)->toBe(PaymentStatus::Settlement)
            ->and($paidBooking->fresh()->status)->toBe(BookingStatus::Paid)
            ->and($paidPayment->fresh()->raw_response)->toMatchArray(['transaction_status' => 'settlement']);
    }

    // Failed -> pending / settlement / expire must be rejected
    $failedBooking = Booking::factory()->pending()->create(['total_price' => 120000]);
    $failedPayment = Payment::factory()->pending()->for($failedBooking)->create(['gross_amount' => 120000]);

    $this->postJson(route('midtrans.notification'), buildMidtransPayload($failedPayment, 'deny', '202'))->assertOk();
    foreach (['pending', 'settlement', 'expire'] as $invalidNext) {
        $this->postJson(route('midtrans.notification'), buildMidtransPayload($failedPayment, $invalidNext, '200'))->assertOk();
        expect($failedPayment->fresh()->status)->toBe(PaymentStatus::Failed)
            ->and($failedBooking->fresh()->status)->toBe(BookingStatus::Pending);
    }

    // Expired -> pending / deny must be rejected
    $expiredBooking = Booking::factory()->pending()->create(['total_price' => 120000]);
    $expiredPayment = Payment::factory()->pending()->for($expiredBooking)->create(['gross_amount' => 120000]);

    $this->postJson(route('midtrans.notification'), buildMidtransPayload($expiredPayment, 'expire', '202'))->assertOk();
    foreach (['pending', 'deny'] as $invalidNext) {
        $this->postJson(route('midtrans.notification'), buildMidtransPayload($expiredPayment, $invalidNext, '201'))->assertOk();
        expect($expiredPayment->fresh()->status)->toBe(PaymentStatus::Expired)
            ->and($expiredBooking->fresh()->status)->toBe(BookingStatus::Expired);
    }
});

it('flags late settlement for admin review and logs warning when booking is already expired', function () {
    Notification::fake();
    Log::spy();

    // Case 1: booking expired while payment record was still pending
    $booking = Booking::factory()->expired()->create(['total_price' => 150000]);
    $payment = Payment::factory()->pending()->for($booking)->create(['gross_amount' => 150000]);

    $this->postJson(route('midtrans.notification'), buildMidtransPayload($payment, 'settlement'))->assertOk();

    expect($payment->fresh()->status)->toBe(PaymentStatus::Settlement)
        ->and($booking->fresh()->status)->toBe(BookingStatus::Expired)
        ->and($booking->fresh()->needs_review)->toBeTrue();

    // Case 2: bookings:expire-pending already marked both booking and payment expired
    $now = Carbon::parse('2026-11-25 14:00:00', 'Asia/Jakarta');
    Carbon::setTestNow($now);

    $autoExpiredBooking = Booking::factory()->pending()->create([
        'total_price' => 200000,
        'expires_at' => $now->copy()->subMinute(),
    ]);
    $autoExpiredPayment = Payment::factory()->pending()->for($autoExpiredBooking)->create([
        'gross_amount' => 200000,
    ]);

    $this->artisan('bookings:expire-pending')->assertSuccessful();
    expect($autoExpiredBooking->fresh()->status)->toBe(BookingStatus::Expired)
        ->and($autoExpiredPayment->fresh()->status)->toBe(PaymentStatus::Expired);

    $latePayload = buildMidtransPayload($autoExpiredPayment, 'settlement');
    $this->postJson(route('midtrans.notification'), $latePayload)->assertOk();

    expect($autoExpiredPayment->fresh()->status)->toBe(PaymentStatus::Settlement)
        ->and($autoExpiredPayment->fresh()->paid_at)->not->toBeNull()
        ->and($autoExpiredBooking->fresh()->status)->toBe(BookingStatus::Expired)
        ->and($autoExpiredBooking->fresh()->needs_review)->toBeTrue();

    // Duplicate late settlement remains idempotent
    $this->postJson(route('midtrans.notification'), $latePayload)->assertOk();

    Notification::assertNotSentTo($booking->user, PaymentConfirmed::class);
    Notification::assertNotSentTo($autoExpiredBooking->user, PaymentConfirmed::class);
    Log::shouldHaveReceived('warning')
        ->withArgs(fn (string $message): bool => str_contains($message, 'Late settlement received'))
        ->twice();
});
