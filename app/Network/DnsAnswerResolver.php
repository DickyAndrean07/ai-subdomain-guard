<?php

declare(strict_types=1);

namespace App\Network;

use Closure;
use DomainException;

final class DnsAnswerResolver implements DnsResolver
{
    /** @param Closure(string): (list<array<string, mixed>>|false) $lookup */
    public function __construct(private Closure $lookup) {}

    public function resolve(string $host): array
    {
        $pending = [$host];
        $seen = [];
        $addresses = [];
        while ($pending !== []) {
            $name = array_shift($pending);
            if (isset($seen[$name]) || count($seen) >= 8 || ! (new PublicHostPolicy)->valid($name)) {
                throw new DomainException('Rantai DNS tidak valid.');
            }
            $seen[$name] = true;
            $records = ($this->lookup)($name);
            if ($records === false || $records === [] || count($records) > 64) {
                throw new DomainException('Resolusi DNS gagal.');
            }
            foreach ($records as $record) {
                $type = $record['type'] ?? null;
                if ($type === 'A' || $type === 'AAAA') {
                    $ip = $record[$type === 'A' ? 'ip' : 'ipv6'] ?? null;
                    if (! is_string($ip)) {
                        throw new DomainException('Jawaban DNS tidak valid.');
                    }
                    $addresses[] = $ip;
                } elseif ($type === 'CNAME') {
                    $alias = $record['target'] ?? null;
                    if (! is_string($alias)) {
                        throw new DomainException('Alias DNS tidak valid.');
                    }
                    $pending[] = strtolower(rtrim($alias, '.'));
                } else {
                    throw new DomainException('Jenis jawaban DNS tidak didukung.');
                }
            }
        }

        return (new PublicIpPolicy)->validateAll($addresses);
    }
}
