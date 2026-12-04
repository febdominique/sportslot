<?php

use App\Models\Booking;
use App\Models\Payment;
use App\Models\User;
use App\Services\InvoiceService;

it('downloads PDF invoice for paid booking owned by customer or accessed by admin', function () {
    $owner = User::factory()->customer()->create();
    $admin = User::factory()->admin()->create();
    $booking = Booking::factory()->paid()->for($owner)->create([
        'booking_code' => 'SS-20261204-PAID01',
        'total_price' => 240000,
    ]);
    Payment::factory()->settlement()->for($booking)->create(['gross_amount' => 240000]);

    $ownerResponse = $this->actingAs($owner)->get(route('bookings.invoice', $booking));
    $ownerResponse->assertOk()
        ->assertHeader('content-type', 'application/pdf')
        ->assertHeader('content-disposition', 'attachment; filename=invoice-SS-20261204-PAID01.pdf');

    expect($ownerResponse->getContent())->toStartWith('%PDF-');

    $adminResponse = $this->actingAs($admin)->get(route('bookings.invoice', $booking));
    $adminResponse->assertOk()
        ->assertHeader('content-type', 'application/pdf');

    expect($adminResponse->getContent())->toStartWith('%PDF-');
});

it('forbids invoice download for another customer and redirects guests to login', function () {
    $owner = User::factory()->customer()->create();
    $other = User::factory()->customer()->create();
    $paidBooking = Booking::factory()->paid()->for($owner)->create();

    $this->get(route('bookings.invoice', $paidBooking))
        ->assertRedirect(route('login'));

    $this->actingAs($other)
        ->get(route('bookings.invoice', $paidBooking))
        ->assertForbidden();
});

it('forbids invoice download for non-paid booking statuses even for owner or admin', function (string $factoryState) {
    $owner = User::factory()->customer()->create();
    $admin = User::factory()->admin()->create();
    $booking = Booking::factory()->{$factoryState}()->for($owner)->create();

    $this->actingAs($owner)->get(route('bookings.invoice', $booking))->assertForbidden();
    $this->actingAs($admin)->get(route('bookings.invoice', $booking))->assertForbidden();
})->with(['pending', 'expired', 'cancelled', 'completed']);

it('generates unique invoice numbers formatted from booking codes', function () {
    $bookingA = Booking::factory()->paid()->create(['booking_code' => 'SS-20261204-AAAA11']);
    $bookingB = Booking::factory()->paid()->create(['booking_code' => 'SS-20261204-BBBB22']);

    $service = app(InvoiceService::class);

    $invoiceA = $service->invoiceNumber($bookingA);
    $invoiceB = $service->invoiceNumber($bookingB);

    expect($invoiceA)->toBe('INV-SS-20261204-AAAA11')
        ->and($invoiceB)->toBe('INV-SS-20261204-BBBB22')
        ->and($invoiceA)->not->toBe($invoiceB);
});
