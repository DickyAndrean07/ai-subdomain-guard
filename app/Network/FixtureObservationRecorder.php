<?php

declare(strict_types=1);

namespace App\Network;

use App\Models\Scan;
use App\Scanning\Reservation\ReservationGate;
use DOMDocument;
use Illuminate\Support\Sleep;
use LogicException;
use Throwable;

/** Internal fixture-only evidence collection; triggering and locking belong to T07. */
final class FixtureObservationRecorder
{
    public function __construct(private FixtureFetcher $transport, private ?ReservationGate $gate = null) {}

    public function record(Scan $scan): void
    {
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
            $reservation = null;
            if ($gated) {
                $reservation = $gate->reserve($host, $scan->id);
                if ($reservation === null) {
                    throw new LogicException('Fixture request reservation denied.');
                }
            }
            $time = now()->utc();
            $start = hrtime(true);
            if ($reservation !== null) {
                $reservation = $gate->authorizeForRequest($reservation);
                if ($reservation === null) {
                    throw new LogicException('Fixture request authorization denied.');
                }
            }
            try {
                $response = $this->transport->fetch('fixture', $url, $identity);
            } catch (Throwable) {
                $response = [
                    'status' => null,
                    'body' => '',
                    'truncated' => false,
                    'error' => 'transport_exception',
                    'user_agent' => null,
                    'location' => null,
                    'content_type' => null,
                ];
            } finally {
                if ($reservation !== null && ! $gate->release($reservation)) {
                    throw new LogicException('Fixture request reservation release failed.');
                }
            }
            $title = null;
            $snippet = null;
            $body = $response['body'];
            if (($response['content_type'] ?? null) === 'text/html; charset=utf-8'
                && $response['error'] === null && ! $response['truncated']
                && strlen($body) <= 262144 && mb_check_encoding($body, 'UTF-8')
                && ! preg_match('/<!\s*(?:ENTITY|DOCTYPE\s+(?!html\s*>))/i', $body)) {
                $document = new DOMDocument;
                $previous = libxml_use_internal_errors(true);
                try {
                    if ($document->loadHTML('<?xml encoding="UTF-8">'.$body, LIBXML_NONET | LIBXML_COMPACT)) {
                        $normalize = static function (string $text, int $limit): ?string {
                            $text = preg_replace('/[\p{C}\s]+/u', ' ', $text);
                            $text = trim($text ?? '');

                            return $text === '' ? null : mb_substr($text, 0, $limit, 'UTF-8');
                        };
                        $title = $normalize($document->getElementsByTagName('title')->item(0)?->textContent ?? '', 200);
                        foreach (['script', 'style'] as $tag) {
                            while (($node = $document->getElementsByTagName($tag)->item(0)) !== null) {
                                $node->parentNode?->removeChild($node);
                            }
                        }
                        $snippet = $normalize($document->getElementsByTagName('body')->item(0)?->textContent ?? '', 1000);
                    }
                } finally {
                    libxml_clear_errors();
                    libxml_use_internal_errors($previous);
                }
            }
            $scan->observations()->create([
                'identity' => $identity,
                'requested_url' => $url,
                'request_time' => $time,
                'duration_ms' => (int) ((hrtime(true) - $start) / 1_000_000),
                'response_status' => $response['status'],
                'user_agent' => $response['user_agent'],
                'redirect_location' => $response['location'],
                'html_title' => $title,
                'selected_text_snippet' => $snippet,
                'error_type' => $response['error'],
                'is_truncated' => $response['truncated'],
            ]);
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
