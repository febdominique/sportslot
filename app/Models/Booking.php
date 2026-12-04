<?php

namespace App\Models;

use App\Enums\BookingStatus;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Database\Factories\BookingFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Booking extends Model
{
    /** @use HasFactory<BookingFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'booking_code',
        'user_id',
        'field_id',
        'booking_date',
        'start_time',
        'end_time',
        'total_price',
        'status',
        'expires_at',
        'cancelled_at',
        'needs_review',
        'reminder_sent_at',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'total_price' => 'integer',
            'status' => BookingStatus::class,
            'expires_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'needs_review' => 'boolean',
            'reminder_sent_at' => 'datetime',
        ];
    }

    /**
     * Store booking_date consistently as Y-m-d so equality queries match MySQL and SQLite indexes.
     */
    protected function bookingDate(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value) => $value ? Carbon::parse($value)->startOfDay() : null,
            set: fn (CarbonInterface|string|null $value) => $value ? Carbon::parse($value)->toDateString() : null,
        );
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function field(): BelongsTo
    {
        return $this->belongsTo(Field::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function latestPayment(): HasOne
    {
        return $this->hasOne(Payment::class)->latestOfMany();
    }

    public function slots(): HasMany
    {
        return $this->hasMany(BookingSlot::class);
    }

    public function reserveSlots(): void
    {
        if ($this->booking_date === null) {
            return;
        }

        $dateString = $this->booking_date->toDateString();
        $cursor = Carbon::parse($dateString.' '.$this->start_time);
        $end = Carbon::parse($dateString.' '.$this->end_time);
        $now = now();
        $rows = [];

        while ($cursor->lt($end)) {
            $rows[] = [
                'booking_id' => $this->id,
                'field_id' => $this->field_id,
                'booking_date' => $dateString,
                'start_time' => $cursor->format('H:i:s'),
                'created_at' => $now,
                'updated_at' => $now,
            ];
            $cursor->addHour();
        }

        if ($rows !== []) {
            BookingSlot::query()->insert($rows);
        }
    }

    public function releaseSlots(): void
    {
        $this->slots()->delete();
    }

    public function scopeOverlapping(
        Builder $query,
        CarbonInterface|string $date,
        string $startTime,
        string $endTime
    ): Builder {
        $normalizedDate = Carbon::parse($date)->toDateString();
        $start = Carbon::parse($startTime)->format('H:i:s');
        $end = Carbon::parse($endTime)->format('H:i:s');

        return $query->where('booking_date', $normalizedDate)
            ->where('start_time', '<', $end)
            ->where('end_time', '>', $start);
    }

    public function scopeHoldingSlot(Builder $query, ?CarbonInterface $now = null): Builder
    {
        $referenceTime = $now ?? now();

        return $query->where(function (Builder $subQuery) use ($referenceTime): void {
            $subQuery->where('status', BookingStatus::Paid->value)
                ->orWhere(function (Builder $pendingQuery) use ($referenceTime): void {
                    $pendingQuery->where('status', BookingStatus::Pending->value)
                        ->where('expires_at', '>', $referenceTime);
                });
        });
    }

    public function scopeExpiredPending(Builder $query, ?CarbonInterface $now = null): Builder
    {
        $referenceTime = $now ?? now();

        return $query->where('status', BookingStatus::Pending->value)
            ->where('expires_at', '<=', $referenceTime);
    }
}
