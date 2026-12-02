<?php

namespace Database\Factories;

use App\Models\Scan;
use App\Models\Target;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Scan> */
class ScanFactory extends Factory
{
    protected $model = Scan::class;

    public function definition(): array
    {
        return [
            'target_id' => Target::factory(),
            'trigger' => 'manual',
            'user_id' => User::factory(),
            'status' => 'completed',
            'started_at' => now()->subSeconds(5),
            'finished_at' => now(),
            'checker_version' => '1.0.0',
            'configuration' => ['timeout' => 10],
            'failure_reason' => null,
        ];
    }
}
