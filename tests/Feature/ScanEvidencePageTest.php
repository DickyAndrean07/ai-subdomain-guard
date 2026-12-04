<?php

namespace Tests\Feature;

use App\Models\Observation;
use App\Models\Scan;
use App\Models\Target;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ScanEvidencePageTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_cannot_access_scan_history_or_evidence(): void
    {
        $scan = Scan::factory()->create();

        $this->get(route('scans.index'))->assertRedirect(route('login'));
        $this->get(route('scans.show', $scan))->assertRedirect(route('login'));
    }

    public function test_operator_sees_explicit_scan_and_observation_fields(): void
    {
        $user = User::factory()->create();
        $target = Target::factory()->create(['host' => 'layanan.example.org']);
        $scan = Scan::factory()->create([
            'target_id' => $target->id,
            'status' => 'partial',
            'failure_reason' => 'Satu identitas gagal fixture.',
            'configuration' => ['mode' => 'fixture', 'secret_fixture_token' => 'DO_NOT_RENDER'],
        ]);
        Observation::factory()->create([
            'scan_id' => $scan->id,
            'identity' => 'regular_user',
            'html_title' => 'Judul sintetis',
            'selected_text_snippet' => 'Cuplikan sintetis',
            'response_status' => 200,
            'error_type' => null,
            'is_truncated' => false,
            'analysis_status' => 'no_signal',
            'analysis_reason' => 'Tidak ditemukan sinyal pada beranda yang diperiksa.',
        ]);
        Observation::factory()->create([
            'scan_id' => $scan->id,
            'identity' => 'bot_simulated',
            'html_title' => null,
            'selected_text_snippet' => null,
            'response_status' => null,
            'error_type' => 'timeout',
            'is_truncated' => true,
            'analysis_status' => 'inconclusive',
            'analysis_reason' => 'Bukti konten tidak cukup.',
        ]);

        $this->actingAs($user);

        $this->get(route('scans.index'))
            ->assertOk()
            ->assertSee('Riwayat scan')
            ->assertSee('partial')
            ->assertSee('layanan.example.org')
            ->assertDontSee('DO_NOT_RENDER');

        $this->get(route('scans.show', $scan))
            ->assertOk()
            ->assertSee('Detail scan')
            ->assertSee('pemeriksaan hanya melihat beranda saat diperiksa')
            ->assertSee('injeksi sering berada di path dalam')
            ->assertSee('Status lifecycle')
            ->assertSee('partial')
            ->assertSee('Hasil analisis konten')
            ->assertSee('no_signal')
            ->assertSee('inconclusive')
            ->assertSee('timeout')
            ->assertSee('Cuplikan sintetis')
            ->assertDontSee('DO_NOT_RENDER')
            ->assertDontSee('configuration');
    }

    public function test_evidence_is_escaped_and_not_rendered_as_markup(): void
    {
        $user = User::factory()->create();
        $scan = Scan::factory()->create(['target_id' => Target::factory()->create()->id]);
        Observation::factory()->create([
            'scan_id' => $scan->id,
            'html_title' => '<svg onload="window.__evidenceExecuted=1">Evidence</svg>',
            'selected_text_snippet' => '<script>window.__evidenceExecuted=1</script><img src=x onerror="window.__evidenceExecuted=1">',
            'analysis_reason' => 'Alasan <b>syntetis</b>.',
        ]);
        Observation::factory()->create(['scan_id' => $scan->id, 'identity' => 'bot_simulated']);

        $response = $this->actingAs($user)->get(route('scans.show', $scan));

        $response->assertOk()
            ->assertSee('&lt;svg onload=&quot;window.__evidenceExecuted=1&quot;&gt;Evidence&lt;/svg&gt;', false)
            ->assertSee('&lt;script&gt;window.__evidenceExecuted=1&lt;/script&gt;', false)
            ->assertSee('Alasan &lt;b&gt;syntetis&lt;/b&gt;.', false)
            ->assertDontSee('<svg onload=', false)
            ->assertDontSee('<script>window.__evidenceExecuted=1</script>', false)
            ->assertDontSee('<iframe', false)
            ->assertDontSee('window.__evidenceExecuted=1</script>', false);
    }

    public function test_scan_history_filters_by_target_status_trigger_and_wib_date_with_auto_submit(): void
    {
        $user = User::factory()->create();
        $targetA = Target::factory()->create(['host' => 'alpha.fixture.test']);
        $targetB = Target::factory()->create(['host' => 'beta.fixture.test']);

        $scanA = Scan::factory()->create([
            'target_id' => $targetA->id,
            'trigger' => 'manual',
            'status' => 'completed',
            'started_at' => '2026-12-04 19:00:00', // 2026-12-05 02:00 WIB
            'created_at' => '2026-12-04 19:00:00',
        ]);
        $scanB = Scan::factory()->create([
            'target_id' => $targetB->id,
            'trigger' => 'scheduled',
            'status' => 'partial',
            'started_at' => '2026-12-03 10:00:00', // 2026-12-03 17:00 WIB
            'created_at' => '2026-12-03 10:00:00',
        ]);

        $this->actingAs($user);

        $this->get(route('scans.index', [
            'target_id' => $targetA->id,
            'status' => 'completed',
            'trigger' => 'manual',
            'from' => '2026-12-05',
            'to' => '2026-12-05',
        ]))
            ->assertOk()
            ->assertSee('data-auto-submit="true"', false)
            ->assertDontSee('Terapkan')
            ->assertSee(route('scans.show', $scanA))
            ->assertDontSee(route('scans.show', $scanB))
            ->assertSee('Reset');

        $this->get(route('scans.index', ['status' => 'failed']))
            ->assertOk()
            ->assertSee('Tidak ada riwayat scan yang cocok dengan filter ini.');
    }

    public function test_scan_history_paginates_long_lists_and_preserves_query_string(): void
    {
        $user = User::factory()->create();
        $target = Target::factory()->create(['host' => 'paged.fixture.test']);

        Scan::factory()->count(18)->create([
            'target_id' => $target->id,
            'status' => 'completed',
            'trigger' => 'manual',
        ]);

        $this->actingAs($user);

        $this->get(route('scans.index', ['status' => 'completed']))
            ->assertOk()
            ->assertSee('Menampilkan 1–15 dari 18 scan')
            ->assertSee('status=completed&amp;page=2', false);

        $this->get(route('scans.index', ['status' => 'completed', 'page' => 2]))
            ->assertOk()
            ->assertSee('Menampilkan 16–18 dari 18 scan');
    }
}
