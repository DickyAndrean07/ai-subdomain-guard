<?php

namespace Database\Factories;

use App\Models\Finding;
use App\Models\FindingOccurrence;
use App\Models\Scan;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<FindingOccurrence> */
class FindingOccurrenceFactory extends Factory
{
    protected $model = FindingOccurrence::class;

    public function definition(): array
    {
        return [
            'finding_id' => Finding::factory(),
            'scan_id' => Scan::factory(),
            'observation_id' => null,
            'evidence_snippet' => 'Ditemukan indikasi kata kunci mencurigakan pada meta tag.',
        ];
    }
}
