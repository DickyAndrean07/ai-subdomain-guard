<?php

return [
    'show_warnings' => false,
    'public_path' => null,
    'convert_entities' => true,
    'options' => [
        'enable_remote' => false,
        'enable_php' => false,
        'enable_javascript' => false,
        'allowed_remote_hosts' => [],
        'allowed_protocols' => [
            'data://' => ['rules' => []],
            'file://' => ['rules' => []],
        ],
        'chroot' => realpath(base_path()),
        'temp_dir' => sys_get_temp_dir(),
        'font_dir' => storage_path('fonts'),
        'font_cache' => storage_path('fonts'),
        'pdf_backend' => 'CPDF',
        'default_font' => 'DejaVu Sans',
    ],
];
