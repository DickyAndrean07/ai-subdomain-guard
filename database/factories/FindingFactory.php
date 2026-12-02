<?php

namespace Database\Factories;

use App\Models\Finding;
use App\Models\Target;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Finding> */
class FindingFactory extends Factory
{
    protected $model = Finding::class;

    public function definition(): array
    {
        return [
            'target_id' => Target::factory(),
            'checker_type' => 'judol',
            'category' => 'suspicious_content',
            'fingerprint' => hash('sha256', fake()->unique()->uuid()),
            'severity' => 'medium',
            'review_status' => 'needs_review',
            'first_seen_at' => now(),
            'last_seen_at' => now(),
            'resolution_notes' => null,
        ];
    }
}
