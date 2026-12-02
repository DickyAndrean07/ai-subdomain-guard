<?php

declare(strict_types=1);
use App\Network\DnsAnswerResolver;

require dirname(__DIR__, 2).'/vendor/autoload.php';

if (getenv('APP_ENV') === 'testing' || getenv('GUARD_TEST_NETWORK') === '1') {
    exit(1);
}
try {
    $resolver = new DnsAnswerResolver(static fn (string $host) => dns_get_record($host, DNS_A | DNS_AAAA | DNS_CNAME));
    echo json_encode($resolver->resolve($argv[1] ?? ''), JSON_THROW_ON_ERROR);
} catch (Throwable) {
    exit(1);
}
