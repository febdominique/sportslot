<?php

use App\Http\Controllers\Admin\BlockedSlotController;
use App\Http\Controllers\Admin\BookingController as AdminBookingController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\FieldController as AdminFieldController;
use App\Http\Controllers\Admin\FieldPriceController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\FieldController;
use App\Http\Controllers\MidtransWebhookController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\ProfileController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
})->name('home');

Route::get('/dashboard', function (Request $request) {
    return redirect()->route($request->user()->homeRouteName());
})->middleware('auth')->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::get('/fields', [FieldController::class, 'index'])->name('fields.index');
    Route::get('/fields/{field}', [FieldController::class, 'show'])->name('fields.show');

    Route::get('/bookings', [BookingController::class, 'index'])->name('bookings.index');
    Route::post('/bookings', [BookingController::class, 'store'])
        ->middleware('throttle:checkout')
        ->name('bookings.store');
    Route::get('/bookings/{booking}', [BookingController::class, 'show'])
        ->middleware('can:view,booking')
        ->name('bookings.show');
    Route::post('/bookings/{booking}/cancel', [BookingController::class, 'cancel'])
        ->middleware('can:cancel,booking')
        ->name('bookings.cancel');
    Route::get('/bookings/{booking}/pay', [PaymentController::class, 'show'])
        ->middleware(['can:pay,booking', 'throttle:checkout'])
        ->name('bookings.pay.show');
    Route::post('/bookings/{booking}/pay', [PaymentController::class, 'pay'])
        ->middleware(['can:pay,booking', 'throttle:checkout'])
        ->name('bookings.pay');
    Route::get('/payments/finish', [PaymentController::class, 'finish'])->name('payments.finish');
    Route::get('/payments/unfinish', [PaymentController::class, 'unfinish'])->name('payments.unfinish');
    Route::get('/payments/error', [PaymentController::class, 'error'])->name('payments.error');
    Route::get('/bookings/{booking}/invoice', [BookingController::class, 'invoice'])
        ->middleware('can:invoice,booking')
        ->name('bookings.invoice');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

Route::middleware(['auth', 'role:admin'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get('/', AdminDashboardController::class)->name('dashboard');

        Route::resource('fields', AdminFieldController::class)->except(['show']);
        Route::patch('/fields/{field}/toggle', [AdminFieldController::class, 'toggle'])->name('fields.toggle');

        Route::resource('fields.prices', FieldPriceController::class)
            ->only(['index', 'store', 'update', 'destroy']);

        Route::resource('blocked-slots', BlockedSlotController::class)->except(['show']);

        Route::get('/bookings', [AdminBookingController::class, 'index'])->name('bookings.index');
        Route::post('/bookings/walk-in', [AdminBookingController::class, 'walkIn'])->name('bookings.walk-in');
        Route::get('/bookings/{booking}', [AdminBookingController::class, 'show'])->name('bookings.show');
        Route::patch('/bookings/{booking}/status', [AdminBookingController::class, 'updateStatus'])->name('bookings.status');
        Route::patch('/bookings/{booking}/resolve-review', [AdminBookingController::class, 'resolveReview'])->name('bookings.resolve-review');
    });

Route::post('/midtrans/notification', MidtransWebhookController::class)
    ->middleware('throttle:webhook')
    ->name('midtrans.notification');

require __DIR__.'/auth.php';
