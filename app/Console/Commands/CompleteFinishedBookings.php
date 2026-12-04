<?php

namespace App\Console\Commands;

use App\Enums\BookingStatus;
use App\Models\Booking;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class CompleteFinishedBookings extends Command
{
    protected $signature = 'bookings:complete-finished';

    protected $description = 'Tandai booking paid yang sudah melewati jam selesai sebagai completed';

    public function handle(): int
    {
        $timezone = config('app.timezone', 'Asia/Jakarta');
        $now = now($timezone);

        $candidateIds = Booking::query()
            ->where('status', BookingStatus::Paid->value)
            ->where('booking_date', '<=', $now->toDateString())
            ->pluck('id');

        $completedCount = 0;

        foreach ($candidateIds as $bookingId) {
            DB::transaction(function () use ($bookingId, $now, $timezone, &$completedCount): void {
                $booking = Booking::query()->lockForUpdate()->find($bookingId);

                if ($booking === null || $booking->status !== BookingStatus::Paid || $booking->booking_date === null) {
                    return;
                }

                $endAt = Carbon::parse($booking->booking_date->toDateString().' '.$booking->end_time, $timezone);
                if ($endAt->gt($now)) {
                    return;
                }

                $booking->update(['status' => BookingStatus::Completed]);
                $booking->releaseSlots();
                $completedCount++;
            });
        }

        $this->info("Completed {$completedCount} booking(s).");

        return self::SUCCESS;
    }
}
