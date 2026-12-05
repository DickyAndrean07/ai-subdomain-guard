<?php

use App\Models\Observation;
use App\Models\Scan;
use App\Models\Target;
use App\Models\User;
use App\Scanning\PublicDatasetBootstrapper;
use App\Scanning\Reservation\ReservationGate;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

afterEach(function (): void {
    if (DB::getDefaultConnection() === 'redirect_suggest_test') {
        DB::disconnect('redirect_suggest_test');
        DB::setDefaultConnection('sqlite');
        DB::purge('redirect_suggest_test');
    }
});

function bootIsolatedRedirectPublicDb(): User
{
    config()->set([
        'scanning.dataset' => 'public',
        'scanning.reservations_enabled' => true,
        'public-network.enabled' => true,
        'public-network.transport_verified' => false,
        'public-network.approval' => [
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
        ],
        'database.connections.redirect_suggest_test' => [
            'driver' => 'sqlite',
            'url' => '',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => true,
        ],
    ]);

    DB::purge('redirect_suggest_test');
    DB::setDefaultConnection('redirect_suggest_test');
    app(PublicDatasetBootstrapper::class)->initializeInMemoryForTesting('redirect_suggest_test');
    Artisan::call('migrate', [
        '--database' => 'redirect_suggest_test',
        '--force' => true,
        '--no-interaction' => true,
    ]);

    app()->instance(ReservationGate::class, new ReservationGate(1, 1, 0));

    return User::factory()->create();
}

test('stored 302 same-host redirect shows Gunakan alamat ini on target and scan pages and clicking only updates path without rescanning', function () {
    Queue::fake();
    $user = bootIsolatedRedirectPublicDb();

    $target = Target::factory()->create([
        'host' => 'jdih.gresikkab.go.id',
        'path' => '/',
        'label' => 'JDIH',
        'scope_notes' => 'Subdomain resmi gresikkab.go.id',
        'is_active' => true,
    ]);

    $scan = Scan::query()->create([
        'target_id' => $target->id,
        'trigger' => 'manual',
        'status' => 'partial',
        'started_at' => now()->utc()->subMinutes(5),
        'finished_at' => now()->utc()->subMinutes(4),
        'checker_version' => 'content-rules-1.0.0',
        'configuration' => ['mode' => 'public', 'target_path' => '/', 'target_url' => 'https://jdih.gresikkab.go.id/'],
    ]);
    Observation::query()->create([
        'scan_id' => $scan->id,
        'identity' => 'regular_user',
        'requested_url' => 'https://jdih.gresikkab.go.id/',
        'request_time' => now()->utc()->subMinutes(5),
        'duration_ms' => 250,
        'response_status' => 302,
        'redirect_location' => 'https://jdih.gresikkab.go.id/beranda',
        'analysis_status' => 'inconclusive',
        'analysis_reason' => 'Redirect',
        'analysis_rule_version' => 'content-rules-1.0.0',
    ]);

    // Visible on target detail & scan detail
    $this->actingAs($user)
        ->get(route('targets.show', $target))
        ->assertOk()
        ->assertSee('https://jdih.gresikkab.go.id/beranda')
        ->assertSee('Gunakan alamat ini');

    $this->actingAs($user)
        ->get(route('scans.show', $scan))
        ->assertOk()
        ->assertSee('https://jdih.gresikkab.go.id/beranda')
        ->assertSee('Gunakan alamat ini');

    // Click "Gunakan alamat ini" -> updates ONLY path, does NOT trigger scan or alter old scan
    $this->actingAs($user)
        ->post(route('targets.apply-redirect-path', $target), [
            'version' => $target->version,
            'scan_id' => $scan->id,
        ])
        ->assertRedirect(route('targets.show', $target));

    $target->refresh();
    expect($target->path)->toBe('/beranda')
        ->and($target->entryUrl())->toBe('https://jdih.gresikkab.go.id/beranda')
        ->and($target->version)->toBe(1)
        ->and(Scan::count())->toBe(1);

    Queue::assertNothingPushed();

    // Target detail now shows updated URL and hides the already-applied suggestion
    $this->actingAs($user)
        ->get(route('targets.show', $target))
        ->assertOk()
        ->assertSee('Akan diperiksa:')
        ->assertSee('https://jdih.gresikkab.go.id/beranda')
        ->assertDontSee('Gunakan alamat ini');

    // Old Scan #1 stays labeled with /
    $this->actingAs($user)
        ->get(route('scans.show', $scan))
        ->assertOk()
        ->assertSee('Path: <code>/</code>', false)
        ->assertDontSee('Gunakan alamat ini');
});

test('apply-redirect-path enforces auth, CSRF, optimistic version, target ownership, and rejects unsafe redirects', function () {
    $user = bootIsolatedRedirectPublicDb();
    $target = Target::factory()->create(['host' => 'jdih.gresikkab.go.id', 'path' => '/', 'is_active' => true, 'scope_notes' => 'Scope']);
    $otherTarget = Target::factory()->create(['host' => 'silopinter.gresikkab.go.id', 'path' => '/', 'is_active' => true, 'scope_notes' => 'Scope']);

    $otherScan = Scan::query()->create([
        'target_id' => $otherTarget->id,
        'trigger' => 'manual',
        'status' => 'partial',
        'configuration' => ['mode' => 'public'],
    ]);
    Observation::query()->create([
        'scan_id' => $otherScan->id,
        'identity' => 'regular_user',
        'requested_url' => 'https://silopinter.gresikkab.go.id/',
        'request_time' => now()->utc(),
        'response_status' => 302,
        'redirect_location' => 'https://silopinter.gresikkab.go.id/portal/',
    ]);

    $crossHostScan = Scan::query()->create([
        'target_id' => $target->id,
        'trigger' => 'manual',
        'status' => 'partial',
        'configuration' => ['mode' => 'public'],
    ]);
    Observation::query()->create([
        'scan_id' => $crossHostScan->id,
        'identity' => 'regular_user',
        'requested_url' => 'https://jdih.gresikkab.go.id/',
        'request_time' => now()->utc(),
        'response_status' => 302,
        'redirect_location' => 'https://evil.example/beranda',
    ]);

    // Guest redirected
    $this->post(route('targets.apply-redirect-path', $target), ['version' => 0, 'scan_id' => $crossHostScan->id])
        ->assertRedirect(route('login'));

    // Cross-target scan rejected
    $this->actingAs($user)
        ->post(route('targets.apply-redirect-path', $target), ['version' => $target->version, 'scan_id' => $otherScan->id])
        ->assertSessionHasErrors('path');

    // Cross-host redirect rejected & NOT shown
    $this->actingAs($user)
        ->get(route('targets.show', $target))
        ->assertOk()
        ->assertDontSee('Gunakan alamat ini');

    $this->actingAs($user)
        ->post(route('targets.apply-redirect-path', $target), ['version' => $target->version, 'scan_id' => $crossHostScan->id])
        ->assertSessionHasErrors('path');

    // CSRF enforced
    $this->app->bind(PreventRequestForgery::class, fn ($app) => new class($app, $app['encrypter']) extends PreventRequestForgery
    {
        protected function runningUnitTests()
        {
            return false;
        }
    });
    $this->actingAs($user)
        ->post(route('targets.apply-redirect-path', $target), ['version' => $target->version, 'scan_id' => $crossHostScan->id])
        ->assertStatus(419);

    expect($target->fresh()->path)->toBe('/');
});

test('root HTTP 200 target shows no redirect suggestion and allows pasting full same-host HTTPS URL on edit', function () {
    $user = bootIsolatedRedirectPublicDb();
    $mpp = Target::factory()->create([
        'host' => 'mpp.gresikkab.go.id',
        'path' => '/',
        'is_active' => true,
        'scope_notes' => 'Scope Gresik',
    ]);
    $okScan = Scan::query()->create([
        'target_id' => $mpp->id,
        'trigger' => 'manual',
        'status' => 'completed',
        'configuration' => ['mode' => 'public', 'target_path' => '/'],
    ]);
    Observation::query()->create([
        'scan_id' => $okScan->id,
        'identity' => 'regular_user',
        'requested_url' => 'https://mpp.gresikkab.go.id/',
        'request_time' => now()->utc(),
        'response_status' => 200,
        'html_title' => 'MPP Gresik',
    ]);

    // No suggestion on HTTP 200
    $this->actingAs($user)
        ->get(route('targets.show', $mpp))
        ->assertOk()
        ->assertDontSee('Gunakan alamat ini');

    // Edit allows pasting full same-host HTTPS URL
    $this->actingAs($user)
        ->patch(route('targets.update', $mpp), [
            'version' => $mpp->version,
            'path' => 'https://mpp.gresikkab.go.id/layanan',
            'scope_notes' => 'Scope Gresik',
        ])
        ->assertRedirect(route('targets.show', $mpp));

    expect($mpp->fresh()->path)->toBe('/layanan');

    // Edit rejects full URL pointing to another host
    $this->actingAs($user)
        ->patch(route('targets.update', $mpp), [
            'version' => $mpp->fresh()->version,
            'path' => 'https://other.gresikkab.go.id/layanan',
            'scope_notes' => 'Scope Gresik',
        ])
        ->assertSessionHasErrors('path');

    expect($mpp->fresh()->path)->toBe('/layanan');
});
