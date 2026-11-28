<?php

namespace App\Console\Commands;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Models\Booking;
use App\Notifications\BookingExpired;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ExpirePendingBookings extends Command
{
    protected $signature = 'bookings:expire-pending';

    protected $description = 'Kedaluwarsakan booking pending yang melewati batas waktu pembayaran';

    public function handle(): int
    {
        $now = now(config('app.timezone', 'Asia/Jakarta'));
        $expiredIds = Booking::query()->expiredPending($now)->pluck('id');
        $processedCount = 0;

        foreach ($expiredIds as $bookingId) {
            DB::transaction(function () use ($bookingId, $now, &$processedCount): void {
                $booking = Booking::query()->lockForUpdate()->find($bookingId);

                if (
                    $booking === null
                    || $booking->status !== BookingStatus::Pending
                    || $booking->expires_at === null
                    || $booking->expires_at->gt($now)
                ) {
                    return;
                }

                $booking->update(['status' => BookingStatus::Expired]);

                $booking->payments()
                    ->where('status', PaymentStatus::Pending->value)
                    ->update(['status' => PaymentStatus::Expired->value]);

                $booking->loadMissing(['user', 'field']);
                $booking->user->notify(new BookingExpired($booking));

                Log::info('Booking auto-expired', ['booking_code' => $booking->booking_code]);
                $processedCount++;
            });
        }

        $this->info("Expired {$processedCount} pending booking(s).");

        return self::SUCCESS;
    }
}
