<?php

namespace App\Services;

use App\Models\BlockedSlot;
use App\Models\Booking;
use App\Models\Field;
use Carbon\Carbon;
use Carbon\CarbonInterface;

class AvailabilityService
{
    public const STATUS_AVAILABLE = 'available';

    public const STATUS_BOOKED = 'booked';

    public const STATUS_BLOCKED = 'blocked';

    public const STATUS_PAST = 'past';

    private const STATUS_LABELS = [
        self::STATUS_AVAILABLE => 'Tersedia',
        self::STATUS_BOOKED => 'Terisi',
        self::STATUS_BLOCKED => 'Diblokir',
        self::STATUS_PAST => 'Lewat Waktu',
    ];

    public function __construct(
        private readonly PricingService $pricingService,
    ) {}

    /**
     * @return list<array{
     *     start_time: string,
     *     end_time: string,
     *     label: string,
     *     price: int|null,
     *     status: string,
     *     status_label: string,
     *     is_available: bool
     * }>
     */
    public function getSlotsForDate(Field $field, CarbonInterface|string $date): array
    {
        $timezone = config('app.timezone', 'Asia/Jakarta');
        $now = now($timezone);
        $targetDate = $date instanceof CarbonInterface
            ? $date->copy()->setTimezone($timezone)->startOfDay()
            : Carbon::parse($date, $timezone)->startOfDay();
        $dateString = $targetDate->toDateString();

        $field->loadMissing('prices');

        $holdingBookings = Booking::query()
            ->where('field_id', $field->id)
            ->where('booking_date', $dateString)
            ->holdingSlot($now)
            ->get(['id', 'start_time', 'end_time']);

        $blockedSlots = BlockedSlot::query()
            ->where('field_id', $field->id)
            ->where('date', $dateString)
            ->get(['id', 'start_time', 'end_time']);

        $cursor = Carbon::parse($dateString.' '.$field->open_time, $timezone);
        $closeDateTime = Carbon::parse($dateString.' '.$field->close_time, $timezone);
        $slots = [];

        while ($cursor->copy()->addHour()->lte($closeDateTime)) {
            $slotEnd = $cursor->copy()->addHour();
            $startHis = $cursor->format('H:i:s');
            $endHis = $slotEnd->format('H:i:s');

            $status = $this->resolveStatus($cursor, $startHis, $endHis, $now, $blockedSlots, $holdingBookings);

            $slots[] = [
                'start_time' => $cursor->format('H:i'),
                'end_time' => $slotEnd->format('H:i'),
                'label' => $cursor->format('H:i').' - '.$slotEnd->format('H:i'),
                'price' => $this->pricingService->getSlotPrice($field, $targetDate, $startHis, $endHis),
                'status' => $status,
                'status_label' => self::STATUS_LABELS[$status],
                'is_available' => $status === self::STATUS_AVAILABLE,
            ];

            $cursor = $slotEnd;
        }

        return $slots;
    }

    private function resolveStatus(
        CarbonInterface $slotStart,
        string $startHis,
        string $endHis,
        CarbonInterface $now,
        iterable $blockedSlots,
        iterable $holdingBookings
    ): string {
        if ($slotStart->lte($now)) {
            return self::STATUS_PAST;
        }

        foreach ($blockedSlots as $blocked) {
            if ($blocked->start_time < $endHis && $blocked->end_time > $startHis) {
                return self::STATUS_BLOCKED;
            }
        }

        foreach ($holdingBookings as $booking) {
            if ($booking->start_time < $endHis && $booking->end_time > $startHis) {
                return self::STATUS_BOOKED;
            }
        }

        return self::STATUS_AVAILABLE;
    }
}
