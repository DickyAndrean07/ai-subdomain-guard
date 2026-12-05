<?php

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
