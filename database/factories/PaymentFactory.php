<?php

namespace Database\Factories;

use App\Enums\PaymentStatus;
use App\Models\Booking;
use App\Models\Payment;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'booking_id' => Booking::factory(),
            'order_id' => 'PAY-'.now()->format('YmdHis').'-'.Str::upper(Str::random(6)),
            'snap_token' => Str::uuid()->toString(),
            'payment_type' => null,
            'gross_amount' => 120000,
            'status' => PaymentStatus::Pending,
            'paid_at' => null,
            'raw_response' => null,
        ];
    }

    public function pending(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => PaymentStatus::Pending,
            'paid_at' => null,
        ]);
    }

    public function settlement(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => PaymentStatus::Settlement,
            'payment_type' => 'qris',
            'paid_at' => now(),
        ]);
    }

    public function failed(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => PaymentStatus::Failed,
            'paid_at' => null,
        ]);
    }

    public function expired(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => PaymentStatus::Expired,
            'paid_at' => null,
        ]);
    }
}
