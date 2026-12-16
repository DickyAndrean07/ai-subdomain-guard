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
        $operatorPassword = $this->normalizePassword(config('operators.operator_password'));
        $dickyPassword = $this->normalizePassword(config('operators.dicky_password'));
        $bagusPassword = $this->normalizePassword(config('operators.bagus_password'));

        $hasPartialLegacyPair = ($dickyPassword !== null) !== ($bagusPassword !== null);
        if ($hasPartialLegacyPair) {
            throw new \RuntimeException('Both operator password environment variables are required when seeding individual accounts.');
        }

        if ($operatorPassword === null && $dickyPassword === null && $bagusPassword === null) {
            throw new \RuntimeException('Set OPERATOR_PASSWORD (or both OPERATOR_DICKY_PASSWORD and OPERATOR_BAGUS_PASSWORD) before running DatabaseSeeder.');
        }

        if ($operatorPassword !== null) {
            User::updateOrCreate(
                ['email' => 'operator@diskominfo.local'],
                [
                    'name' => 'Operator Diskominfo',
                    'password' => Hash::make($operatorPassword),
                    'email_verified_at' => now(),
                ]
            );
        }

        if ($dickyPassword !== null && $bagusPassword !== null) {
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

    private function normalizePassword(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed !== '' ? $value : null;
    }
}
