<?php

declare(strict_types=1);

namespace App\Network;

use App\Models\Scan;
use App\Scanning\DatasetGuard;
use App\Scanning\Reservation\RequestMutex;
use App\Scanning\Reservation\ReservationGate;
use Illuminate\Support\Sleep;
use LogicException;
use Throwable;

/** Internal fixture-only evidence collection; triggering and locking belong to T07. */
final class FixtureObservationRecorder
{
    public function __construct(private FixtureFetcher $transport, private ?ReservationGate $gate = null) {}

    public function record(Scan $scan): void
    {
        app(DatasetGuard::class)->assertMode('fixture');
        $configuration = $scan->configuration;
        if (! is_array($configuration) || ($configuration['mode'] ?? null) !== 'fixture') {
            throw new LogicException('Scan must be explicitly marked as fixture.');
        }
        if ($scan->observations()->exists()) {
            throw new LogicException('Scan already has observations.');
        }

        $delay = $configuration['request_delay_seconds'] ?? null;
        if ($delay !== null && $delay !== 2) {
            throw new LogicException('Fixture request delay must be exactly two seconds.');
        }

        $url = $this->transport->url();
        $gate = $this->gate ?? app(ReservationGate::class);
        $gated = (bool) config('scanning.reservations_enabled', false);
        if (! $gated && ! app()->environment('testing')) {
            throw new LogicException('Reservation gate is unavailable.');
        }
        $host = $scan->target->host;
        foreach (['regular_user', 'bot_simulated'] as $index => $identity) {
            $time = now()->utc();
            $start = hrtime(true);
            $response = app(RequestMutex::class)->run(function () use ($gated, $gate, $host, $scan, $url, $identity): array {
                $reservation = $gated ? $gate->reserve($host, $scan->id) : null;
                if ($gated && $reservation === null) {
                    throw new LogicException('Fixture request reservation denied.');
                }
                if ($reservation !== null) {
                    $reservation = $gate->authorizeForRequest($reservation);
                    if ($reservation === null) {
                        throw new LogicException('Fixture request authorization denied.');
                    }
                }
                try {
                    if ($gated && ! $scan->target()->where('is_active', true)->exists()) {
                        throw new LogicException('Target dinonaktifkan sebelum request.');
                    }
                    try {
                        return $this->transport->fetch('fixture', $url, $identity);
                    } catch (Throwable) {
                        return [
                            'status' => null, 'body' => '', 'truncated' => false,
                            'error' => 'transport_exception', 'user_agent' => null,
                            'location' => null, 'content_type' => null,
                        ];
                    }
                } finally {
                    if ($reservation !== null && ! $gate->release($reservation)) {
                        throw new LogicException('Fixture request reservation release failed.');
                    }
                }
            });
            app(ObservationWriter::class)->write($scan, $identity, $url, $response, $time, $start);
            if ($gated && $index === 0 && ($response['error'] !== null || $response['truncated']
                || $response['location'] !== null || in_array($response['status'], [403, 429], true)
                || ($response['status'] !== null && $response['status'] >= 300 && $response['status'] < 400))) {
                break;
            }
            if ($index === 0 && $delay !== null) {
                Sleep::for($delay)->seconds();
            }
        }
    }
}
