<?php

use App\Network\PublicHostPolicy;

test('domain scope policy accepts valid literal subdomains under approved base domain', function (string $host) {
    $policy = new PublicHostPolicy;

    expect($policy->isSubdomainOf($host, 'gresikkab.go.id'))->toBeTrue();
    $policy->assertAllowedInDomains($host, ['gresikkab.go.id']);
    expect(true)->toBeTrue();
})->with([
    'poedak.gresikkab.go.id',
    'silopinter.gresikkab.go.id',
    'layanan-baru.gresikkab.go.id',
    'sub.deep.gresikkab.go.id',
]);

test('domain scope policy rejects apex, suffix spoofing, wildcards, external hosts, IPs, and URLs', function (string $host) {
    $policy = new PublicHostPolicy;

    expect($policy->isSubdomainOf($host, 'gresikkab.go.id'))->toBeFalse()
        ->and(fn () => $policy->assertAllowedInDomains($host, ['gresikkab.go.id']))
        ->toThrow(DomainException::class);
})->with([
    'gresikkab.go.id',
    'evilgresikkab.go.id',
    'fake-gresikkab.go.id',
    'gresikkab.go.id.evil.test',
    'poedak.gresikkab.go.id.evil.test',
    '*.gresikkab.go.id',
    'example.com',
    '127.0.0.1',
    '104.26.7.83',
    'silopinter.gresikkab.go.id/cekpbb/',
    'https://poedak.gresikkab.go.id/',
    'poedak.gresikkab.go.id:443',
    'POEDAK.gresikkab.go.id',
    '.gresikkab.go.id',
]);
