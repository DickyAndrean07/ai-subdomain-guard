<?php

use App\Models\AvailabilityCheck;
use App\Models\CertificateCheck;
use App\Models\Finding;
use App\Models\Scan;
use App\Models\Target;
use App\Models\User;

it('links a pending finding to its evidence and counts starts since midnight WIB', function () {
    $this->travelTo(now('Asia/Jakarta')->setTime(0, 10));
    $target = Target::factory()->create();
    $finding = Finding::factory()->for($target)->create();
    $previous = Scan::factory()->for($target)->create(['started_at' => now()->subHour()]);
    Scan::factory()->for($target)->create(['started_at' => now()]);
    $finding->occurrences()->create(['scan_id' => $previous->id, 'evidence_snippet' => '<script>contoh</script>']);
    $this->actingAs(User::factory()->create())->get(route('dashboard'))
        ->assertOk()->assertViewHas('todayCounts', fn ($counts) => $counts && $counts->sum() === 1)
        ->assertSee(route('scans.show', $previous))->assertSee('<script>contoh</script>');
});

it('offers the first target from the empty workspace', function () {
    $this->actingAs(User::factory()->create())->get(route('dashboard'))
        ->assertOk()
        ->assertSee('guard-shell-home', false)
        ->assertSee('Daftar target terdaftar')
        ->assertDontSee('Aktivitas terbaru')
        ->assertSee('Belum ada target')
        ->assertSee(route('targets.create'))
        ->assertDontSee('injeksi sering berada di path dalam');
});

it('exposes honest per-target judol, https, and ssl checklist summaries for hover preview', function () {
    $checked = Target::factory()->create([
        'host' => 'poedak.gresikkab.go.id',
        'label' => 'POEDAK Online',
        'is_active' => true,
    ]);
    $completedScan = Scan::factory()->for($checked)->create([
        'status' => 'completed',
        'started_at' => now()->subMinutes(10),
        'finished_at' => now()->subMinutes(9),
    ]);
    $completedScan->observations()->create([
        'identity' => 'regular_user',
        'requested_url' => 'https://poedak.gresikkab.go.id/',
        'user_agent' => 'Regular visitor',
        'request_time' => now()->subMinutes(10),
        'response_status' => 200,
        'analysis_status' => 'no_signal',
        'analysis_reason' => 'Tidak ada pola promosi.',
        'analysis_rule_version' => 'content-rules-1.0.0',
    ]);
    // A newer cancelled scan must NOT erase the latest real evaluated result.
    Scan::factory()->for($checked)->create([
        'status' => 'cancelled',
        'started_at' => now()->subMinutes(2),
        'finished_at' => now()->subMinutes(2),
    ]);

    AvailabilityCheck::query()->create([
        'target_id' => $checked->id,
        'scan_id' => $completedScan->id,
        'target_path' => '/',
        'target_url' => 'https://poedak.gresikkab.go.id/',
        'trigger' => 'manual',
        'status' => 'completed',
        'classification' => 'responding',
        'http_status' => 200,
        'attempt_count' => 1,
        'max_attempts' => 2,
        'checker_version' => 'availability-1.0.0',
        'started_at' => now()->subMinutes(10),
        'finished_at' => now()->subMinutes(9),
    ]);

    CertificateCheck::query()->create([
        'target_id' => $checked->id,
        'scan_id' => $completedScan->id,
        'host_snapshot' => 'poedak.gresikkab.go.id',
        'trigger' => 'manual',
        'status' => 'completed',
        'classification' => 'valid',
        'days_remaining' => 83,
        'hostname_matches' => true,
        'chain_valid' => true,
        'checker_version' => 'certificate-1.0.0',
        'checked_at' => now()->subMinutes(9),
        'started_at' => now()->subMinutes(10),
        'finished_at' => now()->subMinutes(9),
    ]);

    $unchecked = Target::factory()->create([
        'host' => 'baru.gresikkab.go.id',
        'label' => 'Layanan Baru',
        'is_active' => true,
    ]);

    $response = $this->actingAs(User::factory()->create())->get(route('dashboard'));
    $response->assertOk()
        ->assertSee('data-host-spotlight', false)
        ->assertViewHas('targetHoverSummaries', function (array $summaries) use ($checked, $unchecked): bool {
            $okSummary = $summaries[$checked->id] ?? null;
            $emptySummary = $summaries[$unchecked->id] ?? null;

            return is_array($okSummary)
                && is_array($emptySummary)
                && ($okSummary['checks'][0]['label'] ?? null) === 'Tidak ada sinyal'
                && ($okSummary['checks'][0]['state'] ?? null) === 'ok'
                && ($okSummary['checks'][1]['label'] ?? null) === 'Merespons · HTTP 200'
                && ($okSummary['checks'][1]['state'] ?? null) === 'ok'
                && ($okSummary['checks'][2]['label'] ?? null) === 'Valid · 83 hari'
                && ($okSummary['checks'][2]['state'] ?? null) === 'ok'
                && ($emptySummary['checks'][0]['label'] ?? null) === 'Belum dicek'
                && ($emptySummary['checks'][0]['state'] ?? null) === 'none'
                && ($emptySummary['checks'][1]['label'] ?? null) === 'Belum dicek B03'
                && ($emptySummary['checks'][2]['label'] ?? null) === 'Belum dicek B04';
        });
});
