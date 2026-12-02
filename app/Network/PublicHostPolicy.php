<?php

declare(strict_types=1);

namespace App\Network;

use DomainException;

final class PublicHostPolicy
{
    public function valid(string $host): bool
    {
        return strlen($host) <= 253
            && preg_match('/\A(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z](?:[a-z0-9-]{0,61}[a-z0-9])?\z/D', $host) === 1;
    }

    /** @param list<string> $allowlist */
    public function assertAllowed(string $host, array $allowlist): void
    {
        if (! $this->valid($host) || ! in_array($host, $allowlist, true)) {
            throw new DomainException('Host tidak termasuk allowlist literal.');
        }
    }
}
