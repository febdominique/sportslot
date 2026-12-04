<?php

use App\Http\Controllers\Admin\BlockedSlotController;
use App\Http\Controllers\Admin\FieldController;
use App\Http\Controllers\Admin\FieldPriceController;
use App\Http\Controllers\ProfileController;
use App\Models\Booking;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
})->name('home');

Route::get('/dashboard', function (Request $request) {
    return redirect()->route($request->user()->homeRouteName());
})->middleware('auth')->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::get('/fields', function () {
        return view('fields.index');
    })->name('fields.index');

    Route::get('/bookings', function () {
        return view('bookings.index');
    })->name('bookings.index');

    Route::get('/bookings/{booking}', function (Booking $booking) {
        $booking->load(['field', 'latestPayment']);

        return view('bookings.show', compact('booking'));
    })->middleware('can:view,booking')->name('bookings.show');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

Route::middleware(['auth', 'role:admin'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get('/', function () {
            return view('admin.dashboard');
        })->name('dashboard');

        Route::resource('fields', FieldController::class)->except(['show']);
        Route::patch('/fields/{field}/toggle', [FieldController::class, 'toggle'])->name('fields.toggle');

        Route::resource('fields.prices', FieldPriceController::class)
            ->only(['index', 'store', 'update', 'destroy']);

        Route::resource('blocked-slots', BlockedSlotController::class)->except(['show']);

        Route::get('/bookings', function () {
            return view('admin.dashboard', ['section' => 'Kelola Booking']);
        })->name('bookings.index');
    });

require __DIR__.'/auth.php';
