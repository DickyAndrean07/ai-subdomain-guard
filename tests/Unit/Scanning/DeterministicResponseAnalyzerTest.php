<?php

namespace Tests\Unit\Scanning;

use App\Scanning\DeterministicResponseAnalyzer;
use PHPUnit\Framework\TestCase;

class DeterministicResponseAnalyzerTest extends TestCase
{
    public function test_it_flags_promotional_gambling_language_in_one_response(): void
    {
        $result = (new DeterministicResponseAnalyzer)->analyze([
            'response_status' => 200,
            'error_type' => null,
            'is_truncated' => false,
            'html_title' => 'Beranda sintetis',
            'selected_text_snippet' => 'PROMOSI SINTETIS: daftar dan deposit untuk taruhan judi online, bonus kemenangan.',
        ]);

        $this->assertSame('suspicious_content', $result['status']);
        $this->assertSame(DeterministicResponseAnalyzer::VERSION, $result['rule_version']);
        $this->assertNotEmpty($result['signals']);
        $this->assertStringContainsString('promosi', strtolower($result['reason']));
    }

    public function test_educational_news_is_a_false_positive_guarded_no_signal(): void
    {
        $result = (new DeterministicResponseAnalyzer)->analyze([
            'response_status' => 200,
            'error_type' => null,
            'is_truncated' => false,
            'html_title' => 'Berita edukasi sintetis',
            'selected_text_snippet' => 'Berita edukasi sintetis: petugas mengingatkan masyarakat tentang bahaya judi online dan penipuan deposit.',
        ]);

        $this->assertSame('no_signal', $result['status']);
        $this->assertSame([], $result['signals']);
        $this->assertStringContainsString('edukasi', strtolower($result['reason']));
    }

    public function test_missing_or_incomplete_evidence_is_inconclusive(): void
    {
        $result = (new DeterministicResponseAnalyzer)->analyze([
            'response_status' => null,
            'error_type' => 'timeout',
            'is_truncated' => false,
            'html_title' => null,
            'selected_text_snippet' => null,
        ]);

        $this->assertSame('inconclusive', $result['status']);
        $this->assertStringContainsString('tidak cukup', strtolower($result['reason']));
    }

    public function test_normal_content_is_no_signal_without_claiming_safety(): void
    {
        $result = (new DeterministicResponseAnalyzer)->analyze([
            'response_status' => 200,
            'error_type' => null,
            'is_truncated' => false,
            'html_title' => 'Layanan publik sintetis',
            'selected_text_snippet' => 'Informasi dan pengumuman layanan publik sintetis.',
        ]);

        $this->assertSame('no_signal', $result['status']);
        $this->assertStringContainsString('tidak ditemukan sinyal', strtolower($result['reason']));
        $this->assertStringContainsString('bukan klaim bahwa situs aman', strtolower($result['reason']));
    }
}
