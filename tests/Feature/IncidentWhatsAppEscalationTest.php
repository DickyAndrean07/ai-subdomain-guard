<?php

use App\Models\AvailabilityCheck;
use App\Models\CertificateCheck;
use App\Models\Finding;
use App\Models\IncidentContact;
use App\Models\Observation;
use App\Models\Scan;
use App\Models\Target;
use App\Models\User;
use App\Support\WhatsAppReportLinkBuilder;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;

test('guest cannot access or update incident contact settings', function () {
    $this->get(route('contacts.edit'))->assertRedirect(route('login'));
    $this->put(route('contacts.update'), [])->assertRedirect(route('login'));
});

test('operator can save and normalize 3 separate WhatsApp PIC contacts with CSRF protection', function () {
    $user = User::factory()->create();

    $this->app->bind(PreventRequestForgery::class, fn ($app) => new class($app, $app['encrypter']) extends PreventRequestForgery
    {
        protected function runningUnitTests()
        {
            return false;
        }
    });

    $this->actingAs($user)
        ->put(route('contacts.update'), [])
        ->assertStatus(419);

    $this->actingAs($user)
        ->withSession(['_token' => 'csrf-contacts'])
        ->put(route('contacts.update'), [
            '_token' => 'csrf-contacts',
            'contacts' => [
                'judol' => [
                    'division_name' => 'Bidang Persandian & Keamanan Informasi',
                    'pic_name' => 'Mas Aris',
                    'whatsapp_number' => '0812-3456-7890',
                ],
                'availability' => [
                    'division_name' => 'Bidang Infrastruktur TIK',
                    'pic_name' => 'Tim Jaringan',
                    'whatsapp_number' => '+62 813-2222-3333',
                ],
                'certificate' => [
                    'division_name' => 'Bidang Infrastruktur & SSL',
                    'pic_name' => 'Admin Server',
                    'whatsapp_number' => '6285711112222',
                ],
            ],
        ])
        ->assertRedirect(route('contacts.edit'))
        ->assertSessionHasNoErrors();

    expect(IncidentContact::query()->where('incident_type', 'judol')->first()?->whatsapp_number)->toBe('6281234567890')
        ->and(IncidentContact::query()->where('incident_type', 'availability')->first()?->whatsapp_number)->toBe('6281322223333')
        ->and(IncidentContact::query()->where('incident_type', 'certificate')->first()?->whatsapp_number)->toBe('6285711112222');
});

test('dashboard Perlu ditinjau shows all 3 tracks separately and renders sanitized wa.me links', function () {
    $user = User::factory()->create();

    IncidentContact::query()->create([
        'incident_type' => 'judol',
        'division_name' => 'Tim Keamanan Informasi',
        'pic_name' => 'Mentor Keamanan',
        'whatsapp_number' => '6281111111111',
    ]);
    IncidentContact::query()->create([
        'incident_type' => 'availability',
        'division_name' => 'Tim Infrastruktur Jaringan',
        'pic_name' => 'PIC Jaringan',
        'whatsapp_number' => '6282222222222',
    ]);
    IncidentContact::query()->create([
        'incident_type' => 'certificate',
        'division_name' => 'Tim Pengelola SSL',
        'pic_name' => 'PIC SSL',
        'whatsapp_number' => '6283333333333',
    ]);

    $tJudol = Target::factory()->create(['host' => 'judol.gresikkab.go.id', 'label' => 'Layanan Judol Uji', 'is_active' => true]);
    $scanJudol = Scan::factory()->for($tJudol)->create(['status' => 'completed', 'started_at' => now()->subMinutes(15)]);
    $finding = Finding::factory()->for($tJudol)->create(['review_status' => 'needs_review', 'last_seen_at' => now()->subMinutes(14)]);
    $finding->occurrences()->create([
        'scan_id' => $scanJudol->id,
        'evidence_snippet' => '<script>alert(1)</script> Promosi slot gacor https://evil-judol.example/promo',
    ]);

    $tAvail = Target::factory()->create(['host' => 'down.gresikkab.go.id', 'label' => 'Layanan Down Uji', 'is_active' => true]);
    AvailabilityCheck::query()->create([
        'target_id' => $tAvail->id,
        'target_path' => '/',
        'target_url' => 'https://down.gresikkab.go.id/',
        'trigger' => 'manual',
        'status' => 'completed',
        'classification' => 'unreachable_from_probe',
        'error_type' => 'timeout',
        'attempt_count' => 2,
        'max_attempts' => 2,
        'checker_version' => 'availability-1.0.0',
        'started_at' => now()->subMinutes(10),
        'finished_at' => now()->subMinutes(9),
    ]);

    $tSsl = Target::factory()->create(['host' => 'ssl.gresikkab.go.id', 'label' => 'Layanan SSL Uji', 'is_active' => true]);
    CertificateCheck::query()->create([
        'target_id' => $tSsl->id,
        'host_snapshot' => 'ssl.gresikkab.go.id',
        'trigger' => 'manual',
        'status' => 'completed',
        'classification' => 'expiring_soon',
        'days_remaining' => 11,
        'hostname_matches' => true,
        'chain_valid' => true,
        'checker_version' => 'certificate-1.0.0',
        'checked_at' => now()->subMinutes(5),
        'started_at' => now()->subMinutes(6),
        'finished_at' => now()->subMinutes(5),
    ]);

    $response = $this->actingAs($user)->get(route('dashboard'));
    $response->assertOk()
        ->assertSee('judol.gresikkab.go.id')
        ->assertSee('down.gresikkab.go.id')
        ->assertSee('ssl.gresikkab.go.id')
        ->assertSee('https://wa.me/6281111111111?text=', false)
        ->assertSee('https://wa.me/6282222222222?text=', false)
        ->assertSee('https://wa.me/6283333333333?text=', false)
        ->assertViewHas('attentionCount', 3);

    // Ensure WhatsApp report link never leaks raw HTML tags or clickable third-party URLs from snippet
    $builder = new WhatsAppReportLinkBuilder;
    $judolUrl = $builder->forJudol(
        IncidentContact::query()->where('incident_type', 'judol')->first(),
        $tJudol,
        $finding,
        $scanJudol->id,
    );
    expect($judolUrl)->toStartWith('https://wa.me/6281111111111?text=');
    $decoded = urldecode(substr((string) $judolUrl, strpos((string) $judolUrl, '?text=') + 6));
    expect($decoded)->toContain('judol.gresikkab.go.id')
        ->and($decoded)->not->toContain('<script>')
        ->and($decoded)->not->toContain('evil-judol.example');

    // Target detail & scan detail also expose direct WhatsApp report buttons for active issues
    $this->actingAs($user)->get(route('targets.show', $tAvail))
        ->assertOk()
        ->assertSee('https://wa.me/6282222222222?text=', false);

    $this->actingAs($user)->get(route('targets.show', $tSsl))
        ->assertOk()
        ->assertSee('https://wa.me/6283333333333?text=', false);

    $this->actingAs($user)->get(route('scans.show', $scanJudol))
        ->assertOk()
        ->assertSee('https://wa.me/6281111111111?text=', false);
});

test('dashboard Perlu ditinjau surfaces active inconclusive targets for manual check without premature WA link or duplicates', function () {
    $user = User::factory()->create();

    IncidentContact::query()->create([
        'incident_type' => 'availability',
        'division_name' => 'Tim Infrastruktur',
        'whatsapp_number' => '6282222222222',
    ]);
    IncidentContact::query()->create([
        'incident_type' => 'certificate',
        'division_name' => 'Tim SSL',
        'whatsapp_number' => '6283333333333',
    ]);

    $activeInconclusive = Target::factory()->create(['host' => 'testing-dns.gresikkab.go.id', 'is_active' => true]);
    AvailabilityCheck::query()->create([
        'target_id' => $activeInconclusive->id,
        'target_path' => '/',
        'target_url' => 'https://testing-dns.gresikkab.go.id/',
        'trigger' => 'scheduled',
        'status' => 'completed',
        'classification' => 'inconclusive',
        'error_type' => 'request_denied_or_failed',
        'attempt_count' => 1,
        'max_attempts' => 2,
        'checker_version' => 'availability-1.0.0',
        'started_at' => now()->subMinutes(5),
        'finished_at' => now()->subMinutes(4),
    ]);
    // Same host also inconclusive on SSL -> must NOT duplicate into 2 cards on Perlu ditinjau
    CertificateCheck::query()->create([
        'target_id' => $activeInconclusive->id,
        'host_snapshot' => 'testing-dns.gresikkab.go.id',
        'trigger' => 'scheduled',
        'status' => 'completed',
        'classification' => 'inconclusive',
        'failure_code' => 'dns_or_connect_error',
        'checker_version' => 'certificate-1.0.0',
        'checked_at' => now()->subMinutes(4),
        'started_at' => now()->subMinutes(5),
        'finished_at' => now()->subMinutes(4),
    ]);

    // Archived target must NOT clutter Perlu ditinjau
    $archivedTarget = Target::factory()->create(['host' => 'arsip-lama.gresikkab.go.id', 'is_active' => false]);
    AvailabilityCheck::query()->create([
        'target_id' => $archivedTarget->id,
        'target_path' => '/',
        'target_url' => 'https://arsip-lama.gresikkab.go.id/',
        'trigger' => 'scheduled',
        'status' => 'completed',
        'classification' => 'inconclusive',
        'attempt_count' => 1,
        'max_attempts' => 2,
        'checker_version' => 'availability-1.0.0',
        'started_at' => now()->subMinutes(5),
        'finished_at' => now()->subMinutes(4),
    ]);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('testing-dns.gresikkab.go.id')
        ->assertSee('Perlu cek manual')
        ->assertDontSee('https://wa.me/6282222222222', false)
        ->assertDontSee('https://wa.me/6283333333333', false)
        ->assertViewHas('attentionCount', 1);
});

test('dashboard surfaces active partial same-host redirect targets with one-click apply button and removes them after applying', function () {
    $user = User::factory()->create();

    $redirectTarget = Target::factory()->create([
        'host' => 'silopinter.gresikkab.go.id',
        'path' => '/',
        'is_active' => true,
    ]);
    $scan = Scan::query()->create([
        'target_id' => $redirectTarget->id,
        'target_path' => '/',
        'trigger' => 'scheduled',
        'status' => 'partial',
        'started_at' => now()->subMinutes(10),
        'finished_at' => now()->subMinutes(9),
    ]);
    Observation::query()->create([
        'scan_id' => $scan->id,
        'identity' => 'regular_user',
        'requested_url' => 'https://silopinter.gresikkab.go.id/',
        'response_status' => 302,
        'redirect_location' => 'https://silopinter.gresikkab.go.id/portal/',
        'analysis_status' => 'inconclusive',
    ]);

    // External redirect must NOT get a one-click apply item
    $externalTarget = Target::factory()->create([
        'host' => 'eksternal.gresikkab.go.id',
        'path' => '/',
        'is_active' => true,
    ]);
    $externalScan = Scan::query()->create([
        'target_id' => $externalTarget->id,
        'target_path' => '/',
        'trigger' => 'scheduled',
        'status' => 'partial',
        'started_at' => now()->subMinutes(10),
        'finished_at' => now()->subMinutes(9),
    ]);
    Observation::query()->create([
        'scan_id' => $externalScan->id,
        'identity' => 'regular_user',
        'requested_url' => 'https://eksternal.gresikkab.go.id/',
        'response_status' => 302,
        'redirect_location' => 'https://luar.example/login',
        'analysis_status' => 'inconclusive',
    ]);

    // Archived target must NOT appear
    $archivedTarget = Target::factory()->create([
        'host' => 'arsip-redirect.gresikkab.go.id',
        'path' => '/',
        'is_active' => false,
    ]);
    $archivedScan = Scan::query()->create([
        'target_id' => $archivedTarget->id,
        'target_path' => '/',
        'trigger' => 'scheduled',
        'status' => 'partial',
        'started_at' => now()->subMinutes(10),
        'finished_at' => now()->subMinutes(9),
    ]);
    Observation::query()->create([
        'scan_id' => $archivedScan->id,
        'identity' => 'regular_user',
        'requested_url' => 'https://arsip-redirect.gresikkab.go.id/',
        'response_status' => 302,
        'redirect_location' => 'https://arsip-redirect.gresikkab.go.id/beranda',
        'analysis_status' => 'inconclusive',
    ]);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('silopinter.gresikkab.go.id')
        ->assertSee('Redirect')
        ->assertSee('Gunakan /portal/')
        ->assertDontSee('Lapor WA')
        ->assertViewHas('attentionCount', 1);

    $this->actingAs($user)
        ->post(route('targets.apply-redirect-path', $redirectTarget), [
            'version' => $redirectTarget->version,
            'scan_id' => $scan->id,
            'return_to' => 'dashboard',
        ])
        ->assertRedirect(route('dashboard'));

    expect($redirectTarget->fresh()?->path)->toBe('/portal/');

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertDontSee('Gunakan /portal/')
        ->assertViewHas('attentionCount', 0);
});

test('dashboard surfaces active completed scan with inconclusive observation with WhatsApp coordination link', function () {
    $user = User::factory()->create();
    IncidentContact::query()->create([
        'incident_type' => 'judol',
        'division_name' => 'Tim Keamanan',
        'whatsapp_number' => '6281111111111',
    ]);

    $geoTarget = Target::factory()->create([
        'host' => 'geodatabase.gresikkab.go.id',
        'path' => '/',
        'is_active' => true,
    ]);
    $geoScan = Scan::query()->create([
        'target_id' => $geoTarget->id,
        'target_path' => '/',
        'trigger' => 'scheduled',
        'status' => 'completed',
        'started_at' => now()->subMinutes(10),
        'finished_at' => now()->subMinutes(9),
    ]);
    Observation::query()->create([
        'scan_id' => $geoScan->id,
        'identity' => 'regular_user',
        'requested_url' => 'https://geodatabase.gresikkab.go.id/',
        'response_status' => 200,
        'analysis_status' => 'no_signal',
    ]);
    Observation::query()->create([
        'scan_id' => $geoScan->id,
        'identity' => 'bot_simulated',
        'requested_url' => 'https://geodatabase.gresikkab.go.id/',
        'response_status' => 200,
        'analysis_status' => 'inconclusive',
    ]);

    // Archived target must NOT appear
    $archivedTarget = Target::factory()->create([
        'host' => 'arsip-geo.gresikkab.go.id',
        'path' => '/',
        'is_active' => false,
    ]);
    $archivedScan = Scan::query()->create([
        'target_id' => $archivedTarget->id,
        'target_path' => '/',
        'trigger' => 'scheduled',
        'status' => 'completed',
        'started_at' => now()->subMinutes(10),
        'finished_at' => now()->subMinutes(9),
    ]);
    Observation::query()->create([
        'scan_id' => $archivedScan->id,
        'identity' => 'bot_simulated',
        'requested_url' => 'https://arsip-geo.gresikkab.go.id/',
        'response_status' => 200,
        'analysis_status' => 'inconclusive',
    ]);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('geodatabase.gresikkab.go.id')
        ->assertSee('Sebagian belum pasti')
        ->assertSee('bot_simulated')
        ->assertSee('Detail scan')
        ->assertSee('Lapor WA')
        ->assertSee('https://wa.me/6281111111111?text=', false)
        ->assertSee('pembatasan%20bot%2FWAF', false)
        ->assertViewHas('attentionCount', 1)
        ->assertViewHas('attentionCounts', ['judol' => 1, 'availability' => 0, 'certificate' => 0]);
});
