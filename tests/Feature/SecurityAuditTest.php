<?php

use App\Enums\BookingStatus;
use App\Enums\DayType;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Models\BlockedSlot;
use App\Models\Booking;
use App\Models\BookingSlot;
use App\Models\Field;
use App\Models\FieldPrice;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\PaymentConfirmed;
use App\Services\BookingService;
use App\Services\DashboardService;
use App\Services\PaymentService;
use Database\Seeders\DemoSeeder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

afterEach(function () {
    Carbon::setTestNow();
});

test('role attribute cannot be mass assigned via User::create, registration, or profile update', function () {
    $directUser = User::create([
        'name' => 'Mass Assign User',
        'email' => 'mass-assign@example.com',
        'password' => 'password123',
        'role' => UserRole::Admin->value,
    ]);

    expect($directUser->fresh()->role)->toBe(UserRole::Customer);

    $this->post('/register', [
        'name' => 'Reg User',
        'email' => 'reg-role@example.com',
        'password' => 'password123',
        'password_confirmation' => 'password123',
        'role' => UserRole::Admin->value,
    ])->assertRedirect(route('fields.index', absolute: false));

    $registered = User::query()->where('email', 'reg-role@example.com')->firstOrFail();
    expect($registered->role)->toBe(UserRole::Customer);

    $this->actingAs($registered)
        ->patch('/profile', [
            'name' => 'Updated Name',
            'email' => 'reg-role@example.com',
            'role' => UserRole::Admin->value,
        ])
        ->assertRedirect('/profile');

    expect($registered->fresh()->role)->toBe(UserRole::Customer);
});

test('authorization enforces guest redirect and denies customer on admin or other users resources', function () {
    $owner = User::factory()->customer()->create();
    $other = User::factory()->customer()->create();
    $field = Field::factory()->create();
    $booking = Booking::factory()->paid()->for($owner)->for($field)->create();
    $pendingBooking = Booking::factory()->pending()->for($owner)->for($field)->create([
        'expires_at' => now()->addMinutes(10),
    ]);

    // Guest redirects on protected routes
    $this->get(route('bookings.pay.show', $pendingBooking))->assertRedirect(route('login', absolute: false));
    $this->get(route('bookings.invoice', $booking))->assertRedirect(route('login', absolute: false));
    $this->get(route('payments.finish'))->assertRedirect(route('login', absolute: false));
    $this->get(route('profile.edit'))->assertRedirect(route('login', absolute: false));

    // Customer denied on admin endpoints
    $this->actingAs($other)->get(route('admin.dashboard'))->assertForbidden();
    $this->actingAs($other)->get(route('admin.bookings.index'))->assertForbidden();
    $this->actingAs($other)->get(route('admin.bookings.show', $booking))->assertForbidden();
    $this->actingAs($other)->patch(route('admin.bookings.status', $booking), ['status' => 'cancelled'])->assertForbidden();
    $this->actingAs($other)->patch(route('admin.bookings.resolve-review', $booking))->assertForbidden();
    $this->actingAs($other)->post(route('admin.bookings.walk-in'), [])->assertForbidden();
    $this->actingAs($other)->get(route('admin.fields.index'))->assertForbidden();
    $this->actingAs($other)->get(route('admin.blocked-slots.index'))->assertForbidden();

    // Customer denied on another customer's booking actions
    $this->actingAs($other)->get(route('bookings.invoice', $booking))->assertForbidden();
    $this->actingAs($other)->post(route('bookings.cancel', $pendingBooking))->assertForbidden();
    $this->actingAs($other)->get(route('bookings.pay.show', $pendingBooking))->assertForbidden();
    $this->actingAs($other)->postJson(route('bookings.pay', $pendingBooking))->assertForbidden();
});

test('CSRF protection rejects POST booking without CSRF token when middleware is active', function () {
    $customer = User::factory()->customer()->create();
    $field = Field::factory()->create();

    $originalEnv = $this->app['env'];
    $this->app['env'] = 'local';

    try {
        $this->actingAs($customer)
            ->post(route('bookings.store'), [
                'field_id' => $field->id,
                'booking_date' => now()->addDay()->toDateString(),
                'start_time' => '10:00',
                'end_time' => '11:00',
            ])
            ->assertStatus(419);
    } finally {
        $this->app['env'] = $originalEnv;
    }
});

test('login, registration, checkout pay, and webhook endpoints enforce 429 rate limits', function () {
    $customer = User::factory()->customer()->create(['email' => 'ratelimit@example.com']);
    $booking = Booking::factory()->pending()->for($customer)->create([
        'expires_at' => now()->addMinutes(10),
    ]);

    // Login: 10 attempts/min per email+IP
    for ($i = 0; $i < 10; $i++) {
        $this->post('/login', [
            'email' => 'ratelimit@example.com',
            'password' => 'wrong-password',
        ])->assertSessionHasErrors('email');
    }
    $this->post('/login', [
        'email' => 'ratelimit@example.com',
        'password' => 'wrong-password',
    ])->assertTooManyRequests();

    // Register: 10 attempts/min
    for ($i = 0; $i < 10; $i++) {
        $this->post('/register', [
            'name' => 'Bad User',
            'email' => 'not-an-email',
            'password' => '123',
        ])->assertSessionHasErrors();
    }
    $this->post('/register', [
        'name' => 'Bad User',
        'email' => 'not-an-email',
        'password' => '123',
    ])->assertTooManyRequests();

    // Checkout pay page (GET /bookings/{booking}/pay): 20/min
    Payment::factory()->pending()->for($booking)->create(['snap_token' => 'snap-reuse-token']);
    for ($i = 0; $i < 20; $i++) {
        $this->actingAs($customer)->get(route('bookings.pay.show', $booking))->assertOk();
    }
    $this->actingAs($customer)->get(route('bookings.pay.show', $booking))->assertTooManyRequests();

    // Midtrans webhook: 60/min per IP
    for ($i = 0; $i < 60; $i++) {
        $this->postJson(route('midtrans.notification'), ['order_id' => 'missing'])->assertForbidden();
    }
    $this->postJson(route('midtrans.notification'), ['order_id' => 'missing'])->assertTooManyRequests();
});

test('Midtrans gateway and unexpected exceptions return safe messages without leaking internal details', function () {
    Log::spy();

    $customer = User::factory()->customer()->create();
    $booking = Booking::factory()->pending()->for($customer)->create([
        'expires_at' => now()->addMinutes(10),
    ]);

    $this->partialMock(PaymentService::class, function ($mock): void {
        $mock->shouldAllowMockingProtectedMethods()
            ->shouldReceive('requestSnapTransaction')
            ->once()
            ->andThrow(new RuntimeException('cURL timeout to Midtrans internal endpoint'));
    });

    $this->actingAs($customer)
        ->postJson(route('bookings.pay', $booking))
        ->assertStatus(502)
        ->assertJson([
            'message' => 'Gagal membuat sesi pembayaran Midtrans. Silakan coba lagi.',
        ]);

    // Unexpected Error/Exception in service should not leak raw internal error message
    $this->mock(PaymentService::class, function ($mock): void {
        $mock->shouldReceive('createSnapToken')
            ->once()
            ->andThrow(new Error('SQLSTATE[42S22]: internal column leak'));
    });

    $this->actingAs($customer)
        ->postJson(route('bookings.pay', $booking))
        ->assertStatus(500)
        ->assertJson([
            'message' => 'Terjadi kesalahan saat memproses pembayaran. Silakan coba lagi.',
        ]);

    Log::shouldHaveReceived('error')
        ->withArgs(fn (string $message): bool => $message === 'Unexpected payment error')
        ->once();
});

test('Midtrans webhook controller returns 404 for unknown order_id and 500 without leak on unexpected error', function () {
    Log::spy();

    $serverKey = 'SB-Mid-server-test-key';
    config()->set('midtrans.server_key', $serverKey);

    $signature = hash('sha512', 'PAY-UNKNOWN-999200150000.00'.$serverKey);

    $this->post(route('midtrans.notification'), [
        'order_id' => 'PAY-UNKNOWN-999',
        'status_code' => '200',
        'gross_amount' => '150000.00',
        'transaction_status' => 'settlement',
        'signature_key' => $signature,
    ])->assertStatus(404)->assertJson(['message' => 'Pembayaran tidak ditemukan.']);

    $this->mock(PaymentService::class, function ($mock): void {
        $mock->shouldReceive('handleNotification')
            ->once()
            ->andThrow(new RuntimeException('Database connection failed secretly'));
    });

    $this->postJson(route('midtrans.notification'), ['order_id' => 'PAY-ERR-01'])
        ->assertStatus(500)
        ->assertJson(['message' => 'Gagal memproses notifikasi pembayaran.']);

    Log::shouldHaveReceived('error')
        ->withArgs(fn (string $message): bool => $message === 'Midtrans webhook processing failed')
        ->once();
});

test('Midtrans webhook rejects gross_amount mismatch and flags late settlement on cancelled or conflicted booking', function () {
    Notification::fake();
    Log::spy();

    $serverKey = 'SB-Mid-server-test-key';
    config()->set('midtrans.server_key', $serverKey);

    // 1. Valid signature for tampered gross_amount mismatch against stored payment
    $bookingMismatch = Booking::factory()->pending()->create(['total_price' => 200000]);
    $paymentMismatch = Payment::factory()->pending()->for($bookingMismatch)->create(['gross_amount' => 200000]);
    $mismatchSig = hash('sha512', $paymentMismatch->order_id.'2001000.00'.$serverKey);

    $this->postJson(route('midtrans.notification'), [
        'order_id' => $paymentMismatch->order_id,
        'status_code' => '200',
        'gross_amount' => '1000.00',
        'transaction_status' => 'settlement',
        'signature_key' => $mismatchSig,
    ])->assertOk();

    expect($paymentMismatch->fresh()->status)->toBe(PaymentStatus::Pending)
        ->and($bookingMismatch->fresh()->status)->toBe(BookingStatus::Pending)
        ->and($bookingMismatch->fresh()->needs_review)->toBeTrue();

    Log::shouldHaveReceived('error')
        ->withArgs(fn (string $message): bool => str_contains($message, 'gross_amount mismatch'))
        ->once();

    // 2. Late settlement on cancelled booking (payment was marked Failed on cancel)
    $cancelledBooking = Booking::factory()->cancelled()->create(['total_price' => 150000]);
    $failedPayment = Payment::factory()->failed()->for($cancelledBooking)->create(['gross_amount' => 150000]);
    $cancelledSig = hash('sha512', $failedPayment->order_id.'200150000.00'.$serverKey);

    $this->postJson(route('midtrans.notification'), [
        'order_id' => $failedPayment->order_id,
        'status_code' => '200',
        'gross_amount' => '150000.00',
        'transaction_status' => 'settlement',
        'signature_key' => $cancelledSig,
    ])->assertOk();

    expect($failedPayment->fresh()->status)->toBe(PaymentStatus::Settlement)
        ->and($cancelledBooking->fresh()->status)->toBe(BookingStatus::Cancelled)
        ->and($cancelledBooking->fresh()->needs_review)->toBeTrue();

    // 3. Expired-in-time pending booking whose slot was already booked by another customer must NOT double-book
    $now = Carbon::parse('2026-11-28 10:30:00', 'Asia/Jakarta');
    Carbon::setTestNow($now);

    $field = Field::factory()->create();
    $firstBooking = Booking::factory()->pending()->for($field)->create([
        'booking_date' => '2026-11-28',
        'start_time' => '18:00:00',
        'end_time' => '19:00:00',
        'total_price' => 180000,
        'expires_at' => $now->copy()->subMinute(),
    ]);
    $firstPayment = Payment::factory()->pending()->for($firstBooking)->create(['gross_amount' => 180000]);

    $secondBooking = Booking::factory()->paid()->for($field)->create([
        'booking_date' => '2026-11-28',
        'start_time' => '18:00:00',
        'end_time' => '19:00:00',
        'total_price' => 180000,
    ]);

    $conflictSig = hash('sha512', $firstPayment->order_id.'200180000.00'.$serverKey);
    $this->postJson(route('midtrans.notification'), [
        'order_id' => $firstPayment->order_id,
        'status_code' => '200',
        'gross_amount' => '180000.00',
        'transaction_status' => 'settlement',
        'signature_key' => $conflictSig,
    ])->assertOk();

    expect($firstBooking->fresh()->status)->toBe(BookingStatus::Expired)
        ->and($firstBooking->fresh()->needs_review)->toBeTrue()
        ->and($secondBooking->fresh()->status)->toBe(BookingStatus::Paid);

    Notification::assertNotSentTo($firstBooking->user, PaymentConfirmed::class);
});

test('admin date filters ignore invalid date strings and user with bookings cannot delete profile', function () {
    $admin = User::factory()->admin()->create();
    $customer = User::factory()->customer()->create();
    Booking::factory()->for($customer)->create();

    $this->actingAs($admin)
        ->get(route('admin.bookings.index', ['date' => 'bukan-tanggal']))
        ->assertOk();

    $this->actingAs($admin)
        ->get(route('admin.blocked-slots.index', ['date' => '2026-99-99']))
        ->assertOk();

    $this->actingAs($customer)
        ->from(route('profile.edit'))
        ->delete(route('profile.destroy'), ['password' => 'password'])
        ->assertRedirect(route('profile.edit'))
        ->assertSessionHasErrorsIn('userDeletion', 'password');

    $this->assertAuthenticatedAs($customer);
    expect(User::query()->whereKey($customer->id)->exists())->toBeTrue();
});

test('DemoSeeder is idempotent and populates realistic analytics, fields, and review alerts', function () {
    $this->seed(DemoSeeder::class);
    $this->seed(DemoSeeder::class);

    expect(Field::query()->active()->count())->toBe(5)
        ->and(Field::query()->where('is_active', false)->count())->toBe(1)
        ->and(FieldPrice::query()->count())->toBe(36)
        ->and(BlockedSlot::query()->count())->toBe(4)
        ->and(Booking::query()->where('needs_review', true)->count())->toBe(1);

    $summary = app(DashboardService::class)->getSummary();

    expect($summary['month_revenue'])->toBeGreaterThan(0)
        ->and($summary['occupancy_rate'])->toBeGreaterThan(0)
        ->and($summary['needs_review_bookings'])->toHaveCount(1)
        ->and($summary['field_occupancies'])->toHaveCount(5)
        ->and(DayType::cases())->toHaveCount(2);
});

test('booking_slots enforces DB-level unique constraint and releases slots on cancel, expire, and complete', function () {
    $now = Carbon::parse('2026-11-28 08:00:00', 'Asia/Jakarta');
    Carbon::setTestNow($now);

    $customer = User::factory()->customer()->create();
    $field = Field::factory()->create([
        'open_time' => '08:00:00',
        'close_time' => '23:00:00',
    ]);
    FieldPrice::factory()->for($field)->weekend()->create([
        'start_time' => '08:00:00',
        'end_time' => '23:00:00',
        'price' => 150000,
    ]);

    $bookingService = app(BookingService::class);
    $booking = $bookingService->create($customer, $field, '2026-11-28', '10:00', '12:00');

    expect(BookingSlot::query()->where('booking_id', $booking->id)->count())->toBe(2);

    $otherBooking = Booking::factory()->cancelled()->for($customer)->for($field)->create([
        'booking_date' => '2026-11-28',
        'start_time' => '11:00:00',
        'end_time' => '12:00:00',
    ]);

    expect(fn () => BookingSlot::query()->create([
        'booking_id' => $otherBooking->id,
        'field_id' => $field->id,
        'booking_date' => '2026-11-28',
        'start_time' => '11:00:00',
    ]))->toThrow(UniqueConstraintViolationException::class);

    // Cancel releases slots
    $bookingService->cancelBooking($booking, $customer);
    expect(BookingSlot::query()->where('booking_id', $booking->id)->count())->toBe(0);

    // Re-book same slot and auto-expire releases slots
    $rebooked = $bookingService->create($customer, $field, '2026-11-28', '10:00', '12:00');
    expect(BookingSlot::query()->where('booking_id', $rebooked->id)->count())->toBe(2);

    Carbon::setTestNow($now->copy()->addMinutes(16));
    $this->artisan('bookings:expire-pending')->assertSuccessful();
    expect(BookingSlot::query()->where('booking_id', $rebooked->id)->count())->toBe(0);

    // Re-book, mark paid, and complete releases slots
    $paidBooking = $bookingService->create($customer, $field, '2026-11-28', '10:00', '12:00');
    $paidBooking->update(['status' => BookingStatus::Paid, 'expires_at' => null]);
    expect(BookingSlot::query()->where('booking_id', $paidBooking->id)->count())->toBe(2);

    Carbon::setTestNow(Carbon::parse('2026-11-28 12:30:00', 'Asia/Jakarta'));
    $this->artisan('bookings:complete-finished')->assertSuccessful();
    expect($paidBooking->fresh()->status)->toBe(BookingStatus::Completed)
        ->and(BookingSlot::query()->where('booking_id', $paidBooking->id)->count())->toBe(0);
});

test('cancellation and auto-expire trigger best-effort Midtrans remote cancel and expire without failing on gateway error', function () {
    config()->set('midtrans.server_key', 'SB-Mid-server-test-key');
    Log::spy();

    $customer = User::factory()->customer()->create();
    $cancelBooking = Booking::factory()->pending()->for($customer)->create([
        'expires_at' => now()->addMinutes(10),
    ]);
    $cancelPayment = Payment::factory()->pending()->for($cancelBooking)->create([
        'order_id' => 'PAY-CANCEL-REMOTE-01',
    ]);

    $expireBooking = Booking::factory()->pending()->for($customer)->create([
        'expires_at' => now()->subMinute(),
    ]);
    $expirePayment = Payment::factory()->pending()->for($expireBooking)->create([
        'order_id' => 'PAY-EXPIRE-REMOTE-01',
    ]);

    $this->partialMock(PaymentService::class, function ($mock) use ($cancelPayment, $expirePayment): void {
        $mock->shouldAllowMockingProtectedMethods()
            ->shouldReceive('requestMidtransTransactionAction')
            ->once()
            ->with($cancelPayment->order_id, 'cancel')
            ->andThrow(new RuntimeException('Midtrans gateway unreachable'));

        $mock->shouldAllowMockingProtectedMethods()
            ->shouldReceive('requestMidtransTransactionAction')
            ->once()
            ->with($expirePayment->order_id, 'expire')
            ->andReturnNull();
    });

    app(BookingService::class)->cancelBooking($cancelBooking, $customer);
    expect($cancelBooking->fresh()->status)->toBe(BookingStatus::Cancelled)
        ->and($cancelPayment->fresh()->status)->toBe(PaymentStatus::Failed);

    Log::shouldHaveReceived('warning')
        ->withArgs(fn (string $message): bool => $message === 'Midtrans remote cancel failed')
        ->once();

    $this->artisan('bookings:expire-pending')->assertSuccessful();
    expect($expireBooking->fresh()->status)->toBe(BookingStatus::Expired)
        ->and($expirePayment->fresh()->status)->toBe(PaymentStatus::Expired);
});

test('admin cannot create or update blocked slot overlapping an active booking but can block cancelled slots', function () {
    $admin = User::factory()->admin()->create();
    $field = Field::factory()->create();

    Booking::factory()->paid()->for($field)->create([
        'booking_date' => '2026-12-15',
        'start_time' => '18:00:00',
        'end_time' => '20:00:00',
    ]);

    Booking::factory()->cancelled()->for($field)->create([
        'booking_date' => '2026-12-15',
        'start_time' => '14:00:00',
        'end_time' => '16:00:00',
    ]);

    $this->actingAs($admin)
        ->from(route('admin.blocked-slots.create'))
        ->post(route('admin.blocked-slots.store'), [
            'field_id' => $field->id,
            'date' => '2026-12-15',
            'start_time' => '19:00',
            'end_time' => '21:00',
            'reason' => 'Perawatan lampu',
        ])
        ->assertRedirect(route('admin.blocked-slots.create'))
        ->assertSessionHasErrors('start_time');

    $this->actingAs($admin)
        ->post(route('admin.blocked-slots.store'), [
            'field_id' => $field->id,
            'date' => '2026-12-15',
            'start_time' => '14:00',
            'end_time' => '16:00',
            'reason' => 'Maintenance setelah cancel',
        ])
        ->assertRedirect(route('admin.blocked-slots.index'));

    $slot = BlockedSlot::query()->firstOrFail();

    $this->actingAs($admin)
        ->from(route('admin.blocked-slots.edit', $slot))
        ->put(route('admin.blocked-slots.update', $slot), [
            'field_id' => $field->id,
            'date' => '2026-12-15',
            'start_time' => '18:00',
            'end_time' => '20:00',
            'reason' => 'Pindah ke jam terisi',
        ])
        ->assertRedirect(route('admin.blocked-slots.edit', $slot))
        ->assertSessionHasErrors('start_time');
});

test('Midtrans config drops unused snap_url and signature_key and verifies webhook strictly against server_key', function () {
    $midtransConfig = require config_path('midtrans.php');

    expect($midtransConfig)->not->toHaveKey('snap_url')
        ->and($midtransConfig)->not->toHaveKey('signature_key')
        ->and($midtransConfig)->toHaveKey('server_key');

    config()->set('midtrans.server_key', 'SB-Mid-server-real-key');
    config()->set('midtrans.signature_key', 'SB-Mid-legacy-signature-key');

    $booking = Booking::factory()->pending()->create(['total_price' => 150000]);
    $payment = Payment::factory()->pending()->for($booking)->create(['gross_amount' => 150000]);

    // Signature signed with legacy midtrans.signature_key must be rejected
    $legacySignature = hash('sha512', $payment->order_id.'200150000.00SB-Mid-legacy-signature-key');
    $this->postJson(route('midtrans.notification'), [
        'order_id' => $payment->order_id,
        'status_code' => '200',
        'gross_amount' => '150000.00',
        'transaction_status' => 'settlement',
        'signature_key' => $legacySignature,
    ])->assertForbidden();

    // Signature signed with midtrans.server_key must succeed
    Notification::fake();
    $serverKeySignature = hash('sha512', $payment->order_id.'200150000.00SB-Mid-server-real-key');
    $this->postJson(route('midtrans.notification'), [
        'order_id' => $payment->order_id,
        'status_code' => '200',
        'gross_amount' => '150000.00',
        'transaction_status' => 'settlement',
        'signature_key' => $serverKeySignature,
    ])->assertOk();

    expect($payment->fresh()->status)->toBe(PaymentStatus::Settlement)
        ->and($booking->fresh()->status)->toBe(BookingStatus::Paid);
});
