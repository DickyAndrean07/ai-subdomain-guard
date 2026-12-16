<?php

declare(strict_types=1);

return [
    // Opt-in eksplisit: tetap false sampai operator mengaktifkan di .env lokal.
    'enabled' => (bool) env('TELEGRAM_NOTIFICATIONS_ENABLED', false),

    // Token bot dari @BotFather — simpan hanya di .env lokal, jangan pernah commit ke Git.
    'bot_token' => env('TELEGRAM_BOT_TOKEN'),

    // Endpoint resmi Telegram Bot API.
    'api_base_url' => env('TELEGRAM_API_BASE_URL', 'https://api.telegram.org'),

    // Timeout HTTP per permintaan pengiriman notifikasi (detik).
    'timeout_seconds' => max(2, min(15, (int) env('TELEGRAM_TIMEOUT_SECONDS', 8))),

    // Cooldown anti-spam per kasus (menit); default 1440 menit = 24 jam.
    'cooldown_minutes' => max(0, (int) env('TELEGRAM_COOLDOWN_MINUTES', 1440)),
];
