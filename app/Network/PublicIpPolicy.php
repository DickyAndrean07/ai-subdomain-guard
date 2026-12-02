<?php

declare(strict_types=1);

namespace App\Network;

use DomainException;
use Symfony\Component\HttpFoundation\IpUtils;

final class PublicIpPolicy
{
    // Conservative deny list, including metadata and transition/documentation ranges.
    private const V4_DENY = [
        '0.0.0.0/8', '10.0.0.0/8', '100.64.0.0/10', '127.0.0.0/8',
        '169.254.0.0/16', '172.16.0.0/12', '192.0.0.0/24', '192.0.2.0/24',
        '192.88.99.0/24', '192.168.0.0/16', '198.18.0.0/15',
        '198.51.100.0/24', '203.0.113.0/24', '224.0.0.0/3', '168.63.129.16/32',
        '192.31.196.0/24', '192.52.193.0/24', '192.175.48.0/24',
    ];

    public function allows(string $ip): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return ! IpUtils::checkIp($ip, self::V4_DENY);
        }

        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false
            && IpUtils::checkIp($ip, '2000::/3')
            && ! IpUtils::checkIp($ip, ['2001::/23', '2001:db8::/32', '2002::/16', '3ffe::/16', '3fff::/20', '2620:4f:8000::/48']);
    }

    /** @param list<string> $addresses
     * @return non-empty-list<string>
     */
    public function validateAll(array $addresses): array
    {
        if ($addresses === [] || count($addresses) > 64) {
            throw new DomainException('Jawaban DNS kosong atau melebihi batas.');
        }
        foreach ($addresses as $ip) {
            if (! $this->allows($ip)) {
                throw new DomainException('DNS berisi alamat yang dilarang.');
            }
        }

        return array_values(array_unique($addresses));
    }
}
