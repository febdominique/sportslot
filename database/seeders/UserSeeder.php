<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        User::query()->updateOrCreate(
            ['email' => 'admin@sportslot.test'],
            [
                'name' => 'Admin SportSlot',
                'password' => Hash::make('password'),
                'role' => UserRole::Admin,
                'email_verified_at' => now(),
            ]
        );

        $customers = [
            ['name' => 'Rizky Pratama', 'email' => 'rizky@sportslot.test'],
            ['name' => 'Budi Santoso', 'email' => 'budi@sportslot.test'],
            ['name' => 'Citra Lestari', 'email' => 'citra@sportslot.test'],
        ];

        foreach ($customers as $customer) {
            User::query()->updateOrCreate(
                ['email' => $customer['email']],
                [
                    'name' => $customer['name'],
                    'password' => Hash::make('password'),
                    'role' => UserRole::Customer,
                    'email_verified_at' => now(),
                ]
            );
        }
    }
}
