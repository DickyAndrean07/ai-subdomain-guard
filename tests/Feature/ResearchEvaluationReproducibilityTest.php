<?php

declare(strict_types=1);

use App\Scanning\DeterministicResponseAnalyzer;
use App\Scanning\Evaluation\LegacyV1ResponseAnalyzer;
use App\Scanning\Evaluation\NaiveKeywordAnalyzer;
use App\Scanning\Evaluation\SyntheticCorpusBuilder;

test('synthetic evaluation corpus has exact 120 labeled fixtures with 40 positive, 40 benign negative, and 40 hard negative samples', function () {
    $corpus = (new SyntheticCorpusBuilder)->build();

    expect($corpus)->toHaveCount(120);

    $pos = array_filter($corpus, static fn (array $s): bool => $s['subset'] === 'positive_gambling_promo');
    $benign = array_filter($corpus, static fn (array $s): bool => $s['subset'] === 'benign_public_service');
    $hardNeg = array_filter($corpus, static fn (array $s): bool => $s['subset'] === 'hard_negative_educational');

    expect($pos)->toHaveCount(40)
        ->and($benign)->toHaveCount(40)
        ->and($hardNeg)->toHaveCount(40);

    foreach ($corpus as $sample) {
        expect($sample['origin'])->toBe('synthetic')
            ->and($sample['labeling_rationale'])->not->toBeEmpty()
            ->and($sample['html_sha256'])->toHaveLength(64);
    }
});

test('content-rules-2.0.0 outperforms both naive baseline (lower FPR) and legacy v1.0.0 (higher Recall) on the 120-fixture corpus', function () {
    $corpus = (new SyntheticCorpusBuilder)->build();
    $naive = new NaiveKeywordAnalyzer;
    $v1 = new LegacyV1ResponseAnalyzer;
    $v2 = new DeterministicResponseAnalyzer;

    $eval = static function (callable $fn) use ($corpus): array {
        $tp = $fp = $tn = $fnCount = 0;
        foreach ($corpus as $s) {
            $predPos = $fn($s['html']) === 'suspicious_content';
            $isPos = $s['ground_truth'] === 'positive';
            if ($isPos && $predPos) {
                $tp++;
            } elseif (! $isPos && $predPos) {
                $fp++;
            } elseif (! $isPos && ! $predPos) {
                $tn++;
            } else {
                $fnCount++;
            }
        }

        return [
            'tp' => $tp,
            'fp' => $fp,
            'tn' => $tn,
            'fn' => $fnCount,
            'recall' => $tp / ($tp + $fnCount),
            'fpr' => $fp / ($fp + $tn),
        ];
    };

    $mNaive = $eval(static fn (string $h): string => $naive->analyzeHtml($h)['status']);
    $mV1 = $eval(static fn (string $h): string => $v1->analyzeHtml($h)['status']);
    $mV2 = $eval(static fn (string $h): string => $v2->analyze(['response_status' => 200, 'raw_html' => $h])['status']);

    expect($mV2['fpr'])->toBeLessThan($mNaive['fpr'])
        ->and($mV2['recall'])->toBeGreaterThan($mV1['recall'])
        ->and($mV2['recall'])->toBeGreaterThanOrEqual(0.95)
        ->and($mV2['fpr'])->toBeLessThanOrEqual(0.05);
});
