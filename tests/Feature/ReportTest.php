<?php

use App\Models\Finding;
use App\Models\FindingOccurrence;
use App\Models\Observation;
use App\Models\Scan;
use App\Models\Target;
use App\Models\User;
use Carbon\CarbonImmutable;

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
    @unlink($path);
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
