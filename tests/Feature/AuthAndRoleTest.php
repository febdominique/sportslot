<?php

use App\Models\Booking;
use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

test('guest is redirected to login on protected customer and admin routes', function (string $uri) {
    $this->get($uri)->assertRedirect(route('login', absolute: false));
})->with([
    '/fields',
    '/bookings',
    '/admin',
]);

test('guest is redirected to login when accessing a booking detail', function () {
    $booking = Booking::factory()->create();

    $this->get(route('bookings.show', $booking))
        ->assertRedirect(route('login', absolute: false));
});

test('customer receives 403 on admin routes with Indonesian error page', function () {
    $customer = User::factory()->customer()->create();

    $response = $this->actingAs($customer)->get('/admin');

    $response->assertForbidden()
        ->assertSee('Akses Ditolak');
});

test('admin can access admin dashboard', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->get('/admin')
        ->assertOk()
        ->assertSee('SportSlot Admin');
});

test('customer cannot view another customer booking', function () {
    $owner = User::factory()->customer()->create();
    $otherCustomer = User::factory()->customer()->create();
    $booking = Booking::factory()->for($owner)->create();

    $this->actingAs($otherCustomer)
        ->get(route('bookings.show', $booking))
        ->assertForbidden()
        ->assertSee('Akses Ditolak');
});

test('customer can view own booking and admin can view any booking', function () {
    $owner = User::factory()->customer()->create();
    $admin = User::factory()->admin()->create();
    $booking = Booking::factory()->for($owner)->create();

    $this->actingAs($owner)
        ->get(route('bookings.show', $booking))
        ->assertOk()
        ->assertSee($booking->booking_code);

    $this->actingAs($admin)
        ->get(route('bookings.show', $booking))
        ->assertOk()
        ->assertSee($booking->booking_code);
});

test('missing route renders Indonesian 404 page', function () {
    $this->get('/halaman-tidak-ada')
        ->assertNotFound()
        ->assertSee('Halaman Tidak Ditemukan');
});

test('landing page and flash messages render properly', function () {
    $this->get('/')
        ->assertOk()
        ->assertSee('SportSlot');

    $customer = User::factory()->customer()->create();

    $this->actingAs($customer)
        ->withSession(['success' => 'Booking berhasil dibuat.'])
        ->get('/fields')
        ->assertOk()
        ->assertSee('Booking berhasil dibuat.');
});

test('named rate limiters for login, checkout, and webhook are registered', function () {
    expect(RateLimiter::limiter('login'))->not->toBeNull()
        ->and(RateLimiter::limiter('checkout'))->not->toBeNull()
        ->and(RateLimiter::limiter('webhook'))->not->toBeNull();
});

test('server error renders Indonesian 500 page', function () {
    config()->set('app.debug', false);
    Route::get('/__test-error-500', fn () => abort(500));

    $this->get('/__test-error-500')
        ->assertStatus(500)
        ->assertSee('Terjadi Kesalahan Server');
});
