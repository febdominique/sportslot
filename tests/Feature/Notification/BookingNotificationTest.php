<?php

use App\Models\Booking;
use App\Models\Field;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\BookingExpired;
use App\Notifications\BookingReminder;
use App\Notifications\PaymentConfirmed;
use Illuminate\Contracts\Queue\ShouldQueue;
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

it('sends BookingExpired notification once when pending booking expires via command', function () {
    Notification::fake();

    $now = Carbon::parse('2026-11-25 14:00:00', 'Asia/Jakarta');
    Carbon::setTestNow($now);

    $customer = User::factory()->customer()->create();
    Booking::factory()->pending()->for($customer)->create(['expires_at' => $now->copy()->subMinute()]);

    $this->artisan('bookings:expire-pending')->assertSuccessful();
    $this->artisan('bookings:expire-pending')->assertSuccessful();

    Notification::assertSentToTimes($customer, BookingExpired::class, 1);
});

it('sends BookingExpired notification once on Midtrans expire webhook and avoids duplicate on command', function () {
    Notification::fake();
    config()->set('midtrans.server_key', 'SB-Mid-server-test-key');
    config()->set('midtrans.signature_key', null);

    $now = Carbon::parse('2026-11-25 14:00:00', 'Asia/Jakarta');
    Carbon::setTestNow($now);

    $customer = User::factory()->customer()->create();
    $booking = Booking::factory()->pending()->for($customer)->create([
        'total_price' => 150000,
        'expires_at' => $now->copy()->subMinute(),
    ]);
    $payment = Payment::factory()->pending()->for($booking)->create(['gross_amount' => 150000]);

    $grossAmount = '150000.00';
    $signature = hash('sha512', $payment->order_id.'202'.$grossAmount.'SB-Mid-server-test-key');

    $payload = [
        'order_id' => $payment->order_id,
        'status_code' => '202',
        'gross_amount' => $grossAmount,
        'transaction_status' => 'expire',
        'signature_key' => $signature,
    ];

    $this->postJson(route('midtrans.notification'), $payload)->assertOk();
    $this->postJson(route('midtrans.notification'), $payload)->assertOk();
    $this->artisan('bookings:expire-pending')->assertSuccessful();

    Notification::assertSentToTimes($customer, BookingExpired::class, 1);
});

it('queues notifications after commit and renders Indonesian Markdown email templates', function () {
    $customer = User::factory()->customer()->create(['name' => 'Rizky Pratama']);
    $field = Field::factory()->create(['name' => 'Lapangan Futsal A']);
    $booking = Booking::factory()->paid()->for($customer)->for($field)->create([
        'booking_code' => 'SS-20261125-0001',
        'booking_date' => '2026-11-25',
        'start_time' => '18:00:00',
        'end_time' => '20:00:00',
        'total_price' => 300000,
    ]);

    $confirmed = new PaymentConfirmed($booking);
    $expired = new BookingExpired($booking);
    $reminder = new BookingReminder($booking);

    foreach ([$confirmed, $expired, $reminder] as $notification) {
        expect($notification)->toBeInstanceOf(ShouldQueue::class)
            ->and($notification->afterCommit)->toBeTrue();
    }

    $confirmedMail = $confirmed->toMail($customer);
    $confirmedHtml = (string) $confirmedMail->render();
    expect($confirmedMail->markdown)->toBe('mail.bookings.payment-confirmed')
        ->and($confirmedHtml)->toContain('Halo, Rizky Pratama!')
        ->and($confirmedHtml)->toContain('SS-20261125-0001')
        ->and($confirmedHtml)->toContain('Lapangan Futsal A')
        ->and($confirmedHtml)->toContain('18:00–20:00 WIB')
        ->and($confirmedHtml)->toContain('Rp 300.000')
        ->and($confirmedHtml)->toContain('Lihat Detail &amp; Unduh Invoice');

    $expiredMail = $expired->toMail($customer);
    $expiredHtml = (string) $expiredMail->render();
    expect($expiredMail->markdown)->toBe('mail.bookings.booking-expired')
        ->and($expiredHtml)->toContain('Halo, Rizky Pratama')
        ->and($expiredHtml)->toContain('SS-20261125-0001')
        ->and($expiredHtml)->toContain('Lapangan Futsal A')
        ->and($expiredHtml)->toContain('18:00–20:00 WIB')
        ->and($expiredHtml)->toContain('Cari Jadwal Lain');

    $reminderMail = $reminder->toMail($customer);
    $reminderHtml = (string) $reminderMail->render();
    expect($reminderMail->markdown)->toBe('mail.bookings.booking-reminder')
        ->and($reminderHtml)->toContain('Halo, Rizky Pratama!')
        ->and($reminderHtml)->toContain('SS-20261125-0001')
        ->and($reminderHtml)->toContain('Lapangan Futsal A')
        ->and($reminderHtml)->toContain('18:00–20:00 WIB')
        ->and($reminderHtml)->toContain('Lihat Detail Booking');
});
