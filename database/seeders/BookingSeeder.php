<?php

namespace Database\Seeders;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Models\BlockedSlot;
use App\Models\Booking;
use App\Models\Field;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Database\Seeder;

class BookingSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::query()->where('role', UserRole::Admin->value)->firstOrFail();
        $customers = User::query()->where('role', UserRole::Customer->value)->orderBy('id')->get();
        $fields = Field::query()->orderBy('id')->get();

        $tomorrow = now()->addDay()->toDateString();
        $yesterday = now()->subDay()->toDateString();

        // 1. Paid booking (2 hours)
        $paidBooking = Booking::query()->create([
            'booking_code' => 'SS-SEED-PAID01',
            'user_id' => $customers[0]->id,
            'field_id' => $fields[0]->id,
            'booking_date' => $tomorrow,
            'start_time' => '18:00:00',
            'end_time' => '20:00:00',
            'total_price' => 360000,
            'status' => BookingStatus::Paid,
            'expires_at' => null,
            'notes' => 'Bawa rompi sendiri',
        ]);

        Payment::query()->create([
            'booking_id' => $paidBooking->id,
            'order_id' => 'PAY-SEED-PAID01',
            'snap_token' => 'seed-snap-paid-01',
            'payment_type' => 'qris',
            'gross_amount' => 360000,
            'status' => PaymentStatus::Settlement,
            'paid_at' => now()->subHours(2),
            'raw_response' => ['transaction_status' => 'settlement', 'payment_type' => 'qris'],
        ]);

        // 2. Active pending booking (holding slot)
        $pendingBooking = Booking::query()->create([
            'booking_code' => 'SS-SEED-PEND01',
            'user_id' => $customers[1]->id,
            'field_id' => $fields[1]->id,
            'booking_date' => $tomorrow,
            'start_time' => '19:00:00',
            'end_time' => '21:00:00',
            'total_price' => 330000,
            'status' => BookingStatus::Pending,
            'expires_at' => now()->addMinutes(12),
        ]);

        Payment::query()->create([
            'booking_id' => $pendingBooking->id,
            'order_id' => 'PAY-SEED-PEND01',
            'snap_token' => 'seed-snap-pend-01',
            'gross_amount' => 330000,
            'status' => PaymentStatus::Pending,
        ]);

        // 3. Expired booking
        $expiredBooking = Booking::query()->create([
            'booking_code' => 'SS-SEED-EXPR01',
            'user_id' => $customers[2]->id,
            'field_id' => $fields[2]->id,
            'booking_date' => $tomorrow,
            'start_time' => '10:00:00',
            'end_time' => '11:00:00',
            'total_price' => 60000,
            'status' => BookingStatus::Expired,
            'expires_at' => now()->subMinutes(30),
        ]);

        Payment::query()->create([
            'booking_id' => $expiredBooking->id,
            'order_id' => 'PAY-SEED-EXPR01',
            'snap_token' => 'seed-snap-expr-01',
            'gross_amount' => 60000,
            'status' => PaymentStatus::Expired,
        ]);

        // 4. Completed booking (yesterday)
        $completedBooking = Booking::query()->create([
            'booking_code' => 'SS-SEED-COMP01',
            'user_id' => $customers[0]->id,
            'field_id' => $fields[2]->id,
            'booking_date' => $yesterday,
            'start_time' => '17:00:00',
            'end_time' => '19:00:00',
            'total_price' => 180000,
            'status' => BookingStatus::Completed,
            'expires_at' => null,
        ]);

        Payment::query()->create([
            'booking_id' => $completedBooking->id,
            'order_id' => 'PAY-SEED-COMP01',
            'snap_token' => 'seed-snap-comp-01',
            'payment_type' => 'bank_transfer',
            'gross_amount' => 180000,
            'status' => PaymentStatus::Settlement,
            'paid_at' => now()->subDays(2),
            'raw_response' => ['transaction_status' => 'settlement', 'payment_type' => 'bank_transfer'],
        ]);

        // 5. Cancelled booking
        Booking::query()->create([
            'booking_code' => 'SS-SEED-CANC01',
            'user_id' => $customers[1]->id,
            'field_id' => $fields[3]->id,
            'booking_date' => $tomorrow,
            'start_time' => '15:00:00',
            'end_time' => '16:00:00',
            'total_price' => 60000,
            'status' => BookingStatus::Cancelled,
            'expires_at' => null,
            'cancelled_at' => now()->subHour(),
            'notes' => 'Jadwal tim berubah',
        ]);

        // 6. Sample blocked slots (maintenance & walk-in)
        BlockedSlot::query()->create([
            'field_id' => $fields[0]->id,
            'date' => $tomorrow,
            'start_time' => '12:00:00',
            'end_time' => '13:00:00',
            'reason' => 'Perawatan rutin rumput sintetis',
            'created_by' => $admin->id,
        ]);

        BlockedSlot::query()->create([
            'field_id' => $fields[3]->id,
            'date' => $tomorrow,
            'start_time' => '20:00:00',
            'end_time' => '22:00:00',
            'reason' => 'Walk-in pelanggan reguler (Pak Hendra)',
            'created_by' => $admin->id,
        ]);
    }
}
