<?php

return [
    'reservations_enabled' => env('SCANNING_RESERVATIONS_ENABLED', env('APP_ENV', 'production') === 'local'),
    'dataset' => env('SCANNING_DATASET', 'fixture'),
    'mutex_path' => env('SCANNING_MUTEX_PATH', storage_path('app/private/network-request.lock')),
];
