<?php

use App\Models\Booking;
use App\Models\Payment;
use App\Models\User;

it('downloads PDF invoice for paid booking owned by customer or accessed by admin', function () {
    $owner = User::factory()->customer()->create();
    $admin = User::factory()->admin()->create();
    $booking = Booking::factory()->paid()->for($owner)->create(['total_price' => 240000]);
    Payment::factory()->settlement()->for($booking)->create(['gross_amount' => 240000]);

    $ownerResponse = $this->actingAs($owner)->get(route('bookings.invoice', $booking));
    $ownerResponse->assertOk()
        ->assertHeader('content-type', 'application/pdf');

    $adminResponse = $this->actingAs($admin)->get(route('bookings.invoice', $booking));
    $adminResponse->assertOk()
        ->assertHeader('content-type', 'application/pdf');
});

it('forbids invoice download for pending booking or another customer', function () {
    $owner = User::factory()->customer()->create();
    $other = User::factory()->customer()->create();

    $paidBooking = Booking::factory()->paid()->for($owner)->create();
    $pendingBooking = Booking::factory()->pending()->for($owner)->create();

    $this->actingAs($other)->get(route('bookings.invoice', $paidBooking))->assertForbidden();
    $this->actingAs($owner)->get(route('bookings.invoice', $pendingBooking))->assertForbidden();
});
