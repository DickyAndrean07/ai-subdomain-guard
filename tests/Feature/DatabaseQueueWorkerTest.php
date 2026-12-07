<?php

use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

test('database worker processes a committed fixture scan against loopback', function () {
    $database = tempnam(sys_get_temp_dir(), 'queue-worker-');
    expect($database)->not->toBeFalse();
    $reservation = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
    expect($reservation)->not->toBeFalse($error);
    $address = stream_socket_get_name($reservation, false);
    fclose($reservation);
    $port = (int) substr(strrchr($address, ':'), 1);
    $environment = [
        'APP_ENV' => 'testing',
        'APP_KEY' => 'base64:7e1NgnCKRf/RUP4MZXfg1ZGImO70PymjaxbzvuiNQMk=',
        'CACHE_STORE' => 'array',
        'DB_CONNECTION' => 'sqlite',
        'DB_DATABASE' => $database,
        'DB_URL' => false,
        'SCANNING_RESERVATIONS_ENABLED' => 'true',
        'SCANNING_MUTEX_PATH' => $database.'.lock',
        'FIXTURE_TRANSPORT_HOST' => '127.0.0.1',
        'FIXTURE_TRANSPORT_PORT' => (string) $port,
        'FIXTURE_TRANSPORT_PATH' => '/normal',
        'QUEUE_CONNECTION' => 'database',
        'SESSION_DRIVER' => 'array',
    ];
    $fixture = new Process([PHP_BINARY, '-S', "127.0.0.1:$port", 'tests/Fixtures/router.php'], base_path());
    $fixture->setTimeout(20);

    try {
        $migrate = new Process([PHP_BINARY, 'artisan', 'migrate', '--force', '--no-interaction'], base_path(), $environment);
        $migrate->mustRun();
        $pdo = new PDO('sqlite:'.$database, options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $now = now()->utc()->format('Y-m-d H:i:s');
        $insert = $pdo->prepare('INSERT INTO targets (host, label, scope_notes, is_active, version, created_at, updated_at) VALUES (?, ?, ?, 1, 0, ?, ?)');
        $insert->execute(['fixture.example.org', 'Worker fixture', 'Fixture sintetis terisolasi', $now, $now]);
        $targetId = (int) $pdo->lastInsertId();

        $fixture->start();
        for ($attempt = 0; $attempt < 100; $attempt++) {
            $socket = @stream_socket_client("tcp://127.0.0.1:$port", $socketError, $socketMessage, 0.05);
            if ($socket !== false) {
                fclose($socket);
                break;
            }
            usleep(20000);
        }
        expect($fixture->isRunning())->toBeTrue($fixture->getErrorOutput());

        $dispatch = new Process([PHP_BINARY, 'artisan', 'scan:fixture', (string) $targetId], base_path(), $environment);
        $dispatch->mustRun();
        expect((int) $pdo->query('SELECT COUNT(*) FROM jobs')->fetchColumn())->toBe(1)
            ->and($pdo->query('SELECT status FROM scans')->fetchColumn())->toBe('queued');

        $worker = new Process([
            PHP_BINARY, 'artisan', 'queue:work', 'database', '--queue=scans', '--once', '--tries=1', '--timeout=50', '--no-interaction',
        ], base_path(), $environment);
        $worker->setTimeout(60);
        $worker->mustRun();

        expect($pdo->query('SELECT status FROM scans')->fetchColumn())->toBe('completed')
            ->and((int) $pdo->query('SELECT COUNT(*) FROM observations')->fetchColumn())->toBe(2)
            ->and((int) $pdo->query('SELECT COUNT(*) FROM jobs')->fetchColumn())->toBe(0)
            ->and((int) $pdo->query('SELECT COUNT(*) FROM failed_jobs')->fetchColumn())->toBe(0);
    } finally {
        $fixture->stop();
        unset($insert);
        $pdo = null;
        gc_collect_cycles();
        foreach ([$database, $database.'.lock', $database.'-journal', $database.'-shm', $database.'-wal'] as $file) {
            for ($attempt = 0; $attempt < 20 && is_file($file); $attempt++) {
                set_error_handler(static fn () => true);
                try {
                    unlink($file);
                } finally {
                    restore_error_handler();
                }
                if (is_file($file)) {
                    usleep(50000);
                }
            }
        }
    }
});

test('sqlite connection applies default busy_timeout so concurrent writer processes wait cleanly without lock failure', function () {
    $configured = config('database.connections.sqlite.busy_timeout');
    expect($configured)->toBeInt()->toBeGreaterThanOrEqual(5000);

    $database = tempnam(sys_get_temp_dir(), 'sqlite-busy-');
    expect($database)->not->toBeFalse();

    $holder = null;
    try {
        config()->set('database.connections.busy_timeout_check', [
            ...config('database.connections.sqlite'),
            'database' => $database,
        ]);
        DB::purge('busy_timeout_check');
        $conn = DB::connection('busy_timeout_check');
        $conn->statement('CREATE TABLE lock_probe (id INTEGER PRIMARY KEY AUTOINCREMENT, note TEXT)');

        $pragmaTimeout = (int) ($conn->selectOne('PRAGMA busy_timeout')->timeout ?? 0);
        expect($pragmaTimeout)->toBeGreaterThanOrEqual(5000);

        // Hold a brief 250ms write lock in a child PHP process while the Laravel connection writes concurrently.
        $holderCode = '$p = new PDO("sqlite:".'.var_export($database, true).'); $p->exec("BEGIN IMMEDIATE"); $p->exec("INSERT INTO lock_probe (note) VALUES (\"holder\")"); echo "LOCKED\n"; flush(); usleep(250000); $p->exec("COMMIT");';
        $holder = new Process([PHP_BINARY, '-r', $holderCode], base_path());
        $holder->setTimeout(10);
        $holder->start();
        $holder->waitUntil(static fn (string $type, string $out): bool => str_contains($out, 'LOCKED'));

        $conn->table('lock_probe')->insert(['note' => 'waiter']);
        $holder->wait();

        expect($holder->isSuccessful())->toBeTrue($holder->getErrorOutput())
            ->and($conn->table('lock_probe')->count())->toBe(2);
    } finally {
        if ($holder instanceof Process && $holder->isRunning()) {
            $holder->stop();
        }
        DB::disconnect('busy_timeout_check');
        DB::purge('busy_timeout_check');
        foreach ([$database, $database.'-journal', $database.'-shm', $database.'-wal'] as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }
    }
});
