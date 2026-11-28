<?php

namespace App\Models;

use App\Enums\DayType;
use Carbon\Carbon;
use Database\Factories\FieldPriceFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FieldPrice extends Model
{
    /** @use HasFactory<FieldPriceFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'field_id',
        'day_type',
        'start_time',
        'end_time',
        'price',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'day_type' => DayType::class,
            'price' => 'integer',
        ];
    }

    public function field(): BelongsTo
    {
        return $this->belongsTo(Field::class);
    }

    public function scopeForDayType(Builder $query, DayType $dayType): Builder
    {
        return $query->where('day_type', $dayType->value);
    }

    public function scopeOverlappingTime(Builder $query, string $startTime, string $endTime): Builder
    {
        $start = Carbon::parse($startTime)->format('H:i:s');
        $end = Carbon::parse($endTime)->format('H:i:s');

        return $query->where('start_time', '<', $end)
            ->where('end_time', '>', $start);
    }
}
