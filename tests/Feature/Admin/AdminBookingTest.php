<?php

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Models\BlockedSlot;
use App\Models\Booking;
use App\Models\Field;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Carbon;

afterEach(function () {
    Carbon::setTestNow();
});

it('allows admin to filter bookings by status, date, field, needs_review, and search', function () {
    $admin = User::factory()->admin()->create();
    $fieldA = Field::factory()->create(['name' => 'Lapangan Alpha']);
    $fieldB = Field::factory()->create(['name' => 'Lapangan Beta']);
    $customerA = User::factory()->customer()->create(['name' => 'Budi Santoso']);

    Booking::factory()->paid()->for($fieldA)->for($customerA)->create([
        'booking_code' => 'SS-FILTER-01',
        'booking_date' => '2026-11-29',
        'needs_review' => true,
    ]);
    Booking::factory()->pending()->for($fieldB)->create([
        'booking_code' => 'SS-FILTER-02',
        'booking_date' => '2026-11-30',
        'needs_review' => false,
    ]);

    $this->actingAs($admin)
        ->get(route('admin.bookings.index', [
            'status' => BookingStatus::Paid->value,
            'field_id' => $fieldA->id,
            'date' => '2026-11-29',
            'needs_review' => '1',
            'search' => 'Budi',
        ]))
        ->assertOk()
        ->assertSee('SS-FILTER-01')
        ->assertDontSee('SS-FILTER-02');

    $this->actingAs($admin)
        ->get(route('admin.bookings.index', ['search' => 'SS-FILTER-02']))
        ->assertOk()
        ->assertSee('SS-FILTER-02')
        ->assertDontSee('SS-FILTER-01');
});

it('shows payment raw_response on admin booking detail and transitions status cleanly', function () {
    Carbon::setTestNow(Carbon::parse('2026-11-30 12:00:00', 'Asia/Jakarta'));

    $admin = User::factory()->admin()->create();
    $booking = Booking::factory()->paid()->create([
        'booking_date' => '2026-11-30',
        'start_time' => '10:00:00',
        'end_time' => '12:00:00',
        'needs_review' => true,
    ]);
    $booking->reserveSlots();
    Payment::factory()->settlement()->for($booking)->create([
        'order_id' => 'PAY-ADMIN-DETAIL-01',
        'raw_response' => ['transaction_status' => 'settlement', 'bank' => 'bca'],
    ]);

    $this->actingAs($admin)
        ->get(route('admin.bookings.show', $booking))
        ->assertOk()
        ->assertSee('PAY-ADMIN-DETAIL-01')
        ->assertSee('bca')
        ->assertSee('Unduh Invoice PDF');

    $this->actingAs($admin)
        ->patch(route('admin.bookings.status', $booking), ['status' => BookingStatus::Completed->value])
        ->assertRedirect(route('admin.bookings.show', $booking));

    $this->actingAs($admin)
        ->patch(route('admin.bookings.resolve-review', $booking))
        ->assertRedirect(route('admin.bookings.show', $booking));

    expect($booking->fresh()->status)->toBe(BookingStatus::Completed)
        ->and($booking->fresh()->needs_review)->toBeFalse()
        ->and($booking->slots()->count())->toBe(0);

    // Cannot transition from completed to cancelled
    $this->actingAs($admin)
        ->patch(route('admin.bookings.status', $booking), ['status' => BookingStatus::Cancelled->value])
        ->assertSessionHasErrors('status');
});

it('rejects paid to completed transition before booking end time has passed and keeps reserved slots', function () {
    Carbon::setTestNow(Carbon::parse('2026-11-30 11:30:00', 'Asia/Jakarta'));

    $admin = User::factory()->admin()->create();
    $booking = Booking::factory()->paid()->create([
        'booking_date' => '2026-11-30',
        'start_time' => '10:00:00',
        'end_time' => '12:00:00',
    ]);
    $booking->reserveSlots();

    $this->actingAs($admin)
        ->get(route('admin.bookings.show', $booking))
        ->assertOk()
        ->assertSee('Tersedia setelah jadwal main selesai.');

    $this->actingAs($admin)
        ->from(route('admin.bookings.show', $booking))
        ->patch(route('admin.bookings.status', $booking), ['status' => BookingStatus::Completed->value])
        ->assertRedirect(route('admin.bookings.show', $booking))
        ->assertSessionHasErrors('status');

    expect($booking->fresh()->status)->toBe(BookingStatus::Paid)
        ->and($booking->slots()->count())->toBe(2);
});

it('allows admin to cancel paid or pending bookings manually, flags paid cancellation for review, and fails pending payments', function () {
    $admin = User::factory()->admin()->create();

    $paidBooking = Booking::factory()->paid()->create();
    Payment::factory()->settlement()->for($paidBooking)->create();
    $pendingBooking = Booking::factory()->pending()->create();
    $pendingPayment = Payment::factory()->for($pendingBooking)->create([
        'status' => PaymentStatus::Pending,
    ]);

    $this->actingAs($admin)
        ->patch(route('admin.bookings.status', $paidBooking), ['status' => BookingStatus::Cancelled->value])
        ->assertRedirect(route('admin.bookings.show', $paidBooking));

    $this->actingAs($admin)
        ->patch(route('admin.bookings.status', $pendingBooking), ['status' => BookingStatus::Cancelled->value])
        ->assertRedirect(route('admin.bookings.show', $pendingBooking));

    expect($paidBooking->fresh()->status)->toBe(BookingStatus::Cancelled)
        ->and($paidBooking->fresh()->cancelled_at)->not->toBeNull()
        ->and($paidBooking->fresh()->needs_review)->toBeTrue()
        ->and($pendingBooking->fresh()->status)->toBe(BookingStatus::Cancelled)
        ->and($pendingBooking->fresh()->needs_review)->toBeFalse()
        ->and($pendingPayment->fresh()->status)->toBe(PaymentStatus::Failed);
});

it('creates walk-in blocked slot and rejects conflict with active booking', function () {
    Carbon::setTestNow(Carbon::parse('2026-11-29 10:00:00', 'Asia/Jakarta'));

    $admin = User::factory()->admin()->create();
    $field = Field::factory()->create();

    Booking::factory()->paid()->for($field)->create([
        'booking_date' => '2026-11-29',
        'start_time' => '18:00:00',
        'end_time' => '19:00:00',
    ]);

    // Conflicting walk-in rejected
    $this->actingAs($admin)
        ->post(route('admin.bookings.walk-in'), [
            'field_id' => $field->id,
            'date' => '2026-11-29',
            'start_time' => '18:00',
            'end_time' => '19:00',
            'customer_name' => 'Pak Hendra',
        ])
        ->assertSessionHasErrors('start_time');

    // Non-conflicting walk-in stored in blocked_slots
    $this->actingAs($admin)
        ->post(route('admin.bookings.walk-in'), [
            'field_id' => $field->id,
            'date' => '2026-11-29',
            'start_time' => '19:00',
            'end_time' => '21:00',
            'customer_name' => 'Pak Hendra',
        ])
        ->assertRedirect(route('admin.bookings.index'));

    $blocked = BlockedSlot::query()->first();
    expect($blocked)->not->toBeNull()
        ->and($blocked->reason)->toBe('Walk-in: Pak Hendra')
        ->and($blocked->created_by)->toBe($admin->id);
});

it('validates walk-in round hours, active field, non-past date, and operational hours', function () {
    Carbon::setTestNow(Carbon::parse('2026-11-29 10:00:00', 'Asia/Jakarta'));

    $admin = User::factory()->admin()->create();
    $activeField = Field::factory()->create([
        'open_time' => '08:00:00',
        'close_time' => '22:00:00',
        'is_active' => true,
    ]);
    $inactiveField = Field::factory()->inactive()->create([
        'open_time' => '08:00:00',
        'close_time' => '22:00:00',
    ]);

    // Non-round hours rejected
    $this->actingAs($admin)
        ->post(route('admin.bookings.walk-in'), [
            'field_id' => $activeField->id,
            'date' => '2026-11-29',
            'start_time' => '10:30',
            'end_time' => '11:45',
            'customer_name' => 'Pak Budi',
        ])
        ->assertSessionHasErrors(['start_time', 'end_time']);

    // Inactive field rejected
    $this->actingAs($admin)
        ->post(route('admin.bookings.walk-in'), [
            'field_id' => $inactiveField->id,
            'date' => '2026-11-29',
            'start_time' => '10:00',
            'end_time' => '11:00',
            'customer_name' => 'Pak Budi',
        ])
        ->assertSessionHasErrors('field_id');

    // Past date rejected
    $this->actingAs($admin)
        ->post(route('admin.bookings.walk-in'), [
            'field_id' => $activeField->id,
            'date' => '2026-11-28',
            'start_time' => '10:00',
            'end_time' => '11:00',
            'customer_name' => 'Pak Budi',
        ])
        ->assertSessionHasErrors('date');

    // Outside operational hours (before open_time) rejected
    $this->actingAs($admin)
        ->post(route('admin.bookings.walk-in'), [
            'field_id' => $activeField->id,
            'date' => '2026-11-30',
            'start_time' => '07:00',
            'end_time' => '09:00',
            'customer_name' => 'Pak Budi',
        ])
        ->assertSessionHasErrors('start_time');

    // Outside operational hours (after close_time) rejected
    $this->actingAs($admin)
        ->post(route('admin.bookings.walk-in'), [
            'field_id' => $activeField->id,
            'date' => '2026-11-30',
            'start_time' => '21:00',
            'end_time' => '23:00',
            'customer_name' => 'Pak Budi',
        ])
        ->assertSessionHasErrors('start_time');

    // Same-day past start_time rejected
    $this->actingAs($admin)
        ->post(route('admin.bookings.walk-in'), [
            'field_id' => $activeField->id,
            'date' => '2026-11-29',
            'start_time' => '10:00',
            'end_time' => '11:00',
            'customer_name' => 'Pak Budi',
        ])
        ->assertSessionHasErrors('start_time');

    expect(BlockedSlot::query()->count())->toBe(0);
});
