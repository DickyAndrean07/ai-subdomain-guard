<?php

declare(strict_types=1);

namespace App\Network;

use DomainException;

final readonly class HttpsEndpoint
{
    private function __construct(
        public string $host,
        public string $ip,
        public int $port,
        public ?string $caFile,
        public bool $fixture,
    ) {}

    public static function publicHost(string $host, string $ip): self
    {
        if (! (new PublicHostPolicy)->valid($host) || ! (new PublicIpPolicy)->allows($ip)) {
            throw new DomainException('Endpoint publik tidak valid.');
        }

        return new self($host, $ip, 443, null, false);
    }

    /** Dedicated TLS fixture, never used by public policy or configured via forms. */
    public static function loopbackFixture(string $host, string $ip, int $port, string $caFile): self
    {
        if (! app()->environment('testing') || ! str_ends_with($host, '.test')
            || ! (new PublicHostPolicy)->valid($host)
            || ! in_array($ip, ['127.0.0.1', '::1'], true) || $port < 1 || $port > 65535
            || ! is_file($caFile)) {
            throw new DomainException('Endpoint TLS fixture tidak valid.');
        }

        return new self($host, $ip, $port, $caFile, true);
    }

    public function url(): string
    {
        return 'https://'.$this->host.($this->port === 443 ? '' : ':'.$this->port).'/';
    }
}
