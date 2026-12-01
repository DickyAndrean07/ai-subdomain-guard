<?php

return [
    // Scheduling is disabled unless all three values are explicitly configured.
    'enabled' => (bool) env('FIXTURE_SCHEDULER_ENABLED', false),
    'target_id' => env('FIXTURE_SCHEDULER_TARGET_ID'),
    'interval' => env('FIXTURE_SCHEDULER_INTERVAL'),
];
