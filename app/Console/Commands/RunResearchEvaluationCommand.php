<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Network\DnsAnswerResolver;
use App\Network\HttpsEndpoint;
use App\Network\PinnedHttpsTransport;
use App\Network\PublicIpPolicy;
use App\Scanning\DeterministicResponseAnalyzer;
use App\Scanning\Evaluation\LegacyV1ResponseAnalyzer;
use App\Scanning\Evaluation\NaiveKeywordAnalyzer;
use App\Scanning\Evaluation\SyntheticCorpusBuilder;
use App\Scanning\HtmlDocumentExtractor;
use App\Scanning\UaDifferentialProber;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * Reproducible single-command research evaluation runner (P0-B, P0-C, P1-A).
 * Executes strictly against local synthetic fixtures and loopback endpoints — NEVER public hosts.
 */
final class RunResearchEvaluationCommand extends Command
{
    protected $signature = 'research:evaluate
        {--output=docs/reports/evidence : Output directory for sanitized evidence artifacts}
        {--ua-cycles=5 : Number of A-B-A-C cycles per loopback fixture endpoint}
        {--overhead-iterations=20 : Number of loopback TLS requests for security overhead measurement}';

    protected $description = 'Menjalankan evaluasi korpus 120 fixture, eksperimen UA Differential Probing lokal, dan benchmark overhead keamanan crawler secara reprodusibel.';

    public function handle(): int
    {
        $outputDir = base_path((string) $this->option('output'));
        $uaCycles = max(1, (int) $this->option('ua-cycles'));
        $overheadIterations = max(5, (int) $this->option('overhead-iterations'));

        File::ensureDirectoryExists($outputDir);

        $startedAt = now()->utc()->toIso8601String();
        $this->info('1/4 Membangun korpus sintetis 120 fixture berlabel...');
        $corpus = (new SyntheticCorpusBuilder)->build();

        $manifest = [
            'generated_at_utc' => $startedAt,
            'corpus_version' => 'synthetic-corpus-1.0.0',
            'origin' => 'synthetic_local_fixtures_only',
            'total_samples' => count($corpus),
            'class_distribution' => [
                'positive_gambling_promo' => count(array_filter($corpus, static fn (array $s): bool => $s['subset'] === 'positive_gambling_promo')),
                'benign_public_service' => count(array_filter($corpus, static fn (array $s): bool => $s['subset'] === 'benign_public_service')),
                'hard_negative_educational' => count(array_filter($corpus, static fn (array $s): bool => $s['subset'] === 'hard_negative_educational')),
            ],
            'annotation_protocol' => [
                'annotator_1' => 'author_team_specification',
                'annotator_2' => null,
                'cohens_kappa' => null,
                'cohens_kappa_status' => 'BELUM_TERPENUHI (memerlukan anotator independen kedua; nilai tidak dikarang)',
                'labeling_independence_note' => 'Label ground_truth ditentukan dari spesifikasi skenario sebelum menjalankan detector, bukan dari output detector.',
            ],
            'samples' => array_map(static fn (array $s): array => [
                'id' => $s['id'],
                'ground_truth' => $s['ground_truth'],
                'subset' => $s['subset'],
                'archetype' => $s['archetype'],
                'origin' => $s['origin'],
                'byte_length' => $s['byte_length'],
                'html_sha256' => $s['html_sha256'],
                'labeling_rationale' => $s['labeling_rationale'],
            ], $corpus),
        ];

        File::put($outputDir.'/dataset-manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");

        $this->info('2/4 Mengevaluasi 3 detector (Naive Baseline vs v1.0.0 vs v2.0.0) pada 120 fixture...');
        $naive = new NaiveKeywordAnalyzer;
        $legacyV1 = new LegacyV1ResponseAnalyzer;
        $v2 = new DeterministicResponseAnalyzer;

        $detectors = [
            'baseline_naive' => ['version' => NaiveKeywordAnalyzer::VERSION, 'tp' => 0, 'fp' => 0, 'tn' => 0, 'fn' => 0, 'inconclusive' => 0, 'total_ns' => 0],
            'legacy_v1' => ['version' => LegacyV1ResponseAnalyzer::VERSION, 'tp' => 0, 'fp' => 0, 'tn' => 0, 'fn' => 0, 'inconclusive' => 0, 'total_ns' => 0],
            'v2_0_0' => ['version' => DeterministicResponseAnalyzer::VERSION, 'tp' => 0, 'fp' => 0, 'tn' => 0, 'fn' => 0, 'inconclusive' => 0, 'total_ns' => 0],
        ];

        $detailRows = [
            ['id', 'ground_truth', 'subset', 'archetype', 'origin', 'byte_length', 'naive_status', 'v1_status', 'v2_status', 'v2_category', 'v2_score', 'v2_signals'],
        ];

        foreach ($corpus as $sample) {
            $isPos = $sample['ground_truth'] === 'positive';

            $t0 = hrtime(true);
            $rNaive = $naive->analyzeHtml($sample['html']);
            $detectors['baseline_naive']['total_ns'] += (hrtime(true) - $t0);

            $t1 = hrtime(true);
            $rV1 = $legacyV1->analyzeHtml($sample['html']);
            $detectors['legacy_v1']['total_ns'] += (hrtime(true) - $t1);

            $t2 = hrtime(true);
            $rV2 = $v2->analyze(['response_status' => 200, 'raw_html' => $sample['html']]);
            $detectors['v2_0_0']['total_ns'] += (hrtime(true) - $t2);

            foreach (['baseline_naive' => $rNaive['status'], 'legacy_v1' => $rV1['status'], 'v2_0_0' => $rV2['status']] as $key => $predStatus) {
                if ($predStatus === 'inconclusive') {
                    $detectors[$key]['inconclusive']++;
                }
                $predPos = $predStatus === 'suspicious_content';
                if ($isPos && $predPos) {
                    $detectors[$key]['tp']++;
                } elseif (! $isPos && $predPos) {
                    $detectors[$key]['fp']++;
                } elseif (! $isPos) {
                    $detectors[$key]['tn']++;
                } else {
                    $detectors[$key]['fn']++;
                }
            }

            $detailRows[] = [
                $sample['id'],
                $sample['ground_truth'],
                $sample['subset'],
                $sample['archetype'],
                $sample['origin'],
                (string) $sample['byte_length'],
                $rNaive['status'],
                $rV1['status'],
                $rV2['status'],
                $rV2['category'],
                (string) $rV2['score'],
                implode('|', $rV2['signals']),
            ];
        }

        $summaryMetrics = [];
        $cmCsvRows = [
            ['detector', 'rule_version', 'samples', 'TP', 'FP', 'TN', 'FN', 'inconclusive', 'accuracy', 'precision', 'recall', 'f1_score', 'fpr', 'fnr', 'avg_ms_per_page'],
        ];

        $n = count($corpus);
        foreach ($detectors as $key => $d) {
            $tp = $d['tp'];
            $fp = $d['fp'];
            $tn = $d['tn'];
            $fn = $d['fn'];
            $accuracy = ($tp + $tn) / $n;
            $precision = ($tp + $fp) > 0 ? $tp / ($tp + $fp) : 0.0;
            $recall = ($tp + $fn) > 0 ? $tp / ($tp + $fn) : 0.0;
            $f1 = ($precision + $recall) > 0 ? (2 * $precision * $recall) / ($precision + $recall) : 0.0;
            $fpr = ($fp + $tn) > 0 ? $fp / ($fp + $tn) : 0.0;
            $fnr = ($fn + $tp) > 0 ? $fn / ($fn + $tp) : 0.0;
            $avgMs = ($d['total_ns'] / 1_000_000) / $n;

            $summaryMetrics[$key] = [
                'rule_version' => $d['version'],
                'samples' => $n,
                'confusion_matrix' => ['tp' => $tp, 'fp' => $fp, 'tn' => $tn, 'fn' => $fn, 'inconclusive' => $d['inconclusive']],
                'accuracy' => round($accuracy, 4),
                'precision' => round($precision, 4),
                'recall' => round($recall, 4),
                'f1_score' => round($f1, 4),
                'fpr' => round($fpr, 4),
                'fnr' => round($fnr, 4),
                'avg_ms_per_page' => round($avgMs, 4),
            ];

            $cmCsvRows[] = [
                $key,
                $d['version'],
                (string) $n,
                (string) $tp,
                (string) $fp,
                (string) $tn,
                (string) $fn,
                (string) $d['inconclusive'],
                sprintf('%.4f', $accuracy),
                sprintf('%.4f', $precision),
                sprintf('%.4f', $recall),
                sprintf('%.4f', $f1),
                sprintf('%.4f', $fpr),
                sprintf('%.4f', $fnr),
                sprintf('%.4f', $avgMs),
            ];
        }

        $evalSummary = [
            'generated_at_utc' => now()->utc()->toIso8601String(),
            'corpus_origin' => 'synthetic',
            'total_samples' => $n,
            'cohens_kappa' => null,
            'cohens_kappa_status' => 'BELUM_TERPENUHI (memerlukan anotator independen kedua)',
            'detectors' => $summaryMetrics,
        ];

        File::put($outputDir.'/detector-evaluation-summary.json', json_encode($evalSummary, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");
        $this->writeCsv($outputDir.'/detector-evaluation-details.csv', $detailRows);
        $this->writeCsv($outputDir.'/confusion-matrices.csv', $cmCsvRows);

        $this->info('3/4 Menjalankan eksperimen UA Differential Probing (A-B-A-C, '.$uaCycles.' siklus) & benchmark overhead lokal...');
        $uaResults = $this->runLoopbackUaExperiment($uaCycles);
        File::put($outputDir.'/ua-differential-experiment.json', json_encode($uaResults, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");

        $overheadResults = $this->runSecurityOverheadBenchmark($overheadIterations);
        File::put($outputDir.'/crawler-security-overhead.json', json_encode($overheadResults, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");

        $this->info('4/4 Menyimpan konfigurasi eksperimen & hash SHA-256 seluruh berkas evidence...');
        $configSnapshot = [
            'executed_at_utc' => $startedAt,
            'finished_at_utc' => now()->utc()->toIso8601String(),
            'php_version' => PHP_VERSION,
            'laravel_version' => app()->version(),
            'os' => PHP_OS_FAMILY.' / '.php_uname('s').' '.php_uname('r'),
            'cpu_architecture' => php_uname('m'),
            'analyzer_version' => DeterministicResponseAnalyzer::VERSION,
            'scanning_limits' => [
                'max_body_bytes' => (int) config('scanning.max_body_bytes', 2097152),
                'max_header_bytes' => (int) config('scanning.max_header_bytes', 65536),
                'max_snippet_chars' => (int) config('scanning.max_snippet_chars', 1000),
                'max_analysis_chars' => (int) config('scanning.max_analysis_chars', 200000),
            ],
            'ua_differential_cycles' => $uaCycles,
            'overhead_iterations' => $overheadIterations,
            'network_mode' => 'local_loopback_synthetic_only',
        ];
        File::put($outputDir.'/experiment-config.json', json_encode($configSnapshot, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");

        // Compute SHA-256 checksums for all evidence artifacts
        $evidenceFiles = [
            'dataset-manifest.json',
            'detector-evaluation-summary.json',
            'detector-evaluation-details.csv',
            'confusion-matrices.csv',
            'ua-differential-experiment.json',
            'crawler-security-overhead.json',
            'experiment-config.json',
        ];
        $hashLines = [];
        foreach ($evidenceFiles as $file) {
            $full = $outputDir.'/'.$file;
            if (is_file($full)) {
                $hashLines[] = hash_file('sha256', $full).'  '.$file;
            }
        }
        File::put($outputDir.'/evidence-sha256.txt', implode("\n", $hashLines)."\n");

        $this->table(
            ['Detector', 'TP', 'FP', 'TN', 'FN', 'Precision', 'Recall', 'F1', 'FPR', 'FNR', 'Avg ms'],
            array_map(static fn (string $k, array $m): array => [
                $k,
                $m['confusion_matrix']['tp'],
                $m['confusion_matrix']['fp'],
                $m['confusion_matrix']['tn'],
                $m['confusion_matrix']['fn'],
                $m['precision'],
                $m['recall'],
                $m['f1_score'],
                $m['fpr'],
                $m['fnr'],
                $m['avg_ms_per_page'],
            ], array_keys($summaryMetrics), array_values($summaryMetrics)),
        );

        $this->info('Evidence lengkap disimpan di: '.$outputDir);

        return self::SUCCESS;
    }

    /** @return array<string, mixed> */
    private function runLoopbackUaExperiment(int $cycles): array
    {
        $port = $this->allocateFreePort();
        $server = new Process([PHP_BINARY, '-S', "127.0.0.1:{$port}", base_path('tests/Fixtures/router.php')], base_path());
        $server->start();

        try {
            $this->waitForPort($port);
            $prober = new UaDifferentialProber;
            $endpoints = ['/normal', '/ua-empty-bot', '/ua-non-html-bot', '/ua-cloaking-bot', '/redirect'];
            $runs = [];
            foreach ($endpoints as $path) {
                $runs[$path] = $prober->probeLoopbackFixture('127.0.0.1', $port, $path, cycles: $cycles, intervalMs: 0);
            }

            return [
                'experiment' => 'UA Differential Probing (A-B-A-C, controlled loopback fixtures)',
                'note' => 'Seluruh eksperimen dijalankan pada server fixture loopback sintetis. Verifikasi raw body geodatabase.gresikkab.go.id tetap memerlukan izin pemindaian publik eksplisit dan ditandai BELUM_DIVERIFIKASI.',
                'cycles_per_endpoint' => $cycles,
                'endpoints_tested' => count($endpoints),
                'runs' => $runs,
            ];
        } finally {
            $server->stop();
        }
    }

    /** @return array<string, mixed> */
    private function runSecurityOverheadBenchmark(int $iterations): array
    {
        $port = $this->allocateFreePort();
        $server = new Process([PHP_BINARY, '-S', "127.0.0.1:{$port}", base_path('tests/Fixtures/router.php')], base_path());
        $server->start();

        try {
            $this->waitForPort($port);
            $url = "http://127.0.0.1:{$port}/normal";

            // Baseline: plain loopback HTTP cURL without policy/DOM/analyzer pipeline
            $baselineTotalNs = 0;
            for ($i = 0; $i < $iterations; $i++) {
                $t0 = hrtime(true);
                $ch = curl_init($url);
                if ($ch !== false) {
                    curl_setopt_array($ch, [
                        CURLOPT_RETURNTRANSFER => true,
                        CURLOPT_FOLLOWLOCATION => false,
                        CURLOPT_PROXY => '',
                        CURLOPT_NOPROXY => '*',
                        CURLOPT_FRESH_CONNECT => true,
                        CURLOPT_FORBID_REUSE => true,
                    ]);
                    curl_exec($ch);
                }
                $baselineTotalNs += (hrtime(true) - $t0);
            }

            // Guarded pipeline: DNS policy check + IP policy check + bounded streaming transport + HTML extractor + v2.0 analyzer
            $dnsResolver = new DnsAnswerResolver(static fn (): array => [['type' => 'A', 'ip' => '93.184.216.34']]);
            $ipPolicy = new PublicIpPolicy;
            $extractor = new HtmlDocumentExtractor;
            $analyzer = new DeterministicResponseAnalyzer;
            $guardedTotalNs = 0;
            for ($i = 0; $i < $iterations; $i++) {
                $t0 = hrtime(true);
                $ips = $dnsResolver->resolve('benchmark.example.go.id');
                $ipPolicy->validateAll($ips);
                $endpoint = HttpsEndpoint::publicHost('benchmark.example.go.id', $ips[0]);
                (new PinnedHttpsTransport)->options($endpoint, 'regular_user');

                $body = '';
                $ch = curl_init($url);
                if ($ch !== false) {
                    curl_setopt_array($ch, [
                        CURLOPT_PROXY => '',
                        CURLOPT_NOPROXY => '*',
                        CURLOPT_FOLLOWLOCATION => false,
                        CURLOPT_FRESH_CONNECT => true,
                        CURLOPT_FORBID_REUSE => true,
                        CURLOPT_WRITEFUNCTION => static function ($h, string $chunk) use (&$body): int {
                            $body .= $chunk;

                            return strlen($chunk);
                        },
                    ]);
                    curl_exec($ch);
                }
                $extracted = $extractor->extract($body, 'text/html; charset=utf-8');
                $analyzer->analyze(['response_status' => 200, 'zones' => $extracted['zones']]);
                $guardedTotalNs += (hrtime(true) - $t0);
            }

            $baselineAvgMs = ($baselineTotalNs / 1_000_000) / $iterations;
            $guardedAvgMs = ($guardedTotalNs / 1_000_000) / $iterations;
            $overheadMs = $guardedAvgMs - $baselineAvgMs;

            return [
                'iterations' => $iterations,
                'environment' => 'local_loopback_http_plus_policy_and_analyzer_pipeline',
                'baseline_plain_curl_avg_ms' => round($baselineAvgMs, 4),
                'guarded_pipeline_avg_ms' => round($guardedAvgMs, 4),
                'security_and_analysis_overhead_ms' => round($overheadMs, 4),
            ];
        } finally {
            $server->stop();
        }
    }

    /** @param list<list<string>> $rows */
    private function writeCsv(string $path, array $rows): void
    {
        $handle = fopen($path, 'wb');
        if ($handle === false) {
            return;
        }
        foreach ($rows as $row) {
            fputcsv($handle, $row);
        }
        fclose($handle);
    }

    private function allocateFreePort(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
        if ($socket === false) {
            throw new \RuntimeException("Unable to allocate free loopback port: {$errstr}");
        }
        $name = (string) stream_socket_get_name($socket, false);
        fclose($socket);

        return (int) substr($name, strrpos($name, ':') + 1);
    }

    private function waitForPort(int $port): void
    {
        $deadline = microtime(true) + 5.0;
        while (microtime(true) < $deadline) {
            try {
                $conn = @fsockopen('127.0.0.1', $port, $e1, $e2, 0.2);
                if ($conn !== false) {
                    fclose($conn);

                    return;
                }
            } catch (Throwable) {
                // Retry until deadline.
            }
            usleep(50_000);
        }

        throw new \RuntimeException("Loopback server on port {$port} did not become ready.");
    }
}
