<?php

use App\Http\Controllers\TargetController;
use App\Models\Scan;
use App\Models\Target;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

test('guest cannot access target pages or change targets', function () {
    $target = Target::factory()->create();

    $this->get('/targets')->assertRedirect('/login');
    $this->get('/targets/create')->assertRedirect('/login');
    $this->get("/targets/{$target->id}")->assertRedirect('/login');
    $this->get("/targets/{$target->id}/edit")->assertRedirect('/login');
    $this->post('/targets', [])->assertRedirect('/login');
    $this->patch("/targets/{$target->id}", [])->assertRedirect('/login');
    $this->delete("/targets/{$target->id}")->assertRedirect('/login');
    $this->post("/targets/{$target->id}/activate")->assertRedirect('/login');
});

test('operator creates a canonical inactive target and can view it', function () {
    $this->actingAs(User::factory()->create());

    $this->post('/targets', ['host' => 'Example.ORG', 'label' => 'Layanan', 'scope_notes' => 'Persetujuan tertulis', 'is_active' => true])
        ->assertRedirect();

    $target = Target::where('host', 'example.org')->firstOrFail();
    expect($target->is_active)->toBeFalse();
    $this->get('/targets')->assertOk()->assertSee('example.org');
    $this->get("/targets/{$target->id}")->assertOk()->assertSee('Persetujuan tertulis');
    $this->get("/targets/{$target->id}/edit")->assertOk();
});

test('host validation rejects unsafe or invalid inputs', function (string $host) {
    $this->actingAs(User::factory()->create())
        ->post('/targets', ['host' => $host])
        ->assertSessionHasErrors('host');
    expect(Target::count())->toBe(0);
})->with(['https://example.org', 'example.org/path', 'example.org?x=1', 'user@example.org', '*.example.org', 'example.org:443', '127.0.0.1', '::1', 'example..org', '-example.org', 'example.org.', 'localhost', '123.456.789.012']);

test('hosts are unique regardless of case', function () {
    Target::factory()->create(['host' => 'example.org']);
    $this->actingAs(User::factory()->create())
        ->post('/targets', ['host' => 'EXAMPLE.ORG'])
        ->assertSessionHasErrors('host');
});

test('a host inserted after validation returns a validation error', function () {
    Target::creating(function (Target $target) {
        DB::table('targets')->insert(['host' => $target->host, 'is_active' => false]);
    });

    try {
        $this->actingAs(User::factory()->create())
            ->post('/targets', ['host' => 'EXAMPLE.ORG'])
            ->assertSessionHasErrors('host');
        expect(Target::where('host', 'example.org')->count())->toBe(1);
    } finally {
        Target::flushEventListeners();
    }
});

test('target mutations require a valid csrf token', function () {
    $this->app->bind(PreventRequestForgery::class, fn ($app) => new class($app, $app['encrypter']) extends PreventRequestForgery
    {
        protected function runningUnitTests()
        {
            return false;
        }
    });

    $target = Target::factory()->create(['is_active' => true, 'label' => 'Asli']);
    $this->actingAs(User::factory()->create());

    $this->post('/targets', ['host' => 'example.org'])->assertStatus(419);
    $this->patch("/targets/{$target->id}", ['label' => 'Diubah'])->assertStatus(419);
    $this->delete("/targets/{$target->id}")->assertStatus(419);
    $inactive = Target::factory()->create(['is_active' => false, 'scope_notes' => 'Izin tercatat']);
    $this->post("/targets/{$inactive->id}/activate")->assertStatus(419);
    expect(Target::where('host', 'example.org')->exists())->toBeFalse();
    expect($target->fresh())->label->toBe('Asli')->is_active->toBeTrue();
    expect($inactive->fresh()->is_active)->toBeFalse();

    $this->withSession(['_token' => 'test-csrf-token'])
        ->post('/targets', ['host' => 'example.org', '_token' => 'test-csrf-token'])
        ->assertRedirect();
    $this->assertDatabaseHas('targets', ['host' => 'example.org']);
    $this->withSession(['_token' => 'test-csrf-token'])
        ->post("/targets/{$inactive->id}/activate", ['_token' => 'test-csrf-token', 'version' => $inactive->version])
        ->assertRedirect();
    expect($inactive->fresh()->is_active)->toBeTrue();
});

test('activation requires nonblank stored scope notes', function ($notes) {
    $target = Target::factory()->create(['is_active' => false, 'scope_notes' => $notes]);
    $this->actingAs(User::factory()->create())
        ->post("/targets/{$target->id}/activate", ['version' => $target->version])
        ->assertSessionHasErrors('scope_notes');
    expect($target->fresh()->is_active)->toBeFalse();
})->with([null, '', " \t\n", "\u{00a0}"]);

test('operator explicitly activates a target without granting crawl permission', function () {
    $target = Target::factory()->create(['is_active' => false, 'scope_notes' => 'Izin dicatat']);
    $this->actingAs(User::factory()->create());
    $this->get("/targets/{$target->id}")->assertOk()->assertSee('Aktifkan target')->assertSee('bukan izin');
    $this->post("/targets/{$target->id}/activate", ['version' => $target->version])->assertRedirect()->assertSessionHasNoErrors();
    expect($target->fresh()->is_active)->toBeTrue();
    $this->get("/targets/{$target->id}")->assertOk()->assertSee('Arsipkan / nonaktifkan');
});

test('active target cannot lose its scope notes through metadata editing', function () {
    $target = Target::factory()->create(['is_active' => true, 'scope_notes' => 'Izin dicatat']);
    $this->actingAs(User::factory()->create())
        ->patch("/targets/{$target->id}", ['version' => $target->version, 'scope_notes' => '   '])
        ->assertSessionHasErrors('scope_notes');
    expect($target->fresh()->scope_notes)->toBe('Izin dicatat');
});

test('stale activation cannot activate after scope is cleared', function () {
    $target = Target::factory()->create(['is_active' => false, 'scope_notes' => 'Izin dicatat']);
    $stale = Target::findOrFail($target->id);
    $controller = app(TargetController::class);
    $controller->update(Request::create('/', 'PATCH', ['version' => $target->version, 'scope_notes' => null]), $target);

    try {
        $controller->activate(Request::create('/', 'POST', ['version' => $stale->version]), $stale);
        $this->fail('Stale activation should fail validation.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toHaveKey('version');
    }
    expect($target->fresh())->is_active->toBeFalse()->scope_notes->toBeNull();
});

test('stale edit cannot clear scope after activation', function () {
    $target = Target::factory()->create(['is_active' => false, 'scope_notes' => 'Izin dicatat']);
    $stale = Target::findOrFail($target->id);
    $controller = app(TargetController::class);
    $controller->activate(Request::create('/', 'POST', ['version' => $target->version]), $target);

    try {
        $controller->update(Request::create('/', 'PATCH', ['version' => $stale->version, 'scope_notes' => null]), $stale);
        $this->fail('Stale edit should fail validation.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toHaveKey('version');
    }
    expect($target->fresh())->is_active->toBeTrue()->scope_notes->toBe('Izin dicatat');
});

test('metadata can change but host and status cannot be changed through edit', function () {
    $target = Target::factory()->create(['host' => 'example.org', 'is_active' => false]);
    $this->actingAs(User::factory()->create())
        ->patch("/targets/{$target->id}", ['version' => $target->version, 'host' => 'other.example.org', 'is_active' => true, 'label' => 'Baru', 'scope_notes' => 'Catatan'])
        ->assertRedirect()->assertSessionHasNoErrors();

    expect($target->fresh())->host->toBe('example.org')->is_active->toBeFalse()->label->toBe('Baru');
});

test('archive preserves target and scan history', function () {
    $target = Target::factory()->create(['is_active' => true]);
    $scan = Scan::factory()->create(['target_id' => $target->id]);
    $this->actingAs(User::factory()->create())->delete("/targets/{$target->id}", ['version' => $target->version])->assertRedirect()->assertSessionHasNoErrors();
    expect($target->fresh()->is_active)->toBeFalse();
    $this->assertDatabaseHas('scans', ['id' => $scan->id, 'target_id' => $target->id]);
});

test('a stale archive cannot undo a later activation', function () {
    $target = Target::factory()->create(['is_active' => true, 'scope_notes' => 'Izin']);
    $version = $target->version;
    $this->actingAs(User::factory()->create());

    $this->delete("/targets/{$target->id}", ['version' => $version])->assertSessionHasNoErrors();
    $this->post("/targets/{$target->id}/activate", ['version' => $target->fresh()->version])->assertSessionHasNoErrors();
    $this->delete("/targets/{$target->id}", ['version' => $version])->assertSessionHasErrors('version');
    expect($target->fresh()->is_active)->toBeTrue();
});

test('a delayed activation cannot undo a later archive after a status cycle', function () {
    $target = Target::factory()->create(['is_active' => false, 'scope_notes' => 'Izin']);
    $version = $target->version;
    $this->actingAs(User::factory()->create());

    $this->post("/targets/{$target->id}/activate", ['version' => $version])->assertSessionHasNoErrors();
    $this->delete("/targets/{$target->id}", ['version' => $target->fresh()->version])->assertSessionHasNoErrors();
    $this->post("/targets/{$target->id}/activate", ['version' => $version])->assertSessionHasErrors('version');
    expect($target->fresh()->is_active)->toBeFalse();
});

test('a delayed activation is rejected when scope changes and changes back', function () {
    $target = Target::factory()->create(['is_active' => false, 'scope_notes' => 'Izin']);
    $version = $target->version;
    $this->actingAs(User::factory()->create());

    $this->patch("/targets/{$target->id}", ['version' => $version, 'scope_notes' => 'Izin baru'])->assertSessionHasNoErrors();
    $this->patch("/targets/{$target->id}", ['version' => $target->fresh()->version, 'scope_notes' => 'Izin'])->assertSessionHasNoErrors();
    $this->post("/targets/{$target->id}/activate", ['version' => $version])->assertSessionHasErrors('version');
    expect($target->fresh()->is_active)->toBeFalse();
});

test('target changes require a version', function () {
    $target = Target::factory()->create(['is_active' => true, 'scope_notes' => 'Izin']);
    $this->actingAs(User::factory()->create());
    $this->patch("/targets/{$target->id}", ['label' => 'Baru'])->assertSessionHasErrors('version');
    $this->delete("/targets/{$target->id}")->assertSessionHasErrors('version');
    expect($target->fresh())->is_active->toBeTrue()->label->not->toBe('Baru');
});

test('stale model archive does not undo a newer activation', function () {
    $target = Target::factory()->create(['is_active' => true]);
    $stale = Target::findOrFail($target->id);
    expect($target->archive())->toBeTrue();
    expect($target->activate())->toBeTrue();
    expect($stale->archive())->toBeFalse();
    expect($target->fresh()->is_active)->toBeTrue();
});

test('model activation rejects blank scope notes', function ($notes) {
    $target = Target::factory()->create(['is_active' => false, 'scope_notes' => $notes]);

    expect($target->activate())->toBeFalse();
    expect($target->fresh()->is_active)->toBeFalse();
})->with([null, '', " \t\n", "\u{00a0}"]);

test('model activation checks the stored scope atomically', function () {
    $target = Target::factory()->create(['is_active' => false, 'scope_notes' => 'Izin']);
    DB::table('targets')->where('id', $target->id)->update(['scope_notes' => null]);

    expect($target->activate())->toBeFalse();
    expect($target->fresh()->is_active)->toBeFalse();
});

test('model activation accepts nonblank scope', function () {
    $target = Target::factory()->create(['is_active' => false, 'scope_notes' => 'Izin']);

    expect($target->activate())->toBeTrue();
    expect($target->fresh()->is_active)->toBeTrue();
});

test('version migration preserves existing targets on sqlite', function () {
    $migration = require database_path('migrations/2026_11_30_000001_add_version_to_targets_table.php');
    $migration->down();
    $id = DB::table('targets')->insertGetId(['host' => 'upgrade.example.org', 'scope_notes' => 'Izin', 'is_active' => true]);

    $migration->up();

    $this->assertDatabaseHas('targets', ['id' => $id, 'host' => 'upgrade.example.org', 'scope_notes' => 'Izin', 'is_active' => true, 'version' => 0]);
});
