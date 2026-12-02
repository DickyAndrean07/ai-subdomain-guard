<?php

declare(strict_types=1);

namespace App\Network;

use App\Models\Scan;
use Carbon\CarbonInterface;
use DOMDocument;

final class ObservationWriter
{
    /**
     * @param  array{status:int|null,body:string,truncated:bool,error:string|null,user_agent:string|null,location:string|null,content_type:string|null}  $response
     */
    public function write(Scan $scan, string $identity, string $url, array $response, CarbonInterface $time, int $start): void
    {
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
                    $title = $normalize($document->getElementsByTagName('title')->item(0)->textContent ?? '', 200);
                    foreach (['script', 'style'] as $tag) {
                        while (($node = $document->getElementsByTagName($tag)->item(0)) !== null) {
                            $node->parentNode?->removeChild($node);
                        }
                    }
                    $snippet = $normalize($document->getElementsByTagName('body')->item(0)->textContent ?? '', 1000);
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
    }
}
