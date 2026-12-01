<?php

use App\Jobs\RunFixtureScan;
use App\Models\Target;
use App\Models\User;
use App\Scanning\FixtureScanDispatcher;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Process\Process;

test('manual fixture scan is authorized and dispatched after commit', function () {
    Queue::fake();
    $user = User::factory()->create();
    $target = Target::factory()->create(['is_active' => true, 'scope_notes' => 'Fixture disetujui']);

    $this->actingAs($user)->post(route('targets.scans.fixture', $target))->assertRedirect(route('targets.show', $target));

    $scan = $target->scans()->sole();
    expect($scan->status)->toBe('queued')
        ->and($scan->trigger)->toBe('manual')
        ->and($scan->user_id)->toBe($user->id)
        ->and($scan->configuration)->toMatchArray(['mode' => 'fixture', 'request_delay_seconds' => 2]);
    Queue::assertPushed(RunFixtureScan::class, fn (RunFixtureScan $job) => $job->scanId === $scan->id && $job->afterCommit === true);
});

test('database job is not published until the scan transaction commits', function () {
    config()->set('queue.default', 'database');
    $target = Target::factory()->create(['is_active' => true]);
    $user = User::factory()->create();

    DB::beginTransaction();
    try {
        $scan = app(FixtureScanDispatcher::class)->dispatch($target, $user, 'manual');
        expect(DB::table('jobs')->count())->toBe(0)
            ->and($scan->status)->toBe('queued');
        DB::commit();
    } catch (Throwable $exception) {
        DB::rollBack();
        throw $exception;
    }

    expect(DB::table('jobs')->count())->toBe(1);
});

test('guest and inactive target cannot trigger a fixture scan', function () {
    Queue::fake();
    $target = Target::factory()->create(['is_active' => true]);
    $this->post(route('targets.scans.fixture', $target))->assertRedirect('/login');

    $target->update(['is_active' => false]);
    $this->actingAs(User::factory()->create())
        ->post(route('targets.scans.fixture', $target))
        ->assertSessionHasErrors('scan');

    expect($target->scans()->count())->toBe(0);
    Queue::assertNothingPushed();
});

test('manual fixture trigger requires a real csrf token', function () {
    $this->app->bind(PreventRequestForgery::class, fn ($app) => new class($app, $app['encrypter']) extends PreventRequestForgery
    {
        protected function runningUnitTests()
        {
            return false;
        }
    });
    Queue::fake();
    $target = Target::factory()->create(['is_active' => true]);
    $this->actingAs(User::factory()->create());

    $this->post(route('targets.scans.fixture', $target))->assertStatus(419);
    expect($target->scans()->count())->toBe(0);

    $this->withSession(['_token' => 'fixture-csrf'])
        ->post(route('targets.scans.fixture', $target), ['_token' => 'fixture-csrf'])
        ->assertRedirect(route('targets.show', $target));
    expect($target->scans()->count())->toBe(1);
});

test('double trigger creates only one active scan and terminal status opens a new slot', function () {
    Queue::fake();
    $target = Target::factory()->create(['is_active' => true]);
    $dispatcher = app(FixtureScanDispatcher::class);

    $first = $dispatcher->dispatch($target, User::factory()->create(), 'manual');
    expect(fn () => $dispatcher->dispatch($target->fresh(), User::factory()->create(), 'manual'))
        ->toThrow(DomainException::class);
    expect($target->scans()->count())->toBe(1);

    $first->update(['status' => 'failed', 'finished_at' => now()]);
    $second = $dispatcher->dispatch($target->fresh(), User::factory()->create(), 'manual');
    expect($second->id)->not->toBe($first->id)
        ->and($target->scans()->count())->toBe(2);
});

test('fixture command uses the same dispatcher and queues the same job', function () {
    Queue::fake();
    $target = Target::factory()->create(['is_active' => true]);

    expect(Artisan::call('scan:fixture', ['target' => $target->id]))->toBe(0);
    $scan = $target->scans()->sole();
    expect($scan->trigger)->toBe('manual')->and($scan->user_id)->toBeNull();
    Queue::assertPushed(RunFixtureScan::class, fn (RunFixtureScan $job) => $job->scanId === $scan->id);
});

test('sqlite partial unique index resolves competing transactions and terminal status releases the slot', function () {
    $path = tempnam(sys_get_temp_dir(), 'scan-lock-');
    expect($path)->not->toBeFalse();
    $defaultConnection = DB::getDefaultConnection();
    config()->set('database.connections.scan_constraint', [
        'driver' => 'sqlite',
        'database' => $path,
        'prefix' => '',
        'foreign_key_constraints' => true,
        'busy_timeout' => 5000,
    ]);
    DB::purge('scan_constraint');
    DB::setDefaultConnection('scan_constraint');
    Schema::create('scans', function (Blueprint $table): void {
        $table->id();
        $table->unsignedBigInteger('target_id');
        $table->string('status');
    });
    $migration = require database_path('migrations/2026_12_02_000001_prevent_overlapping_active_scans.php');
    $migration->up();
    $connection = new PDO('sqlite:'.$path, options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5]);
    $index = $connection->query("SELECT sql FROM sqlite_master WHERE type = 'index' AND name = 'scans_one_active_per_target'")->fetchColumn();
    expect($index)->toContain("WHERE status IN ('queued', 'running')");
    $code = <<<'PHP'
    $pdo = new PDO('sqlite:'.$argv[1], options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5]);
    $pdo->beginTransaction();
    $pdo->exec("INSERT INTO scans (target_id, status) VALUES (1, 'queued')");
    echo "ready\n";
    flush();
    usleep(750000);
    $pdo->commit();
    PHP;
    $competitor = new Process([PHP_BINARY, '-r', $code, $path], base_path());
    $competitor->setTimeout(10);
    $competitor->start();

    try {
        for ($attempt = 0; $attempt < 100 && ! str_contains($competitor->getOutput(), "ready\n"); $attempt++) {
            usleep(20000);
        }
        expect($competitor->getOutput())->toContain("ready\n");

        $conflict = null;
        try {
            $connection->exec("INSERT INTO scans (target_id, status) VALUES (1, 'running')");
        } catch (PDOException $exception) {
            $conflict = $exception;
        }
        $competitor->wait();
        expect($competitor->isSuccessful())->toBeTrue($competitor->getErrorOutput())
            ->and($conflict)->toBeInstanceOf(PDOException::class)
            ->and($conflict?->getCode())->toBe('23000');

        $connection->exec("UPDATE scans SET status = 'completed' WHERE target_id = 1");
        $connection->exec("INSERT INTO scans (target_id, status) VALUES (1, 'queued')");
        expect((int) $connection->query('SELECT COUNT(*) FROM scans')->fetchColumn())->toBe(2);
    } finally {
        $competitor->stop();
        $connection = null;
        DB::setDefaultConnection($defaultConnection);
        DB::purge('scan_constraint');
        for ($attempt = 0; $attempt < 20 && is_file($path); $attempt++) {
            set_error_handler(static fn () => true);
            try {
                unlink($path);
            } finally {
                restore_error_handler();
            }
            if (is_file($path)) {
                usleep(50000);
            }
        }
    }
});
