<?php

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

        Route::get('/fields', function () {
            return view('admin.dashboard', ['section' => 'Kelola Lapangan']);
        })->name('fields.index');

        Route::get('/blocked-slots', function () {
            return view('admin.dashboard', ['section' => 'Blokir Slot']);
        })->name('blocked-slots.index');

        Route::get('/bookings', function () {
            return view('admin.dashboard', ['section' => 'Kelola Booking']);
        })->name('bookings.index');
    });

require __DIR__.'/auth.php';
