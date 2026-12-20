<?php

declare(strict_types=1);

namespace App\Scanning;

/**
 * Deterministic, context-aware, zone- and clause-level content analyzer (content-rules-2.0.0).
 *
 * Key upgrades over content-rules-1.0.0:
 * - Analyzes full cleaned HTML DOM zones (title, meta, headings, body, footer, anchors)
 *   rather than only the first 1,000 snippet characters.
 * - Eliminates the global `!$educational` kill-switch so navigation links such as "Berita"
 *   cannot suppress gambling promotional signals elsewhere on the page.
 * - Evaluates signals at the clause/sentence level with explicit scoring, de-obfuscation,
 *   and expanded Indonesian online gambling vocabulary.
 * - Separates output categories: promotional_gambling, educational_or_news,
 *   benign_public_service, and insufficient_signal.
 */
final class DeterministicResponseAnalyzer
{
    public const VERSION = 'content-rules-2.0.0';

    public const THRESHOLD_SUSPICIOUS = 6;

    private const PATTERN_GAMBLING_CORE = '/\b(?:judi(?:\s+online|\s+daring|\s+bola)?|judol|taruhan(?:\s+online|\s+bola)?|slot(?:88|777|\s+online)?|togel(?:\s+online)?|toto(?:\s+macau|\s+slot|\s+gelap)?|kasino|casino|live\s+casino|sbobet|parlay|mix\s+parlay|poker\s+online|bandar\s+(?:togel|slot|bola|judi)|agen\s+(?:slot|togel|judi|bola)|baccarat|roulette|sabung\s+ayam|dominoqq|qiuqiu)\b/u';

    private const PATTERN_GAMBLING_SLANG = '/\b(?:gacor|maxwin|rtp(?:\s+live|\s+slot|\s+tinggi)?|scatter(?:\s+hitam)?|pragmatic(?:\s+play)?|pg\s+soft|mahjong\s+ways|gates\s+of\s+olympus|starlight\s+princess|spaceman|jp\s+paus|pola\s+gacor|bocoran\s+(?:slot|rtp|togel)|situs\s+(?:gacor|slot|togel|judi)|slot\s+gacor|hk\s+pools|sgp\s+pools|sdy\s+pools|bo\s+togel|zeus\s+slot|olympus\s+slot|rungkad)\b/u';

    private const PATTERN_PROMO_CTA = '/\b(?:promosi|bonus\s+(?:kemenangan|new\s+member|deposit|depo|harian|rollingan|cashback)|daftar\s+(?:dan\s+deposit|sekarang|akun|slot|togel|gratis)|login\s+(?:sekarang|slot|togel|resmi)|link\s+alternatif|cashback|rollingan|free\s*spin|jackpot|anti\s+rungkad|gampang\s+menang|mudah\s+menang|dijamin\s+menang|pasti\s+bayar|menang\s+(?:besar|jutaan|maksimal|terus)|klaim\s+bonus|main\s+sekarang|gabung\s+sekarang|situs\s+(?:terpercaya|resmi\s+slot|resmi\s+togel)|menang)\b/u';

    private const PATTERN_HARD_CTA = '/\b(?:daftar\s+(?:sekarang|dan\s+deposit|slot|togel)|link\s+alternatif|bonus\s+(?:new\s+member|kemenangan|deposit|depo)|klaim\s+bonus|main\s+sekarang|gabung\s+sekarang|anti\s+rungkad|gampang\s+menang|pasti\s+bayar|pulsa\s+tanpa\s+potongan|depo\s+(?:dana|qris|ovo|gopay)|minimal\s+deposit|min\s+depo|min\s+wd|wd\s+cepat|slot\s+(?:dana|qris)|promosi\s+sintetis)\b/u';

    private const PATTERN_TRANSACTION = '/\b(?:deposit|depo(?:\s+(?:dana|qris|ovo|gopay|pulsa|murah|cepat))?|withdraw|wd(?:\s+cepat)?|pulsa\s+tanpa\s+potongan|tanpa\s+potongan|slot\s+(?:dana|qris)|minimal\s+deposit|min\s+depo|min\s+wd|transaksi\s+cepat|bonus\s+depo)\b/u';

    private const PATTERN_EDUCATIONAL = '/\b(?:berita|edukasi|bahaya|dampak\s+negatif|penipuan|peringatan|imbauan|petugas\s+mengingatkan|sosialisasi|pemberantasan|pemblokiran|blokir|kominfo|komdigi|polri|bareskrim|polda|polres|ppatk|satgas|undang-undang|uu\s+ite|pasal|pidana|hukuman|sanksi|larangan|dilarang|melarang|rehabilitasi|kecanduan|kampanye\s+anti|anti[\s-]judi|waspada|laporkan|aduan|tindak\s+tegas|menindak|penggerebekan|tersangka|ditangkap|ditutup|take\s*down|pemutusan\s+akses|korban|edukatif|penyuluhan|pencegahan|kejahatan\s+siber|regulasi|peraturan|edaran)\b/u';

    private const PATTERN_OBFUSCATED_GAMBLING = '/\b(?:s[\W_]*l[\W_]*[0o][\W_]*t|j[\W_]*u[\W_]*d[\W_]*[1i]|g[\W_]*[4a][\W_]*c[\W_]*[0o][\W_]*r|m[\W_]*[4a][\W_]*x[\W_]*w[\W_]*[1i][\W_]*n|t[\W_]*[0o][\W_]*g[\W_]*[3e][\W_]*l|d[\W_]*[3e][\W_]*p[\W_]*[0o][\W_]*s[\W_]*[1i][\W_]*t)\b/u';

    /** @var array<string, int> */
    private const ZONE_WEIGHTS = [
        'title' => 2,
        'meta' => 2,
        'headings' => 2,
        'footer' => 2,
        'anchors' => 2,
        'body' => 1,
    ];

    /**
     * @param  array{
     *     response_status?:int|null,
     *     error_type?:string|null,
     *     is_truncated?:bool,
     *     parse_skip_reason?:string|null,
     *     html_title?:string|null,
     *     selected_text_snippet?:string|null,
     *     raw_html?:string|null,
     *     raw_content_type?:string|null,
     *     zones?:array{title?:string,meta?:string,headings?:string,nav?:string,body?:string,footer?:string,anchors?:string}|null
     * }  $observation
     * @return array{
     *     status:string,
     *     category:string,
     *     score:int,
     *     reason:string,
     *     signals:list<string>,
     *     zone_matches:array<string, list<string>>,
     *     rule_version:string
     * }
     */
    public function analyze(array $observation): array
    {
        $responseStatus = $observation['response_status'] ?? null;
        $errorType = $observation['error_type'] ?? null;
        $isTruncated = (bool) ($observation['is_truncated'] ?? false);
        $parseSkipReason = $observation['parse_skip_reason'] ?? null;

        if ($errorType !== null || $responseStatus !== 200 || $isTruncated) {
            return $this->result(
                status: 'inconclusive',
                category: 'insufficient_signal',
                score: 0,
                reason: 'Bukti konten tidak cukup untuk menilai respons (error, status non-200, atau truncation).',
            );
        }

        $zones = $observation['zones'] ?? null;
        if ($zones === null && isset($observation['raw_html'])) {
            $extracted = (new HtmlDocumentExtractor)->extract(
                body: $observation['raw_html'],
                rawContentType: $observation['raw_content_type'] ?? 'text/html; charset=utf-8',
                transportError: $errorType,
                isTruncated: $isTruncated,
            );
            $parseSkipReason = $extracted['parse_skip_reason'];
            $zones = $extracted['zones'];
        }

        if ($parseSkipReason !== null) {
            return $this->result(
                status: 'inconclusive',
                category: 'insufficient_signal',
                score: 0,
                reason: 'Bukti konten tidak cukup untuk menilai respons (alasan parsing: '.$parseSkipReason.').',
            );
        }

        if ($zones === null) {
            $title = trim((string) ($observation['html_title'] ?? ''));
            $snippet = trim((string) ($observation['selected_text_snippet'] ?? ''));
            if ($snippet === '' && $title === '') {
                return $this->result(
                    status: 'inconclusive',
                    category: 'insufficient_signal',
                    score: 0,
                    reason: 'Bukti konten tidak cukup untuk menilai respons (error, status, truncation, atau cuplikan tidak tersedia).',
                );
            }
            $zones = [
                'title' => $title,
                'meta' => '',
                'headings' => '',
                'nav' => '',
                'body' => $snippet,
                'footer' => '',
                'anchors' => '',
            ];
        }

        $hasAnyContent = false;
        foreach (['title', 'meta', 'headings', 'body', 'footer', 'anchors'] as $zoneKey) {
            if (trim((string) ($zones[$zoneKey] ?? '')) !== '') {
                $hasAnyContent = true;
                break;
            }
        }

        if (! $hasAnyContent) {
            return $this->result(
                status: 'inconclusive',
                category: 'insufficient_signal',
                score: 0,
                reason: 'Bukti konten tidak cukup untuk menilai respons (tidak ada teks terlihat yang dapat dianalisis).',
            );
        }

        $totalScore = 0;
        /** @var array<string, true> $signalsSet */
        $signalsSet = [];
        /** @var array<string, list<string>> $zoneMatches */
        $zoneMatches = [];
        $educationalMentions = 0;

        foreach (self::ZONE_WEIGHTS as $zoneName => $zoneBonus) {
            $rawZone = trim((string) ($zones[$zoneName] ?? ''));
            if ($rawZone === '') {
                continue;
            }

            $clauses = $this->splitClauses($rawZone);
            foreach ($clauses as $clause) {
                $normalized = $this->normalize($clause);
                if ($normalized === '') {
                    continue;
                }

                $deobfuscated = $this->deobfuscate($normalized);
                $hasObfuscated = $this->hasObfuscatedGambling($normalized, $deobfuscated);

                $coreCount = $this->countMatches(self::PATTERN_GAMBLING_CORE, $deobfuscated);
                $slangCount = $this->countMatches(self::PATTERN_GAMBLING_SLANG, $deobfuscated);
                $promoCount = $this->countMatches(self::PATTERN_PROMO_CTA, $deobfuscated);
                $hardCtaCount = $this->countMatches(self::PATTERN_HARD_CTA, $deobfuscated);
                $txCount = $this->countMatches(self::PATTERN_TRANSACTION, $deobfuscated);
                $eduCount = $this->countMatches(self::PATTERN_EDUCATIONAL, $normalized);

                $hasGambling = $coreCount > 0 || $slangCount > 0 || $hasObfuscated;
                if (! $hasGambling) {
                    continue;
                }

                // Clause-level educational/news/regulatory context guard:
                // Only suppresses THIS clause (never unrelated zones/clauses), and does not
                // suppress clauses containing explicit commercial CTA/deposit solicitation.
                if ($eduCount > 0 && $hardCtaCount === 0) {
                    $educationalMentions++;

                    continue;
                }

                // Even if an educational word like "berita" appears alongside a hard CTA,
                // strong regulatory/enforcement context (>=2 cues) without explicit deposit/link-alternatif
                // stays guarded as educational/news reporting.
                if ($eduCount >= 2 && $hardCtaCount > 0 && $promoCount <= 1 && $txCount === 0) {
                    $educationalMentions++;

                    continue;
                }

                $clauseScore = 0;
                $clauseSignals = [];

                if (($coreCount > 0 || $slangCount > 0 || $hasObfuscated) && ($promoCount > 0 || $txCount > 0)) {
                    $clauseScore += 5;
                    $clauseSignals[] = 'promotional_gambling_language';
                    if ($slangCount > 0) {
                        $clauseScore += 2;
                        $clauseSignals[] = 'gambling_slang_indicators';
                    }
                    if ($txCount > 0) {
                        $clauseScore += 2;
                        $clauseSignals[] = 'gambling_transaction_cta';
                    }
                    if ($hardCtaCount > 0) {
                        $clauseScore += 2;
                    }
                } elseif ($slangCount >= 2 || ($slangCount >= 1 && $coreCount >= 1)) {
                    // High-specificity Indonesian gambling pair (e.g. "slot gacor", "gacor maxwin scatter")
                    // without educational framing.
                    $clauseScore += 6;
                    $clauseSignals[] = 'gambling_slang_indicators';
                    $clauseSignals[] = 'promotional_gambling_language';
                } elseif ($hasObfuscated && ($coreCount > 0 || $slangCount > 0 || $promoCount > 0 || $txCount > 0)) {
                    $clauseScore += 6;
                    $clauseSignals[] = 'obfuscated_gambling_terms';
                    $clauseSignals[] = 'promotional_gambling_language';
                }

                if ($hasObfuscated && $clauseScore > 0) {
                    $clauseScore += 2;
                    $clauseSignals[] = 'obfuscated_gambling_terms';
                }

                if ($clauseScore > 0) {
                    $clauseScore += $zoneBonus;
                    if (in_array($zoneName, ['footer', 'anchors'], true)) {
                        $clauseSignals[] = 'footer_or_anchor_seo_spam';
                    } elseif (in_array($zoneName, ['title', 'meta'], true)) {
                        $clauseSignals[] = 'title_meta_gambling_spam';
                    }

                    $totalScore += $clauseScore;
                    foreach ($clauseSignals as $sig) {
                        $signalsSet[$sig] = true;
                        $zoneMatches[$zoneName] ??= [];
                        if (! in_array($sig, $zoneMatches[$zoneName], true)) {
                            $zoneMatches[$zoneName][] = $sig;
                        }
                    }
                }
            }
        }

        $signals = array_keys($signalsSet);
        sort($signals);

        if ($totalScore >= self::THRESHOLD_SUSPICIOUS && $signals !== []) {
            $zonesText = implode(', ', array_keys($zoneMatches));

            return $this->result(
                status: 'suspicious_content',
                category: 'promotional_gambling',
                score: $totalScore,
                reason: "Sinyal promosi perjudian terdeteksi pada zona [{$zonesText}] (skor={$totalScore}); hasil ini adalah indikasi untuk ditinjau, bukan vonis.",
                signals: $signals,
                zoneMatches: $zoneMatches,
            );
        }

        if ($educationalMentions > 0) {
            return $this->result(
                status: 'no_signal',
                category: 'educational_or_news',
                score: $totalScore,
                reason: 'Konten memuat konteks berita/edukasi/regulasi tentang judi atau penipuan tanpa pola promosi; tidak ditemukan indikasi judol pada halaman yang diperiksa (bukan klaim aman untuk halaman lain yang tidak di-scan).',
            );
        }

        return $this->result(
            status: 'no_signal',
            category: 'benign_public_service',
            score: 0,
            reason: 'Tidak ditemukan indikasi judol/SEO spam pada halaman yang diperiksa; hasil ini bukan klaim aman untuk halaman lain yang tidak di-scan.',
        );
    }

    /**
     * @param  list<string>  $signals
     * @param  array<string, list<string>>  $zoneMatches
     * @return array{
     *     status:string,
     *     category:string,
     *     score:int,
     *     reason:string,
     *     signals:list<string>,
     *     zone_matches:array<string, list<string>>,
     *     rule_version:string
     * }
     */
    private function result(
        string $status,
        string $category,
        int $score,
        string $reason,
        array $signals = [],
        array $zoneMatches = [],
    ): array {
        return [
            'status' => $status,
            'category' => $category,
            'score' => $score,
            'reason' => $reason,
            'signals' => $signals,
            'zone_matches' => $zoneMatches,
            'rule_version' => self::VERSION,
        ];
    }

    /** @return list<string> */
    private function splitClauses(string $text): array
    {
        $parts = preg_split('/(?:[.!?\n\r;|•]+|\s+—\s+)/u', $text) ?: [];

        return array_values(array_filter(array_map('trim', $parts), static fn (string $s): bool => $s !== ''));
    }

    private function normalize(string $content): string
    {
        // Strip zero-width invisible obfuscation characters first.
        $content = preg_replace('/[\x{200B}-\x{200D}\x{FEFF}\x{00AD}]+/u', '', $content) ?? $content;
        $content = mb_strtolower($content, 'UTF-8');
        $content = preg_replace('/[\p{C}\s]+/u', ' ', $content) ?? '';

        return trim($content);
    }

    private function deobfuscate(string $normalized): string
    {
        // Collapse punctuated single-letter obfuscations like "s.l.o.t" or "j-u-d-i" or "g.a.c.o.r".
        $collapsed = preg_replace_callback(
            '/\b(?:[a-z0-9][.\-_]){2,}[a-z0-9]\b/u',
            static fn (array $m): string => str_replace(['.', '-', '_'], '', $m[0]),
            $normalized,
        ) ?? $normalized;

        // Apply leetspeak mapping only inside alphanumeric tokens that contain letters (avoid altering pure numbers like "2026" or "1000").
        return preg_replace_callback(
            '/\b(?=[a-z0-9]*[a-z])(?=[a-z0-9]*[013457])[a-z0-9]+\b/u',
            static fn (array $m): string => strtr($m[0], ['0' => 'o', '1' => 'i', '3' => 'e', '4' => 'a', '5' => 's', '7' => 't']),
            $collapsed,
        ) ?? $collapsed;
    }

    private function hasObfuscatedGambling(string $normalized, string $deobfuscated): bool
    {
        if ($normalized === $deobfuscated) {
            return false;
        }

        if (preg_match(self::PATTERN_OBFUSCATED_GAMBLING, $normalized) === 1) {
            return true;
        }

        $beforeCore = $this->countMatches(self::PATTERN_GAMBLING_CORE, $normalized)
            + $this->countMatches(self::PATTERN_GAMBLING_SLANG, $normalized);
        $afterCore = $this->countMatches(self::PATTERN_GAMBLING_CORE, $deobfuscated)
            + $this->countMatches(self::PATTERN_GAMBLING_SLANG, $deobfuscated);

        return $afterCore > $beforeCore;
    }

    private function countMatches(string $pattern, string $text): int
    {
        $matches = [];
        $count = preg_match_all($pattern, $text, $matches);

        return is_int($count) ? $count : 0;
    }
}
