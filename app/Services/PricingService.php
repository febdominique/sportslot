<?php

namespace App\Services;

use App\Enums\DayType;
use App\Models\Field;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use InvalidArgumentException;

class PricingService
{
    public function getSlotPrice(
        Field $field,
        CarbonInterface|string $date,
        string $startTime,
        ?string $endTime = null
    ): ?int {
        $timezone = config('app.timezone', 'Asia/Jakarta');
        $targetDate = $date instanceof CarbonInterface
            ? $date->copy()->setTimezone($timezone)
            : Carbon::parse($date, $timezone);

        $slotStart = Carbon::parse($targetDate->toDateString().' '.$startTime, $timezone);
        $slotEnd = $endTime !== null
            ? Carbon::parse($targetDate->toDateString().' '.$endTime, $timezone)
            : $slotStart->copy()->addHour();

        $dayType = DayType::fromDate($targetDate);
        $startString = $slotStart->format('H:i:s');
        $endString = $slotEnd->format('H:i:s');

        $field->loadMissing('prices');

        $matchedPrice = $field->prices
            ->where('day_type', $dayType)
            ->first(fn ($price) => $price->start_time <= $startString && $price->end_time >= $endString);

        return $matchedPrice?->price;
    }

    public function calculateTotal(
        Field $field,
        CarbonInterface|string $date,
        string $startTime,
        string $endTime
    ): int {
        $timezone = config('app.timezone', 'Asia/Jakarta');
        $dateString = $date instanceof CarbonInterface
            ? $date->copy()->setTimezone($timezone)->toDateString()
            : Carbon::parse($date, $timezone)->toDateString();

        $cursor = Carbon::parse($dateString.' '.$startTime, $timezone);
        $end = Carbon::parse($dateString.' '.$endTime, $timezone);

        if ($cursor->minute !== 0 || $cursor->second !== 0 || $end->minute !== 0 || $end->second !== 0) {
            throw new InvalidArgumentException('Slot waktu harus menggunakan jam bulat (menit 00).');
        }

        if ($end->lte($cursor)) {
            throw new InvalidArgumentException('Jam selesai harus lebih besar dari jam mulai.');
        }

        $field->loadMissing('prices');

        $total = 0;

        while ($cursor->lt($end)) {
            $slotEnd = $cursor->copy()->addHour();
            $slotPrice = $this->getSlotPrice($field, $cursor, $cursor->format('H:i:s'), $slotEnd->format('H:i:s'));

            if ($slotPrice === null) {
                throw new InvalidArgumentException(
                    "Tarif lapangan belum diatur untuk jam {$cursor->format('H:i')}–{$slotEnd->format('H:i')}."
                );
            }

            $total += $slotPrice;
            $cursor = $slotEnd;
        }

        return $total;
    }
}
