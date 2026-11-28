<?php

use App\Models\BlockedSlot;
use App\Models\Booking;
use App\Models\Field;
use Illuminate\Support\Carbon;

afterEach(function () {
    Carbon::setTestNow();
});

it('handles boundary hours accurately in Booking::overlapping() scope', function () {
    $field = Field::factory()->create();
    $date = '2026-11-25';

    // Existing booking from 08:00 to 10:00
    $booking = Booking::factory()->for($field)->create([
        'booking_date' => $date,
        'start_time' => '08:00:00',
        'end_time' => '10:00:00',
    ]);

    // Adjacent after (ends 10:00, starts 10:00) -> NO overlap
    expect(Booking::query()->overlapping($date, '10:00', '12:00')->count())->toBe(0)
        // Adjacent before (ends 08:00, starts 08:00) -> NO overlap
        ->and(Booking::query()->overlapping($date, '07:00', '08:00')->count())->toBe(0)
        // Different date -> NO overlap
        ->and(Booking::query()->overlapping('2026-11-26', '08:00:00', '10:00:00')->count())->toBe(0)
        // Partial overlap at end -> OVERLAPS
        ->and(Booking::query()->overlapping($date, '09:00', '11:00')->pluck('id')->all())->toBe([$booking->id])
        // Partial overlap at start -> OVERLAPS
        ->and(Booking::query()->overlapping($date, '07:00', '09:00')->pluck('id')->all())->toBe([$booking->id])
        // Exact match -> OVERLAPS
        ->and(Booking::query()->overlapping($date, '08:00:00', '10:00:00')->pluck('id')->all())->toBe([$booking->id])
        // Enclosing range -> OVERLAPS
        ->and(Booking::query()->overlapping($date, '07:00', '11:00')->pluck('id')->all())->toBe([$booking->id]);
});

it('identifies active slot-holding bookings and expired pending bookings accurately', function () {
    $now = Carbon::parse('2026-11-23 14:00:00', 'Asia/Jakarta');
    Carbon::setTestNow($now);

    $field = Field::factory()->create();

    $activePending = Booking::factory()->pending()->for($field)->create([
        'expires_at' => $now->copy()->addMinutes(5),
    ]);
    $justExpiredPending = Booking::factory()->pending()->for($field)->create([
        'expires_at' => $now->copy(),
    ]);
    $paid = Booking::factory()->paid()->for($field)->create();
    Booking::factory()->expired()->for($field)->create();
    Booking::factory()->cancelled()->for($field)->create();
    Booking::factory()->completed()->for($field)->create();

    $holdingIds = Booking::query()->holdingSlot()->orderBy('id')->pluck('id')->all();
    $expiredPendingIds = Booking::query()->expiredPending()->orderBy('id')->pluck('id')->all();

    expect($holdingIds)->toBe([$activePending->id, $paid->id])
        ->and($expiredPendingIds)->toBe([$justExpiredPending->id]);
});

it('handles boundary hours accurately in BlockedSlot::overlapping() scope', function () {
    $field = Field::factory()->create();
    $date = '2026-11-25';

    $blocked = BlockedSlot::factory()->for($field)->create([
        'date' => $date,
        'start_time' => '12:00:00',
        'end_time' => '14:00:00',
    ]);

    expect(BlockedSlot::query()->overlapping($date, '10:00', '12:00')->count())->toBe(0)
        ->and(BlockedSlot::query()->overlapping($date, '14:00', '15:00')->count())->toBe(0)
        ->and(BlockedSlot::query()->overlapping($date, '13:00', '15:00')->pluck('id')->all())->toBe([$blocked->id]);
});
