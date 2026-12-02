<?php

declare(strict_types=1);

namespace App\Scanning\Reservation;

final readonly class Reservation
{
    public function __construct(public string $host, public string $token, public int $scanId, public int $expiresAt) {}
}
