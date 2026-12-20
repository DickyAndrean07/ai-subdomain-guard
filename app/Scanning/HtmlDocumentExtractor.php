<?php

declare(strict_types=1);

namespace App\Scanning;

use DOMDocument;
use DOMNode;

/**
 * Extracts sanitized plain-text zones from full HTML responses (up to max_body_bytes)
 * while enforcing LIBXML_NONET, rejecting <!ENTITY (XXE), stripping script/style tags,
 * and recording an explicit parse_skip_reason whenever HTML cannot be analyzed.
 */
final class HtmlDocumentExtractor
{
    public const MAX_BODY_BYTES_DEFAULT = 2097152;

    public const MAX_ANALYSIS_CHARS_DEFAULT = 200000;

    public const MAX_SNIPPET_CHARS_DEFAULT = 1000;

    public const MAX_TITLE_CHARS_DEFAULT = 200;

    /**
     * @return array{
     *     parsed: bool,
     *     parse_skip_reason: string|null,
     *     html_title: string|null,
     *     selected_text_snippet: string|null,
     *     analyzed_char_count: int,
     *     raw_body_bytes: int,
     *     body_sha256: string|null,
     *     is_spa_shell: bool,
     *     zones: array{
     *         title: string,
     *         meta: string,
     *         headings: string,
     *         nav: string,
     *         body: string,
     *         footer: string,
     *         anchors: string
     *     }
     * }
     */
    public function extract(
        string $body,
        ?string $rawContentType,
        ?string $transportError = null,
        bool $isTruncated = false,
        int $maxBodyBytes = self::MAX_BODY_BYTES_DEFAULT,
        int $maxAnalysisChars = self::MAX_ANALYSIS_CHARS_DEFAULT,
        int $maxSnippetChars = self::MAX_SNIPPET_CHARS_DEFAULT,
        int $maxTitleChars = self::MAX_TITLE_CHARS_DEFAULT,
    ): array {
        $rawBytes = strlen($body);
        $sha256 = $rawBytes > 0 ? hash('sha256', $body) : null;
        $emptyZones = [
            'title' => '',
            'meta' => '',
            'headings' => '',
            'nav' => '',
            'body' => '',
            'footer' => '',
            'anchors' => '',
        ];

        $skip = function (string $reason, bool $isSpaShell = false) use ($rawBytes, $sha256, $emptyZones): array {
            return [
                'parsed' => false,
                'parse_skip_reason' => $reason,
                'html_title' => null,
                'selected_text_snippet' => null,
                'analyzed_char_count' => 0,
                'raw_body_bytes' => $rawBytes,
                'body_sha256' => $sha256,
                'is_spa_shell' => $isSpaShell,
                'zones' => $emptyZones,
            ];
        };

        if ($transportError !== null) {
            return $skip('transport_error');
        }

        if ($isTruncated) {
            return $skip('body_truncated');
        }

        if ($rawBytes === 0) {
            return $skip('empty_body');
        }

        if ($rawBytes > $maxBodyBytes) {
            return $skip('body_exceeds_analysis_limit');
        }

        if (! $this->isSupportedHtmlContentType($rawContentType)) {
            return $skip('unsupported_content_type');
        }

        if (! mb_check_encoding($body, 'UTF-8')) {
            return $skip('invalid_utf8');
        }

        // Reject XML entity declarations and external/internal DTD subsets (XXE defense).
        if (preg_match('/<!\s*(?:ENTITY|DOCTYPE\b[^>]*(?:\[|\bSYSTEM\b|\bPUBLIC\b))/i', $body) === 1) {
            return $skip('unsafe_doctype_or_entity');
        }

        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);

        try {
            $loaded = $document->loadHTML('<?xml encoding="UTF-8">'.$body, LIBXML_NONET | LIBXML_COMPACT);
            if (! $loaded) {
                return $skip('dom_parse_failed');
            }

            $scriptCount = $document->getElementsByTagName('script')->length;
            $scriptChars = 0;
            foreach ($document->getElementsByTagName('script') as $scriptNode) {
                $scriptChars += strlen($scriptNode->textContent);
            }

            $titleText = $this->normalizeText($document->getElementsByTagName('title')->item(0)->textContent ?? '', $maxTitleChars);

            // Extract meta description & keywords before stripping tags.
            $metaParts = [];
            foreach ($document->getElementsByTagName('meta') as $meta) {
                $name = strtolower(trim($meta->getAttribute('name')));
                $property = strtolower(trim($meta->getAttribute('property')));
                if (in_array($name, ['description', 'keywords'], true)
                    || in_array($property, ['og:title', 'og:description'], true)) {
                    $content = trim($meta->getAttribute('content'));
                    if ($content !== '') {
                        $metaParts[] = $content;
                    }
                }
            }
            $metaText = $this->normalizeText(implode(' | ', $metaParts), 2000);

            // Strip executable / non-visible presentation nodes.
            foreach (['script', 'style', 'noscript', 'svg', 'template'] as $tag) {
                while (($node = $document->getElementsByTagName($tag)->item(0)) !== null) {
                    $node->parentNode?->removeChild($node);
                }
            }

            // Extract anchor texts (important for footer/hidden link spam).
            $anchorParts = [];
            foreach ($document->getElementsByTagName('a') as $anchor) {
                $aText = trim($anchor->textContent);
                if ($aText !== '') {
                    $anchorParts[] = $aText;
                }
            }
            $anchorsText = $this->normalizeText(implode(' | ', $anchorParts), 12000);

            // Extract headings h1..h3.
            $headingParts = [];
            foreach (['h1', 'h2', 'h3'] as $hTag) {
                foreach ($document->getElementsByTagName($hTag) as $hNode) {
                    $hText = trim($hNode->textContent);
                    if ($hText !== '') {
                        $headingParts[] = $hText;
                    }
                }
            }
            $headingsText = $this->normalizeText(implode(' | ', $headingParts), 8000);

            // Extract nav text & footer text separately so navbar items like "Berita"
            // do not pollute main body / footer promotional context.
            $navParts = $this->extractAndRemoveByTagOrClass($document, ['nav'], ['navbar', 'nav-menu', 'breadcrumb']);
            $footerParts = $this->extractAndRemoveByTagOrClass($document, ['footer'], ['footer', 'site-footer']);

            $navText = $this->normalizeText(implode(' | ', $navParts), 8000);
            $footerText = $this->normalizeText(implode(' | ', $footerParts), 25000);

            $bodyNode = $document->getElementsByTagName('body')->item(0);
            $remainingBodyText = $this->normalizeText($bodyNode instanceof DOMNode ? $bodyNode->textContent : '', $maxAnalysisChars);

            // Reconstruct display snippet (<= maxSnippetChars) prioritizing main body, then footer, then nav.
            $displayPool = trim(implode(' ', array_filter([$remainingBodyText, $footerText, $navText], static fn (string $s): bool => $s !== '')));
            $snippet = $displayPool === '' ? null : mb_substr($displayPool, 0, $maxSnippetChars, 'UTF-8');

            $analyzedCharCount = mb_strlen($titleText, 'UTF-8')
                + mb_strlen($metaText, 'UTF-8')
                + mb_strlen($headingsText, 'UTF-8')
                + mb_strlen($remainingBodyText, 'UTF-8')
                + mb_strlen($footerText, 'UTF-8')
                + mb_strlen($anchorsText, 'UTF-8');

            // Detect JS-heavy SPA shell: very little visible text despite script bundles or empty app root.
            $isSpaShell = $analyzedCharCount < 40 && ($scriptCount >= 1 || $scriptChars >= 120 || preg_match('/id=["\'](?:app|root|__next)["\']/i', $body) === 1);
            if ($displayPool === '' && $titleText === '' && $metaText === '') {
                return $skip($isSpaShell ? 'spa_or_js_shell' : 'no_visible_text', $isSpaShell);
            }

            if ($isSpaShell && $remainingBodyText === '' && $footerText === '' && $anchorsText === '') {
                return [
                    'parsed' => false,
                    'parse_skip_reason' => 'spa_or_js_shell',
                    'html_title' => $titleText !== '' ? $titleText : null,
                    'selected_text_snippet' => $snippet,
                    'analyzed_char_count' => $analyzedCharCount,
                    'raw_body_bytes' => $rawBytes,
                    'body_sha256' => $sha256,
                    'is_spa_shell' => true,
                    'zones' => [
                        'title' => $titleText,
                        'meta' => $metaText,
                        'headings' => $headingsText,
                        'nav' => $navText,
                        'body' => $remainingBodyText,
                        'footer' => $footerText,
                        'anchors' => $anchorsText,
                    ],
                ];
            }

            return [
                'parsed' => true,
                'parse_skip_reason' => null,
                'html_title' => $titleText !== '' ? $titleText : null,
                'selected_text_snippet' => $snippet,
                'analyzed_char_count' => $analyzedCharCount,
                'raw_body_bytes' => $rawBytes,
                'body_sha256' => $sha256,
                'is_spa_shell' => false,
                'zones' => [
                    'title' => $titleText,
                    'meta' => $metaText,
                    'headings' => $headingsText,
                    'nav' => $navText,
                    'body' => $remainingBodyText,
                    'footer' => $footerText,
                    'anchors' => $anchorsText,
                ],
            ];
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    public function isSupportedHtmlContentType(?string $contentType): bool
    {
        if ($contentType === null || trim($contentType) === '') {
            return false;
        }

        // Accept text/html with UTF-8 or unspecified charset (encoding verified separately via mb_check_encoding).
        return preg_match('/\A[ \t]*text\/html(?:[ \t]*;[ \t]*charset[ \t]*=[ \t]*(?:utf-8|"utf-8"))?[ \t]*\z/iD', trim($contentType)) === 1;
    }

    /**
     * @param  list<string>  $tagNames
     * @param  list<string>  $classKeywords
     * @return list<string>
     */
    private function extractAndRemoveByTagOrClass(DOMDocument $document, array $tagNames, array $classKeywords): array
    {
        $collected = [];
        $nodesToRemove = [];

        foreach ($tagNames as $tag) {
            foreach ($document->getElementsByTagName($tag) as $node) {
                $nodesToRemove[] = $node;
            }
        }

        foreach ($document->getElementsByTagName('*') as $element) {
            $tagName = strtolower($element->tagName);
            if (in_array($tagName, ['html', 'body', 'main', 'article'], true)) {
                continue;
            }
            $classAttr = strtolower(' '.$element->getAttribute('class').' '.$element->getAttribute('id').' ');
            foreach ($classKeywords as $kw) {
                if (preg_match('/(?:^|[\s_-])'.preg_quote($kw, '/').'(?:$|[\s_-])/', $classAttr) === 1) {
                    $nodesToRemove[] = $element;
                    break;
                }
            }
        }

        foreach ($nodesToRemove as $node) {
            if ($node->parentNode === null) {
                continue;
            }
            $text = trim($node->textContent);
            if ($text !== '') {
                $collected[] = $text;
            }
            $node->parentNode->removeChild($node);
        }

        return $collected;
    }

    private function normalizeText(string $text, int $limit): string
    {
        $clean = preg_replace('/[\p{C}\s]+/u', ' ', $text) ?? '';
        $clean = trim($clean);

        return $clean === '' ? '' : mb_substr($clean, 0, $limit, 'UTF-8');
    }
}
