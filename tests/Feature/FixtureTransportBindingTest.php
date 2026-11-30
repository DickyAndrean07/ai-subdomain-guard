<?php

use App\Network\FixtureTransport;

test('fixture transport requires an explicit endpoint', function () {
    config(['fixture-transport.host' => null, 'fixture-transport.port' => null, 'fixture-transport.path' => null]);

    app(FixtureTransport::class);
})->throws(InvalidArgumentException::class);

test('fixture transport resolves with an explicit endpoint in testing', function () {
    config(['fixture-transport.host' => '127.0.0.1', 'fixture-transport.port' => '12345', 'fixture-transport.path' => '/normal']);

    expect(app(FixtureTransport::class))->toBeInstanceOf(FixtureTransport::class);
});

test('fixture transport cannot resolve in production', function () {
    config(['fixture-transport.host' => '127.0.0.1', 'fixture-transport.port' => '12345', 'fixture-transport.path' => '/normal']);
    app()->detectEnvironment(fn () => 'production');

    app(FixtureTransport::class);
})->throws(RuntimeException::class, 'restricted to local and testing');

test('direct construction cannot bypass the environment gate', function () {
    app()->detectEnvironment(fn () => 'production');

    new FixtureTransport('127.0.0.1', 12345, '/normal');
})->throws(RuntimeException::class, 'restricted to local and testing');

test('an environment change after construction also blocks requests', function () {
    $transport = new FixtureTransport('127.0.0.1', 12345, '/normal');
    app()->detectEnvironment(fn () => 'production');

    $transport->fetch('fixture', 'http://127.0.0.1:12345/normal', 'regular_user');
})->throws(RuntimeException::class, 'restricted to local and testing');
