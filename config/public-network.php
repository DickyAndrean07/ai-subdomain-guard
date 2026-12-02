<?php

return [
    // No runtime opt-in until security evidence and O-02 have been reviewed.
    'enabled' => false,
    'transport_verified' => false,
    'approval' => null,
    // approval contract: hosts (5+ exact literals), reference, starts_at, ends_at
    // (UTC ISO 8601), method GET, path /, port 443, delay_seconds >=2,
    // concurrency 1, max_requests 2, redirects false, private_evidence true.
];
