<?php

return [
    // Shipped defaults stay literal false/false/null so `php artisan config:cache` can never
    // serialize enabled=true or private O-02 approval data into bootstrap/cache/config.php.
    // Temporary local pilot configuration is loaded at runtime only via PublicNetworkConfigLoader.
    'enabled' => false,
    'transport_verified' => false,
    'approval' => null,
    'config_error' => null,
    // approval contract: hosts (5+ exact literals), reference, starts_at, ends_at
    // (UTC ISO 8601), method GET, path /, port 443, delay_seconds >=2,
    // concurrency 1, max_requests 2, redirects false, private_evidence true.
];
