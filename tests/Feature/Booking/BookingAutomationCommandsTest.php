<?php

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\User;
use App\Notifications\BookingReminder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;

afterEach(function () {
    Carbon::setTestNow();
});

it('sends booking reminder once within 2 hours before start time', function () {
    Notification::fake();

    $now = Carbon::parse('2026-11-28 15:00:00', 'Asia/Jakarta');
    Carbon::setTestNow($now);

    $customer = User::factory()->customer()->create();

    // Within 2h window -> should receive reminder once
    $upcoming = Booking::factory()->paid()->for($customer)->create([
        'booking_date' => '2026-11-28',
        'start_time' => '16:30:00',
        'end_time' => '17:30:00',
        'reminder_sent_at' => null,
    ]);

    // Too far (>2h) -> should not receive reminder
    $later = Booking::factory()->paid()->for($customer)->create([
        'booking_date' => '2026-11-28',
        'start_time' => '19:00:00',
        'end_time' => '20:00:00',
        'reminder_sent_at' => null,
    ]);

    // Already started / passed -> should not receive reminder
    $started = Booking::factory()->paid()->for($customer)->create([
        'booking_date' => '2026-11-28',
        'start_time' => '14:00:00',
        'end_time' => '15:00:00',
        'reminder_sent_at' => null,
    ]);

    // Non-paid statuses within 2h -> should not receive reminder
    $pending = Booking::factory()->pending()->for($customer)->create([
        'booking_date' => '2026-11-28',
        'start_time' => '16:00:00',
        'end_time' => '17:00:00',
        'reminder_sent_at' => null,
    ]);

    $cancelled = Booking::factory()->cancelled()->for($customer)->create([
        'booking_date' => '2026-11-28',
        'start_time' => '16:00:00',
        'end_time' => '17:00:00',
        'reminder_sent_at' => null,
    ]);

    $this->artisan('bookings:send-reminders')->assertSuccessful();
    $this->artisan('bookings:send-reminders')->assertSuccessful();

    Notification::assertSentToTimes($customer, BookingReminder::class, 1);
    expect($upcoming->fresh()->reminder_sent_at)->not->toBeNull()
        ->and($later->fresh()->reminder_sent_at)->toBeNull()
        ->and($started->fresh()->reminder_sent_at)->toBeNull()
        ->and($pending->fresh()->reminder_sent_at)->toBeNull()
        ->and($cancelled->fresh()->reminder_sent_at)->toBeNull();
});

it('auto-completes paid bookings whose end time has passed', function () {
    $now = Carbon::parse('2026-11-28 18:00:00', 'Asia/Jakarta');
    Carbon::setTestNow($now);

    $finished = Booking::factory()->paid()->create([
        'booking_date' => '2026-11-28',
        'start_time' => '16:00:00',
        'end_time' => '18:00:00',
    ]);

    $ongoing = Booking::factory()->paid()->create([
        'booking_date' => '2026-11-28',
        'start_time' => '17:00:00',
        'end_time' => '19:00:00',
    ]);

    $this->artisan('bookings:complete-finished')->assertSuccessful();

    expect($finished->fresh()->status)->toBe(BookingStatus::Completed)
        ->and($ongoing->fresh()->status)->toBe(BookingStatus::Paid);
});
