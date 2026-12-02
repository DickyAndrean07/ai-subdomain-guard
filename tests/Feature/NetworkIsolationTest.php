<?php

use Symfony\Component\Process\Process;

test('child processes inherit the public network deny guard even if APP_ENV changes', function () {
    $code = <<<'PHP'
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (getenv('GUARD_TEST_NETWORK') !== '1') { exit(2); }
config()->set(['public-network.enabled' => true, 'public-network.transport_verified' => true]);
$denied = 0;
try { (new App\Network\SystemDnsResolver)->resolve('must-not-resolve.invalid'); }
catch (DomainException) { $denied++; }
try { (new App\Network\PinnedHttpsTransport)->fetch(App\Network\HttpsEndpoint::publicHost('must-not-connect.invalid', '8.8.8.8'), 'regular_user'); }
catch (DomainException) { $denied++; }
try { Illuminate\Support\Facades\Http::get('https://must-not-connect.invalid/'); }
catch (Illuminate\Http\Client\StrayRequestException) { $denied++; }
echo $denied;
PHP;
    $process = new Process([PHP_BINARY, '-r', $code], base_path(), ['APP_ENV' => 'local']);
    $process->setTimeout(10)->mustRun();
    expect($process->getOutput())->toBe('3');
    $resolver = new Process([PHP_BINARY, base_path('app/Network/resolve-dns.php'), 'must-not-resolve.invalid'], base_path());
    $resolver->setTimeout(10)->run();
    expect($resolver->getExitCode())->toBe(1)->and($resolver->getOutput())->toBe('');
});

test('preflight is offline and nonzero when O-02 is absent', function () {
    $this->artisan('scan:public-preflight')
        ->expectsOutputToContain('O-02: izin pilot belum dikonfigurasi.')
        ->expectsOutputToContain('tidak melakukan DNS/HTTP')->assertFailed();
});
