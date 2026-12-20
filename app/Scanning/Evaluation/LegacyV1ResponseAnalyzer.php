<?php

declare(strict_types=1);

namespace App\Scanning\Evaluation;

use DOMDocument;

/**
 * Preserved legacy implementation of content-rules-1.0.0 (16 keywords, 256 KiB HTML cutoff,
 * 1,000-character snippet window, and global `!$educational` suppression) for reproducible
 * ablation benchmarking against content-rules-2.0.0.
 */
final class LegacyV1ResponseAnalyzer
{
    public const VERSION = 'content-rules-1.0.0';

    /**
     * @return array{status: string, rule_version: string}
     */
    public function analyzeHtml(string $html): array
    {
        // Legacy ObservationWriter rejected bodies > 262,144 bytes and only extracted 1,000 body chars.
        if (strlen($html) === 0 || strlen($html) > 262144 || ! mb_check_encoding($html, 'UTF-8')) {
            return ['status' => 'inconclusive', 'rule_version' => self::VERSION];
        }

        $title = '';
        $snippet = '';
        $doc = new DOMDocument;
        $prev = libxml_use_internal_errors(true);
        try {
            if ($doc->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_COMPACT)) {
                $norm = static function (string $t, int $limit): string {
                    $t = trim((string) preg_replace('/[\p{C}\s]+/u', ' ', $t));

                    return mb_substr($t, 0, $limit, 'UTF-8');
                };
                $title = $norm($doc->getElementsByTagName('title')->item(0)->textContent ?? '', 200);
                foreach (['script', 'style'] as $tag) {
                    while (($node = $doc->getElementsByTagName($tag)->item(0)) !== null) {
                        $node->parentNode?->removeChild($node);
                    }
                }
                $snippet = $norm($doc->getElementsByTagName('body')->item(0)->textContent ?? '', 1000);
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($prev);
        }

        if ($snippet === '') {
            return ['status' => 'inconclusive', 'rule_version' => self::VERSION];
        }

        $content = mb_strtolower(trim((string) preg_replace('/[\p{C}\s]+/u', ' ', $title.' '.$snippet)), 'UTF-8');
        $educational = preg_match('/\b(?:berita|edukasi|bahaya|penipuan|peringatan|petugas mengingatkan)\b/u', $content) === 1;
        $gambling = preg_match('/\b(?:judi|taruhan|slot|deposit)\b/u', $content) === 1;
        $promotion = preg_match('/\b(?:promosi|bonus kemenangan|daftar dan deposit|menang|jackpot)\b/u', $content) === 1;

        if ($gambling && $promotion && ! $educational) {
            return ['status' => 'suspicious_content', 'rule_version' => self::VERSION];
        }

        return ['status' => 'no_signal', 'rule_version' => self::VERSION];
    }
}
