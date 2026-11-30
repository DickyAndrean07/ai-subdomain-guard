<?php

namespace Tests\Unit\Models;

use App\Models\Finding;
use App\Models\Scan;
use App\Models\Target;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TargetModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_target_host_is_normalized_to_lowercase(): void
    {
        $target = Target::create([
            'host' => '  LAYANAN.GresikKAB.go.id  ',
            'label' => 'Dinas Kominfo',
            'scope_notes' => 'Catatan scope',
            'is_active' => true,
        ]);

        $this->assertEquals('layanan.gresikkab.go.id', $target->host);
    }

    public function test_target_host_must_be_unique(): void
    {
        Target::create([
            'host' => 'layanan.gresikkab.go.id',
            'label' => 'Target 1',
        ]);

        $this->expectException(QueryException::class);

        Target::create([
            'host' => 'layanan.gresikkab.go.id',
            'label' => 'Target 2 Duplikat',
        ]);
    }

    public function test_archiving_target_preserves_immutable_scans_and_findings(): void
    {
        $target = Target::factory()->create(['is_active' => true]);

        $scan = Scan::factory()->create(['target_id' => $target->id]);
        $finding = Finding::factory()->create(['target_id' => $target->id]);

        // Arsipkan target
        $target->archive();

        $this->assertFalse($target->fresh()->is_active);

        // Bukti scan dan temuan tetap utuh di database
        $this->assertDatabaseHas('targets', ['id' => $target->id, 'is_active' => false]);
        $this->assertDatabaseHas('scans', ['id' => $scan->id, 'target_id' => $target->id]);
        $this->assertDatabaseHas('findings', ['id' => $finding->id, 'target_id' => $target->id]);
    }

    public function test_target_cannot_be_hard_deleted_when_it_has_scans(): void
    {
        $target = Target::factory()->create();
        Scan::factory()->create(['target_id' => $target->id]);

        $this->expectException(QueryException::class);

        // Menghapus target secara langsung harus ditolak oleh foreign key restrictOnDelete
        $target->delete();
    }

    public function test_active_and_archived_scopes(): void
    {
        Target::factory()->create(['is_active' => true]);
        Target::factory()->create(['is_active' => true]);
        Target::factory()->create(['is_active' => false]);

        $this->assertEquals(2, Target::active()->count());
        $this->assertEquals(1, Target::archived()->count());
    }
}
