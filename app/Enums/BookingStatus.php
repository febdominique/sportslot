<?php

namespace App\Enums;

enum BookingStatus: string
{
    case Pending = 'pending';
    case Paid = 'paid';
    case Expired = 'expired';
    case Cancelled = 'cancelled';
    case Completed = 'completed';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Menunggu Pembayaran',
            self::Paid => 'Dibayar',
            self::Expired => 'Kedaluwarsa',
            self::Cancelled => 'Dibatalkan',
            self::Completed => 'Selesai',
        };
    }

    public function badgeColor(): string
    {
        return match ($this) {
            self::Pending => 'amber',
            self::Paid => 'emerald',
            self::Expired => 'slate',
            self::Cancelled => 'rose',
            self::Completed => 'sky',
        };
    }

    public function isFinal(): bool
    {
        return match ($this) {
            self::Expired, self::Cancelled, self::Completed => true,
            self::Pending, self::Paid => false,
        };
    }

    public function holdsSlot(): bool
    {
        return match ($this) {
            self::Pending, self::Paid => true,
            self::Expired, self::Cancelled, self::Completed => false,
        };
    }

    public function canTransitionTo(self $target): bool
    {
        return match ($this) {
            self::Pending => in_array($target, [self::Paid, self::Expired, self::Cancelled], true),
            self::Paid => in_array($target, [self::Completed, self::Cancelled], true),
            self::Expired, self::Cancelled, self::Completed => false,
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
