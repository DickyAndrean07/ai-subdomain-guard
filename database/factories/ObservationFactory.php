<?php

namespace Database\Factories;

use App\Models\Observation;
use App\Models\Scan;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Observation> */
class ObservationFactory extends Factory
{
    protected $model = Observation::class;

    public function definition(): array
    {
        return [
            'scan_id' => Scan::factory(),
            'identity' => 'regular_user',
            'requested_url' => 'https://layanan.example.org',
            'request_time' => now(),
            'response_status' => 200,
            'duration_ms' => 240,
            'final_url' => 'https://layanan.example.org',
            'html_title' => 'Portal Layanan Resmi',
            'selected_text_snippet' => 'Selamat datang di portal resmi.',
            'signals_detected' => [],
            'error_type' => null,
            'is_truncated' => false,
        ];
    }
}
