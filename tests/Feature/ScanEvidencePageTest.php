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
}
