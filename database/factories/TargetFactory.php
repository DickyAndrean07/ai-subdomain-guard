<?php

namespace Database\Factories;

use App\Models\Target;
use Illuminate\Database\Eloquent\Factories\Factory;

class TargetFactory extends Factory
{
    protected $model = Target::class;

    public function definition(): array
    {
        return [
            'host' => 'layanan-' . fake()->unique()->slug() . '.gresikkab.go.id',
            'label' => 'Dinas ' . fake()->words(2, true),
            'scope_notes' => 'Persetujuan pilot M1',
            'is_active' => true,
        ];
    }

    public function archived(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
        ]);
    }
}
