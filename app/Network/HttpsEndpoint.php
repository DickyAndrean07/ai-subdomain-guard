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
        public string $path = '/',
        public string $trigger = 'manual',
    ) {}

    public static function publicHost(string $host, string $ip, string $path = '/', string $trigger = 'manual'): self
    {
        if (! (new PublicHostPolicy)->valid($host) || ! (new PublicIpPolicy)->allows($ip)) {
            throw new DomainException('Endpoint publik tidak valid.');
        }

        if (! in_array($trigger, ['manual', 'scheduled'], true)) {
            throw new DomainException('Pemicu endpoint publik tidak valid.');
        }

        $validatedPath = (new TargetEntryPolicy)->assertValidPath($path);

        return new self($host, $ip, 443, null, false, $validatedPath, $trigger);
    }

    /** Dedicated TLS fixture, never used by public policy or configured via forms. */
    public static function loopbackFixture(string $host, string $ip, int $port, string $caFile, string $path = '/'): self
    {
        if (! app()->environment('testing') || ! str_ends_with($host, '.test')
            || ! (new PublicHostPolicy)->valid($host)
            || ! in_array($ip, ['127.0.0.1', '::1'], true) || $port < 1 || $port > 65535
            || ! is_file($caFile)) {
            throw new DomainException('Endpoint TLS fixture tidak valid.');
        }

        $validatedPath = (new TargetEntryPolicy)->assertValidPath($path);

        return new self($host, $ip, $port, $caFile, true, $validatedPath);
    }

    public function url(): string
    {
        return 'https://'.$this->host.($this->port === 443 ? '' : ':'.$this->port).$this->path;
    }
}
