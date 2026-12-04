<?php

namespace Database\Factories;

use App\Enums\DayType;
use App\Models\Field;
use App\Models\FieldPrice;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FieldPrice>
 */
class FieldPriceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'field_id' => Field::factory(),
            'day_type' => DayType::Weekday,
            'start_time' => '08:00:00',
            'end_time' => '17:00:00',
            'price' => 100000,
        ];
    }

    public function weekday(): static
    {
        return $this->state(fn (array $attributes) => [
            'day_type' => DayType::Weekday,
        ]);
    }

    public function weekend(): static
    {
        return $this->state(fn (array $attributes) => [
            'day_type' => DayType::Weekend,
            'price' => 140000,
        ]);
    }

    public function primeTime(): static
    {
        return $this->state(fn (array $attributes) => [
            'start_time' => '17:00:00',
            'end_time' => '22:00:00',
            'price' => 180000,
        ]);
    }
}
