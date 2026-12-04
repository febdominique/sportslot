<?php

use App\Enums\BookingStatus;
use App\Enums\DayType;
use App\Exceptions\SlotNotAvailableException;
use App\Models\BlockedSlot;
use App\Models\Booking;
use App\Models\Field;
use App\Models\FieldPrice;
use App\Models\User;
use App\Services\BookingService;
use Illuminate\Support\Carbon;

afterEach(function () {
    Carbon::setTestNow();
});

it('creates a pending booking with 15-minute expiry, unique code, and snapshot total price', function () {
    $now = Carbon::parse('2026-11-25 10:00:00', 'Asia/Jakarta');
    Carbon::setTestNow($now);

    $customer = User::factory()->customer()->create();
    $field = Field::factory()->create([
        'open_time' => '08:00:00',
        'close_time' => '23:00:00',
    ]);

    FieldPrice::factory()->for($field)->create([
        'day_type' => DayType::Weekday,
        'start_time' => '08:00:00',
        'end_time' => '17:00:00',
        'price' => 120000,
    ]);
    FieldPrice::factory()->for($field)->create([
        'day_type' => DayType::Weekday,
        'start_time' => '17:00:00',
        'end_time' => '22:00:00',
        'price' => 180000,
    ]);

    $response = $this->actingAs($customer)->post(route('bookings.store'), [
        'field_id' => $field->id,
        'booking_date' => '2026-11-25',
        'start_time' => '16:00',
        'end_time' => '18:00',
        'notes' => 'Bawa bola cadangan',
    ]);

    $booking = Booking::query()->first();

    expect($booking)->not->toBeNull()
        ->and($booking->booking_code)->toStartWith('SS-20261125-')
        ->and($booking->status)->toBe(BookingStatus::Pending)
        ->and($booking->total_price)->toBe(300000)
        ->and($booking->expires_at->toIso8601String())->toBe($now->copy()->addMinutes(15)->toIso8601String())
        ->and($booking->notes)->toBe('Bawa bola cadangan');

    $response->assertRedirect(route('bookings.show', $booking));

    // Summary page displays countdown timer
    $this->actingAs($customer)
        ->get(route('bookings.show', $booking))
        ->assertOk()
        ->assertSee($booking->booking_code)
        ->assertSee('id="booking-countdown"', false);

    // Consecutive slots array (3 slots) also works
    $this->actingAs($customer)->post(route('bookings.store'), [
        'field_id' => $field->id,
        'booking_date' => '2026-11-25',
        'slots' => ['19:00', '20:00', '21:00'],
    ])->assertRedirect();

    $second = Booking::query()->latest('id')->first();
    expect($second->start_time)->toBe('19:00:00')
        ->and($second->end_time)->toBe('22:00:00')
        ->and($second->total_price)->toBe(540000)
        ->and($second->booking_code)->not->toBe($booking->booking_code);
});

it('rejects overlapping booking with active pending or paid slot and allows adjacent or expired slot', function () {
    $now = Carbon::parse('2026-11-25 09:00:00', 'Asia/Jakarta');
    Carbon::setTestNow($now);

    $customer = User::factory()->customer()->create();
    $other = User::factory()->customer()->create();
    $field = Field::factory()->create();

    FieldPrice::factory()->for($field)->create([
        'day_type' => DayType::Weekday,
        'start_time' => '08:00:00',
        'end_time' => '23:00:00',
        'price' => 100000,
    ]);

    // Active pending 10:00-12:00
    Booking::factory()->pending()->for($other)->for($field)->create([
        'booking_date' => '2026-11-25',
        'start_time' => '10:00:00',
        'end_time' => '12:00:00',
        'expires_at' => $now->copy()->addMinutes(10),
    ]);

    // Paid 16:00-17:00
    Booking::factory()->paid()->for($other)->for($field)->create([
        'booking_date' => '2026-11-25',
        'start_time' => '16:00:00',
        'end_time' => '17:00:00',
    ]);

    // Expired pending 14:00-15:00
    Booking::factory()->pending()->for($other)->for($field)->create([
        'booking_date' => '2026-11-25',
        'start_time' => '14:00:00',
        'end_time' => '15:00:00',
        'expires_at' => $now->copy()->subMinute(),
    ]);

    // Overlapping active pending 11:00-13:00 -> rejected with friendly error
    $this->actingAs($customer)
        ->from(route('fields.show', $field))
        ->post(route('bookings.store'), [
            'field_id' => $field->id,
            'booking_date' => '2026-11-25',
            'start_time' => '11:00',
            'end_time' => '13:00',
        ])
        ->assertRedirect(route('fields.show', $field))
        ->assertSessionHas('error');

    // Overlapping paid 16:00-17:00 -> JSON 422
    $this->actingAs($customer)
        ->postJson(route('bookings.store'), [
            'field_id' => $field->id,
            'booking_date' => '2026-11-25',
            'start_time' => '16:00',
            'end_time' => '17:00',
        ])
        ->assertStatus(422)
        ->assertJsonStructure(['message']);

    expect(Booking::query()->where('user_id', $customer->id)->count())->toBe(0);

    // Adjacent 12:00-14:00 -> succeeds
    $this->actingAs($customer)
        ->post(route('bookings.store'), [
            'field_id' => $field->id,
            'booking_date' => '2026-11-25',
            'start_time' => '12:00',
            'end_time' => '14:00',
        ])
        ->assertRedirect();

    // Expired pending slot 14:00-15:00 -> succeeds
    $this->actingAs($customer)
        ->post(route('bookings.store'), [
            'field_id' => $field->id,
            'booking_date' => '2026-11-25',
            'start_time' => '14:00',
            'end_time' => '15:00',
        ])
        ->assertRedirect();

    expect(Booking::query()->where('user_id', $customer->id)->count())->toBe(2);
});

it('rejects blocked slot, past date/time, outside operational hours, duration over 3 hours, and non-consecutive slots', function () {
    $now = Carbon::parse('2026-11-25 10:30:00', 'Asia/Jakarta');
    Carbon::setTestNow($now);

    $customer = User::factory()->customer()->create();
    $field = Field::factory()->create([
        'open_time' => '08:00:00',
        'close_time' => '22:00:00',
    ]);

    FieldPrice::factory()->for($field)->create([
        'day_type' => DayType::Weekday,
        'start_time' => '08:00:00',
        'end_time' => '22:00:00',
        'price' => 100000,
    ]);

    BlockedSlot::factory()->for($field)->create([
        'date' => '2026-11-25',
        'start_time' => '13:00:00',
        'end_time' => '14:00:00',
    ]);

    // Blocked slot -> SlotNotAvailableException rendered as flash error
    $this->actingAs($customer)->post(route('bookings.store'), [
        'field_id' => $field->id,
        'booking_date' => '2026-11-25',
        'start_time' => '13:00',
        'end_time' => '14:00',
    ])->assertSessionHas('error');

    // Past date -> validation error on booking_date
    $this->actingAs($customer)->post(route('bookings.store'), [
        'field_id' => $field->id,
        'booking_date' => '2026-11-24',
        'start_time' => '12:00',
        'end_time' => '13:00',
    ])->assertSessionHasErrors('booking_date');

    // Past time today -> validation error on start_time
    $this->actingAs($customer)->post(route('bookings.store'), [
        'field_id' => $field->id,
        'booking_date' => '2026-11-25',
        'start_time' => '10:00',
        'end_time' => '11:00',
    ])->assertSessionHasErrors('start_time');

    // Before open_time -> validation error on start_time
    $this->actingAs($customer)->post(route('bookings.store'), [
        'field_id' => $field->id,
        'booking_date' => '2026-11-26',
        'start_time' => '07:00',
        'end_time' => '08:00',
    ])->assertSessionHasErrors('start_time');

    // After close_time -> validation error on start_time
    $this->actingAs($customer)->post(route('bookings.store'), [
        'field_id' => $field->id,
        'booking_date' => '2026-11-25',
        'start_time' => '21:00',
        'end_time' => '23:00',
    ])->assertSessionHasErrors('start_time');

    // Over 3 hours -> validation error on end_time
    $this->actingAs($customer)->post(route('bookings.store'), [
        'field_id' => $field->id,
        'booking_date' => '2026-11-25',
        'start_time' => '14:00',
        'end_time' => '18:00',
    ])->assertSessionHasErrors('end_time');

    // Over 3 slots -> validation error on slots
    $this->actingAs($customer)->post(route('bookings.store'), [
        'field_id' => $field->id,
        'booking_date' => '2026-11-25',
        'slots' => ['14:00', '15:00', '16:00', '17:00'],
    ])->assertSessionHasErrors('slots');

    // Non-consecutive slots -> validation error on slots
    $this->actingAs($customer)->post(route('bookings.store'), [
        'field_id' => $field->id,
        'booking_date' => '2026-11-25',
        'slots' => ['14:00', '16:00'],
    ])->assertSessionHasErrors('slots');

    // Duplicate slots -> validation error on slots
    $this->actingAs($customer)->post(route('bookings.store'), [
        'field_id' => $field->id,
        'booking_date' => '2026-11-25',
        'slots' => ['14:00', '14:00'],
    ])->assertSessionHasErrors('slots');

    expect(Booking::query()->count())->toBe(0);

    // Direct service guard also throws SlotNotAvailableException outside operational hours
    expect(fn () => app(BookingService::class)->create($customer, $field, '2026-11-25', '21:00', '23:00'))
        ->toThrow(SlotNotAvailableException::class);
});

it('rate limits booking creation requests per user', function () {
    $now = Carbon::parse('2026-11-25 09:00:00', 'Asia/Jakarta');
    Carbon::setTestNow($now);

    $customer = User::factory()->customer()->create();
    $field = Field::factory()->create();

    for ($i = 0; $i < 20; $i++) {
        $this->actingAs($customer)->post(route('bookings.store'), [
            'field_id' => $field->id,
            'booking_date' => '2026-11-24',
            'start_time' => '10:00',
            'end_time' => '11:00',
        ])->assertSessionHasErrors('booking_date');
    }

    $this->actingAs($customer)->post(route('bookings.store'), [
        'field_id' => $field->id,
        'booking_date' => '2026-11-24',
        'start_time' => '10:00',
        'end_time' => '11:00',
    ])->assertTooManyRequests();
});

it('lists only own bookings on customer booking history', function () {
    $owner = User::factory()->customer()->create();
    $other = User::factory()->customer()->create();

    $ownBooking = Booking::factory()->for($owner)->create(['booking_code' => 'SS-OWN-001']);
    $otherBooking = Booking::factory()->for($other)->create(['booking_code' => 'SS-OTHER-002']);

    $this->actingAs($owner)
        ->get(route('bookings.index'))
        ->assertOk()
        ->assertSee($ownBooking->booking_code)
        ->assertDontSee($otherBooking->booking_code);
});
