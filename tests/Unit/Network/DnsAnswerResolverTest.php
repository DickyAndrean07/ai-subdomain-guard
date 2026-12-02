<?php

use App\Network\DnsAnswerResolver;

test('resolver follows bounded aliases and validates every A and AAAA answer', function () {
    $lookups = [];
    $resolver = new DnsAnswerResolver(function ($host) use (&$lookups) {
        $lookups[] = $host;

        return $host === 'approved.test'
            ? [['type' => 'CNAME', 'target' => 'edge.test.']]
            : [['type' => 'A', 'ip' => '8.8.8.8'], ['type' => 'AAAA', 'ipv6' => '2606:4700:4700::1111']];
    });
    expect($resolver->resolve('approved.test'))->toBe(['8.8.8.8', '2606:4700:4700::1111'])
        ->and($lookups)->toBe(['approved.test', 'edge.test']);
});

test('malformed mixed unsafe failed empty and cyclic DNS fail closed', function (array|false $records) {
    expect(fn () => (new DnsAnswerResolver(fn () => $records))->resolve('approved.test'))->toThrow(DomainException::class);
})->with([
    [false], [[]], [[['type' => 'A']]], [[['type' => 'CNAME', 'target' => 'approved.test']]],
    [[['type' => 'A', 'ip' => '8.8.8.8'], ['type' => 'AAAA', 'ipv6' => '::1']]],
    [[['type' => 'CNAME', 'target' => '127.0.0.1']]],
]);

test('each resolution uses fresh answers and rejects DNS rebinding', function () {
    $count = 0;
    $resolver = new DnsAnswerResolver(function () use (&$count) {
        return [['type' => 'A', 'ip' => ++$count === 1 ? '8.8.8.8' : '127.0.0.1']];
    });
    expect($resolver->resolve('approved.test'))->toBe(['8.8.8.8'])
        ->and(fn () => $resolver->resolve('approved.test'))->toThrow(DomainException::class);
});
