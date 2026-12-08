<?php

declare(strict_types=1);

namespace App\Scanning;

final class DeterministicResponseAnalyzer
{
    public const VERSION = 'content-rules-1.0.0';

    /**
     * @param  array{response_status:int|null,error_type:string|null,is_truncated:bool,html_title:string|null,selected_text_snippet:string|null}  $observation
     * @return array{status:string,reason:string,signals:list<string>,rule_version:string}
     */
    public function analyze(array $observation): array
    {
        if ($observation['error_type'] !== null
            || $observation['response_status'] !== 200
            || $observation['is_truncated']
            || trim((string) ($observation['selected_text_snippet'] ?? '')) === '') {
            return $this->result(
                'inconclusive',
                'Bukti konten tidak cukup untuk menilai respons (error, status, truncation, atau cuplikan tidak tersedia).',
            );
        }

        $content = $this->normalize((string) ($observation['html_title'] ?? '').' '.(string) $observation['selected_text_snippet']);
        $educational = preg_match('/\b(?:berita|edukasi|bahaya|penipuan|peringatan|petugas mengingatkan)\b/u', $content) === 1;
        $gambling = preg_match('/\b(?:judi|taruhan|slot|deposit)\b/u', $content) === 1;
        $promotion = preg_match('/\b(?:promosi|bonus kemenangan|daftar dan deposit|menang|jackpot)\b/u', $content) === 1;

        if ($gambling && $promotion && ! $educational) {
            return $this->result(
                'suspicious_content',
                'Sinyal promosi perjudian terdeteksi pada konten respons; hasil ini adalah indikasi untuk ditinjau, bukan vonis.',
                ['promotional_gambling_language'],
            );
        }

        if ($educational && $gambling) {
            return $this->result(
                'no_signal',
                'Konten memuat konteks berita/edukasi tentang judi atau penipuan tanpa pola promosi; tidak ditemukan indikasi judol pada halaman yang diperiksa (bukan klaim aman untuk halaman lain yang tidak di-scan).',
            );
        }

        return $this->result('no_signal', 'Tidak ditemukan indikasi judol/SEO spam pada halaman yang diperiksa; hasil ini bukan klaim aman untuk halaman lain yang tidak di-scan.');
    }

    /**
     * @param  list<string>  $signals
     * @return array{status:string,reason:string,signals:list<string>,rule_version:string}
     */
    private function result(string $status, string $reason, array $signals = []): array
    {
        return [
            'status' => $status,
            'reason' => $reason,
            'signals' => $signals,
            'rule_version' => self::VERSION,
        ];
    }

    private function normalize(string $content): string
    {
        $content = mb_strtolower($content, 'UTF-8');
        $content = preg_replace('/[\p{C}\s]+/u', ' ', $content) ?? '';

        return trim($content);
    }
}
