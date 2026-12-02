<?php

namespace Database\Factories;

use App\Models\Target;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Target> */
class TargetFactory extends Factory
{
    protected $model = Target::class;

    public function definition(): array
    {
        return [
            'host' => 'layanan-'.fake()->unique()->slug().'.fixture.test',
            'label' => 'Fixture '.fake()->word(),
            'scope_notes' => 'Data sintetis fixture; bukan izin publik',
            'is_active' => false,
        ];
    }

    public function archived(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
        ]);
    }
}
