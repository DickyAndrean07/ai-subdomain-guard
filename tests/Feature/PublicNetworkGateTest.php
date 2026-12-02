<?php

use App\Network\SystemDnsResolver;
use App\Scanning\DatasetGuard;
use App\Scanning\PublicPilotGate;
use App\Scanning\Reservation\RequestMutex;
use Illuminate\Http\Client\StrayRequestException;
use Illuminate\Support\Facades\Http;

test('public pilot is closed before DNS and reports missing decisions offline', function () {
    $issues = app(PublicPilotGate::class)->issues();
    expect($issues)->toContain('O-02: izin pilot belum dikonfigurasi.')
        ->and(fn () => app(PublicPilotGate::class)->assertReady('approved.test'))->toThrow(DomainException::class);
});

test('system resolver never performs DNS in the test environment', function () {
    expect(fn () => (new SystemDnsResolver)->resolve('never-resolve.invalid'))->toThrow(DomainException::class);
});

test('fixture database cannot be relabelled as public', function () {
    app(DatasetGuard::class)->assertMode('fixture');
    config()->set('scanning.dataset', 'public');
    expect(fn () => app(DatasetGuard::class)->assertMode('public'))->toThrow(DomainException::class);
});

test('request mutex holds across callbacks and preserves global cooldown', function () {
    $path = tempnam(sys_get_temp_dir(), 'request-mutex-');
    try {
        $mutex = new RequestMutex($path, 2);
        $value = $mutex->run(function () use ($path) {
            expect(fn () => (new RequestMutex($path, 2))->run(fn () => 'bad'))->toThrow(DomainException::class);

            return 'ok';
        });
        expect($value)->toBe('ok')
            ->and(fn () => $mutex->run(fn () => 'too soon'))->toThrow(DomainException::class);
    } finally {
        unlink($path);
    }
});

test('Laravel HTTP cannot issue stray public requests', function () {
    expect(fn () => Http::get('https://never-connect.invalid/'))->toThrow(StrayRequestException::class);
});
