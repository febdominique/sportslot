<?php

namespace App\Enums;

use Carbon\CarbonInterface;

enum DayType: string
{
    case Weekday = 'weekday';
    case Weekend = 'weekend';

    public function label(): string
    {
        return match ($this) {
            self::Weekday => 'Hari Kerja (Senin-Jumat)',
            self::Weekend => 'Akhir Pekan (Sabtu-Minggu)',
        };
    }

    public static function fromDate(CarbonInterface $date): self
    {
        return $date->isWeekend() ? self::Weekend : self::Weekday;
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
