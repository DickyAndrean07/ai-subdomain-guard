<?php

use App\Models\Scan;
use App\Models\Target;
use App\Network\FixtureFetcher;
use App\Scanning\FixtureScanDispatcher;
use App\Scanning\FixtureScanOrchestrator;
use App\Scanning\Reservation\Reservation;
use App\Scanning\Reservation\ReservationGate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Symfony\Component\Process\Process;

beforeEach(function () {
    config()->set('scanning.reservations_enabled', true);
    DB::table('scan_reservations')->delete();
});

test('host slot and cooldown are atomic across scans and release preserves cooldown', function () {
    $gate = new ReservationGate(1, 2, 30, 15, 10);
    $first = $gate->reserve('fixture.example', 1, 1000);
    expect($first)->not->toBeNull()->and($first->expiresAt)->toBe(1025)
        ->and($gate->reserve('fixture.example', 2, 1001))->toBeNull()
        ->and($gate->release($first))->toBeTrue()
        ->and(DB::table('scan_reservations')->where('host', 'fixture.example')->value('next_allowed_at'))->toBe(1030)
        ->and($gate->reserve('fixture.example', 2, 1029))->toBeNull()
        ->and($gate->reserve('fixture.example', 2, 1030))->not->toBeNull();
});

test('expired lease can be replaced and stale fencing token cannot use or release replacement', function () {
    $gate = new ReservationGate(1, 1, 0, 15, 10);
    $old = $gate->reserve('fixture.example', 1, 1000);
    $new = $gate->reserve('fixture.example', 2, 1026);
    expect($old)->not->toBeNull()->and($new)->not->toBeNull()
        ->and($gate->owns($old, 1026))->toBeFalse()
        ->and($gate->release($old))->toBeFalse()
        ->and($gate->owns($new, 1026))->toBeTrue()
        ->and($gate->renew($old, 1026))->toBeNull()
        ->and($gate->release($new))->toBeTrue();
});

test('request authorization renews a valid lease for hard timeout plus margin', function () {
    $gate = new ReservationGate(1, 1, 0, 15, 10);
    $initial = $gate->reserve('fixture.example', 1, 1000);
    $authorized = $gate->authorizeForRequest($initial, 1010);
    expect($authorized)->not->toBeNull()
        ->and($authorized->expiresAt)->toBe(1035)
        ->and($gate->owns($authorized, 1034))->toBeTrue()
        ->and($gate->owns($authorized, 1035))->toBeFalse()
        ->and($gate->release($authorized))->toBeTrue();
});

test('manual and scheduled requests use the same gate and first response stop prevents second reservation', function () {
    Sleep::fake();
    Queue::fake();
    app()->instance(ReservationGate::class, new ReservationGate(1, 1, 0, 15, 10));
    $fetcher = new class implements FixtureFetcher
    {
        public array $calls = [];

        public int $status = 200;

        public function url(): string
        {
            return 'http://127.0.0.1:18987/normal';
        }

        public function fetch(string $mode, string $url, string $identity): array
        {
            $this->calls[] = [$mode, $url, $identity];

            return ['status' => $this->status, 'body' => '<html><body>fixture</body></html>',
                'truncated' => false, 'error' => null, 'user_agent' => 'fixture-agent',
                'location' => null, 'content_type' => 'text/html; charset=utf-8'];
        }
    };
    app()->instance(FixtureFetcher::class, $fetcher);
    $target = Target::factory()->create(['is_active' => true]);
    $dispatcher = app(FixtureScanDispatcher::class);
    $manual = $dispatcher->dispatch($target, null, 'manual');
    app(FixtureScanOrchestrator::class)->run($manual->id);
    expect($fetcher->calls)->toHaveCount(2)
        ->and($manual->fresh()->status)->toBe('completed');

    $fetcher->status = 429;
    $scheduled = $dispatcher->dispatch($target, null, 'scheduled');
    $before = DB::table('scan_reservation_guard')->value('version');
    app(FixtureScanOrchestrator::class)->run($scheduled->id);
    expect($scheduled->fresh()->status)->toBe('partial')
        ->and($fetcher->calls)->toHaveCount(3)
        ->and($scheduled->observations()->count())->toBe(1)
        ->and(DB::table('scan_reservation_guard')->value('version'))->toBe($before + 3);
});

test('first request error or redirect stops before another reservation or retry', function () {
    Sleep::fake();
    app()->instance(ReservationGate::class, new ReservationGate(1, 1, 0, 15, 10));
    foreach ([
        ['status' => null, 'error' => 'curl_28', 'location' => null],
        ['status' => 302, 'error' => null, 'location' => '/elsewhere'],
    ] as $first) {
        $fetcher = new class($first) implements FixtureFetcher
        {
            public int $calls = 0;

            public function __construct(private array $first) {}

            public function url(): string
            {
                return 'http://127.0.0.1:18987/normal';
            }

            public function fetch(string $mode, string $url, string $identity): array
            {
                $this->calls++;

                return ['status' => $this->first['status'], 'body' => '', 'truncated' => false,
                    'error' => $this->first['error'], 'user_agent' => 'fixture-agent',
                    'location' => $this->first['location'], 'content_type' => null];
            }
        };
        app()->instance(FixtureFetcher::class, $fetcher);
        $target = Target::factory()->create(['is_active' => true]);
        $scan = Scan::factory()->create(['target_id' => $target, 'status' => 'queued',
            'configuration' => ['mode' => 'fixture', 'request_delay_seconds' => 2]]);
        $before = DB::table('scan_reservation_guard')->value('version');
        app(FixtureScanOrchestrator::class)->run($scan->id);
        expect($fetcher->calls)->toBe(1)
            ->and($scan->observations()->count())->toBe(1)
            ->and(DB::table('scan_reservation_guard')->value('version'))->toBe($before + 3);
    }
});

test('global concurrency is enforced across distinct hosts', function () {
    $gate = new ReservationGate(1, 1, 0, 15, 10);
    expect($gate->reserve('one.example', 1, 100))->not->toBeNull()
        ->and($gate->reserve('two.example', 2, 100))->toBeNull();
});

test('denied reservation cannot invoke transport', function () {
    app()->instance(ReservationGate::class, new ReservationGate(1, 1, 0, 15, 10));
    $blocker = app(ReservationGate::class)->reserve('other.example', 99);
    expect($blocker)->not->toBeNull();
    $fetcher = new class implements FixtureFetcher
    {
        public int $calls = 0;

        public function url(): string
        {
            return 'http://127.0.0.1:18987/normal';
        }

        public function fetch(string $mode, string $url, string $identity): array
        {
            $this->calls++;
            throw new RuntimeException('Transport must not run.');
        }
    };
    app()->instance(FixtureFetcher::class, $fetcher);
    $target = Target::factory()->create(['is_active' => true]);
    $scan = Scan::factory()->create(['target_id' => $target, 'status' => 'queued',
        'configuration' => ['mode' => 'fixture', 'request_delay_seconds' => 2]]);
    app(FixtureScanOrchestrator::class)->run($scan->id);
    expect($fetcher->calls)->toBe(0)
        ->and($scan->fresh()->status)->toBe('failed')
        ->and($scan->observations()->count())->toBe(0);
});

test('recorder cannot fetch or release worker B lease when A is replaced before request authorization', function () {
    $gate = new class(1, 1, 0, 15, 10) extends ReservationGate
    {
        public ?Reservation $replacement = null;

        public function authorizeForRequest(Reservation $reservation, ?int $now = null): ?Reservation
        {
            if ($this->replacement === null) {
                DB::table('scan_reservations')->where('host', $reservation->host)
                    ->where('token', $reservation->token)->update(['expires_at' => time() - 1]);
                $this->replacement = parent::reserve($reservation->host, $reservation->scanId + 1000);
            }

            return parent::authorizeForRequest($reservation, $now);
        }
    };
    app()->instance(ReservationGate::class, $gate);
    $fetcher = new class implements FixtureFetcher
    {
        public int $calls = 0;

        public function url(): string
        {
            return 'http://127.0.0.1:18987/normal';
        }

        public function fetch(string $mode, string $url, string $identity): array
        {
            $this->calls++;
            throw new RuntimeException('Stale worker must not fetch.');
        }
    };
    app()->instance(FixtureFetcher::class, $fetcher);
    $scan = Scan::factory()->create([
        'target_id' => Target::factory()->create(['is_active' => true]),
        'status' => 'queued',
        'configuration' => ['mode' => 'fixture', 'request_delay_seconds' => 2],
    ]);
    app(FixtureScanOrchestrator::class)->run($scan->id);
    expect($fetcher->calls)->toBe(0)
        ->and($scan->fresh()->status)->toBe('failed')
        ->and($gate->replacement)->not->toBeNull()
        ->and($gate->owns($gate->replacement))->toBeTrue()
        ->and(DB::table('scan_reservations')->where('host', $gate->replacement->host)->value('token'))->toBe($gate->replacement->token)
        ->and($scan->observations()->count())->toBe(0);
});

test('gate fails closed outside explicit isolated test configuration', function () {
    config()->set('scanning.reservations_enabled', false);
    expect(app(ReservationGate::class)->reserve('fixture.example', 1, 100))->toBeNull();
});

test('independent processes contend for a SQLite file and busy or missing guard fails closed', function () {
    $database = tempnam(sys_get_temp_dir(), 'scan-gate-');
    expect($database)->not->toBeFalse();
    $environment = [
        'APP_ENV' => 'testing', 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => $database,
        'DB_URL' => false, 'SCANNING_RESERVATIONS_ENABLED' => 'true',
    ];
    $code = <<<'PHP'
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config()->set('scanning.reservations_enabled', true);
Illuminate\Support\Facades\DB::statement('PRAGMA busy_timeout = 100');
$r = (new App\Scanning\Reservation\ReservationGate(1, 1, 5, 15, 10))->reserve($argv[1], (int) $argv[2], (int) $argv[3]);
echo $r === null ? 'DENIED' : $r->token;
PHP;
    try {
        (new Process([PHP_BINARY, 'artisan', 'migrate', '--force', '--no-interaction'], base_path(), $environment))->mustRun();
        $first = new Process([PHP_BINARY, '-r', $code, 'one.example', '1', '1000'], base_path(), $environment);
        $second = new Process([PHP_BINARY, '-r', $code, 'two.example', '2', '1000'], base_path(), $environment);
        $first->start();
        $second->start();
        $first->wait();
        $second->wait();
        expect($first->isSuccessful())->toBeTrue($first->getErrorOutput())
            ->and($second->isSuccessful())->toBeTrue($second->getErrorOutput())
            ->and(collect([$first->getOutput(), $second->getOutput()])->filter(fn ($output) => $output === 'DENIED')->count())->toBe(1);

        $pdo = new PDO('sqlite:'.$database);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $winner = (string) $pdo->query('SELECT host FROM scan_reservations LIMIT 1')->fetchColumn();
        $cooldown = new Process([PHP_BINARY, '-r', $code, $winner, '3', '1001'], base_path(), $environment);
        $cooldown->mustRun();
        expect($cooldown->getOutput())->toBe('DENIED');
        $expired = new Process([PHP_BINARY, '-r', $code, $winner, '4', '1026'], base_path(), $environment);
        $expired->mustRun();
        expect($expired->getOutput())->not->toBe('DENIED');
        $pdo->exec('BEGIN IMMEDIATE');
        $busy = new Process([PHP_BINARY, '-r', $code, 'third.example', '3', '1030'], base_path(), $environment);
        $busy->setTimeout(15);
        $busy->mustRun();
        expect($busy->getOutput())->toBe('DENIED');
        $pdo->exec('ROLLBACK');
        $pdo->exec('DELETE FROM scan_reservation_guard');
        $conflict = new Process([PHP_BINARY, '-r', $code, 'fourth.example', '4', '1030'], base_path(), $environment);
        $conflict->mustRun();
        expect($conflict->getOutput())->toBe('DENIED');
    } finally {
        if (isset($pdo)) {
            try {
                $pdo->exec('ROLLBACK');
            } catch (Throwable) {
            }
            $pdo = null;
        }
        foreach ([$database, $database.'-journal', $database.'-wal', $database.'-shm'] as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
    }
});
