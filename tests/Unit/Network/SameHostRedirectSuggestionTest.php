<?php

use App\Models\Observation;
use App\Models\Scan;
use App\Models\Target;
use App\Network\SameHostRedirectSuggestion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

function makeScanWithRedirect(Target $target, int $status, ?string $location, string $requestedUrl = ''): Scan
{
    $scan = Scan::query()->create([
        'target_id' => $target->id,
        'trigger' => 'manual',
        'status' => 'partial',
        'started_at' => now()->utc(),
        'finished_at' => now()->utc(),
        'checker_version' => 'content-rules-1.0.0',
        'configuration' => ['mode' => 'public', 'target_path' => '/'],
    ]);

    Observation::query()->create([
        'scan_id' => $scan->id,
        'identity' => 'regular_user',
        'requested_url' => $requestedUrl !== '' ? $requestedUrl : 'https://'.$target->host.'/',
        'request_time' => now()->utc(),
        'duration_ms' => 120,
        'response_status' => $status,
        'redirect_location' => $location,
        'analysis_status' => 'inconclusive',
        'analysis_reason' => 'Redirect',
        'analysis_rule_version' => 'content-rules-1.0.0',
    ]);

    return $scan;
}

test('SameHostRedirectSuggestion suggests valid same-host HTTPS 301 and 302 targets', function (int $status, string $location, string $expectedPath) {
    $target = Target::factory()->create(['host' => 'jdih.gresikkab.go.id', 'path' => '/']);
    $scan = makeScanWithRedirect($target, $status, $location);

    $suggestion = (new SameHostRedirectSuggestion)->suggest($target, $scan);

    expect($suggestion)->toBe([
        'scan_id' => $scan->id,
        'status' => $status,
        'path' => $expectedPath,
        'url' => 'https://jdih.gresikkab.go.id'.$expectedPath,
    ]);
})->with([
    '302 absolute https path' => [302, 'https://jdih.gresikkab.go.id/beranda', '/beranda'],
    '301 absolute https trailing slash' => [301, 'https://JDIH.gresikkab.go.id/portal/', '/portal/'],
    '302 relative path on https scan' => [302, '/beranda', '/beranda'],
]);

test('SameHostRedirectSuggestion returns null for non-301/302, http, cross-host, port, ambiguous, or unchanged redirects', function (int $status, ?string $location, string $currentPath = '/') {
    $target = Target::factory()->create(['host' => 'jdih.gresikkab.go.id', 'path' => $currentPath]);
    $scan = makeScanWithRedirect($target, $status, $location);

    expect((new SameHostRedirectSuggestion)->suggest($target, $scan))->toBeNull();
})->with([
    '200 ok no redirect' => [200, null],
    '303 status' => [303, 'https://jdih.gresikkab.go.id/beranda'],
    '307 status' => [307, 'https://jdih.gresikkab.go.id/beranda'],
    '308 status' => [308, 'https://jdih.gresikkab.go.id/beranda'],
    'http downgrade' => [302, 'http://jdih.gresikkab.go.id/beranda'],
    'external domain' => [302, 'https://judol.example/slot'],
    'different subdomain' => [302, 'https://silopinter.gresikkab.go.id/portal/'],
    'explicit port' => [302, 'https://jdih.gresikkab.go.id:8443/beranda'],
    'redacted location' => [302, '[redacted]'],
    'query string' => [302, 'https://jdih.gresikkab.go.id/beranda?ref=1'],
    'fragment' => [302, 'https://jdih.gresikkab.go.id/beranda#top'],
    'traversal path' => [302, 'https://jdih.gresikkab.go.id/../admin'],
    'double slash path' => [302, '//evil.test/beranda'],
    'same path already set' => [302, 'https://jdih.gresikkab.go.id/beranda', '/beranda'],
]);

test('SameHostRedirectSuggestion returns null when scan observations disagree on redirect location', function () {
    $target = Target::factory()->create(['host' => 'jdih.gresikkab.go.id', 'path' => '/']);
    $scan = makeScanWithRedirect($target, 302, 'https://jdih.gresikkab.go.id/beranda');
    Observation::query()->create([
        'scan_id' => $scan->id,
        'identity' => 'bot_simulated',
        'requested_url' => 'https://jdih.gresikkab.go.id/',
        'request_time' => now()->utc(),
        'duration_ms' => 120,
        'response_status' => 302,
        'redirect_location' => 'https://judol.example/promo',
        'analysis_status' => 'inconclusive',
        'analysis_reason' => 'Redirect',
        'analysis_rule_version' => 'content-rules-1.0.0',
    ]);

    expect((new SameHostRedirectSuggestion)->suggest($target, $scan))->toBeNull();
});
