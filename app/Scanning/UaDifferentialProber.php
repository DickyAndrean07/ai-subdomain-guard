<?php

declare(strict_types=1);

namespace App\Scanning;

use App\Network\FixtureTransport;
use App\Network\HttpsEndpoint;
use App\Network\PinnedHttpsTransport;
use Illuminate\Support\Sleep;

/**
 * Reproducible UA Differential Probing runner implementing an A-B-A-C sequence:
 *   A1 = standard_browser (control baseline)
 *   B  = regular_user     (crawler neutral visitor UA)
 *   A2 = standard_browser (stability control verifying response did not drift)
 *   C  = bot_simulated    (bot UA probe; explicitly NOT Googlebot IP/rDNS verification)
 *
 * Captures complete raw telemetry per probe (status, redirect, sanitized headers,
 * raw_content_type, raw_body_bytes, body_sha256, separated error types, parse_skip_reason,
 * and duration_ms) so empty bodies are never confused with parser-skipped bodies.
 */
final class UaDifferentialProber
{
    /** @var list<array{step: string, identity: string}> */
    public const ABAC_SEQUENCE = [
        ['step' => 'A1', 'identity' => 'standard_browser'],
        ['step' => 'B', 'identity' => 'regular_user'],
        ['step' => 'A2', 'identity' => 'standard_browser'],
        ['step' => 'C', 'identity' => 'bot_simulated'],
    ];

    public function __construct(
        private HtmlDocumentExtractor $extractor = new HtmlDocumentExtractor,
        private DeterministicResponseAnalyzer $analyzer = new DeterministicResponseAnalyzer,
    ) {}

    /**
     * Run a controlled A-B-A-C probing experiment against an explicitly configured loopback fixture endpoint.
     *
     * @return array{
     *     protocol: string,
     *     target_url: string,
     *     cycles: int,
     *     interval_ms: int,
     *     rule_version: string,
     *     user_agents: array<string, string>,
     *     started_at_utc: string,
     *     finished_at_utc: string,
     *     summary: array<string, mixed>,
     *     probes: list<array<string, mixed>>
     * }
     */
    public function probeLoopbackFixture(
        string $host,
        int $port,
        string $path,
        int $cycles = 5,
        int $intervalMs = 0,
    ): array {
        $cycles = max(1, $cycles);
        $transport = new FixtureTransport($host, $port, $path);
        $targetUrl = $transport->url();
        $startedAt = now()->utc()->toIso8601String();
        $probes = [];

        for ($cycle = 1; $cycle <= $cycles; $cycle++) {
            foreach (self::ABAC_SEQUENCE as $idx => $spec) {
                $t0 = hrtime(true);
                $timestamp = now()->utc()->toIso8601String();
                $response = $transport->fetch('fixture', $targetUrl, $spec['identity']);
                $durationMs = (int) round((hrtime(true) - $t0) / 1_000_000);

                $probes[] = $this->buildProbeRecord(
                    cycle: $cycle,
                    step: $spec['step'],
                    identity: $spec['identity'],
                    requestedUrl: $targetUrl,
                    timestampUtc: $timestamp,
                    durationMs: $durationMs,
                    response: $response,
                );

                if ($intervalMs > 0 && ! ($cycle === $cycles && $idx === count(self::ABAC_SEQUENCE) - 1)) {
                    Sleep::for($intervalMs)->milliseconds();
                }
            }
        }

        return [
            'protocol' => 'UA-Differential-ABAC-v1',
            'target_url' => $targetUrl,
            'cycles' => $cycles,
            'interval_ms' => $intervalMs,
            'rule_version' => DeterministicResponseAnalyzer::VERSION,
            'user_agents' => FixtureTransport::USER_AGENTS,
            'started_at_utc' => $startedAt,
            'finished_at_utc' => now()->utc()->toIso8601String(),
            'summary' => $this->summarize($probes, $cycles),
            'probes' => $probes,
        ];
    }

    /**
     * Run a controlled A-B-A-C probing experiment against a pinned loopback TLS endpoint (testing only).
     *
     * @return array<string, mixed>
     */
    public function probePinnedLoopbackTls(
        HttpsEndpoint $endpoint,
        int $cycles = 5,
        int $intervalMs = 0,
    ): array {
        $cycles = max(1, $cycles);
        $transport = new PinnedHttpsTransport;
        $targetUrl = $endpoint->url();
        $startedAt = now()->utc()->toIso8601String();
        $probes = [];

        for ($cycle = 1; $cycle <= $cycles; $cycle++) {
            foreach (self::ABAC_SEQUENCE as $idx => $spec) {
                $t0 = hrtime(true);
                $timestamp = now()->utc()->toIso8601String();
                $response = $transport->fetch($endpoint, $spec['identity']);
                $durationMs = (int) round((hrtime(true) - $t0) / 1_000_000);

                $probes[] = $this->buildProbeRecord(
                    cycle: $cycle,
                    step: $spec['step'],
                    identity: $spec['identity'],
                    requestedUrl: $targetUrl,
                    timestampUtc: $timestamp,
                    durationMs: $durationMs,
                    response: $response,
                );

                if ($intervalMs > 0 && ! ($cycle === $cycles && $idx === count(self::ABAC_SEQUENCE) - 1)) {
                    Sleep::for($intervalMs)->milliseconds();
                }
            }
        }

        return [
            'protocol' => 'UA-Differential-ABAC-TLS-v1',
            'target_url' => $targetUrl,
            'cycles' => $cycles,
            'interval_ms' => $intervalMs,
            'rule_version' => DeterministicResponseAnalyzer::VERSION,
            'user_agents' => PinnedHttpsTransport::USER_AGENTS,
            'started_at_utc' => $startedAt,
            'finished_at_utc' => now()->utc()->toIso8601String(),
            'summary' => $this->summarize($probes, $cycles),
            'probes' => $probes,
        ];
    }

    /**
     * @param  array{
     *     status:int|null,
     *     body:string,
     *     truncated:bool,
     *     error:string|null,
     *     user_agent:string,
     *     location:string|null,
     *     content_type:string|null,
     *     raw_content_type?:string|null,
     *     response_headers?:array<string, string>
     * }  $response
     * @return array<string, mixed>
     */
    private function buildProbeRecord(
        int $cycle,
        string $step,
        string $identity,
        string $requestedUrl,
        string $timestampUtc,
        int $durationMs,
        array $response,
    ): array {
        $rawContentType = $response['raw_content_type'] ?? $response['content_type'];
        $errorClass = $this->classifyTransportError($response['error']);

        $extracted = $this->extractor->extract(
            body: $response['body'],
            rawContentType: $rawContentType,
            transportError: $response['error'],
            isTruncated: $response['truncated'],
        );

        $analysis = $this->analyzer->analyze([
            'response_status' => $response['status'],
            'error_type' => $response['error'],
            'is_truncated' => $response['truncated'],
            'parse_skip_reason' => $extracted['parse_skip_reason'],
            'zones' => $extracted['zones'],
        ]);

        return [
            'cycle' => $cycle,
            'step' => $step,
            'identity' => $identity,
            'user_agent_sent' => $response['user_agent'],
            'requested_url' => $requestedUrl,
            'timestamp_utc' => $timestampUtc,
            'duration_ms' => $durationMs,
            'http_status' => $response['status'],
            'redirect_location' => $response['location'],
            'raw_content_type' => $rawContentType,
            'response_headers' => $response['response_headers'] ?? [],
            'raw_body_bytes' => $extracted['raw_body_bytes'],
            'body_sha256' => $extracted['body_sha256'],
            'is_truly_empty_body' => $response['error'] === null && $extracted['raw_body_bytes'] === 0,
            'analyzed_char_count' => $extracted['analyzed_char_count'],
            'dns_error' => $errorClass === 'dns' ? $response['error'] : null,
            'tls_error' => $errorClass === 'tls' ? $response['error'] : null,
            'timeout_error' => $errorClass === 'timeout' ? $response['error'] : null,
            'transport_error' => $errorClass === 'transport' ? $response['error'] : null,
            'parse_skip_reason' => $extracted['parse_skip_reason'],
            'analysis_status' => $analysis['status'],
            'analysis_category' => $analysis['category'],
            'analysis_score' => $analysis['score'],
            'signals' => $analysis['signals'],
        ];
    }

    private function classifyTransportError(?string $error): ?string
    {
        if ($error === null) {
            return null;
        }
        if (in_array($error, ['curl_6', 'dns_failed'], true)) {
            return 'dns';
        }
        if (in_array($error, ['curl_35', 'curl_51', 'curl_58', 'curl_60', 'curl_77'], true)) {
            return 'tls';
        }
        if (in_array($error, ['curl_28', 'timeout'], true)) {
            return 'timeout';
        }

        return 'transport';
    }

    /**
     * @param  list<array<string, mixed>>  $probes
     * @return array<string, mixed>
     */
    private function summarize(array $probes, int $cycles): array
    {
        $byCycle = [];
        foreach ($probes as $p) {
            $byCycle[(int) $p['cycle']][(string) $p['step']] = $p;
        }

        $controlStableCycles = 0;
        $botDiffersFromControlCycles = 0;
        $botEmptyBodyCycles = 0;
        $botParseSkippedNonEmptyCycles = 0;
        $suspiciousAsymmetryCycles = 0;
        $redirectObservedCycles = 0;

        foreach ($byCycle as $steps) {
            $a1 = $steps['A1'] ?? null;
            $a2 = $steps['A2'] ?? null;
            $c = $steps['C'] ?? null;
            if (! is_array($a1) || ! is_array($a2) || ! is_array($c)) {
                continue;
            }
            if ($a1['body_sha256'] === $a2['body_sha256'] && $a1['http_status'] === $a2['http_status']) {
                $controlStableCycles++;
            }
            if ($c['body_sha256'] !== $a1['body_sha256'] || $c['http_status'] !== $a1['http_status']) {
                $botDiffersFromControlCycles++;
            }
            if ($c['is_truly_empty_body'] === true) {
                $botEmptyBodyCycles++;
            }
            if (($c['raw_body_bytes'] ?? 0) > 0 && $c['parse_skip_reason'] !== null) {
                $botParseSkippedNonEmptyCycles++;
            }
            if (($c['analysis_status'] === 'suspicious_content') !== ($a1['analysis_status'] === 'suspicious_content')) {
                $suspiciousAsymmetryCycles++;
            }
            if ($a1['redirect_location'] !== null || $c['redirect_location'] !== null) {
                $redirectObservedCycles++;
            }
        }

        $verdict = match (true) {
            $redirectObservedCycles === $cycles => 'redirect_observed_not_followed',
            $suspiciousAsymmetryCycles === $cycles && $controlStableCycles === $cycles => 'consistent_suspicious_asymmetry_review_hint',
            $botEmptyBodyCycles === $cycles && $controlStableCycles === $cycles => 'consistent_empty_body_on_bot_ua_non_verdict',
            $botParseSkippedNonEmptyCycles === $cycles && $controlStableCycles === $cycles => 'consistent_non_html_or_unparsed_on_bot_ua_non_verdict',
            $botDiffersFromControlCycles === 0 && $controlStableCycles === $cycles => 'consistent_across_all_user_agents',
            default => 'mixed_or_unstable_requires_manual_inspection',
        };

        return [
            'cycles' => $cycles,
            'total_probes' => count($probes),
            'control_stable_cycles' => $controlStableCycles,
            'bot_differs_from_control_cycles' => $botDiffersFromControlCycles,
            'bot_truly_empty_body_cycles' => $botEmptyBodyCycles,
            'bot_non_empty_parse_skipped_cycles' => $botParseSkippedNonEmptyCycles,
            'suspicious_asymmetry_cycles' => $suspiciousAsymmetryCycles,
            'redirect_observed_cycles' => $redirectObservedCycles,
            'non_verdict_classification' => $verdict,
        ];
    }
}
