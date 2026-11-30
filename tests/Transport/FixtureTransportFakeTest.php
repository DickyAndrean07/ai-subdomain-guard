<?php

declare(strict_types=1);

namespace App\Network;

use Illuminate\Foundation\Application;

function curl_init(?string $url = null): never
{
    throw new \RuntimeException('Fake curl_init was called for a rejected request');
}

require __DIR__.'/../../vendor/autoload.php';

$app = new Application(dirname(__DIR__, 2));
$app->detectEnvironment(fn () => 'testing');
$transport = new FixtureTransport('127.0.0.1', 12345, '/normal');
foreach ([['public', 'http://127.0.0.1:12345/normal', 'regular_user'], ['fixture', 'http://169.254.169.254/', 'regular_user'], ['fixture', 'http://127.0.0.1:12346/normal', 'regular_user'], ['fixture', 'http://127.0.0.1:12345/other', 'regular_user'], ['fixture', 'http://127.0.0.1:12345/normal', 'arbitrary']] as [$mode, $url, $identity]) {
    try {
        $transport->fetch($mode, $url, $identity);
        throw new \RuntimeException('Request was not rejected');
    } catch (\InvalidArgumentException) {
        // The fake proves the transport was not opened.
    }
}
echo "Fake transport checks passed\n";
