<?php

use App\Network\PublicHostPolicy;
use App\Network\PublicIpPolicy;
use App\Network\RedirectLocation;

test('literal host allowlist does not widen scope', function (string $host) {
    expect(fn () => (new PublicHostPolicy)->assertAllowed($host, ['approved.test']))->toThrow(DomainException::class);
})->with(['sub.approved.test', 'approved.test.evil.test', '*.approved.test', 'https://approved.test', 'approved.test/', 'approved.test:443', 'user@approved.test', 'approved.test.', ' approved.test', 'APPROVED.test', '127.0.0.1', '2130706433', '0x7f000001', '[::1]', 'localhost', "approved.test\0", 'é.test']);

test('only exact canonical host matches the allowlist', function () {
    (new PublicHostPolicy)->assertAllowed('approved.test', ['approved.test']);
    expect(true)->toBeTrue();
});

test('special addresses cannot be used for public connections', function (string $ip) {
    expect((new PublicIpPolicy)->allows($ip))->toBeFalse();
})->with(['0.0.0.0', '0.1.2.3', '10.0.0.1', '100.64.0.1', '127.0.0.1', '127.255.255.254',
    '169.254.169.254', '169.254.170.2', '168.63.129.16', '172.16.0.1', '172.31.255.255',
    '192.0.0.9', '192.0.2.1', '192.168.0.1', '192.88.99.1', '198.18.0.1', '198.19.255.255',
    '198.51.100.1', '203.0.113.1', '224.0.0.1', '255.255.255.255', '240.0.0.1',
    '::', '::1', '::ffff:127.0.0.1', '::ffff:8.8.8.8', '::127.0.0.1', 'fc00::1', 'fd00:ec2::254',
    'fe80::1', 'fe80::1%12', 'ff02::1', '64:ff9b::808:808', '64:ff9b:1::1',
    '100::1', '2001::1', '2001:2::1', '2001:10::1', '2001:20::1', '2001:db8::1',
    '2002:0808:0808::1', '3ffe::1', '3fff::1', '4000::1', 'bad', '0177.0.0.1']);

test('global unicast addresses pass without any network access', function (string $ip) {
    expect((new PublicIpPolicy)->allows($ip))->toBeTrue();
})->with(['8.8.8.8', '1.1.1.1', '2606:4700:4700::1111', '2001:4860:4860::8888']);

test('all DNS answers must be safe rather than selecting just the first', function (array $addresses) {
    expect(fn () => (new PublicIpPolicy)->validateAll($addresses))->toThrow(DomainException::class);
})->with([[[]], [['8.8.8.8', '127.0.0.1']], [['8.8.8.8', 'fe80::1']], [['bad']], [['::ffff:8.8.8.8']]]);

test('location is bounded informative text without credentials or encoded controls', function () {
    expect(RedirectLocation::sanitize('https://user:pass@other.test/path?secret=value#frag'))->toBe('https://other.test/path')
        ->and(RedirectLocation::sanitize('/next?secret=value'))->toBe('/next')
        ->and(RedirectLocation::sanitize('/a%0d%0aInjected'))->toBe('[redacted]')
        ->and(RedirectLocation::sanitize('/'.str_repeat('x', 3000)))->toBe('[redacted]')
        ->and(RedirectLocation::sanitize('javascript:alert(1)'))->toBe('[redacted]');
});
