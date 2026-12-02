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
        $dickyPassword = config('operators.dicky_password');
        $bagusPassword = config('operators.bagus_password');

        if (! is_string($dickyPassword) || trim($dickyPassword) === '' || ! is_string($bagusPassword) || trim($bagusPassword) === '') {
            throw new \RuntimeException('Both operator password environment variables are required.');
        }

        User::updateOrCreate(
            ['email' => 'dicky@diskominfo.local'],
            [
                'name' => 'Dicky Andrean',
                'password' => Hash::make($dickyPassword),
                'email_verified_at' => now(),
            ]
        );

        User::updateOrCreate(
            ['email' => 'bagus@diskominfo.local'],
            [
                'name' => 'Bagus',
                'password' => Hash::make($bagusPassword),
                'email_verified_at' => now(),
            ]
        );
    }
}
