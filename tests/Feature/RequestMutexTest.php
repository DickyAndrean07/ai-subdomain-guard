<?php

use App\Scanning\Reservation\RequestMutex;
use Symfony\Component\Process\Process;

test('independent workers cannot overlap and global cooldown survives process exit', function () {
    $path = tempnam(sys_get_temp_dir(), 'mutex-process-');
    $ready = $path.'.ready';
    $go = $path.'.go';
    $code = <<<'PHP'
require 'vendor/autoload.php';
$mutex = new App\Scanning\Reservation\RequestMutex($argv[1], 2);
try {
    $mutex->run(function () use ($argv) {
        if ($argv[2] === 'hold') {
            file_put_contents($argv[1].'.ready', 'ready');
            $deadline = microtime(true) + 10;
            while (! is_file($argv[1].'.go') && microtime(true) < $deadline) { usleep(10000); }
        }
    });
    echo 'ALLOWED';
} catch (DomainException) { echo 'DENIED'; }
PHP;
    $first = new Process([PHP_BINARY, '-r', $code, $path, 'hold'], base_path());
    try {
        $first->start();
        $deadline = microtime(true) + 10;
        while (! is_file($ready) && $first->isRunning() && microtime(true) < $deadline) {
            usleep(10000);
        }
        expect(is_file($ready))->toBeTrue();
        $second = new Process([PHP_BINARY, '-r', $code, $path, 'probe'], base_path());
        $second->mustRun();
        expect($second->getOutput())->toBe('DENIED');
        file_put_contents($go, 'go');
        $first->wait();
        expect($first->getOutput())->toBe('ALLOWED');
        $third = new Process([PHP_BINARY, '-r', $code, $path, 'probe'], base_path());
        $third->mustRun();
        expect($third->getOutput())->toBe('DENIED');
        usleep(2100000);
        expect((new RequestMutex($path, 2))->run(fn () => 'after cooldown'))->toBe('after cooldown');
    } finally {
        $first->stop();
        foreach ([$path, $ready, $go] as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
    }
});

test('mutex corruption and storage failure fail closed without invoking transport', function () {
    $path = tempnam(sys_get_temp_dir(), 'mutex-corrupt-');
    try {
        file_put_contents($path, 'corrupt');
        expect(fn () => (new RequestMutex($path, 2))->run(fn () => throw new LogicException('Must not run')))
            ->toThrow(DomainException::class);
        expect(fn () => (new RequestMutex($path.'/missing', 2))->run(fn () => 'bad'))->toThrow(DomainException::class);
    } finally {
        unlink($path);
    }
});
