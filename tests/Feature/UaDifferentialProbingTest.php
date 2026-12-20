<?php

declare(strict_types=1);

use App\Scanning\UaDifferentialProber;
use Symfony\Component\Process\Process;

function startLocalFixtureServer(): array
{
    $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
    if ($socket === false) {
        throw new RuntimeException("Could not allocate loopback port: $errstr");
    }
    $addr = (string) stream_socket_get_name($socket, false);
    fclose($socket);
    $port = (int) substr($addr, strrpos($addr, ':') + 1);

    $process = new Process([PHP_BINARY, '-S', "127.0.0.1:{$port}", base_path('tests/Fixtures/router.php')], base_path());
    $process->start();

    $deadline = microtime(true) + 5.0;
    while (microtime(true) < $deadline) {
        $conn = @fsockopen('127.0.0.1', $port, $e1, $e2, 0.2);
        if ($conn !== false) {
            fclose($conn);

            return [$process, $port];
        }
        usleep(50_000);
    }

    $process->stop();
    throw new RuntimeException('Fixture loopback server did not start in time.');
}

test('UA Differential Probing executes 5 A-B-A-C cycles and distinguishes true empty body from non-HTML parse-skipped body and cloaking asymmetry', function () {
    [$server, $port] = startLocalFixtureServer();

    try {
        $prober = new UaDifferentialProber;

        // 1. Consistent benign page across all 3 UAs (5 cycles = 20 probes)
        $normal = $prober->probeLoopbackFixture('127.0.0.1', $port, '/normal', cycles: 5, intervalMs: 0);
        expect($normal['summary']['total_probes'])->toBe(20)
            ->and($normal['summary']['control_stable_cycles'])->toBe(5)
            ->and($normal['summary']['bot_differs_from_control_cycles'])->toBe(0)
            ->and($normal['summary']['non_verdict_classification'])->toBe('consistent_across_all_user_agents');

        // 2. Truly 0-byte empty body on bot_simulated vs normal HTML on control
        $emptyBot = $prober->probeLoopbackFixture('127.0.0.1', $port, '/ua-empty-bot', cycles: 5, intervalMs: 0);
        expect($emptyBot['summary']['control_stable_cycles'])->toBe(5)
            ->and($emptyBot['summary']['bot_truly_empty_body_cycles'])->toBe(5)
            ->and($emptyBot['summary']['bot_non_empty_parse_skipped_cycles'])->toBe(0)
            ->and($emptyBot['summary']['non_verdict_classification'])->toBe('consistent_empty_body_on_bot_ua_non_verdict');

        // 3. Non-empty JSON WAF block on bot_simulated (raw_body_bytes > 0, parse_skip_reason = unsupported_content_type)
        $nonHtmlBot = $prober->probeLoopbackFixture('127.0.0.1', $port, '/ua-non-html-bot', cycles: 5, intervalMs: 0);
        expect($nonHtmlBot['summary']['control_stable_cycles'])->toBe(5)
            ->and($nonHtmlBot['summary']['bot_truly_empty_body_cycles'])->toBe(0)
            ->and($nonHtmlBot['summary']['bot_non_empty_parse_skipped_cycles'])->toBe(5)
            ->and($nonHtmlBot['summary']['non_verdict_classification'])->toBe('consistent_non_html_or_unparsed_on_bot_ua_non_verdict');

        // 4. Bot-only promotional gambling cloaking fixture
        $cloaking = $prober->probeLoopbackFixture('127.0.0.1', $port, '/ua-cloaking-bot', cycles: 5, intervalMs: 0);
        expect($cloaking['summary']['control_stable_cycles'])->toBe(5)
            ->and($cloaking['summary']['suspicious_asymmetry_cycles'])->toBe(5)
            ->and($cloaking['summary']['non_verdict_classification'])->toBe('consistent_suspicious_asymmetry_review_hint');

        // 5. Redirect 302 is recorded and never followed automatically
        $redirect = $prober->probeLoopbackFixture('127.0.0.1', $port, '/redirect', cycles: 5, intervalMs: 0);
        expect($redirect['summary']['redirect_observed_cycles'])->toBe(5)
            ->and($redirect['summary']['non_verdict_classification'])->toBe('redirect_observed_not_followed')
            ->and($redirect['probes'][0]['http_status'])->toBe(302)
            ->and($redirect['probes'][0]['redirect_location'])->toBe('/normal');
    } finally {
        $server->stop();
    }
});
