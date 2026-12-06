<?php

declare(strict_types=1);

namespace App\Network;

use Carbon\CarbonImmutable;

interface TlsCertificateInspector
{
    /**
     * Inspect TLS certificate strictly with full peer + hostname verification (never insecure fallback).
     *
     * @return array{
     *     handshake_ok: bool,
     *     checked_at: CarbonImmutable,
     *     valid_from: CarbonImmutable|null,
     *     valid_to: CarbonImmutable|null,
     *     days_remaining: int|null,
     *     hostname_matches: bool|null,
     *     chain_valid: bool|null,
     *     issuer_cn: string|null,
     *     subject_cn: string|null,
     *     san_entries: list<string>,
     *     failure_code: string|null
     * }
     */
    public function inspect(HttpsEndpoint $endpoint): array;
}
