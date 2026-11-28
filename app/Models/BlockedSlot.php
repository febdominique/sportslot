<?php

namespace App\Models;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Database\Factories\BlockedSlotFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BlockedSlot extends Model
{
    /** @use HasFactory<BlockedSlotFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'field_id',
        'date',
        'start_time',
        'end_time',
        'reason',
        'created_by',
    ];

    /**
     * Store date consistently as Y-m-d so equality queries match MySQL and SQLite indexes.
     */
    protected function date(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value) => $value ? Carbon::parse($value)->startOfDay() : null,
            set: fn (CarbonInterface|string|null $value) => $value ? Carbon::parse($value)->toDateString() : null,
        );
    }

    public function field(): BelongsTo
    {
        return $this->belongsTo(Field::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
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

        return $query->where('date', $normalizedDate)
            ->where('start_time', '<', $end)
            ->where('end_time', '>', $start);
    }
}
