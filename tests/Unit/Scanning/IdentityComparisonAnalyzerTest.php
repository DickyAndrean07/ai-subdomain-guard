<?php

declare(strict_types=1);

namespace Tests\Unit\Scanning;

use App\Models\Observation;
use App\Scanning\IdentityComparisonAnalyzer;
use PHPUnit\Framework\TestCase;

class IdentityComparisonAnalyzerTest extends TestCase
{
    public function test_marks_asymmetric_gambling_signal_as_cloaking_hint(): void
    {
        $regular = $this->observation('regular_user', 'no_signal', 'Layanan', 'Informasi layanan publik.');
        $bot = $this->observation('bot_simulated', 'suspicious_content', 'Fixture', 'PROMOSI SINTETIS: slot deposit.');

        $result = (new IdentityComparisonAnalyzer)->compare($regular, $bot);

        $this->assertSame('signal_asymmetry', $result['status']);
        $this->assertTrue($result['cloaking_hint']);
        $this->assertStringContainsString('bot_simulated', $result['summary']);
        $this->assertNotEmpty($result['differences']);
    }

    public function test_symmetric_suspicious_responses_do_not_get_cloaking_hint(): void
    {
        $regular = $this->observation('regular_user', 'suspicious_content', 'Fixture', 'PROMOSI SINTETIS: slot deposit.');
        $bot = $this->observation('bot_simulated', 'suspicious_content', 'Fixture', 'PROMOSI SINTETIS: slot deposit.');

        $result = (new IdentityComparisonAnalyzer)->compare($regular, $bot);

        $this->assertSame('consistent', $result['status']);
        $this->assertFalse($result['cloaking_hint']);
    }

    public function test_ordinary_variation_without_gambling_signal_is_neutral_response_difference(): void
    {
        $regular = $this->observation('regular_user', 'no_signal', 'Fixture sintetis', 'Layanan publik sintetis: tampilan pengunjung.');
        $bot = $this->observation('bot_simulated', 'no_signal', 'Fixture sintetis', 'Layanan publik sintetis: tampilan indeks.');

        $result = (new IdentityComparisonAnalyzer)->compare($regular, $bot);

        $this->assertSame('response_difference', $result['status']);
        $this->assertFalse($result['cloaking_hint']);
        $this->assertNotEmpty($result['differences']);
    }

    public function test_inconclusive_observation_never_concludes_asymmetry(): void
    {
        $regular = $this->observation('regular_user', 'suspicious_content', 'Fixture', 'PROMOSI SINTETIS: slot deposit.');
        $bot = $this->observation('bot_simulated', 'inconclusive', null, null, responseStatus: null, errorType: 'timeout');

        $result = (new IdentityComparisonAnalyzer)->compare($regular, $bot);

        $this->assertSame('inconclusive', $result['status']);
        $this->assertFalse($result['cloaking_hint']);
    }

    public function test_truncated_or_non_200_observation_never_concludes_asymmetry(): void
    {
        $regular = $this->observation('regular_user', 'no_signal', 'Layanan', 'Normal.', isTruncated: true);
        $bot = $this->observation('bot_simulated', 'suspicious_content', 'Fixture', 'PROMOSI SINTETIS.');

        $result = (new IdentityComparisonAnalyzer)->compare($regular, $bot);

        $this->assertSame('inconclusive', $result['status']);
        $this->assertFalse($result['cloaking_hint']);
    }

    public function test_missing_second_identity_is_not_comparable(): void
    {
        $regular = $this->observation('regular_user', 'no_signal', 'Layanan', 'Normal.');

        $result = (new IdentityComparisonAnalyzer)->compare($regular, null);

        $this->assertSame('not_comparable', $result['status']);
        $this->assertFalse($result['cloaking_hint']);
    }

    private function observation(
        string $identity,
        string $analysisStatus,
        ?string $title,
        ?string $snippet,
        ?int $responseStatus = 200,
        ?string $errorType = null,
        bool $isTruncated = false,
    ): Observation {
        $observation = new Observation;
        $observation->forceFill([
            'identity' => $identity,
            'analysis_status' => $analysisStatus,
            'html_title' => $title,
            'selected_text_snippet' => $snippet,
            'response_status' => $responseStatus,
            'error_type' => $errorType,
            'is_truncated' => $isTruncated,
        ]);

        return $observation;
    }
}
