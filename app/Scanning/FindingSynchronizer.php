<?php

declare(strict_types=1);

namespace App\Scanning;

use App\Models\Finding;
use App\Models\FindingOccurrence;
use App\Models\Observation;
use App\Models\Scan;
use App\Models\Target;
use App\Support\TelegramNotifier;
use Illuminate\Support\Facades\DB;
use Throwable;

final class FindingSynchronizer
{
    public function __construct(private DeterministicResponseAnalyzer $analyzer) {}

    public function analyze(Scan $scan): void
    {
        $scan->update(['checker_version' => DeterministicResponseAnalyzer::VERSION]);
        $buffer = app(ExtractedDocumentBuffer::class);

        /** @var list<array{0: Observation, 1: array{status:string,category:string,score:int,reason:string,signals:list<string>,zone_matches:array<string, list<string>>,rule_version:string}}> $suspicious */
        $suspicious = [];
        /** @var list<string> $inconclusiveHttp200Identities */
        $inconclusiveHttp200Identities = [];
        $hasNoSignal = false;

        foreach ($scan->observations()->get() as $observation) {
            $responseStatus = $observation->getAttribute('response_status') === null
                ? null
                : (int) $observation->getAttribute('response_status');
            $errorType = $observation->getAttribute('error_type') === null
                ? null
                : (string) $observation->getAttribute('error_type');
            $parseSkipReason = $observation->getAttribute('parse_skip_reason') === null
                ? null
                : (string) $observation->getAttribute('parse_skip_reason');

            $buffered = $buffer->pull((int) $observation->getKey());
            /** @var array{title?:string,meta?:string,headings?:string,nav?:string,body?:string,footer?:string,anchors?:string}|null $zones */
            $zones = is_array($buffered) && is_array($buffered['zones'] ?? null) ? $buffered['zones'] : null;

            $result = $this->analyzer->analyze([
                'response_status' => $responseStatus,
                'error_type' => $errorType,
                'is_truncated' => (bool) $observation->getAttribute('is_truncated'),
                'parse_skip_reason' => $parseSkipReason,
                'html_title' => $observation->getAttribute('html_title') === null
                    ? null
                    : (string) $observation->getAttribute('html_title'),
                'selected_text_snippet' => $observation->getAttribute('selected_text_snippet') === null
                    ? null
                    : (string) $observation->getAttribute('selected_text_snippet'),
                'zones' => $zones,
            ]);

            $observation->update([
                'analysis_status' => $result['status'],
                'analysis_reason' => $result['reason'],
                'analysis_rule_version' => $result['rule_version'],
                'analysis_score' => $result['score'],
                'analysis_category' => $result['category'],
                'analysis_evidence' => [
                    'score' => $result['score'],
                    'category' => $result['category'],
                    'zone_matches' => $result['zone_matches'],
                ],
                'signals_detected' => $result['signals'],
            ]);

            if ($result['status'] === 'suspicious_content') {
                $suspicious[] = [$observation, $result];
            } elseif ($result['status'] === 'no_signal') {
                $hasNoSignal = true;
            } elseif ($result['status'] === 'inconclusive' && $responseStatus === 200 && $errorType === null) {
                $inconclusiveHttp200Identities[] = (string) $observation->identity;
            }
        }

        if ($suspicious === []) {
            if ($inconclusiveHttp200Identities !== []) {
                try {
                    $target = $scan->target;
                    if ($target instanceof Target) {
                        app(TelegramNotifier::class)->notifyInconclusiveContent(
                            $target,
                            $scan,
                            $inconclusiveHttp200Identities,
                            $hasNoSignal,
                        );
                    }
                } catch (Throwable) {
                    // Fail-safe: kegagalan notifikasi Telegram tidak membatalkan hasil analisis.
                }
            }

            return;
        }

        $signals = array_values(array_unique(array_merge(...array_map(
            static fn (array $item): array => $item[1]['signals'],
            $suspicious,
        ))));
        sort($signals);
        $category = 'suspicious_content';
        $targetPath = $this->resolveNormalizedScanPath($scan);

        // Path-aware fingerprint: identical content on different URL paths produces separate
        // findings, while repeated scans of the same path deduplicate to one finding.
        $fingerprint = hash('sha256', json_encode([
            'target_id' => $scan->target_id,
            'target_path' => $targetPath,
            'checker_type' => 'judol',
            'category' => $category,
            'signals' => $signals,
        ], JSON_THROW_ON_ERROR));
        $seenAt = $scan->finished_at ?? now()->utc();

        /** @var Finding|null $syncedFinding */
        $syncedFinding = DB::transaction(function () use ($scan, $suspicious, $signals, $category, $fingerprint, $seenAt): Finding {
            $finding = Finding::query()->firstOrCreate(
                ['target_id' => $scan->target_id, 'fingerprint' => $fingerprint],
                [
                    'checker_type' => 'judol',
                    'category' => $category,
                    'severity' => 'medium',
                    'review_status' => 'needs_review',
                    'first_seen_at' => $seenAt,
                    'last_seen_at' => $seenAt,
                ],
            );
            $finding->update(['last_seen_at' => $seenAt]);
            $evidence = collect($suspicious)->map(function (array $item) use ($signals): string {
                /** @var Observation $observation */
                $observation = $item[0];

                return $observation->identity.': '.implode(', ', $signals).'. '.($observation->analysis_reason ?? '');
            })->implode(' | ');
            $firstObservation = $suspicious[0][0];
            $allObservationIds = array_map(
                static fn (array $item): int => (int) $item[0]->getKey(),
                $suspicious,
            );

            FindingOccurrence::query()->updateOrCreate(
                ['finding_id' => $finding->id, 'scan_id' => $scan->id],
                [
                    'observation_id' => $firstObservation->getKey(),
                    'observation_ids' => $allObservationIds,
                    'evidence_snippet' => $evidence,
                ],
            );

            return $finding;
        });

        if ($syncedFinding instanceof Finding) {
            try {
                $target = $scan->target;
                if ($target instanceof Target) {
                    app(TelegramNotifier::class)->notifyJudolFinding($target, $syncedFinding, $scan);
                }
            } catch (Throwable) {
                // Fail-safe: kegagalan notifikasi Telegram tidak boleh membatalkan hasil scan/finding.
            }
        }
    }

    private function resolveNormalizedScanPath(Scan $scan): string
    {
        $raw = $scan->getAttribute('target_path');
        if (! is_string($raw) || trim($raw) === '') {
            $configPath = is_array($scan->configuration) ? ($scan->configuration['target_path'] ?? null) : null;
            $raw = is_string($configPath) && trim($configPath) !== '' ? $configPath : '/';
        }

        $trimmed = trim($raw);

        return str_starts_with($trimmed, '/') ? $trimmed : '/'.$trimmed;
    }
}
