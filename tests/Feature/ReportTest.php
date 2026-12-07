<?php

use App\Models\AvailabilityCheck;
use App\Models\CertificateCheck;
use App\Models\Finding;
use App\Models\FindingOccurrence;
use App\Models\Observation;
use App\Models\Scan;
use App\Models\Target;
use App\Models\User;
use App\Reports\ReportFilter;
use App\Reports\ScanReportQuery;
use App\Scanning\PublicDatasetBootstrapper;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

it('requires an authenticated operator for reports', function (): void {
    $this->get(route('reports.index'))->assertRedirect(route('login'));
    $this->get(route('reports.pdf'))->assertRedirect(route('login'));
});

it('keeps scan totals independent from category and review filters', function (): void {
    $user = User::factory()->create();
    $target = Target::factory()->create();
    $scanWithMatch = Scan::factory()->create([
        'target_id' => $target->id,
        'started_at' => CarbonImmutable::parse('2026-12-02 02:00:00', 'UTC'),
    ]);
    $scanWithoutMatch = Scan::factory()->create([
        'target_id' => $target->id,
        'started_at' => CarbonImmutable::parse('2026-12-02 03:00:00', 'UTC'),
    ]);
    $finding = Finding::factory()->create([
        'target_id' => $target->id,
        'category' => 'suspicious_content',
        'review_status' => 'needs_review',
        'first_seen_at' => CarbonImmutable::parse('2026-12-02 02:01:00', 'UTC'),
    ]);
    $observation = Observation::factory()->create(['scan_id' => $scanWithMatch->id]);
    FindingOccurrence::factory()->create([
        'finding_id' => $finding->id,
        'scan_id' => $scanWithMatch->id,
        'observation_id' => $observation->id,
    ]);

    $response = $this->actingAs($user)->get(route('reports.index', [
        'target_id' => $target->id,
        'category' => 'suspicious_content',
        'review_status' => 'needs_review',
        'from' => '2026-12-02',
        'to' => '2026-12-02',
    ]));

    $response->assertOk()
        ->assertSee('Total scan')
        ->assertSee('2')
        ->assertSee('Scan dengan finding cocok')
        ->assertSee('1')
        ->assertSee('Temuan baru')
        ->assertSee('1')
        ->assertSee('Occurrence')
        ->assertSee('1');
});

it('uses the observation foreign key and does not invent evidence links', function (): void {
    $user = User::factory()->create();
    $target = Target::factory()->create();
    $scan = Scan::factory()->create([
        'target_id' => $target->id,
        'started_at' => CarbonImmutable::parse('2026-12-02 02:00:00', 'UTC'),
    ]);
    $finding = Finding::factory()->create([
        'target_id' => $target->id,
        'first_seen_at' => CarbonImmutable::parse('2026-12-02 02:00:00', 'UTC'),
    ]);
    FindingOccurrence::factory()->create([
        'finding_id' => $finding->id,
        'scan_id' => $scan->id,
        'observation_id' => null,
    ]);

    $response = $this->actingAs($user)->get(route('reports.index', [
        'from' => '2026-12-02',
        'to' => '2026-12-02',
    ]));

    $response->assertOk()
        ->assertSee('Evidence terhubung')
        ->assertSee('0');
});

it('counts an old finding occurrence in-period without counting it as a new finding', function (): void {
    $user = User::factory()->create();
    $target = Target::factory()->create();
    $scan = Scan::factory()->create([
        'target_id' => $target->id,
        'started_at' => CarbonImmutable::parse('2026-12-02 02:00:00', 'UTC'),
    ]);
    $finding = Finding::factory()->create([
        'target_id' => $target->id,
        'first_seen_at' => CarbonImmutable::parse('2026-11-30 02:00:00', 'UTC'),
        'category' => 'suspicious_content',
        'review_status' => 'needs_review',
    ]);
    FindingOccurrence::factory()->create(['finding_id' => $finding->id, 'scan_id' => $scan->id]);

    $this->actingAs($user)
        ->get(route('reports.index', [
            'from' => '2026-12-02',
            'to' => '2026-12-02',
            'target_id' => $target->id,
            'category' => 'suspicious_content',
            'review_status' => 'needs_review',
        ]))
        ->assertOk()
        ->assertSee('<dd class="text-2xl font-semibold">1</dd>', false)
        ->assertSee('<dd class="text-2xl font-semibold">0</dd>', false)
        ->assertSee('<dd class="text-2xl font-semibold">1</dd>', false);
});

it('paginates findings in the database query instead of slicing a hydrated collection', function (): void {
    $target = Target::factory()->create();
    Finding::factory()->count(60)->create([
        'target_id' => $target->id,
        'first_seen_at' => CarbonImmutable::parse('2026-12-02 02:00:00', 'UTC'),
    ]);

    $queryLog = [];
    DB::listen(static function ($query) use (&$queryLog): void {
        $queryLog[] = strtolower($query->sql);
    });

    $filter = ReportFilter::fromValidated([
        'from' => '2026-12-02',
        'to' => '2026-12-02',
        'target_id' => $target->id,
    ]);
    $page = app(ScanReportQuery::class)->paginateFindings($filter, 50, 2);

    expect($page->total())->toBe(60)
        ->and($page->count())->toBe(10)
        ->and(collect($queryLog)->contains(fn (string $sql): bool => str_contains($sql, 'limit 50 offset 50')))->toBeTrue();
});

it('uses an inclusive start and exclusive next-day boundary in WIB', function (): void {
    $user = User::factory()->create();
    $target = Target::factory()->create();
    Scan::factory()->create([
        'target_id' => $target->id,
        'started_at' => CarbonImmutable::parse('2026-12-01 16:59:59', 'UTC'),
    ]);
    Scan::factory()->create([
        'target_id' => $target->id,
        'started_at' => CarbonImmutable::parse('2026-12-01 17:00:00', 'UTC'),
    ]);
    Scan::factory()->create([
        'target_id' => $target->id,
        'started_at' => CarbonImmutable::parse('2026-12-02 17:00:00', 'UTC'),
    ]);

    $this->actingAs($user)
        ->get(route('reports.index', ['from' => '2026-12-02', 'to' => '2026-12-02']))
        ->assertOk()
        ->assertSee('Total scan')
        ->assertSee('1');
});

it('rejects a report period longer than the provisional limit', function (): void {
    $this->actingAs(User::factory()->create())
        ->get(route('reports.index', ['from' => '2026-01-01', 'to' => '2026-02-01']))
        ->assertSessionHasErrors('to');
});

it('generates a private pdf from the canonical dataset with secure dompdf settings', function (): void {
    $user = User::factory()->create();
    $target = Target::factory()->create();
    $scan = Scan::factory()->create([
        'target_id' => $target->id,
        'started_at' => CarbonImmutable::parse('2026-12-02 02:00:00', 'UTC'),
    ]);
    $finding = Finding::factory()->create([
        'target_id' => $target->id,
        'first_seen_at' => CarbonImmutable::parse('2026-12-02 02:00:00', 'UTC'),
    ]);
    $observation = Observation::factory()->create([
        'scan_id' => $scan->id,
        'html_title' => '<svg onload="window.__pdfExecuted=1">Evidence</svg>',
        'selected_text_snippet' => '<script>window.__pdfExecuted=1</script>',
    ]);
    FindingOccurrence::factory()->create([
        'finding_id' => $finding->id,
        'scan_id' => $scan->id,
        'observation_id' => $observation->id,
    ]);

    expect(config('dompdf.options.enable_remote'))->toBeFalse()
        ->and(config('dompdf.options.enable_php'))->toBeFalse()
        ->and(config('dompdf.options.enable_javascript'))->toBeFalse()
        ->and(config('dompdf.options.allowed_remote_hosts'))->toBe([]);

    $response = $this->actingAs($user)->get(route('reports.pdf', [
        'from' => '2026-12-02',
        'to' => '2026-12-02',
    ]));

    $response->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertHeader('Content-Type', 'application/pdf');
    $pdf = (string) $response->streamedContent();
    expect($pdf)->toStartWith('%PDF-')
        ->and($pdf)->not->toContain('window.__pdfExecuted');

    $path = tempnam(sys_get_temp_dir(), 't13-pdf-');
    file_put_contents($path, $pdf);
    exec('pdfinfo '.escapeshellarg($path), $info, $exitCode);
    if (getenv('T13_KEEP_PDF') !== '1') {
        @unlink($path);
    } else {
        fwrite(STDERR, "T13 preview PDF: {$path}\n");
    }
    expect($exitCode)->toBe(0)
        ->and(implode("\n", $info))->toContain('Pages:');
});

it('rejects a pdf over the provisional findings limit without truncating it', function (): void {
    config()->set('reports.limits.findings', 0);
    $target = Target::factory()->create();
    Finding::factory()->create([
        'target_id' => $target->id,
        'first_seen_at' => CarbonImmutable::parse('2026-12-02 02:00:00', 'UTC'),
    ]);

    $this->actingAs(User::factory()->create())
        ->from(route('reports.index'))
        ->get(route('reports.pdf', ['from' => '2026-12-02', 'to' => '2026-12-02']))
        ->assertRedirect(route('reports.index'))
        ->assertSessionHasErrors('report');
});

it('checks pdf limits before hydrating report rows', function (): void {
    config()->set('reports.limits.findings', 0);
    $target = Target::factory()->create();
    Finding::factory()->create([
        'target_id' => $target->id,
        'first_seen_at' => CarbonImmutable::parse('2026-12-02 02:00:00', 'UTC'),
    ]);
    $queries = [];
    DB::listen(static function ($query) use (&$queries): void {
        $queries[] = strtolower($query->sql);
    });

    $this->actingAs(User::factory()->create())
        ->from(route('reports.index'))
        ->get(route('reports.pdf', ['from' => '2026-12-02', 'to' => '2026-12-02']))
        ->assertRedirect(route('reports.index'));

    expect(collect($queries)->contains(fn (string $sql): bool => str_contains($sql, 'select "findings"."id", "findings"."target_id"')))->toBeFalse();
});

it('renders a pdf at the accepted renderer boundary', function (): void {
    $user = User::factory()->create();
    $target = Target::factory()->create();
    $timestamp = CarbonImmutable::parse('2026-12-02 02:00:00', 'UTC');
    $findings = Finding::factory()->count(20)->create([
        'target_id' => $target->id,
        'first_seen_at' => $timestamp,
    ]);

    foreach (range(0, 24) as $index) {
        $scan = Scan::factory()->create(['target_id' => $target->id, 'started_at' => $timestamp]);
        $observation = Observation::factory()->create(['scan_id' => $scan->id, 'selected_text_snippet' => 'fixture evidence '.$index]);
        FindingOccurrence::factory()->create([
            'finding_id' => $findings[$index % 20]->id,
            'scan_id' => $scan->id,
            'observation_id' => $observation->id,
        ]);
    }

    $renderStart = microtime(true);
    $response = $this->actingAs($user)->get(route('reports.pdf', ['from' => '2026-12-02', 'to' => '2026-12-02']));
    $response->assertOk();
    $pdf = (string) $response->streamedContent();
    $path = tempnam(sys_get_temp_dir(), 't13-boundary-');
    file_put_contents($path, $pdf);
    exec('pdfinfo '.escapeshellarg($path), $info, $exitCode);
    @unlink($path);
    preg_match('/Pages:\s+(\d+)/', implode("\n", $info), $pages);
    fwrite(STDERR, sprintf(
        "T13 renderer boundary: render_ms=%.2f peak_memory_bytes=%d pdf_bytes=%d pages=%d\n",
        (microtime(true) - $renderStart) * 1000,
        memory_get_peak_usage(true),
        strlen($pdf),
        (int) ($pages[1] ?? 0),
    ));

    expect($exitCode)->toBe(0)
        ->and(implode("\n", $info))->toContain('Pages:');
});

it('prints the active filters and effective limits in the trusted pdf template', function (): void {
    $filter = ReportFilter::fromValidated([
        'from' => '2026-12-02',
        'to' => '2026-12-02',
        'target_id' => Target::factory()->create()->id,
        'category' => 'suspicious_content',
        'review_status' => 'needs_review',
    ]);
    $summary = app(ScanReportQuery::class)->summary($filter);
    $html = view('reports.pdf', [
        'dataset' => app(ScanReportQuery::class)->dataset($filter, $summary),
        'filter' => $filter,
        'printedAt' => CarbonImmutable::now('UTC'),
    ])->render();

    expect($html)->toContain('2026-12-02')
        ->and($html)->toContain('Asia/Jakarta')
        ->and($html)->toContain('suspicious_content')
        ->and($html)->toContain('needs_review')
        ->and($html)->toContain('20 findings / 25 occurrences / 25 evidence');
});

it('renders an occurrence table separately from evidence when observation is absent', function (): void {
    $target = Target::factory()->create();
    $scan = Scan::factory()->create([
        'target_id' => $target->id,
        'started_at' => CarbonImmutable::parse('2026-12-02 02:00:00', 'UTC'),
    ]);
    $finding = Finding::factory()->create([
        'target_id' => $target->id,
        'first_seen_at' => CarbonImmutable::parse('2026-12-02 02:00:00', 'UTC'),
    ]);
    FindingOccurrence::factory()->create([
        'finding_id' => $finding->id,
        'scan_id' => $scan->id,
        'observation_id' => null,
        'evidence_snippet' => 'Stored occurrence snippet',
    ]);
    $filter = ReportFilter::fromValidated(['from' => '2026-12-02', 'to' => '2026-12-02']);
    $summary = app(ScanReportQuery::class)->summary($filter);
    $html = view('reports.pdf', [
        'dataset' => app(ScanReportQuery::class)->dataset($filter, $summary),
        'filter' => $filter,
        'printedAt' => CarbonImmutable::now('UTC'),
    ])->render();

    expect($summary['metrics']['occurrences'])->toBe(1)
        ->and($summary['metrics']['evidence'])->toBe(0)
        ->and($html)->toContain('Occurrence')
        ->and($html)->toContain('Tidak terhubung')
        ->and($html)->toContain('Stored occurrence snippet')
        ->and($html)->toContain('Tidak ada evidence terhubung');
});

it('auto-submits report filters on change without rendering the Terapkan button', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('reports.index', ['from' => '2026-12-02', 'to' => '2026-12-02', 'review_status' => 'confirmed']))
        ->assertOk()
        ->assertSee('data-auto-submit="true"', false)
        ->assertDontSee('Terapkan')
        ->assertSee('Unduh PDF')
        ->assertSee('status confirmed');
});

it('shows public dataset wording and separate B03/B04 summaries on screen and pdf when public dataset is active', function (): void {
    config()->set([
        'scanning.dataset' => 'public',
        'database.connections.report_public_test' => [
            'driver' => 'sqlite',
            'url' => '',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => true,
        ],
    ]);

    DB::purge('report_public_test');
    DB::setDefaultConnection('report_public_test');

    try {
        app(PublicDatasetBootstrapper::class)->initializeInMemoryForTesting('report_public_test');
        Artisan::call('migrate', [
            '--database' => 'report_public_test',
            '--force' => true,
            '--no-interaction' => true,
        ]);

        $user = User::factory()->create();
        $target = Target::factory()->create(['host' => 'poedak.gresikkab.go.id']);

        AvailabilityCheck::query()->create([
            'target_id' => $target->id,
            'target_path' => '/',
            'target_url' => 'https://poedak.gresikkab.go.id/',
            'trigger' => 'manual',
            'status' => 'completed',
            'classification' => 'responding',
            'http_status' => 200,
            'attempt_count' => 1,
            'max_attempts' => 2,
            'checker_version' => 'availability-1.0.0',
            'started_at' => CarbonImmutable::parse('2026-12-02 02:00:00', 'UTC'),
            'finished_at' => CarbonImmutable::parse('2026-12-02 02:00:05', 'UTC'),
        ]);

        CertificateCheck::query()->create([
            'target_id' => $target->id,
            'host_snapshot' => 'poedak.gresikkab.go.id',
            'trigger' => 'manual',
            'status' => 'completed',
            'classification' => 'valid',
            'days_remaining' => 83,
            'hostname_matches' => true,
            'chain_valid' => true,
            'checker_version' => 'certificate-1.0.0',
            'checked_at' => CarbonImmutable::parse('2026-12-02 02:00:10', 'UTC'),
            'started_at' => CarbonImmutable::parse('2026-12-02 02:00:06', 'UTC'),
            'finished_at' => CarbonImmutable::parse('2026-12-02 02:00:10', 'UTC'),
        ]);

        $this->actingAs($user)
            ->get(route('reports.index', ['from' => '2026-12-02', 'to' => '2026-12-02', 'target_id' => $target->id]))
            ->assertOk()
            ->assertSee('Ringkasan pemeriksaan publik')
            ->assertDontSee('Ringkasan fixture berdasarkan data tersimpan')
            ->assertSee('Ketersediaan Akses (B03)')
            ->assertSee('Merespons')
            ->assertSee('Sertifikat TLS (B04)')
            ->assertSee('Valid');

        $filter = ReportFilter::fromValidated(['from' => '2026-12-02', 'to' => '2026-12-02', 'target_id' => $target->id]);
        $summary = app(ScanReportQuery::class)->summary($filter);
        $html = view('reports.pdf', [
            'dataset' => app(ScanReportQuery::class)->dataset($filter, $summary),
            'filter' => $filter,
            'printedAt' => CarbonImmutable::now('UTC'),
        ])->render();

        expect($summary['dataset_mode'])->toBe('public')
            ->and($summary['health_summary']['availability']['total'])->toBe(1)
            ->and($summary['health_summary']['certificate']['total'])->toBe(1)
            ->and($html)->toContain('Ringkasan pemeriksaan publik')
            ->and($html)->not->toContain('data fixture/simulasi lokal')
            ->and($html)->toContain('Ketersediaan akses (B03)')
            ->and($html)->toContain('Sertifikat TLS (B04)');
    } finally {
        DB::disconnect('report_public_test');
        DB::setDefaultConnection('sqlite');
        DB::purge('report_public_test');
        config()->set('scanning.dataset', 'fixture');
    }
});
