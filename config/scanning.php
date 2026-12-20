<?php

return [
    'reservations_enabled' => env('SCANNING_RESERVATIONS_ENABLED', env('APP_ENV', 'production') === 'local'),
    'dataset' => env('SCANNING_DATASET', 'fixture'),
    'mutex_path' => env('SCANNING_MUTEX_PATH', storage_path('app/private/network-request.lock')),

    // Synchronized limits across transport, observation extraction, and deterministic analysis.
    'max_body_bytes' => 2097152,      // 2 MiB hard streaming limit for transport & HTML parser
    'max_header_bytes' => 65536,      // 64 KiB header streaming limit
    'max_title_chars' => 200,         // UI summary title cap
    'max_snippet_chars' => 1000,      // UI display snippet cap (NOT detection limit)
    'max_analysis_chars' => 200000,   // Full cleaned DOM text cap for deterministic analyzer
];
