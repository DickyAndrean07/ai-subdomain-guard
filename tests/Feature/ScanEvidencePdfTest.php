<?php

use App\Models\AvailabilityCheck;
use App\Models\CertificateCheck;
use App\Models\Finding;
use App\Models\FindingOccurrence;
use App\Models\Observation;
use App\Models\ReviewEvent;
use App\Models\Scan;
use App\Models\Target;
use App\Models\User;
use Carbon\CarbonImmutable;

it('requires authentication to download single-scan evidence PDF', function (): void {
    $scan = Scan::factory()->create();

    $this->get(route('scans.pdf', $scan))->assertRedirect(route('login'));
});

it('renders a Cetak Bukti PDF button on /scans/{id} and streams a sanitized A4 formal PDF with separated tracks', function (): void {
    $user = User::factory()->create();
    $target = Target::factory()->create([
        'host' => 'poedak.gresikkab.go.id',
        'path' => '/beranda',
        'label' => 'POEDAK Online',
    ]);
    $scan = Scan::factory()->for($target)->create([
        'target_path' => '/beranda',
        'trigger' => 'manual',
        'status' => 'completed',
        'started_at' => CarbonImmutable::parse('2026-12-08 08:00:00', 'Asia/Jakarta')->utc(),
        'finished_at' => CarbonImmutable::parse('2026-12-08 08:00:15', 'Asia/Jakarta')->utc(),
        'configuration' => ['target_url' => 'https://poedak.gresikkab.go.id/beranda'],
    ]);

    Observation::factory()->create([
        'scan_id' => $scan->id,
        'identity' => 'regular_user',
        'requested_url' => 'https://poedak.gresikkab.go.id/beranda',
        'response_status' => 200,
        'duration_ms' => 210,
        'html_title' => 'Beranda Resmi POEDAK',
        'selected_text_snippet' => 'Layanan kependudukan resmi Kabupaten Gresik.',
        'analysis_status' => 'no_signal',
        'analysis_reason' => 'Tidak ada pola promosi.',
    ]);
    $obsBot = Observation::factory()->create([
        'scan_id' => $scan->id,
        'identity' => 'bot_simulated',
        'requested_url' => 'https://poedak.gresikkab.go.id/beranda',
        'response_status' => 200,
        'duration_ms' => 240,
        'html_title' => '<svg onload="window.__scanPdfXss=1">Judul Mencurigakan</svg>',
        'selected_text_snippet' => '<script>window.__scanPdfXss=1</script> Cuplikan promosi slot uji',
        'analysis_status' => 'suspicious_content',
        'analysis_reason' => 'Terdeteksi pola promosi pada bot simulasi.',
    ]);

    $finding = Finding::factory()->for($target)->create([
        'category' => 'promosi_judi_online',
        'severity' => 'high',
        'review_status' => 'confirmed',
        'first_seen_at' => CarbonImmutable::parse('2026-12-08 08:00:15', 'Asia/Jakarta')->utc(),
    ]);
    FindingOccurrence::factory()->create([
        'finding_id' => $finding->id,
        'scan_id' => $scan->id,
        'observation_id' => $obsBot->id,
        'evidence_snippet' => 'Cuplikan tersimpan dari bot simulasi',
    ]);
    ReviewEvent::query()->create([
        'finding_id' => $finding->id,
        'from_status' => 'needs_review',
        'to_status' => 'confirmed',
        'note' => 'Dikonfirmasi petugas keamanan.',
        'actor_user_id' => $user->id,
        'actor_identifier' => 'operator:'.$user->id,
        'review_version' => 2,
        'created_at' => CarbonImmutable::parse('2026-12-08 08:15:00', 'Asia/Jakarta')->utc(),
    ]);

    AvailabilityCheck::query()->create([
        'target_id' => $target->id,
        'scan_id' => $scan->id,
        'target_path' => '/beranda',
        'target_url' => 'https://poedak.gresikkab.go.id/beranda',
        'trigger' => 'manual',
        'status' => 'completed',
        'classification' => 'responding',
        'http_status' => 200,
        'attempt_count' => 1,
        'max_attempts' => 2,
        'checker_version' => 'availability-1.0.0',
        'started_at' => CarbonImmutable::parse('2026-12-08 08:00:10', 'Asia/Jakarta')->utc(),
        'finished_at' => CarbonImmutable::parse('2026-12-08 08:00:11', 'Asia/Jakarta')->utc(),
    ]);
    CertificateCheck::query()->create([
        'target_id' => $target->id,
        'scan_id' => $scan->id,
        'host_snapshot' => 'poedak.gresikkab.go.id',
        'trigger' => 'manual',
        'status' => 'completed',
        'classification' => 'expiring_soon',
        'days_remaining' => 12,
        'hostname_matches' => true,
        'chain_valid' => true,
        'checker_version' => 'certificate-1.0.0',
        'checked_at' => CarbonImmutable::parse('2026-12-08 08:00:14', 'Asia/Jakarta')->utc(),
        'started_at' => CarbonImmutable::parse('2026-12-08 08:00:12', 'Asia/Jakarta')->utc(),
        'finished_at' => CarbonImmutable::parse('2026-12-08 08:00:14', 'Asia/Jakarta')->utc(),
    ]);

    // 1. Scan detail page exposes Cetak Bukti PDF button
    $this->actingAs($user)
        ->get(route('scans.show', $scan))
        ->assertOk()
        ->assertSee('Cetak Bukti PDF')
        ->assertSee(route('scans.pdf', $scan));

    // 2. PDF endpoint returns a valid A4 PDF with private no-store headers
    $response = $this->actingAs($user)->get(route('scans.pdf', $scan));
    $response->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('Cache-Control', 'no-store, private');

    $pdf = (string) $response->streamedContent();
    expect($pdf)->toStartWith('%PDF-')
        ->and($pdf)->not->toContain('window.__scanPdfXss');

    $tmp = tempnam(sys_get_temp_dir(), 'scan-evidence-pdf-').'.pdf';
    file_put_contents($tmp, $pdf);
    exec('pdfinfo '.escapeshellarg($tmp), $info, $exitCode);
    exec('pdftotext '.escapeshellarg($tmp).' -', $textLines, $textExit);
    @unlink($tmp);

    $infoStr = implode("\n", $info);
    $textStr = implode("\n", $textLines);

    expect($exitCode)->toBe(0)
        ->and($infoStr)->toContain('(A4)')
        ->and($textExit)->toBe(0)
        ->and($textStr)->toContain('Subdomain Guard')
        ->and($textStr)->not->toContain('AI Subdomain Guard')
        ->and($textStr)->toContain('poedak.gresikkab.go.id')
        ->and($textStr)->toContain('Ketersediaan Akses')
        ->and($textStr)->toContain('Sertifikat SSL/TLS')
        ->and($textStr)->toContain('Dikonfirmasi petugas keamanan.');
});
