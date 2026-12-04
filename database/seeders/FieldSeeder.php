<?php

namespace Database\Seeders;

use App\Enums\DayType;
use App\Enums\SportType;
use App\Models\Field;
use Illuminate\Database\Seeder;

class FieldSeeder extends Seeder
{
    public function run(): void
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
        ];

        foreach ($fieldsData as $data) {
            $prices = $data['prices'];
            unset($data['prices']);

            $field = Field::query()->create($data);

            foreach ($prices as [$dayType, $startTime, $endTime, $price]) {
                $field->prices()->create([
                    'day_type' => $dayType,
                    'start_time' => $startTime,
                    'end_time' => $endTime,
                    'price' => $price,
                ]);
            }
        }
    }
}
