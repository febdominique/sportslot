<?php

namespace App\Enums;

enum SportType: string
{
    case Futsal = 'futsal';
    case Badminton = 'badminton';

    public function label(): string
    {
        return match ($this) {
            self::Futsal => 'Futsal',
            self::Badminton => 'Badminton',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
