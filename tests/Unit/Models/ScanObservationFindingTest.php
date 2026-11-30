<?php

namespace Tests\Unit\Models;

use App\Models\Finding;
use App\Models\FindingOccurrence;
use App\Models\Observation;
use App\Models\Scan;
use App\Models\Target;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ScanObservationFindingTest extends TestCase
{
    use RefreshDatabase;

    public function test_scan_belongs_to_target_and_optional_user(): void
    {
        $target = Target::factory()->create();
        $user = User::factory()->create();

        $scan = Scan::factory()->create([
            'target_id' => $target->id,
            'user_id' => $user->id,
            'status' => 'completed',
        ]);

        $this->assertEquals($target->id, $scan->target->id);
        $this->assertEquals($user->id, $scan->user->id);

        // Hapus user, scan harus tetap ada dengan user_id null
        $user->delete();
        $this->assertNull($scan->fresh()->user_id);
        $this->assertDatabaseHas('scans', ['id' => $scan->id]);
    }

    public function test_observation_is_unique_per_scan_and_identity(): void
    {
        $scan = Scan::factory()->create();

        // Buat observasi pertama untuk regular_user
        Observation::factory()->create([
            'scan_id' => $scan->id,
            'identity' => 'regular_user',
        ]);

        // Buat observasi kedua untuk bot_simulated (berbeda identitas, harus berhasil)
        $botObs = Observation::factory()->create([
            'scan_id' => $scan->id,
            'identity' => 'bot_simulated',
        ]);

        $this->assertNotNull($botObs->id);
        $this->assertEquals(2, $scan->observations()->count());

        // Mencoba membuat duplikat regular_user pada scan yang sama harus ditolak
        $this->expectException(QueryException::class);
        Observation::factory()->create([
            'scan_id' => $scan->id,
            'identity' => 'regular_user',
        ]);
    }

    public function test_finding_and_occurrences_deduplication(): void
    {
        $target = Target::factory()->create();
        $scan1 = Scan::factory()->create(['target_id' => $target->id]);
        $scan2 = Scan::factory()->create(['target_id' => $target->id]);

        $finding = Finding::factory()->create([
            'target_id' => $target->id,
            'fingerprint' => 'hash123',
        ]);

        // Occurrence pertama pada scan 1
        $occ1 = FindingOccurrence::create([
            'finding_id' => $finding->id,
            'scan_id' => $scan1->id,
            'evidence_snippet' => 'Bukti scan 1',
        ]);

        // Occurrence kedua pada scan 2 (kemunculan ulang, harus berhasil)
        $occ2 = FindingOccurrence::create([
            'finding_id' => $finding->id,
            'scan_id' => $scan2->id,
            'evidence_snippet' => 'Bukti scan 2',
        ]);

        $this->assertEquals(2, $finding->occurrences()->count());

        // Mencoba duplikat occurrence pada scan yang sama harus gagal
        $this->expectException(QueryException::class);
        FindingOccurrence::create([
            'finding_id' => $finding->id,
            'scan_id' => $scan1->id,
            'evidence_snippet' => 'Duplikat bukti scan 1',
        ]);
    }
}
