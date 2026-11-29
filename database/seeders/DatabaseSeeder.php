<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        User::updateOrCreate(
            ['email' => 'dicky@diskominfo.local'],
            [
                'name' => 'Dicky Andrean',
                'password' => Hash::make(env('OPERATOR_DICKY_PASSWORD', 'password123')),
                'email_verified_at' => now(),
            ]
        );

        User::updateOrCreate(
            ['email' => 'bagus@diskominfo.local'],
            [
                'name' => 'Bagus',
                'password' => Hash::make(env('OPERATOR_BAGUS_PASSWORD', 'password123')),
                'email_verified_at' => now(),
            ]
        );
    }
}
