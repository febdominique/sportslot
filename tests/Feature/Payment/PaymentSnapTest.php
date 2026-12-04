<?php

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\User;
use App\Services\PaymentService;
use Illuminate\Support\Carbon;

afterEach(function () {
    Carbon::setTestNow();
});

it('creates and stores a snap token via Midtrans SDK and reuses pending token', function () {
    config()->set('midtrans.server_key', 'SB-Mid-server-test-key');

    $customer = User::factory()->customer()->create([
        'name' => 'Budi Santoso',
        'email' => 'budi@example.com',
    ]);
    $booking = Booking::factory()->pending()->for($customer)->create([
        'total_price' => 240000,
        'expires_at' => now()->addMinutes(12),
    ]);

    $this->partialMock(PaymentService::class, function ($mock) use ($booking, $customer): void {
        $mock->shouldAllowMockingProtectedMethods()
            ->shouldReceive('requestSnapTransaction')
            ->once()
            ->withArgs(function (array $payload) use ($booking, $customer): bool {
                return str_starts_with($payload['transaction_details']['order_id'], 'PAY-'.$booking->booking_code.'-')
                    && $payload['transaction_details']['gross_amount'] === 240000
                    && $payload['customer_details']['first_name'] === $customer->name
                    && $payload['customer_details']['email'] === $customer->email
                    && $payload['callbacks']['finish'] === route('payments.finish')
                    && $payload['callbacks']['unfinish'] === route('payments.unfinish')
                    && $payload['callbacks']['error'] === route('payments.error');
            })
            ->andReturn([
                'token' => 'snap-token-12345',
                'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v2/vtweb/snap-token-12345',
            ]);
    });

    $this->actingAs($customer)
        ->postJson(route('bookings.pay', $booking))
        ->assertOk()
        ->assertJson([
            'snap_token' => 'snap-token-12345',
        ]);

    expect(Payment::query()->where('booking_id', $booking->id)->count())->toBe(1);

    $payment = Payment::query()->first();
    expect($payment->status)->toBe(PaymentStatus::Pending)
        ->and($payment->gross_amount)->toBe(240000)
        ->and($payment->snap_token)->toBe('snap-token-12345')
        ->and($payment->raw_response)->toMatchArray(['token' => 'snap-token-12345']);

    // Second request reuses existing pending snap_token without calling Midtrans again
    $this->actingAs($customer)
        ->postJson(route('bookings.pay', $booking))
        ->assertOk()
        ->assertJson([
            'snap_token' => 'snap-token-12345',
            'order_id' => $payment->order_id,
        ]);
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

    $this->actingAs($other)
        ->get(route('bookings.pay.show', $activeBooking))
        ->assertForbidden();

    $this->actingAs($owner)
        ->get(route('bookings.pay.show', $expiredBooking))
        ->assertForbidden();
});

it('renders dedicated Snap.js payment page for booking owner', function () {
    config()->set('midtrans.client_key', 'SB-Mid-client-test-key');
    config()->set('midtrans.snap_js_url', 'https://app.sandbox.midtrans.com/snap/snap.js');

    $customer = User::factory()->customer()->create();
    $booking = Booking::factory()->pending()->for($customer)->create([
        'total_price' => 150000,
        'expires_at' => now()->addMinutes(10),
    ]);
    $payment = Payment::factory()->pending()->for($booking)->create([
        'gross_amount' => 150000,
        'snap_token' => 'snap-existing-token',
    ]);

    $this->actingAs($customer)
        ->get(route('bookings.pay.show', $booking))
        ->assertOk()
        ->assertSee('https://app.sandbox.midtrans.com/snap/snap.js', false)
        ->assertSee('SB-Mid-client-test-key', false)
        ->assertSee('snap-existing-token', false)
        ->assertSee($payment->order_id);
});

it('renders payment result pages safely without mutating status or leaking other users orders', function () {
    $owner = User::factory()->customer()->create();
    $other = User::factory()->customer()->create();

    $booking = Booking::factory()->pending()->for($owner)->create([
        'total_price' => 175000,
    ]);
    $payment = Payment::factory()->pending()->for($booking)->create([
        'gross_amount' => 175000,
    ]);

    // Finish redirect with tampered query params must NOT mark booking/payment as paid
    $this->actingAs($owner)
        ->get(route('payments.finish', [
            'order_id' => $payment->order_id,
            'transaction_status' => 'settlement',
            'status_code' => '200',
        ]))
        ->assertOk()
        ->assertSee($booking->booking_code)
        ->assertSee($payment->order_id);

    expect($booking->fresh()->status)->toBe(BookingStatus::Pending)
        ->and($payment->fresh()->status)->toBe(PaymentStatus::Pending);

    $this->actingAs($owner)
        ->get(route('payments.unfinish', ['order_id' => $payment->order_id]))
        ->assertOk()
        ->assertSee('Pembayaran Belum Selesai');

    $this->actingAs($owner)
        ->get(route('payments.error', ['order_id' => $payment->order_id]))
        ->assertOk()
        ->assertSee('Pembayaran Gagal');

    // Another user cannot view owner's order details via query string
    $this->actingAs($other)
        ->get(route('payments.finish', ['order_id' => $payment->order_id]))
        ->assertOk()
        ->assertDontSee($booking->booking_code)
        ->assertDontSee($payment->order_id);
});
