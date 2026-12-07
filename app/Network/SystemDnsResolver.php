<?php

declare(strict_types=1);

namespace App\Network;

use App\Scanning\PublicPilotGate;
use DomainException;
use Symfony\Component\Process\Process;
use Throwable;

final class SystemDnsResolver implements TriggerAwareDnsResolver
{
    public function resolve(string $host): array
    {
        return $this->resolveForTrigger($host, 'manual');
    }

    public function assertAuthorizedForTrigger(string $host, string $trigger): void
    {
        if (! (new PublicHostPolicy)->valid($host)) {
            throw new DomainException('DNS publik dinonaktifkan.');
        }

        app(PublicPilotGate::class)->assertTransportAuthorizedForTrigger($trigger, $host);
    }

    public function resolveForTrigger(string $host, string $trigger): array
    {
        if (app()->environment('testing') || getenv('GUARD_TEST_NETWORK') === '1') {
            throw new DomainException('DNS publik dinonaktifkan.');
        }

        $this->assertAuthorizedForTrigger($host, $trigger);
        // A bounded child avoids blocking a worker indefinitely in the OS resolver.
        $process = new Process([PHP_BINARY, base_path('app/Network/resolve-dns.php'), $host], base_path());
        $process->setTimeout(5);
        try {
            $process->mustRun();
            $addresses = json_decode($process->getOutput(), true, 8, JSON_THROW_ON_ERROR);
            if (! is_array($addresses) || ! array_is_list($addresses)) {
                throw new DomainException('Jawaban resolver tidak valid.');
            }
            foreach ($addresses as $address) {
                if (! is_string($address)) {
                    throw new DomainException('Alamat resolver tidak valid.');
                }
            }

            return (new PublicIpPolicy)->validateAll($addresses);
        } catch (Throwable) {
            throw new DomainException('Resolusi DNS gagal atau timeout.');
        }
    }
}
