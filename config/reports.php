<?php

return [
    'limits' => [
        'days' => 31,
        'findings' => 1000,
        'occurrences' => 5000,
        'availability_checks' => 5000,
        'certificate_checks' => 5000,
    ],
    'pdf_render_limits' => [
        'findings' => 20,
        'evidence' => 25,
        'occurrences' => 25,
        'availability_checks' => 150,
        'certificate_checks' => 150,
    ],
];
