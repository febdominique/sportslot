<?php

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\BookingExpired;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;

afterEach(function () {
    Carbon::setTestNow();
});

it('expires only overdue pending bookings, keeps paid untouched, sends notification once, and is idempotent', function () {
    Notification::fake();

    $now = Carbon::parse('2026-11-25 14:00:00', 'Asia/Jakarta');
    Carbon::setTestNow($now);

    $overdueCustomer = User::factory()->customer()->create();
    $overdue = Booking::factory()->pending()->for($overdueCustomer)->create(['expires_at' => $now->copy()->subMinute()]);
    $overduePayment = Payment::factory()->pending()->for($overdue)->create();

    $activeCustomer = User::factory()->customer()->create();
    $stillActive = Booking::factory()->pending()->for($activeCustomer)->create(['expires_at' => $now->copy()->addMinutes(5)]);
    $activePayment = Payment::factory()->pending()->for($stillActive)->create();

    $paidCustomer = User::factory()->customer()->create();
    $paid = Booking::factory()->paid()->for($paidCustomer)->create(['expires_at' => $now->copy()->subMinutes(10)]);
    $paidPayment = Payment::factory()->settlement()->for($paid)->create();

    $this->artisan('bookings:expire-pending')->assertSuccessful();

    expect($overdue->fresh()->status)->toBe(BookingStatus::Expired)
        ->and($overduePayment->fresh()->status)->toBe(PaymentStatus::Expired)
        ->and($stillActive->fresh()->status)->toBe(BookingStatus::Pending)
        ->and($activePayment->fresh()->status)->toBe(PaymentStatus::Pending)
        ->and($paid->fresh()->status)->toBe(BookingStatus::Paid)
        ->and($paidPayment->fresh()->status)->toBe(PaymentStatus::Settlement);

    // Running twice is idempotent and does not re-send notifications
    $this->artisan('bookings:expire-pending')->assertSuccessful();

    expect($overdue->fresh()->status)->toBe(BookingStatus::Expired)
        ->and($paid->fresh()->status)->toBe(BookingStatus::Paid);

    Notification::assertSentToTimes($overdueCustomer, BookingExpired::class, 1);
    Notification::assertNotSentTo($activeCustomer, BookingExpired::class);
    Notification::assertNotSentTo($paidCustomer, BookingExpired::class);
});

it('registers automation commands in scheduler with expected frequencies', function () {
    $events = collect(app(Schedule::class)->events())
        ->mapWithKeys(fn ($event) => [$event->command => $event->expression]);

    expect($events->keys()->contains(fn ($cmd) => str_contains((string) $cmd, 'bookings:expire-pending')))->toBeTrue()
        ->and($events->keys()->contains(fn ($cmd) => str_contains((string) $cmd, 'bookings:send-reminders')))->toBeTrue();

    $expireExpr = $events->first(fn ($expr, $cmd) => str_contains((string) $cmd, 'bookings:expire-pending'));
    $reminderExpr = $events->first(fn ($expr, $cmd) => str_contains((string) $cmd, 'bookings:send-reminders'));

    expect($expireExpr)->toBe('* * * * *')
        ->and($reminderExpr)->toBe('*/10 * * * *');
});
