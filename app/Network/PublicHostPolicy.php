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

    public function validBaseDomain(string $domain): bool
    {
        return $this->valid($domain) && substr_count($domain, '.') >= 1;
    }

    public function isSubdomainOf(string $host, string $baseDomain): bool
    {
        if (! $this->valid($host) || ! $this->validBaseDomain($baseDomain)) {
            return false;
        }

        $suffix = '.'.$baseDomain;

        return strlen($host) > strlen($suffix) && str_ends_with($host, $suffix);
    }

    /** @param list<string> $allowlist */
    public function assertAllowed(string $host, array $allowlist): void
    {
        if (! $this->valid($host) || ! in_array($host, $allowlist, true)) {
            throw new DomainException('Host tidak termasuk allowlist literal.');
        }
    }

    /** @param list<string> $allowedDomains */
    public function assertAllowedInDomains(string $host, array $allowedDomains): void
    {
        if (! $this->valid($host)) {
            throw new DomainException('Host tidak valid.');
        }

        foreach ($allowedDomains as $domain) {
            if ($this->isSubdomainOf($host, $domain)) {
                return;
            }
        }

        throw new DomainException('Host tidak termasuk subdomain yang diizinkan.');
    }
}
