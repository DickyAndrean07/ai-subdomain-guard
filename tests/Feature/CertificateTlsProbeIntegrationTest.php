<?php

use App\Health\CertificateClassifier;
use App\Network\HttpsEndpoint;
use App\Network\PinnedTlsCertificateInspector;
use Tests\Support\TlsFixture;

test('PinnedTlsCertificateInspector verifies valid (>30d) and expiring_soon (<=30d) certs against local TLS fixture', function () {
    $inspector = new PinnedTlsCertificateInspector;
    $classifier = new CertificateClassifier;

    $validFixture = new TlsFixture(validDays: 90);
    try {
        $endpoint = HttpsEndpoint::loopbackFixture('approved.test', '127.0.0.1', $validFixture->port, $validFixture->caFile);
        $raw = $inspector->inspect($endpoint);
        $classified = $classifier->classify($raw);

        expect($raw['handshake_ok'])->toBeTrue()
            ->and($raw['chain_valid'])->toBeTrue()
            ->and($raw['hostname_matches'])->toBeTrue()
            ->and($raw['days_remaining'])->toBeGreaterThan(30)
            ->and($raw['valid_from'])->not->toBeNull()
            ->and($raw['valid_to'])->not->toBeNull()
            ->and($raw['issuer_cn'])->toContain('Guard temporary test CA')
            ->and($raw['subject_cn'])->toBe('approved.test')
            ->and($classified['classification'])->toBe('valid');
    } finally {
        $validFixture->close();
    }

    $soonFixture = new TlsFixture(validDays: 10);
    try {
        $endpoint = HttpsEndpoint::loopbackFixture('approved.test', '127.0.0.1', $soonFixture->port, $soonFixture->caFile);
        $raw = $inspector->inspect($endpoint);
        $classified = $classifier->classify($raw);

        expect($raw['handshake_ok'])->toBeTrue()
            ->and($raw['chain_valid'])->toBeTrue()
            ->and($raw['hostname_matches'])->toBeTrue()
            ->and($raw['days_remaining'])->toBeLessThanOrEqual(30)
            ->and($classified['classification'])->toBe('expiring_soon');
    } finally {
        $soonFixture->close();
    }
});

test('PinnedTlsCertificateInspector proves expired, hostname mismatch, untrusted chain, and timeout without insecure fallback', function () {
    $inspector = new PinnedTlsCertificateInspector(connectTimeout: 1, timeout: 1);
    $classifier = new CertificateClassifier;

    // 1. Expired cert
    $expired = new TlsFixture(expired: true);
    try {
        $endpoint = HttpsEndpoint::loopbackFixture('approved.test', '127.0.0.1', $expired->port, $expired->caFile);
        $raw = $inspector->inspect($endpoint);
        expect($raw['handshake_ok'])->toBeFalse()
            ->and($raw['failure_code'])->toBe('cert_expired')
            ->and($classifier->classify($raw)['classification'])->toBe('invalid')
            ->and($expired->received())->toBe('');
    } finally {
        $expired->close();
    }

    // 2. Hostname mismatch
    $mismatch = new TlsFixture(validDays: 60);
    try {
        $endpoint = HttpsEndpoint::loopbackFixture('mismatch.test', '127.0.0.1', $mismatch->port, $mismatch->caFile);
        $raw = $inspector->inspect($endpoint);
        expect($raw['handshake_ok'])->toBeFalse()
            ->and($raw['failure_code'])->toBe('hostname_mismatch')
            ->and($raw['hostname_matches'])->toBeFalse()
            ->and($classifier->classify($raw)['classification'])->toBe('invalid')
            ->and($mismatch->received())->toBe('');
    } finally {
        $mismatch->close();
    }

    // 3. Untrusted CA chain
    $untrusted = new TlsFixture(validDays: 60);
    $otherCa = new TlsFixture(validDays: 60);
    try {
        $endpoint = HttpsEndpoint::loopbackFixture('approved.test', '127.0.0.1', $untrusted->port, $otherCa->caFile);
        $raw = $inspector->inspect($endpoint);
        expect($raw['handshake_ok'])->toBeFalse()
            ->and($raw['failure_code'])->toBe('untrusted_chain')
            ->and($raw['chain_valid'])->toBeFalse()
            ->and($classifier->classify($raw)['classification'])->toBe('invalid')
            ->and($untrusted->received())->toBe('');
    } finally {
        $untrusted->close();
        $otherCa->close();
    }

    // 4. Timeout -> inconclusive (must NOT fabricate expired)
    $slow = new TlsFixture(delay: 3, validDays: 60);
    try {
        $endpoint = HttpsEndpoint::loopbackFixture('approved.test', '127.0.0.1', $slow->port, $slow->caFile);
        $raw = $inspector->inspect($endpoint);
        expect($raw['handshake_ok'])->toBeFalse()
            ->and($raw['failure_code'])->toBe('dns_or_connect_error')
            ->and($classifier->classify($raw)['classification'])->toBe('inconclusive');
    } finally {
        $slow->close();
    }
});
