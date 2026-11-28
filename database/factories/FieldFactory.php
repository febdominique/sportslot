<?php

namespace Database\Factories;

use App\Enums\SportType;
use App\Models\Field;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Field>
 */
class FieldFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Lapangan '.fake()->unique()->numberBetween(1, 99),
            'sport_type' => fake()->randomElement(SportType::cases()),
            'description' => fake()->sentence(12),
            'image' => null,
            'open_time' => '08:00:00',
            'close_time' => '23:00:00',
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
        ]);
    }

    public function futsal(): static
    {
        return $this->state(fn (array $attributes) => [
            'sport_type' => SportType::Futsal,
        ]);
    }

    public function badminton(): static
    {
        return $this->state(fn (array $attributes) => [
            'sport_type' => SportType::Badminton,
        ]);
    }
}
