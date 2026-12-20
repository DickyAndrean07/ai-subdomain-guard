<?php

declare(strict_types=1);

namespace App\Scanning\Evaluation;

use App\Scanning\HtmlDocumentExtractor;

/**
 * Baseline 1: Naive keyword matcher without zone or educational/news context awareness.
 * Used purely as a benchmark baseline against content-rules-1.0.0 and content-rules-2.0.0.
 */
final class NaiveKeywordAnalyzer
{
    public const VERSION = 'baseline-naive-keyword-1.0.0';

    private const PATTERN = '/\b(?:judi|judol|slot|togel|taruhan|deposit|depo|withdraw|wd|kasino|casino|gacor|maxwin|jackpot|sbobet|parlay|scatter|pragmatic)\b/u';

    /**
     * @return array{status: string, rule_version: string}
     */
    public function analyzeHtml(string $html): array
    {
        $extracted = (new HtmlDocumentExtractor)->extract($html, 'text/html; charset=utf-8');
        if (! $extracted['parsed']) {
            return ['status' => 'inconclusive', 'rule_version' => self::VERSION];
        }

        $text = mb_strtolower(implode(' ', $extracted['zones']), 'UTF-8');
        $matched = preg_match(self::PATTERN, $text) === 1;

        return [
            'status' => $matched ? 'suspicious_content' : 'no_signal',
            'rule_version' => self::VERSION,
        ];
    }
}
