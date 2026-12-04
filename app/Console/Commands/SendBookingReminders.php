<?php

namespace App\Console\Commands;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Notifications\BookingReminder;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class SendBookingReminders extends Command
{
    protected $signature = 'bookings:send-reminders';

    protected $description = 'Kirim pengingat email H-2 jam untuk booking paid yang belum dikirim pengingat';

    public function handle(): int
    {
        $timezone = config('app.timezone', 'Asia/Jakarta');
        $now = now($timezone);
        $windowEnd = $now->copy()->addHours(2);

        $candidateIds = Booking::query()
            ->where('status', BookingStatus::Paid->value)
            ->whereNull('reminder_sent_at')
            ->whereBetween('booking_date', [$now->toDateString(), $windowEnd->toDateString()])
            ->pluck('id');

        $sentCount = 0;

        foreach ($candidateIds as $bookingId) {
            DB::transaction(function () use ($bookingId, $now, $windowEnd, $timezone, &$sentCount): void {
                $booking = Booking::query()->lockForUpdate()->find($bookingId);

                if (
                    $booking === null
                    || $booking->status !== BookingStatus::Paid
                    || $booking->reminder_sent_at !== null
                    || $booking->booking_date === null
                ) {
                    return;
                }

                $startAt = Carbon::parse($booking->booking_date->toDateString().' '.$booking->start_time, $timezone);
                if ($startAt->lte($now) || $startAt->gt($windowEnd)) {
                    return;
                }

                $booking->update(['reminder_sent_at' => $now]);
                $booking->loadMissing(['user', 'field']);
                $booking->user->notify(new BookingReminder($booking));

                $sentCount++;
            });
        }

        $this->info("Sent {$sentCount} booking reminder(s).");

        return self::SUCCESS;
    }
}
