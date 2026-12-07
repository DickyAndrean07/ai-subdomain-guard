<?php

declare(strict_types=1);

namespace App\Network;

interface TriggerAwareDnsResolver extends DnsResolver
{
    /** @return list<string> */
    public function resolveForTrigger(string $host, string $trigger): array;
}
