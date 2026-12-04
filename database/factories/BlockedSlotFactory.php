<?php

namespace Database\Factories;

use App\Models\BlockedSlot;
use App\Models\Field;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BlockedSlot>
 */
class BlockedSlotFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'field_id' => Field::factory(),
            'date' => now()->addDay()->toDateString(),
            'start_time' => '13:00:00',
            'end_time' => '14:00:00',
            'reason' => 'Perawatan lapangan',
            'created_by' => User::factory()->admin(),
        ];
    }
}
