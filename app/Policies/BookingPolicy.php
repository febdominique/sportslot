<?php

namespace App\Policies;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\User;
use Carbon\Carbon;

class BookingPolicy
{
    public function view(User $user, Booking $booking): bool
    {
        return $user->isAdmin() || $booking->user_id === $user->id;
    }

    public function pay(User $user, Booking $booking): bool
    {
        if ($booking->user_id !== $user->id) {
            return false;
        }

        if ($booking->status !== BookingStatus::Pending) {
            return false;
        }

        return $booking->expires_at !== null && $booking->expires_at->isFuture();
    }

    public function cancel(User $user, Booking $booking): bool
    {
        if ($user->isAdmin()) {
            return in_array($booking->status, [BookingStatus::Pending, BookingStatus::Paid], true);
        }

        if ($booking->user_id !== $user->id) {
            return false;
        }

        if ($booking->status === BookingStatus::Pending) {
            return true;
        }

        if ($booking->status !== BookingStatus::Paid || $booking->booking_date === null) {
            return false;
        }

        $startAt = Carbon::parse(
            $booking->booking_date->toDateString().' '.$booking->start_time,
            config('app.timezone')
        );

        return now()->lessThanOrEqualTo($startAt->subHours(24));
    }

    public function invoice(User $user, Booking $booking): bool
    {
        if ($booking->status !== BookingStatus::Paid) {
            return false;
        }

        return $user->isAdmin() || $booking->user_id === $user->id;
    }
}
