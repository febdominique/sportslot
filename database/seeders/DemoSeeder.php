<?php

namespace Database\Seeders;

use App\Enums\BookingStatus;
use App\Enums\DayType;
use App\Enums\PaymentStatus;
use App\Enums\SportType;
use App\Enums\UserRole;
use App\Models\BlockedSlot;
use App\Models\Booking;
use App\Models\Field;
use App\Models\FieldPrice;
use App\Models\Payment;
use App\Models\User;
use App\Services\PricingService;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Hash;

class DemoSeeder extends Seeder
{
    public function run(): void
    {
        $timezone = config('app.timezone', 'Asia/Jakarta');
        $now = now($timezone);
        $today = $now->copy()->startOfDay();

        $admin = $this->seedUser('admin@sportslot.test', 'Admin SportSlot', UserRole::Admin);

        $customers = collect([
            ['email' => 'rizky@sportslot.test', 'name' => 'Rizky Pratama'],
            ['email' => 'budi@sportslot.test', 'name' => 'Budi Santoso'],
            ['email' => 'citra@sportslot.test', 'name' => 'Citra Lestari'],
            ['email' => 'dimas@sportslot.test', 'name' => 'Dimas Wijaya'],
            ['email' => 'nadia@sportslot.test', 'name' => 'Nadia Kusuma'],
            ['email' => 'fajar@sportslot.test', 'name' => 'Fajar Nugroho'],
            ['email' => 'putri@sportslot.test', 'name' => 'Putri Maharani'],
            ['email' => 'hendra@sportslot.test', 'name' => 'Hendra Gunawan'],
        ])->map(fn (array $item) => $this->seedUser($item['email'], $item['name'], UserRole::Customer))->values();

        $fields = $this->seedFields();
        $pricingService = app(PricingService::class);
        $activeFields = $fields->where('is_active', true)->values();

        // 1. Historical Completed bookings across the last 29 days for realistic 30-day revenue chart
        $paymentMethods = ['qris', 'bank_transfer', 'gopay', 'shopeepay'];
        $histIndex = 1;

        for ($daysAgo = 29; $daysAgo >= 1; $daysAgo--) {
            $date = $today->copy()->subDays($daysAgo);
            $isWeekend = DayType::fromDate($date) === DayType::Weekend;
            $dailyBookings = $isWeekend ? 2 : ($daysAgo % 3 === 0 ? 2 : 1);

            for ($slotIdx = 0; $slotIdx < $dailyBookings; $slotIdx++) {
                $field = $activeFields[($daysAgo + $slotIdx) % $activeFields->count()];
                $customer = $customers[($daysAgo + $slotIdx * 2) % $customers->count()];
                $startHour = $slotIdx === 0 ? 17 + ($daysAgo % 3) : 10 + ($daysAgo % 4);
                $duration = ($daysAgo + $slotIdx) % 2 === 0 ? 2 : 1;
                $startTime = sprintf('%02d:00:00', $startHour);
                $endTime = sprintf('%02d:00:00', $startHour + $duration);

                $code = sprintf('SS-DEMO-H%03d', $histIndex);
                $orderId = sprintf('PAY-DEMO-H%03d', $histIndex);
                $method = $paymentMethods[$histIndex % count($paymentMethods)];
                $totalPrice = $pricingService->calculateTotal($field, $date, $startTime, $endTime);

                $this->upsertBookingWithPayment(
                    code: $code,
                    user: $customer,
                    field: $field,
                    date: $date->toDateString(),
                    startTime: $startTime,
                    endTime: $endTime,
                    totalPrice: $totalPrice,
                    status: BookingStatus::Completed,
                    expiresAt: null,
                    cancelledAt: null,
                    needsReview: false,
                    notes: $histIndex % 5 === 0 ? 'Latihan rutin tim kantor' : null,
                    paymentData: [
                        'order_id' => $orderId,
                        'snap_token' => 'demo-snap-hist-'.$histIndex,
                        'payment_type' => $method,
                        'status' => PaymentStatus::Settlement,
                        'paid_at' => $date->copy()->setTime(max(8, $startHour - 3), 15),
                        'raw_response' => [
                            'order_id' => $orderId,
                            'status_code' => '200',
                            'gross_amount' => $totalPrice.'.00',
                            'transaction_status' => 'settlement',
                            'payment_type' => $method,
                        ],
                    ],
                );

                $histIndex++;
            }
        }

        // 2. Today's bookings across all 5 active fields (mix of Paid, Completed, and active Pending)
        $todayDate = $today->toDateString();
        $todayScenarios = [
            // Futsal Arena A: 6h / 15h = 40%
            ['code' => 'SS-DEMO-TD01', 'field' => 0, 'customer' => 0, 'start' => '09:00:00', 'end' => '11:00:00', 'status' => BookingStatus::Completed, 'method' => 'qris', 'notes' => 'Sparring pagi komunitas'],
            ['code' => 'SS-DEMO-TD02', 'field' => 0, 'customer' => 1, 'start' => '18:00:00', 'end' => '20:00:00', 'status' => BookingStatus::Paid, 'method' => 'bank_transfer', 'notes' => 'Bawa rompi sendiri'],
            ['code' => 'SS-DEMO-TD03', 'field' => 0, 'customer' => 0, 'start' => '20:00:00', 'end' => '22:00:00', 'status' => BookingStatus::Pending, 'method' => null, 'notes' => 'Booking aktif menunggu bayar'],

            // Futsal Arena B: 5h / 15h = 33.3%
            ['code' => 'SS-DEMO-TD04', 'field' => 1, 'customer' => 2, 'start' => '14:00:00', 'end' => '16:00:00', 'status' => BookingStatus::Paid, 'method' => 'gopay', 'notes' => null],
            ['code' => 'SS-DEMO-TD05', 'field' => 1, 'customer' => 3, 'start' => '19:00:00', 'end' => '22:00:00', 'status' => BookingStatus::Paid, 'method' => 'qris', 'notes' => 'Turnamen internal divisi'],

            // Futsal Arena C (VIP): 4h / 15h = 26.7%
            ['code' => 'SS-DEMO-TD06', 'field' => 2, 'customer' => 4, 'start' => '16:00:00', 'end' => '18:00:00', 'status' => BookingStatus::Paid, 'method' => 'shopeepay', 'notes' => null],
            ['code' => 'SS-DEMO-TD07', 'field' => 2, 'customer' => 5, 'start' => '20:00:00', 'end' => '22:00:00', 'status' => BookingStatus::Pending, 'method' => null, 'notes' => null],

            // Badminton Court 1: 6h / 15h = 40%
            ['code' => 'SS-DEMO-TD08', 'field' => 3, 'customer' => 6, 'start' => '08:00:00', 'end' => '10:00:00', 'status' => BookingStatus::Completed, 'method' => 'qris', 'notes' => null],
            ['code' => 'SS-DEMO-TD09', 'field' => 3, 'customer' => 7, 'start' => '17:00:00', 'end' => '19:00:00', 'status' => BookingStatus::Paid, 'method' => 'bank_transfer', 'notes' => 'Sewa kok 1 slop di tempat'],
            ['code' => 'SS-DEMO-TD10', 'field' => 3, 'customer' => 0, 'start' => '19:00:00', 'end' => '21:00:00', 'status' => BookingStatus::Paid, 'method' => 'gopay', 'notes' => null],

            // Badminton Court 2: 3h / 15h = 20%
            ['code' => 'SS-DEMO-TD11', 'field' => 4, 'customer' => 1, 'start' => '18:00:00', 'end' => '21:00:00', 'status' => BookingStatus::Paid, 'method' => 'qris', 'notes' => null],
        ];

        foreach ($todayScenarios as $idx => $item) {
            $field = $activeFields[$item['field']];
            $customer = $customers[$item['customer']];
            $totalPrice = $pricingService->calculateTotal($field, $today, $item['start'], $item['end']);
            $isPending = $item['status'] === BookingStatus::Pending;

            $this->upsertBookingWithPayment(
                code: $item['code'],
                user: $customer,
                field: $field,
                date: $todayDate,
                startTime: $item['start'],
                endTime: $item['end'],
                totalPrice: $totalPrice,
                status: $item['status'],
                expiresAt: $isPending ? $now->copy()->addMinutes(12) : null,
                cancelledAt: null,
                needsReview: false,
                notes: $item['notes'],
                paymentData: [
                    'order_id' => 'PAY-'.substr($item['code'], 3),
                    'snap_token' => 'demo-snap-td-'.($idx + 1),
                    'payment_type' => $item['method'],
                    'status' => $isPending ? PaymentStatus::Pending : PaymentStatus::Settlement,
                    'paid_at' => $isPending ? null : $now->copy()->subHours(2),
                    'raw_response' => $isPending ? null : [
                        'order_id' => 'PAY-'.substr($item['code'], 3),
                        'status_code' => '200',
                        'gross_amount' => $totalPrice.'.00',
                        'transaction_status' => 'settlement',
                        'payment_type' => $item['method'],
                    ],
                ],
            );
        }

        // 3. Upcoming Paid booking (>24h away so Cancel + Invoice PDF are both available for Rizky)
        $twoDaysLater = $today->copy()->addDays(2);
        $rizkyUpcomingPrice = $pricingService->calculateTotal($activeFields[0], $twoDaysLater, '18:00:00', '20:00:00');
        $this->upsertBookingWithPayment(
            code: 'SS-DEMO-UP01',
            user: $customers[0],
            field: $activeFields[0],
            date: $twoDaysLater->toDateString(),
            startTime: '18:00:00',
            endTime: '20:00:00',
            totalPrice: $rizkyUpcomingPrice,
            status: BookingStatus::Paid,
            expiresAt: null,
            cancelledAt: null,
            needsReview: false,
            notes: 'Main bareng alumni',
            paymentData: [
                'order_id' => 'PAY-DEMO-UP01',
                'snap_token' => 'demo-snap-up-01',
                'payment_type' => 'bank_transfer',
                'status' => PaymentStatus::Settlement,
                'paid_at' => $now->copy()->subHours(1),
                'raw_response' => [
                    'order_id' => 'PAY-DEMO-UP01',
                    'status_code' => '200',
                    'gross_amount' => $rizkyUpcomingPrice.'.00',
                    'transaction_status' => 'settlement',
                    'payment_type' => 'bank_transfer',
                    'va_numbers' => [['bank' => 'bca', 'va_number' => '1234567890']],
                ],
            ],
        );

        // 4. Tomorrow Expired & Cancelled bookings
        $tomorrow = $today->copy()->addDay();
        $expiredPrice = $pricingService->calculateTotal($activeFields[3], $tomorrow, '10:00:00', '11:00:00');
        $this->upsertBookingWithPayment(
            code: 'SS-DEMO-EXP01',
            user: $customers[0],
            field: $activeFields[3],
            date: $tomorrow->toDateString(),
            startTime: '10:00:00',
            endTime: '11:00:00',
            totalPrice: $expiredPrice,
            status: BookingStatus::Expired,
            expiresAt: $now->copy()->subMinutes(25),
            cancelledAt: null,
            needsReview: false,
            notes: null,
            paymentData: [
                'order_id' => 'PAY-DEMO-EXP01',
                'snap_token' => 'demo-snap-exp-01',
                'payment_type' => null,
                'status' => PaymentStatus::Expired,
                'paid_at' => null,
                'raw_response' => ['transaction_status' => 'expire', 'status_code' => '202'],
            ],
        );

        $cancelledPrice = $pricingService->calculateTotal($activeFields[4], $tomorrow, '15:00:00', '16:00:00');
        $this->upsertBookingWithPayment(
            code: 'SS-DEMO-CAN01',
            user: $customers[2],
            field: $activeFields[4],
            date: $tomorrow->toDateString(),
            startTime: '15:00:00',
            endTime: '16:00:00',
            totalPrice: $cancelledPrice,
            status: BookingStatus::Cancelled,
            expiresAt: null,
            cancelledAt: $now->copy()->subHours(3),
            needsReview: false,
            notes: 'Jadwal tim bentrok dengan agenda lain',
            paymentData: [
                'order_id' => 'PAY-DEMO-CAN01',
                'snap_token' => 'demo-snap-can-01',
                'payment_type' => null,
                'status' => PaymentStatus::Failed,
                'paid_at' => null,
                'raw_response' => null,
            ],
        );

        // 5. Late-settlement booking requiring admin review (visible on Dashboard alert & Admin Booking detail)
        $reviewPrice = $pricingService->calculateTotal($activeFields[1], $tomorrow, '20:00:00', '22:00:00');
        $this->upsertBookingWithPayment(
            code: 'SS-DEMO-REV01',
            user: $customers[4],
            field: $activeFields[1],
            date: $tomorrow->toDateString(),
            startTime: '20:00:00',
            endTime: '22:00:00',
            totalPrice: $reviewPrice,
            status: BookingStatus::Expired,
            expiresAt: $now->copy()->subHours(4),
            cancelledAt: null,
            needsReview: true,
            notes: 'Transfer masuk setelah batas waktu 15 menit',
            paymentData: [
                'order_id' => 'PAY-DEMO-REV01',
                'snap_token' => 'demo-snap-rev-01',
                'payment_type' => 'bank_transfer',
                'status' => PaymentStatus::Settlement,
                'paid_at' => $now->copy()->subMinutes(40),
                'raw_response' => [
                    'order_id' => 'PAY-DEMO-REV01',
                    'status_code' => '200',
                    'gross_amount' => $reviewPrice.'.00',
                    'transaction_status' => 'settlement',
                    'payment_type' => 'bank_transfer',
                    'va_numbers' => [['bank' => 'bni', 'va_number' => '98812345678']],
                ],
            ],
        );

        // 6. Blocked slots (maintenance + walk-in), non-overlapping with bookings above
        $blockedSlots = [
            [
                'field_id' => $activeFields[0]->id,
                'date' => $todayDate,
                'start_time' => '12:00:00',
                'end_time' => '13:00:00',
                'reason' => 'Perawatan rutin rumput sintetis',
            ],
            [
                'field_id' => $activeFields[1]->id,
                'date' => $todayDate,
                'start_time' => '11:00:00',
                'end_time' => '12:00:00',
                'reason' => 'Walk-in: Komunitas Futsal Merdeka',
            ],
            [
                'field_id' => $activeFields[3]->id,
                'date' => $tomorrow->toDateString(),
                'start_time' => '12:00:00',
                'end_time' => '14:00:00',
                'reason' => 'Pembersihan & pengecekan lampu LED court',
            ],
            [
                'field_id' => $activeFields[4]->id,
                'date' => $tomorrow->toDateString(),
                'start_time' => '19:00:00',
                'end_time' => '21:00:00',
                'reason' => 'Walk-in: Klub PB Garuda',
            ],
        ];

        foreach ($blockedSlots as $slot) {
            BlockedSlot::query()->updateOrCreate(
                [
                    'field_id' => $slot['field_id'],
                    'date' => $slot['date'],
                    'start_time' => $slot['start_time'],
                ],
                [
                    'end_time' => $slot['end_time'],
                    'reason' => $slot['reason'],
                    'created_by' => $admin->id,
                ]
            );
        }
    }

    private function seedUser(string $email, string $name, UserRole $role): User
    {
        $user = User::query()->firstOrNew(['email' => $email]);
        $user->forceFill([
            'name' => $name,
            'password' => Hash::make('password'),
            'role' => $role,
            'email_verified_at' => now(),
        ])->save();

        return $user;
    }

    /**
     * @return Collection<int, Field>
     */
    private function seedFields()
    {
        $fieldsData = [
            [
                'name' => 'Futsal Arena A (Rumput Sintetis)',
                'sport_type' => SportType::Futsal,
                'description' => 'Lapangan futsal indoor dengan rumput sintetis FIFA grade, pencahayaan LED terang, dan tribun penonton.',
                'open_time' => '08:00:00',
                'close_time' => '23:00:00',
                'is_active' => true,
                'prices' => [
                    [DayType::Weekday, '08:00:00', '17:00:00', 120000],
                    [DayType::Weekday, '17:00:00', '22:00:00', 180000],
                    [DayType::Weekday, '22:00:00', '23:00:00', 130000],
                    [DayType::Weekend, '08:00:00', '17:00:00', 150000],
                    [DayType::Weekend, '17:00:00', '22:00:00', 220000],
                    [DayType::Weekend, '22:00:00', '23:00:00', 160000],
                ],
            ],
            [
                'name' => 'Futsal Arena B (Vinyl Pro)',
                'sport_type' => SportType::Futsal,
                'description' => 'Lapangan futsal lantai vinyl anti-slip dengan sirkulasi udara optimal untuk permainan cepat.',
                'open_time' => '08:00:00',
                'close_time' => '23:00:00',
                'is_active' => true,
                'prices' => [
                    [DayType::Weekday, '08:00:00', '17:00:00', 110000],
                    [DayType::Weekday, '17:00:00', '22:00:00', 165000],
                    [DayType::Weekday, '22:00:00', '23:00:00', 120000],
                    [DayType::Weekend, '08:00:00', '17:00:00', 140000],
                    [DayType::Weekend, '17:00:00', '22:00:00', 200000],
                    [DayType::Weekend, '22:00:00', '23:00:00', 150000],
                ],
            ],
            [
                'name' => 'Futsal Arena C (VIP Indoor)',
                'sport_type' => SportType::Futsal,
                'description' => 'Arena futsal ber-AC dengan ruang ganti privat dan papan skor digital.',
                'open_time' => '08:00:00',
                'close_time' => '23:00:00',
                'is_active' => true,
                'prices' => [
                    [DayType::Weekday, '08:00:00', '17:00:00', 150000],
                    [DayType::Weekday, '17:00:00', '22:00:00', 220000],
                    [DayType::Weekday, '22:00:00', '23:00:00', 160000],
                    [DayType::Weekend, '08:00:00', '17:00:00', 180000],
                    [DayType::Weekend, '17:00:00', '22:00:00', 260000],
                    [DayType::Weekend, '22:00:00', '23:00:00', 190000],
                ],
            ],
            [
                'name' => 'Badminton Court 1 (Karpet BWF)',
                'sport_type' => SportType::Badminton,
                'description' => 'Lapangan bulu tangkis standar BWF dengan karpet empuk dan lampu anti-silau.',
                'open_time' => '08:00:00',
                'close_time' => '23:00:00',
                'is_active' => true,
                'prices' => [
                    [DayType::Weekday, '08:00:00', '17:00:00', 60000],
                    [DayType::Weekday, '17:00:00', '22:00:00', 90000],
                    [DayType::Weekday, '22:00:00', '23:00:00', 65000],
                    [DayType::Weekend, '08:00:00', '17:00:00', 75000],
                    [DayType::Weekend, '17:00:00', '22:00:00', 110000],
                    [DayType::Weekend, '22:00:00', '23:00:00', 80000],
                ],
            ],
            [
                'name' => 'Badminton Court 2 (Karpet BWF)',
                'sport_type' => SportType::Badminton,
                'description' => 'Lapangan bulu tangkis indoor berjarak luas antar court dengan area tunggu nyaman.',
                'open_time' => '08:00:00',
                'close_time' => '23:00:00',
                'is_active' => true,
                'prices' => [
                    [DayType::Weekday, '08:00:00', '17:00:00', 60000],
                    [DayType::Weekday, '17:00:00', '22:00:00', 90000],
                    [DayType::Weekday, '22:00:00', '23:00:00', 65000],
                    [DayType::Weekend, '08:00:00', '17:00:00', 75000],
                    [DayType::Weekend, '17:00:00', '22:00:00', 110000],
                    [DayType::Weekend, '22:00:00', '23:00:00', 80000],
                ],
            ],
            [
                'name' => 'Badminton Court 3 (Renovasi)',
                'sport_type' => SportType::Badminton,
                'description' => 'Sedang dalam penggantian karpet dan pengecatan ulang garis lapangan.',
                'open_time' => '08:00:00',
                'close_time' => '23:00:00',
                'is_active' => false,
                'prices' => [
                    [DayType::Weekday, '08:00:00', '17:00:00', 55000],
                    [DayType::Weekday, '17:00:00', '22:00:00', 85000],
                    [DayType::Weekday, '22:00:00', '23:00:00', 60000],
                    [DayType::Weekend, '08:00:00', '17:00:00', 70000],
                    [DayType::Weekend, '17:00:00', '22:00:00', 100000],
                    [DayType::Weekend, '22:00:00', '23:00:00', 75000],
                ],
            ],
        ];

        return collect($fieldsData)->map(function (array $data): Field {
            $prices = $data['prices'];
            unset($data['prices']);

            $field = Field::query()->updateOrCreate(
                ['name' => $data['name']],
                $data
            );

            foreach ($prices as [$dayType, $startTime, $endTime, $price]) {
                FieldPrice::query()->updateOrCreate(
                    [
                        'field_id' => $field->id,
                        'day_type' => $dayType->value,
                        'start_time' => $startTime,
                        'end_time' => $endTime,
                    ],
                    ['price' => $price]
                );
            }

            return $field->load('prices');
        });
    }

    /**
     * @param  array{
     *     order_id: string,
     *     snap_token: string,
     *     payment_type: string|null,
     *     status: PaymentStatus,
     *     paid_at: Carbon|null,
     *     raw_response: array<string, mixed>|null
     * }  $paymentData
     */
    private function upsertBookingWithPayment(
        string $code,
        User $user,
        Field $field,
        string $date,
        string $startTime,
        string $endTime,
        int $totalPrice,
        BookingStatus $status,
        ?Carbon $expiresAt,
        ?Carbon $cancelledAt,
        bool $needsReview,
        ?string $notes,
        array $paymentData,
    ): void {
        $booking = Booking::query()->updateOrCreate(
            ['booking_code' => $code],
            [
                'user_id' => $user->id,
                'field_id' => $field->id,
                'booking_date' => $date,
                'start_time' => $startTime,
                'end_time' => $endTime,
                'total_price' => $totalPrice,
                'status' => $status,
                'expires_at' => $expiresAt,
                'cancelled_at' => $cancelledAt,
                'needs_review' => $needsReview,
                'notes' => $notes,
            ]
        );

        $booking->releaseSlots();
        if (in_array($status, [BookingStatus::Paid, BookingStatus::Pending], true)) {
            $booking->reserveSlots();
        }

        Payment::query()->updateOrCreate(
            ['order_id' => $paymentData['order_id']],
            [
                'booking_id' => $booking->id,
                'snap_token' => $paymentData['snap_token'],
                'payment_type' => $paymentData['payment_type'],
                'gross_amount' => $totalPrice,
                'status' => $paymentData['status'],
                'paid_at' => $paymentData['paid_at'],
                'raw_response' => $paymentData['raw_response'],
            ]
        );
    }
}
