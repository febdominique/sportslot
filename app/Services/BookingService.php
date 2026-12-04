<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Exceptions\SlotNotAvailableException;
use App\Models\BlockedSlot;
use App\Models\Booking;
use App\Models\BookingSlot;
use App\Models\Field;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use InvalidArgumentException;

class BookingService
{
    public function __construct(
        private readonly PricingService $pricingService,
        private readonly PaymentService $paymentService,
    ) {}

    public function create(
        User $user,
        Field|int $field,
        string $bookingDate,
        string $startTime,
        string $endTime,
        ?string $notes = null
    ): Booking {
        $timezone = config('app.timezone', 'Asia/Jakarta');
        $now = now($timezone);
        $fieldId = $field instanceof Field ? $field->id : $field;

        $dateString = Carbon::parse($bookingDate, $timezone)->toDateString();
        $startAt = Carbon::parse($dateString.' '.$startTime, $timezone);
        $endAt = Carbon::parse($dateString.' '.$endTime, $timezone);

        if ($startAt->minute !== 0 || $startAt->second !== 0 || $endAt->minute !== 0 || $endAt->second !== 0) {
            throw new SlotNotAvailableException('Slot booking harus menggunakan jam bulat (menit 00).');
        }

        if ($endAt->lte($startAt) || ! $endAt->isSameDay($startAt)) {
            throw new SlotNotAvailableException('Rentang waktu booking tidak valid.');
        }

        $hours = $startAt->diffInHours($endAt);
        if ($hours < 1 || $hours > 3) {
            throw new SlotNotAvailableException('Durasi booking harus antara 1 sampai 3 jam berurutan.');
        }

        if ($startAt->lte($now)) {
            throw new SlotNotAvailableException('Slot waktu yang sudah lewat tidak dapat dipesan.');
        }

        $startHis = $startAt->format('H:i:s');
        $endHis = $endAt->format('H:i:s');

        return DB::transaction(function () use ($user, $fieldId, $dateString, $startHis, $endHis, $notes, $now): Booking {
            $lockedField = Field::query()->lockForUpdate()->findOrFail($fieldId);

            if (! $lockedField->is_active) {
                throw new SlotNotAvailableException('Lapangan sedang tidak aktif.');
            }

            if ($startHis < $lockedField->open_time || $endHis > $lockedField->close_time) {
                throw new SlotNotAvailableException('Jam yang dipilih berada di luar jam operasional lapangan.');
            }

            $isBlocked = BlockedSlot::query()
                ->where('field_id', $lockedField->id)
                ->overlapping($dateString, $startHis, $endHis)
                ->exists();

            if ($isBlocked) {
                throw new SlotNotAvailableException('Slot yang dipilih sedang diblokir oleh pengelola.');
            }

            BookingSlot::query()
                ->where('field_id', $lockedField->id)
                ->where('booking_date', $dateString)
                ->whereHas('booking', fn ($query) => $query->expiredPending($now))
                ->delete();

            $hasConflict = Booking::query()
                ->where('field_id', $lockedField->id)
                ->holdingSlot($now)
                ->overlapping($dateString, $startHis, $endHis)
                ->exists();

            if ($hasConflict) {
                throw new SlotNotAvailableException('Maaf, slot yang dipilih baru saja dipesan pengguna lain.');
            }

            try {
                $totalPrice = $this->pricingService->calculateTotal($lockedField, $dateString, $startHis, $endHis);
            } catch (InvalidArgumentException $exception) {
                throw new SlotNotAvailableException($exception->getMessage());
            }

            $booking = Booking::query()->create([
                'booking_code' => $this->generateBookingCode($now),
                'user_id' => $user->id,
                'field_id' => $lockedField->id,
                'booking_date' => $dateString,
                'start_time' => $startHis,
                'end_time' => $endHis,
                'total_price' => $totalPrice,
                'status' => BookingStatus::Pending,
                'expires_at' => $now->copy()->addMinutes(15),
                'notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : null,
            ]);

            try {
                $booking->reserveSlots();
            } catch (UniqueConstraintViolationException) {
                throw new SlotNotAvailableException('Maaf, slot yang dipilih baru saja dipesan pengguna lain.');
            }

            return $booking->load('field');
        });
    }

    public function cancelBooking(Booking $booking, User $actor): Booking
    {
        $timezone = config('app.timezone', 'Asia/Jakarta');
        $now = now($timezone);
        $pendingOrderIds = [];

        $cancelled = DB::transaction(function () use ($booking, $actor, $timezone, $now, &$pendingOrderIds): Booking {
            $lockedBooking = Booking::query()->lockForUpdate()->findOrFail($booking->id);

            if (! in_array($lockedBooking->status, [BookingStatus::Pending, BookingStatus::Paid], true)) {
                throw new InvalidArgumentException('Booking dengan status ini tidak dapat dibatalkan.');
            }

            if (! $actor->isAdmin() && $lockedBooking->status === BookingStatus::Paid) {
                $startAt = Carbon::parse(
                    $lockedBooking->booking_date->toDateString().' '.$lockedBooking->start_time,
                    $timezone
                );

                if ($now->gt($startAt->copy()->subHours(24))) {
                    throw new InvalidArgumentException('Booking yang sudah dibayar hanya dapat dibatalkan maksimal 24 jam sebelum jadwal.');
                }
            }

            $previousStatus = $lockedBooking->status->value;
            $hasSettledPayment = $lockedBooking->payments()
                ->where('status', PaymentStatus::Settlement->value)
                ->exists();
            $needsRefundReview = $lockedBooking->status === BookingStatus::Paid || $hasSettledPayment;
            $pendingOrderIds = $lockedBooking->payments()
                ->where('status', PaymentStatus::Pending->value)
                ->pluck('order_id')
                ->all();

            $updateAttributes = [
                'status' => BookingStatus::Cancelled,
                'cancelled_at' => $now,
            ];

            if ($needsRefundReview) {
                $updateAttributes['needs_review'] = true;
            }

            $lockedBooking->update($updateAttributes);
            $lockedBooking->releaseSlots();

            $lockedBooking->payments()
                ->where('status', PaymentStatus::Pending->value)
                ->update(['status' => PaymentStatus::Failed->value]);

            Log::info('Booking cancelled', [
                'booking_code' => $lockedBooking->booking_code,
                'previous_status' => $previousStatus,
                'needs_review' => (bool) $lockedBooking->needs_review,
                'actor_id' => $actor->id,
                'actor_role' => $actor->role?->value,
            ]);

            return $lockedBooking->fresh(['field', 'latestPayment']);
        });

        $this->paymentService->expireOrCancelRemoteTransactions($pendingOrderIds, 'cancel');

        return $cancelled;
    }

    private function generateBookingCode(Carbon $now): string
    {
        do {
            $code = 'SS-'.$now->format('Ymd').'-'.Str::upper(Str::random(6));
        } while (Booking::query()->where('booking_code', $code)->exists());

        return $code;
    }
}
