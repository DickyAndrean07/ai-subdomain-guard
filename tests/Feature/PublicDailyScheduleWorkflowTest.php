<?php

use App\Health\CertificateCheckRunner;
use App\Jobs\RunCertificateCheck;
use App\Jobs\RunPublicScan;
use App\Models\AvailabilityCheck;
use App\Models\CertificateCheck;
use App\Models\PublicScanSession;
use App\Models\PublicScheduleRun;
use App\Models\PublicScheduleSetting;
use App\Models\Scan;
use App\Models\Target;
use App\Models\TargetPage;
use App\Models\User;
use App\Network\DnsResolver;
use App\Network\HttpsEndpoint;
use App\Network\HttpsFetcher;
use App\Network\TlsCertificateInspector;
use App\Scanning\PublicDailyScheduler;
use App\Scanning\PublicDatasetBootstrapper;
use App\Scanning\PublicScanRunner;
use App\Scanning\Reservation\RequestMutex;
use App\Scanning\Reservation\ReservationGate;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;

afterEach(function (): void {
    CarbonImmutable::setTestNow();
    if (DB::getDefaultConnection() === 'daily_schedule_test') {
        DB::disconnect('daily_schedule_test');
        DB::setDefaultConnection('sqlite');
        DB::purge('daily_schedule_test');
    }
});

function bootIsolatedDailyScheduleDb(bool $allowScheduledContract = true): User
{
    $approval = [
        'allowed_domains' => ['gresikkab.go.id'],
        'reference' => 'Persetujuan cakupan subdomain gresikkab.go.id oleh Mas Aris',
        'method' => 'GET',
        'path' => '/',
        'port' => 443,
        'delay_seconds' => 2,
        'concurrency' => 1,
        'max_requests' => 2,
        'redirects' => false,
        'private_evidence' => true,
        'max_session_minutes' => 120,
    ];

    if ($allowScheduledContract) {
        $approval['scheduled_daily'] = [
            'allowed' => true,
            'reference' => 'Persetujuan jadwal harian tanpa operator untuk *.gresikkab.go.id',
            'max_days' => 30,
            'max_targets_per_run' => 25,
            'max_pages_per_run' => 100,
        ];
    }

    config()->set([
        'scanning.dataset' => 'public',
        'scanning.reservations_enabled' => true,
        'public-network.enabled' => true,
        'public-network.transport_verified' => false,
        'public-network.approval' => $approval,
        'database.connections.daily_schedule_test' => [
            'driver' => 'sqlite',
            'url' => '',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => true,
        ],
    ]);

    DB::purge('daily_schedule_test');
    DB::setDefaultConnection('daily_schedule_test');
    app(PublicDatasetBootstrapper::class)->initializeInMemoryForTesting('daily_schedule_test');
    Artisan::call('migrate', [
        '--database' => 'daily_schedule_test',
        '--force' => true,
        '--no-interaction' => true,
    ]);

    app()->instance(ReservationGate::class, new ReservationGate(1, 1, 0));
    app()->instance(RequestMutex::class, new class(sys_get_temp_dir().'/daily_schedule_test_mutex', 2) extends RequestMutex
    {
        public function run(Closure $request): mixed
        {
            return $request();
        }
    });

    return User::factory()->create();
}

test('Jadwal Otomatis panel enforces auth, CSRF, explicit scheduled contract, CAS double-click, and shows budget and activation consequence', function () {
    $user = bootIsolatedDailyScheduleDb(allowScheduledContract: true);

    $target = Target::factory()->create([
        'host' => 'poedak.gresikkab.go.id',
        'path' => '/',
        'is_active' => true,
        'scope_notes' => 'Scope Gresik',
    ]);
    TargetPage::query()->create(['target_id' => $target->id, 'path' => '/layanan']);

    $inactiveTarget = Target::factory()->create([
        'host' => 'baru.gresikkab.go.id',
        'path' => '/',
        'is_active' => false,
        'scope_notes' => 'Siap aktif',
    ]);

    // Guest redirected
    $this->get(route('public-schedule.show'))->assertRedirect(route('login'));
    $this->put(route('public-schedule.update'))->assertRedirect(route('login'));

    // Target activation UI explains consequence for automatic daily schedule
    $this->actingAs($user)
        ->get(route('targets.show', $inactiveTarget))
        ->assertOk()
        ->assertSee('Jadwal Otomatis');

    // Schedule page renders off by default with worst-case budget (1 active target, 2 pages -> max 4 GET + 1 TLS)
    $this->actingAs($user)
        ->get(route('public-schedule.show'))
        ->assertOk()
        ->assertSee('Jadwal Otomatis')
        ->assertSee('Nonaktif')
        ->assertSee('4 GET')
        ->assertSee('1 koneksi TLS');

    // Enabling without risk acknowledgement fails
    $this->actingAs($user)
        ->put(route('public-schedule.update'), [
            'version' => 0,
            'is_enabled' => '1',
            'run_time_wib' => '03:30',
            'authorized_until_date' => now()->timezone('Asia/Jakarta')->addDays(7)->format('Y-m-d'),
        ])
        ->assertSessionHasErrors('unattended_risk_accepted');

    // Enabling beyond max_days (30) fails
    $this->actingAs($user)
        ->put(route('public-schedule.update'), [
            'version' => 0,
            'is_enabled' => '1',
            'run_time_wib' => '03:30',
            'authorized_until_date' => now()->timezone('Asia/Jakarta')->addDays(45)->format('Y-m-d'),
            'unattended_risk_accepted' => '1',
        ])
        ->assertSessionHasErrors('authorized_until_date');

    // Valid activation succeeds
    $expiryDate = now()->timezone('Asia/Jakarta')->addDays(10)->format('Y-m-d');
    $this->actingAs($user)
        ->put(route('public-schedule.update'), [
            'version' => 0,
            'is_enabled' => '1',
            'run_time_wib' => '03:30',
            'authorized_until_date' => $expiryDate,
            'unattended_risk_accepted' => '1',
        ])
        ->assertRedirect(route('public-schedule.show'));

    $setting = PublicScheduleSetting::current();
    expect($setting->is_enabled)->toBeTrue()
        ->and($setting->run_time_wib)->toBe('03:30')
        ->and($setting->unattended_risk_accepted)->toBeTrue()
        ->and($setting->version)->toBe(1);

    // Double-click / stale version=0 rejected by optimistic CAS
    $this->actingAs($user)
        ->put(route('public-schedule.update'), [
            'version' => 0,
            'is_enabled' => '1',
            'run_time_wib' => '04:00',
            'authorized_until_date' => $expiryDate,
            'unattended_risk_accepted' => '1',
        ])
        ->assertSessionHasErrors('version');

    // Manual scan button STILL requires manual 120-min session (scheduled auth NEVER bypasses manual session!)
    $this->actingAs($user)
        ->post(route('targets.scans.public', $target), ['path' => '/'])
        ->assertSessionHasErrors('scan');

    // CSRF enforced
    $this->app->bind(PreventRequestForgery::class, fn ($app) => new class($app, $app['encrypter']) extends PreventRequestForgery
    {
        protected function runningUnitTests()
        {
            return false;
        }
    });
    $this->actingAs($user)->put(route('public-schedule.update'), ['version' => 1])->assertStatus(419);
});

test('daily scheduler fails closed when private scheduled_daily contract is absent', function () {
    $user = bootIsolatedDailyScheduleDb(allowScheduledContract: false);

    $this->actingAs($user)
        ->get(route('public-schedule.show'))
        ->assertOk()
        ->assertSee('Persetujuan jadwal harian tanpa operator');

    $this->actingAs($user)
        ->put(route('public-schedule.update'), [
            'version' => 0,
            'is_enabled' => '1',
            'run_time_wib' => '03:00',
            'authorized_until_date' => now()->timezone('Asia/Jakarta')->addDays(5)->format('Y-m-d'),
            'unattended_risk_accepted' => '1',
        ])
        ->assertSessionHasErrors('schedule');

    expect(PublicScheduleSetting::current()->is_enabled)->toBeFalse();
});

test('daily scheduler executes all active in-scope targets and pages at WIB time with B04 once per host and picks up newly activated targets next day', function () {
    Sleep::fake();
    Queue::fake();
    $user = bootIsolatedDailyScheduleDb(allowScheduledContract: true);

    $dns = new class implements DnsResolver
    {
        public function resolve(string $host): array
        {
            return ['172.67.75.136'];
        }
    };

    $http = new class implements HttpsFetcher
    {
        /** @var list<string> */
        public array $urls = [];

        public function fetch(HttpsEndpoint $endpoint, string $identity): array
        {
            $this->urls[] = $endpoint->url();

            return [
                'status' => 200,
                'body' => '<html><head><title>Resmi</title></head><body>OK</body></html>',
                'truncated' => false,
                'error' => null,
                'user_agent' => 'test-ua',
                'location' => null,
                'content_type' => 'text/html',
            ];
        }
    };

    $tls = new class implements TlsCertificateInspector
    {
        public int $calls = 0;

        public function inspect(HttpsEndpoint $endpoint): array
        {
            $this->calls++;

            return [
                'handshake_ok' => true,
                'checked_at' => now()->utc(),
                'valid_from' => now()->utc()->subDays(10),
                'valid_to' => now()->utc()->addDays(75),
                'days_remaining' => 75,
                'hostname_matches' => true,
                'chain_valid' => true,
                'issuer_cn' => 'Synthetic CA',
                'subject_cn' => $endpoint->host,
                'san_entries' => [$endpoint->host],
                'failure_code' => null,
            ];
        }
    };

    app()->instance(DnsResolver::class, $dns);
    app()->instance(HttpsFetcher::class, $http);
    app()->instance(TlsCertificateInspector::class, $tls);

    $t1 = Target::factory()->create(['host' => 'poedak.gresikkab.go.id', 'path' => '/', 'is_active' => true, 'scope_notes' => 'Scope']);
    TargetPage::query()->create(['target_id' => $t1->id, 'path' => '/layanan']);
    $t2 = Target::factory()->create(['host' => 'jdih.gresikkab.go.id', 'path' => '/beranda', 'is_active' => true, 'scope_notes' => 'Scope']);
    $tInactive = Target::factory()->create(['host' => 'nonaktif.gresikkab.go.id', 'path' => '/', 'is_active' => false, 'scope_notes' => 'Scope']);
    Target::factory()->create(['host' => 'luar.example.test', 'path' => '/', 'is_active' => true, 'scope_notes' => 'Luar']);

    $baseWib = CarbonImmutable::create(2026, 12, 8, 3, 29, 0, 'Asia/Jakarta');
    CarbonImmutable::setTestNow($baseWib);

    $this->actingAs($user)
        ->put(route('public-schedule.update'), [
            'version' => 0,
            'is_enabled' => '1',
            'run_time_wib' => '03:30',
            'authorized_until_date' => '2026-12-20',
            'unattended_risk_accepted' => '1',
        ])
        ->assertRedirect();

    expect(PublicScanSession::count())->toBe(0);

    $scheduler = app(PublicDailyScheduler::class);

    // 03:29 WIB -> before window, does nothing
    expect($scheduler->evaluate($baseWib))->toBeNull()
        ->and(PublicScheduleRun::count())->toBe(0)
        ->and(Scan::count())->toBe(0);

    // 03:32 WIB -> inside 15-minute window: queues 3 pages (t1 x2, t2 x1) and B04 ONCE per host (2 certs)
    $atRun = CarbonImmutable::create(2026, 12, 8, 3, 32, 0, 'Asia/Jakarta');
    CarbonImmutable::setTestNow($atRun);
    $run = $scheduler->evaluate($atRun);

    expect($run)->not->toBeNull()
        ->and($run?->scheduled_date_wib)->toBe('2026-12-08')
        ->and($run?->status)->toBe('queued')
        ->and($run?->target_count)->toBe(2)
        ->and($run?->page_count)->toBe(3)
        ->and($run?->worst_case_http_requests)->toBe(6)
        ->and($run?->worst_case_tls_checks)->toBe(2)
        ->and(Scan::count())->toBe(3)
        ->and(AvailabilityCheck::count())->toBe(3)
        ->and(CertificateCheck::count())->toBe(2);

    // Second tick at 03:35 WIB (same WIB date / restart) -> NO duplicate run or jobs!
    $duplicateTick = CarbonImmutable::create(2026, 12, 8, 3, 35, 0, 'Asia/Jakarta');
    CarbonImmutable::setTestNow($duplicateTick);
    expect($scheduler->evaluate($duplicateTick))->toBeNull()
        ->and(PublicScheduleRun::count())->toBe(1)
        ->and(Scan::count())->toBe(3);

    // Process all queued scheduled jobs WITHOUT any manual 120-min session!
    foreach (Scan::query()->orderBy('id')->get() as $scan) {
        expect($scan->trigger)->toBe('scheduled');
        (new RunPublicScan($scan->id))->handle(app(PublicScanRunner::class));
    }
    foreach (CertificateCheck::query()->orderBy('id')->get() as $cert) {
        expect($cert->trigger)->toBe('scheduled');
        (new RunCertificateCheck($cert->id))->handle(app(CertificateCheckRunner::class));
    }

    $run->refresh();
    expect($run->status)->toBe('completed')
        ->and($run->completed_scans_count)->toBe(3)
        ->and($run->failed_scans_count)->toBe(0)
        ->and($tls->calls)->toBe(2)
        ->and(AvailabilityCheck::query()->where('classification', 'responding')->count())->toBe(3)
        ->and(CertificateCheck::query()->where('classification', 'valid')->count())->toBe(2);

    // Activate $tInactive -> automatically joins NEXT WIB day's cycle (2026-12-09)
    $tInactive->update(['is_active' => true]);
    $nextDay = CarbonImmutable::create(2026, 12, 9, 3, 31, 0, 'Asia/Jakarta');
    CarbonImmutable::setTestNow($nextDay);
    $runDay2 = $scheduler->evaluate($nextDay);

    expect($runDay2)->not->toBeNull()
        ->and($runDay2?->scheduled_date_wib)->toBe('2026-12-09')
        ->and($runDay2?->target_count)->toBe(3)
        ->and($runDay2?->page_count)->toBe(4);
});

test('daily scheduler skips missed window without catch-up and never runs twice on same WIB date after restart', function () {
    Queue::fake();
    $user = bootIsolatedDailyScheduleDb(allowScheduledContract: true);
    Target::factory()->create(['host' => 'poedak.gresikkab.go.id', 'path' => '/', 'is_active' => true, 'scope_notes' => 'Scope']);

    $morningWib = CarbonImmutable::create(2026, 12, 8, 9, 15, 0, 'Asia/Jakarta');
    CarbonImmutable::setTestNow($morningWib);

    $this->actingAs($user)
        ->put(route('public-schedule.update'), [
            'version' => 0,
            'is_enabled' => '1',
            'run_time_wib' => '02:00',
            'authorized_until_date' => '2026-12-20',
            'unattended_risk_accepted' => '1',
        ])
        ->assertRedirect();

    $scheduler = app(PublicDailyScheduler::class);
    $missedRun = $scheduler->evaluate($morningWib);

    expect($missedRun)->not->toBeNull()
        ->and($missedRun?->status)->toBe('missed')
        ->and($missedRun?->skip_reason)->toContain('terlewat')
        ->and(Scan::count())->toBe(0);

    // After restart / editing time later on SAME WIB date -> still does NOT run twice today!
    $laterWib = CarbonImmutable::create(2026, 12, 8, 10, 0, 0, 'Asia/Jakarta');
    CarbonImmutable::setTestNow($laterWib);
    $this->actingAs($user)
        ->put(route('public-schedule.update'), [
            'version' => 1,
            'is_enabled' => '1',
            'run_time_wib' => '10:00',
            'authorized_until_date' => '2026-12-20',
            'unattended_risk_accepted' => '1',
        ])
        ->assertRedirect();

    expect($scheduler->evaluate($laterWib))->toBeNull()
        ->and(PublicScheduleRun::count())->toBe(1)
        ->and(Scan::count())->toBe(0);
});

test('daily scheduler skips expired authorization, cancels mid-queue if disabled, and records partial on network timeout', function () {
    Sleep::fake();
    Queue::fake();
    $user = bootIsolatedDailyScheduleDb(allowScheduledContract: true);

    $dns = new class implements DnsResolver
    {
        public int $calls = 0;

        public function resolve(string $host): array
        {
            $this->calls++;

            return ['172.67.75.136'];
        }
    };

    $http = new class implements HttpsFetcher
    {
        /** @var list<array{status: int|null, error: string|null}> */
        public array $script = [];

        public function fetch(HttpsEndpoint $endpoint, string $identity): array
        {
            $next = array_shift($this->script) ?? ['status' => 200, 'error' => null];

            return [
                'status' => $next['status'],
                'body' => '<html><head><title>OK</title></head><body>OK</body></html>',
                'truncated' => false,
                'error' => $next['error'],
                'user_agent' => 'test-ua',
                'location' => null,
                'content_type' => 'text/html',
            ];
        }
    };

    $tls = new class implements TlsCertificateInspector
    {
        public int $calls = 0;

        public function inspect(HttpsEndpoint $endpoint): array
        {
            $this->calls++;

            return [
                'handshake_ok' => true,
                'checked_at' => now()->utc(),
                'valid_from' => now()->utc()->subDays(5),
                'valid_to' => now()->utc()->addDays(60),
                'days_remaining' => 60,
                'hostname_matches' => true,
                'chain_valid' => true,
                'issuer_cn' => 'Synthetic CA',
                'subject_cn' => $endpoint->host,
                'san_entries' => [$endpoint->host],
                'failure_code' => null,
            ];
        }
    };

    app()->instance(DnsResolver::class, $dns);
    app()->instance(HttpsFetcher::class, $http);
    app()->instance(TlsCertificateInspector::class, $tls);

    Target::factory()->create(['host' => 'poedak.gresikkab.go.id', 'path' => '/', 'is_active' => true, 'scope_notes' => 'Scope']);
    Target::factory()->create(['host' => 'jdih.gresikkab.go.id', 'path' => '/', 'is_active' => true, 'scope_notes' => 'Scope']);

    // 1. Expired authorization -> skipped with 0 scans
    $day1 = CarbonImmutable::create(2026, 12, 8, 3, 30, 0, 'Asia/Jakarta');
    CarbonImmutable::setTestNow($day1);
    PublicScheduleSetting::query()->updateOrCreate(['id' => 1], [
        'is_enabled' => true,
        'run_time_wib' => '03:30',
        'authorized_until' => $day1->subHour()->utc(),
        'unattended_risk_accepted' => true,
        'unattended_risk_text' => 'Persetujuan uji',
        'approval_reference' => 'Ref uji',
        'updated_by_identifier' => $user->email,
        'version' => 1,
    ]);

    $scheduler = app(PublicDailyScheduler::class);
    $expiredRun = $scheduler->evaluate($day1);
    expect($expiredRun)->not->toBeNull()
        ->and($expiredRun?->status)->toBe('skipped')
        ->and($expiredRun?->skip_reason)->toContain('kedaluwarsa')
        ->and(Scan::count())->toBe(0);

    // 2. Active authorization next day: target #1 times out (2/2), then operator disables schedule mid-queue -> target #2 & cert #2 cancelled with 0 DNS/TLS!
    $day2 = CarbonImmutable::create(2026, 12, 9, 3, 31, 0, 'Asia/Jakarta');
    CarbonImmutable::setTestNow($day2);
    PublicScheduleSetting::current()->update(['authorized_until' => $day2->addDays(5)->utc()]);

    $run2 = $scheduler->evaluate($day2);
    expect($run2)->not->toBeNull()
        ->and(Scan::count())->toBe(2)
        ->and(CertificateCheck::count())->toBe(2);

    $scans = Scan::query()->orderBy('id')->get();
    $certs = CertificateCheck::query()->orderBy('id')->get();

    $http->script = [
        ['status' => null, 'error' => 'curl_28'],
        ['status' => null, 'error' => 'curl_28'],
    ];
    (new RunPublicScan($scans[0]->id))->handle(app(PublicScanRunner::class));
    (new RunCertificateCheck($certs[0]->id))->handle(app(CertificateCheckRunner::class));

    // Disable schedule mid-queue!
    PublicScheduleSetting::current()->update(['is_enabled' => false]);
    $dns->calls = 0;
    $tls->calls = 0;

    (new RunPublicScan($scans[1]->id))->handle(app(PublicScanRunner::class));
    (new RunCertificateCheck($certs[1]->id))->handle(app(CertificateCheckRunner::class));

    $avail1 = AvailabilityCheck::query()->where('scan_id', $scans[0]->id)->firstOrFail();
    $avail2 = AvailabilityCheck::query()->where('scan_id', $scans[1]->id)->firstOrFail();

    expect($avail1->classification)->toBe('unreachable_from_probe')
        ->and($scans[1]->fresh()->status)->toBe('cancelled')
        ->and($avail2->status)->toBe('cancelled')
        ->and($certs[1]->fresh()->status)->toBe('cancelled')
        ->and($dns->calls)->toBe(0)
        ->and($tls->calls)->toBe(0)
        ->and($run2->fresh()->status)->toBe('failed');
});

it('displays an explicit 24-hour WIB time preview on /schedule so AM/PM cannot be confused', function (): void {
    $user = bootIsolatedDailyScheduleDb();
    PublicScheduleSetting::query()->updateOrCreate(
        ['id' => PublicScheduleSetting::SINGLETON_ID],
        [
            'is_enabled' => true,
            'run_time_wib' => '12:00',
            'authorized_until' => CarbonImmutable::now('Asia/Jakarta')->addDays(3)->utc(),
            'version' => 1,
        ],
    );

    $this->actingAs($user)
        ->get(route('public-schedule.show'))
        ->assertOk()
        ->assertSee('Akan disimpan sebagai:')
        ->assertSee('12:00 WIB (siang)')
        ->assertSee('data-schedule-time-preset="12:00"', false);

    PublicScheduleSetting::current()->update(['run_time_wib' => '00:00']);

    $this->actingAs($user)
        ->get(route('public-schedule.show'))
        ->assertOk()
        ->assertSee('00:00 WIB (tengah malam / dini hari)');
});
