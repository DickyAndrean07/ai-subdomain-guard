<?php

use App\Models\Scan;
use App\Models\Target;
use App\Scanning\FixtureScanDispatcher;
use Illuminate\Support\Facades\Queue;
use Symfony\Component\Process\Process;

test('scheduled dispatch cannot overlap an active manual scan', function () {
    Queue::fake();
    $target = Target::factory()->create(['is_active' => true]);
    $dispatcher = app(FixtureScanDispatcher::class);

    $manual = $dispatcher->dispatch($target, null, 'manual');

    expect(fn () => $dispatcher->dispatch($target->fresh(), null, 'scheduled'))
        ->toThrow(DomainException::class, 'Target sudah memiliki scan yang sedang antre atau berjalan.')
        ->and($manual->fresh()->trigger)->toBe('manual')
        ->and(Scan::query()->count())->toBe(1);
});

test('scheduler is disabled unless explicitly enabled', function () {
    config()->set('fixture-scheduler.enabled', false);
    config()->set('fixture-scheduler.target_id', '1');
    config()->set('fixture-scheduler.interval', 'everyMinute');

    expect(Artisan::call('schedule:list'))->toBe(0)
        ->and(Artisan::output())->not->toContain('fixture scan target');
});

test('scheduled dispatch refuses an inactive target', function () {
    Queue::fake();
    $target = Target::factory()->create(['is_active' => false]);

    expect(fn () => app(FixtureScanDispatcher::class)->dispatch($target, null, 'scheduled'))
        ->toThrow(DomainException::class, 'Target harus aktif sebelum scan fixture dijadwalkan.')
        ->and(Scan::query()->count())->toBe(0);
});

test('scheduler is opt in and only lists the explicitly configured fixture target', function () {
    $target = Target::factory()->create(['is_active' => true]);
    config()->set('fixture-scheduler.enabled', true);
    config()->set('fixture-scheduler.target_id', (string) $target->id);
    config()->set('fixture-scheduler.interval', 'everyMinute');

    expect(Artisan::output())->toBe('');
    expect(Artisan::call('schedule:list'))->toBe(0)
        ->and(Artisan::output())->toContain('fixture scan target')
        ->and(Artisan::output())->not->toContain('targets');
});

test('real scheduler queues a scheduled fixture scan and a database worker completes it', function () {
    $database = tempnam(sys_get_temp_dir(), 'scheduled-worker-');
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
        'FIXTURE_SCHEDULER_ENABLED' => 'true',
        'FIXTURE_SCHEDULER_TARGET_ID' => '1',
        'FIXTURE_SCHEDULER_INTERVAL' => 'everyMinute',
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
        $insert->execute(['fixture.scheduler.test', 'Scheduled fixture', 'Fixture sintetis terisolasi', $now, $now]);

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

        $schedule = new Process([PHP_BINARY, 'artisan', 'schedule:run', '--no-interaction'], base_path(), $environment);
        $schedule->mustRun();
        expect($pdo->query('SELECT trigger FROM scans')->fetchColumn())->toBe('scheduled', $schedule->getOutput().$schedule->getErrorOutput())
            ->and((int) $pdo->query('SELECT COUNT(*) FROM jobs')->fetchColumn())->toBe(1);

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
