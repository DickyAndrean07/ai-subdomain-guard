<?php

declare(strict_types=1);

namespace App\Network;

use App\Models\Scan;
use LogicException;

/** Internal fixture-only evidence collection; triggering and locking belong to T07. */
final class FixtureObservationRecorder
{
    public function __construct(private FixtureFetcher $transport) {}

    public function record(Scan $scan): void
    {
        if (($scan->configuration['mode'] ?? null) !== 'fixture') {
            throw new LogicException('Scan must be explicitly marked as fixture.');
        }
        if ($scan->observations()->exists()) {
            throw new LogicException('Scan already has observations.');
        }

        $url = $this->transport->url();
        foreach (['regular_user', 'bot_simulated'] as $identity) {
            $time = now()->utc();
            $start = hrtime(true);
            $response = $this->transport->fetch('fixture', $url, $identity);
            $scan->observations()->create([
                'identity' => $identity,
                'requested_url' => $url,
                'request_time' => $time,
                'duration_ms' => (int) ((hrtime(true) - $start) / 1_000_000),
                'response_status' => $response['status'],
                'user_agent' => $response['user_agent'],
                'redirect_location' => $response['location'],
                'error_type' => $response['error'],
                'is_truncated' => $response['truncated'],
            ]);
        }
    }
}
