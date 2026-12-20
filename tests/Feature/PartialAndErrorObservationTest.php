<?php

declare(strict_types=1);

use App\Models\Observation;
use App\Models\Scan;
use App\Models\Target;
use App\Models\User;
use App\Network\ObservationWriter;
use App\Scanning\FindingSynchronizer;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('records distinct parse_skip_reason values for empty body, unsupported content-type, truncated body, and SPA shell', function () {
    $target = Target::factory()->create(['is_active' => true]);
    $scan1 = Scan::factory()->create(['target_id' => $target->id, 'status' => 'completed']);
    $scan2 = Scan::factory()->create(['target_id' => $target->id, 'status' => 'completed']);

    $writer = app(ObservationWriter::class);

    $emptyObs = $writer->write($scan1, 'regular_user', 'https://example.test/', [
        'status' => 200,
        'body' => '',
        'truncated' => false,
        'error' => null,
        'user_agent' => 'test',
        'location' => null,
        'content_type' => 'text/html; charset=utf-8',
        'raw_content_type' => 'text/html; charset=utf-8',
    ], now()->utc(), hrtime(true));

    $jsonObs = $writer->write($scan1, 'bot_simulated', 'https://example.test/', [
        'status' => 200,
        'body' => '{"blocked":true}',
        'truncated' => false,
        'error' => null,
        'user_agent' => 'test',
        'location' => null,
        'content_type' => null,
        'raw_content_type' => 'application/json; charset=utf-8',
    ], now()->utc(), hrtime(true));

    $truncObs = $writer->write($scan2, 'regular_user', 'https://example.test/', [
        'status' => 200,
        'body' => '<html><body>partial...',
        'truncated' => true,
        'error' => 'body_limit',
        'user_agent' => 'test',
        'location' => null,
        'content_type' => 'text/html; charset=utf-8',
        'raw_content_type' => 'text/html; charset=utf-8',
    ], now()->utc(), hrtime(true));

    $spaObs = $writer->write($scan2, 'bot_simulated', 'https://example.test/', [
        'status' => 200,
        'body' => '<!doctype html><html><head><title>SPA</title><script src="/app.js"></script></head><body><div id="root"></div><script>window.__S="'.str_repeat('a', 180).'";</script></body></html>',
        'truncated' => false,
        'error' => null,
        'user_agent' => 'test',
        'location' => null,
        'content_type' => 'text/html; charset=utf-8',
        'raw_content_type' => 'text/html; charset=utf-8',
    ], now()->utc(), hrtime(true));

    app(FindingSynchronizer::class)->analyze($scan1);
    app(FindingSynchronizer::class)->analyze($scan2);

    expect($emptyObs->fresh()->raw_body_bytes)->toBe(0)
        ->and($emptyObs->fresh()->parse_skip_reason)->toBe('empty_body')
        ->and($emptyObs->fresh()->analysis_status)->toBe('inconclusive')
        ->and($jsonObs->fresh()->raw_body_bytes)->toBe(16)
        ->and($jsonObs->fresh()->body_sha256)->toBe(hash('sha256', '{"blocked":true}'))
        ->and($jsonObs->fresh()->raw_content_type)->toBe('application/json; charset=utf-8')
        ->and($jsonObs->fresh()->parse_skip_reason)->toBe('unsupported_content_type')
        ->and($jsonObs->fresh()->analysis_status)->toBe('inconclusive')
        ->and($truncObs->fresh()->parse_skip_reason)->toBe('transport_error')
        ->and($truncObs->fresh()->analysis_status)->toBe('inconclusive')
        ->and($spaObs->fresh()->parse_skip_reason)->toBe('spa_or_js_shell')
        ->and($spaObs->fresh()->analysis_status)->toBe('inconclusive');
});

test('scan evidence UI distinguishes no_signal, inconclusive, partial, and failed without claiming domain safety', function () {
    $operator = User::factory()->create();
    $target = Target::factory()->create(['is_active' => true]);

    $normalScan = Scan::factory()->create(['target_id' => $target->id, 'status' => 'completed']);
    Observation::factory()->create([
        'scan_id' => $normalScan->id,
        'identity' => 'regular_user',
        'response_status' => 200,
        'analysis_status' => 'no_signal',
        'analysis_reason' => 'Tidak ditemukan indikasi judol/SEO spam pada halaman yang diperiksa; hasil ini bukan klaim aman untuk halaman lain yang tidak di-scan.',
        'analysis_rule_version' => 'content-rules-2.0.0',
    ]);

    $partialScan = Scan::factory()->create(['target_id' => $target->id, 'status' => 'partial']);
    Observation::factory()->create([
        'scan_id' => $partialScan->id,
        'identity' => 'regular_user',
        'response_status' => 502,
        'analysis_status' => 'inconclusive',
        'analysis_reason' => 'Bukti konten tidak cukup untuk menilai respons (error, status non-200, atau truncation).',
        'analysis_rule_version' => 'content-rules-2.0.0',
    ]);

    $failedScan = Scan::factory()->create(['target_id' => $target->id, 'status' => 'failed']);

    $respNormal = $this->actingAs($operator)->get(route('scans.show', $normalScan));
    $respNormal->assertOk();
    expect($respNormal->getContent())->toContain('bukan klaim aman')
        ->and(strtolower($respNormal->getContent()))->not->toContain('website aman');

    $respPartial = $this->actingAs($operator)->get(route('scans.show', $partialScan));
    $respPartial->assertOk();
    expect($respPartial->getContent())->toContain('inconclusive');

    $respList = $this->actingAs($operator)->get(route('scans.index'));
    $respList->assertOk();
    expect($respList->getContent())->toContain('completed')
        ->and($respList->getContent())->toContain('partial')
        ->and($respList->getContent())->toContain('failed');
});
