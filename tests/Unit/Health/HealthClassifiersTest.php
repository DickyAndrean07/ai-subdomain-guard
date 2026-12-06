<?php

use App\Health\AvailabilityClassifier;
use App\Health\CertificateClassifier;

test('AvailabilityClassifier separates responding, responding_with_error, unreachable_from_probe, and inconclusive honestly', function () {
    $classifier = new AvailabilityClassifier;

    // 200 OK -> responding
    $ok = $classifier->classify([
        ['http_status' => 200, 'error_type' => null, 'redirect_location' => null],
    ]);
    expect($ok['classification'])->toBe('responding')
        ->and($ok['threshold_reached'])->toBeFalse()
        ->and($ok['recheck_performed'])->toBeFalse();

    // 302 redirect -> responding (without following redirect)
    $redir = $classifier->classify([
        ['http_status' => 302, 'error_type' => null, 'redirect_location' => 'https://jdih.gresikkab.go.id/beranda'],
    ]);
    expect($redir['classification'])->toBe('responding')
        ->and($redir['threshold_reached'])->toBeFalse();

    // 403 / 429 -> responding_with_error (stop policy, NOT down)
    foreach ([403, 429] as $code) {
        $blocked = $classifier->classify([
            ['http_status' => $code, 'error_type' => null, 'redirect_location' => null],
        ]);
        expect($blocked['classification'])->toBe('responding_with_error')
            ->and($blocked['threshold_reached'])->toBeFalse();
    }

    // 500 / 503 -> responding_with_error (server responded with error, NOT down)
    foreach ([500, 503] as $code) {
        $err = $classifier->classify([
            ['http_status' => $code, 'error_type' => null, 'redirect_location' => null],
        ]);
        expect($err['classification'])->toBe('responding_with_error')
            ->and($err['threshold_reached'])->toBeFalse();
    }

    // Single timeout / DNS error (no confirmation attempt) -> inconclusive (MUST NOT declare down)
    $singleTimeout = $classifier->classify([
        ['http_status' => null, 'error_type' => 'curl_28', 'redirect_location' => null],
    ]);
    expect($singleTimeout['classification'])->toBe('inconclusive')
        ->and($singleTimeout['threshold_reached'])->toBeFalse()
        ->and($singleTimeout['in_app_notice'])->toBeNull();

    // Two consecutive failures (bounded confirmation threshold reached) -> unreachable_from_probe
    $confirmedUnreachable = $classifier->classify([
        ['http_status' => null, 'error_type' => 'curl_28', 'redirect_location' => null],
        ['http_status' => null, 'error_type' => 'curl_28', 'redirect_location' => null],
    ]);
    expect($confirmedUnreachable['classification'])->toBe('unreachable_from_probe')
        ->and($confirmedUnreachable['threshold_reached'])->toBeTrue()
        ->and($confirmedUnreachable['recheck_performed'])->toBeTrue()
        ->and($confirmedUnreachable['in_app_notice'])->not->toBeNull();

    // Failed #1 then recovered 200 on #2 -> responding with recheck_performed=true
    $recovered = $classifier->classify([
        ['http_status' => null, 'error_type' => 'curl_28', 'redirect_location' => null],
        ['http_status' => 200, 'error_type' => null, 'redirect_location' => null],
    ]);
    expect($recovered['classification'])->toBe('responding')
        ->and($recovered['recheck_performed'])->toBeTrue()
        ->and($recovered['threshold_reached'])->toBeFalse();
});

test('CertificateClassifier distinguishes valid, expiring_soon, invalid, and inconclusive without fabricating expiry', function () {
    $classifier = new CertificateClassifier;

    expect($classifier->classify([
        'handshake_ok' => true,
        'chain_valid' => true,
        'hostname_matches' => true,
        'days_remaining' => 60,
        'failure_code' => null,
    ])['classification'])->toBe('valid');

    expect($classifier->classify([
        'handshake_ok' => true,
        'chain_valid' => true,
        'hostname_matches' => true,
        'days_remaining' => 15,
        'failure_code' => null,
    ])['classification'])->toBe('expiring_soon');

    foreach (['cert_expired', 'cert_not_yet_valid', 'hostname_mismatch', 'untrusted_chain'] as $code) {
        expect($classifier->classify([
            'handshake_ok' => false,
            'chain_valid' => $code === 'hostname_mismatch' ? null : false,
            'hostname_matches' => $code === 'hostname_mismatch' ? false : null,
            'days_remaining' => null,
            'failure_code' => $code,
        ])['classification'])->toBe('invalid');
    }

    // Timeout / generic handshake failure -> inconclusive (NEVER invents expired)
    foreach (['dns_or_connect_error', 'handshake_inconclusive', 'pin_mismatch'] as $code) {
        $result = $classifier->classify([
            'handshake_ok' => false,
            'chain_valid' => null,
            'hostname_matches' => null,
            'days_remaining' => null,
            'failure_code' => $code,
        ]);
        expect($result['classification'])->toBe('inconclusive')
            ->and(strtolower($result['reason']))->not->toContain('pasti kedaluwarsa');
    }
});
