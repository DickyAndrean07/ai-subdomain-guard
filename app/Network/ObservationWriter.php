<?php

declare(strict_types=1);

namespace App\Network;

use App\Models\Observation;
use App\Models\Scan;
use App\Scanning\ExtractedDocumentBuffer;
use App\Scanning\HtmlDocumentExtractor;
use Carbon\CarbonInterface;

final class ObservationWriter
{
    /**
     * @param  array{
     *     status:int|null,
     *     body:string,
     *     truncated:bool,
     *     error:string|null,
     *     user_agent:string|null,
     *     location:string|null,
     *     content_type:string|null,
     *     raw_content_type?:string|null,
     *     response_headers?:array<string, string>|null
     * }  $response
     */
    public function write(Scan $scan, string $identity, string $url, array $response, CarbonInterface $time, int $start): Observation
    {
        $maxBodyBytes = (int) config('scanning.max_body_bytes', HtmlDocumentExtractor::MAX_BODY_BYTES_DEFAULT);
        $maxAnalysisChars = (int) config('scanning.max_analysis_chars', HtmlDocumentExtractor::MAX_ANALYSIS_CHARS_DEFAULT);
        $maxSnippetChars = (int) config('scanning.max_snippet_chars', HtmlDocumentExtractor::MAX_SNIPPET_CHARS_DEFAULT);
        $maxTitleChars = (int) config('scanning.max_title_chars', HtmlDocumentExtractor::MAX_TITLE_CHARS_DEFAULT);

        $rawContentType = array_key_exists('raw_content_type', $response)
            ? $response['raw_content_type']
            : ($response['content_type'] ?? null);

        $extracted = (new HtmlDocumentExtractor)->extract(
            body: $response['body'],
            rawContentType: $rawContentType,
            transportError: $response['error'],
            isTruncated: $response['truncated'],
            maxBodyBytes: $maxBodyBytes,
            maxAnalysisChars: $maxAnalysisChars,
            maxSnippetChars: $maxSnippetChars,
            maxTitleChars: $maxTitleChars,
        );

        /** @var Observation $observation */
        $observation = $scan->observations()->create([
            'identity' => $identity,
            'requested_url' => $url,
            'request_time' => $time,
            'duration_ms' => (int) ((hrtime(true) - $start) / 1_000_000),
            'response_status' => $response['status'],
            'user_agent' => $response['user_agent'],
            'redirect_location' => $response['location'],
            'html_title' => $extracted['html_title'],
            'selected_text_snippet' => $extracted['selected_text_snippet'],
            'error_type' => $response['error'],
            'is_truncated' => $response['truncated'],
            'raw_body_bytes' => $extracted['raw_body_bytes'],
            'body_sha256' => $extracted['body_sha256'],
            'raw_content_type' => $rawContentType !== null ? mb_substr(trim($rawContentType), 0, 191, 'UTF-8') : null,
            'parse_skip_reason' => $extracted['parse_skip_reason'],
            'analyzed_char_count' => $extracted['analyzed_char_count'],
            'response_headers_summary' => $response['response_headers'] ?? null,
        ]);

        app(ExtractedDocumentBuffer::class)->put((int) $observation->getKey(), $extracted);

        return $observation;
    }
}
