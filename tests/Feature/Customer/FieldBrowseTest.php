<?php

use App\Enums\DayType;
use App\Models\BlockedSlot;
use App\Models\Booking;
use App\Models\Field;
use App\Models\FieldPrice;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

afterEach(function () {
    Carbon::setTestNow();
});

it('shows only active fields with eager-loaded prices on customer catalog', function () {
    $customer = User::factory()->customer()->create();

    $activeFutsal = Field::factory()->futsal()->create(['name' => 'Lapangan Aktif Alpha']);
    $inactiveField = Field::factory()->inactive()->create(['name' => 'Lapangan Nonaktif Beta']);

    FieldPrice::factory()->for($activeFutsal)->create([
        'day_type' => DayType::Weekday,
        'start_time' => '08:00:00',
        'end_time' => '17:00:00',
        'price' => 125000,
    ]);

    DB::flushQueryLog();
    DB::enableQueryLog();

    $response = $this->actingAs($customer)->get(route('fields.index'));

    $response->assertOk()
        ->assertSee('Lapangan Aktif Alpha')
        ->assertSee('Rp 125.000')
        ->assertDontSee('Lapangan Nonaktif Beta');

    // Pagination count + fields query + eager-loaded prices = 3 queries
    expect(count(DB::getQueryLog()))->toBeLessThanOrEqual(4);
});

it('returns 404 when customer visits inactive field detail', function () {
    $customer = User::factory()->customer()->create();
    $inactiveField = Field::factory()->inactive()->create();

    $this->actingAs($customer)
        ->get(route('fields.show', $inactiveField))
        ->assertNotFound();
});

it('renders field detail with date picker, prices, and disabled non-available slots', function () {
    $now = Carbon::parse('2026-11-28 09:30:00', 'Asia/Jakarta');
    Carbon::setTestNow($now);

    $customer = User::factory()->customer()->create();
    $field = Field::factory()->create([
        'name' => 'Futsal Utama',
        'open_time' => '08:00:00',
        'close_time' => '20:00:00',
    ]);

    FieldPrice::factory()->for($field)->create([
        'day_type' => DayType::Weekend,
        'start_time' => '08:00:00',
        'end_time' => '17:00:00',
        'price' => 150000,
    ]);
    FieldPrice::factory()->for($field)->create([
        'day_type' => DayType::Weekend,
        'start_time' => '17:00:00',
        'end_time' => '20:00:00',
        'price' => 220000,
    ]);

    BlockedSlot::factory()->for($field)->create([
        'date' => '2026-11-28',
        'start_time' => '11:00:00',
        'end_time' => '12:00:00',
    ]);

    Booking::factory()->pending()->for($field)->create([
        'booking_date' => '2026-11-28',
        'start_time' => '12:00:00',
        'end_time' => '13:00:00',
        'expires_at' => $now->copy()->addMinutes(10),
    ]);

    $response = $this->actingAs($customer)
        ->get(route('fields.show', ['field' => $field, 'date' => '2026-11-28']));

    $response->assertOk()
        ->assertSee('Futsal Utama')
        ->assertSee('Rp 150.000')
        ->assertSee('Rp 220.000')
        ->assertSee('Lewat Waktu')
        ->assertSee('Diblokir')
        ->assertSee('Terisi')
        ->assertSee('Tersedia');
});
