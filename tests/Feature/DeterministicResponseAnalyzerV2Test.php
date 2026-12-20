<?php

declare(strict_types=1);

use App\Models\Finding;
use App\Models\Scan;
use App\Models\Target;
use App\Network\ObservationWriter;
use App\Scanning\DeterministicResponseAnalyzer;
use App\Scanning\FindingSynchronizer;
use App\Scanning\HtmlDocumentExtractor;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('detects direct Indonesian gambling promotion terms', function () {
    $html = '<!doctype html><html lang="id"><head><title>Situs Slot Online</title></head><body><p>Daftar sekarang dan deposit murah untuk main slot gacor maxwin bonus new member pasti bayar!</p></body></html>';

    $result = (new DeterministicResponseAnalyzer)->analyze([
        'response_status' => 200,
        'raw_html' => $html,
    ]);

    expect($result['status'])->toBe('suspicious_content')
        ->and($result['category'])->toBe('promotional_gambling')
        ->and($result['rule_version'])->toBe('content-rules-2.0.0')
        ->and($result['score'])->toBeGreaterThanOrEqual(DeterministicResponseAnalyzer::THRESHOLD_SUSPICIOUS)
        ->and($result['signals'])->toContain('promotional_gambling_language');
});

test('detects disguised and obfuscated Indonesian gambling terms', function () {
    $html = '<!doctype html><html lang="id"><head><title>Portal</title></head><body><p>Link alternatif s.l.o.t g4c0r m4xw1n pragmatic play depo dana tanpa potongan wd cepat.</p></body></html>';

    $result = (new DeterministicResponseAnalyzer)->analyze([
        'response_status' => 200,
        'raw_html' => $html,
    ]);

    expect($result['status'])->toBe('suspicious_content')
        ->and($result['category'])->toBe('promotional_gambling')
        ->and($result['signals'])->toContain('obfuscated_gambling_terms');
});

test('detects SEO gambling spam injected in footer zone', function () {
    $html = '<!doctype html><html lang="id"><head><title>Dinas Kesehatan Kabupaten</title></head><body><main><h1>Informasi Layanan Kesehatan Masyarakat</h1><p>Jadwal posyandu dan imunisasi bulan ini tersedia di seluruh puskesmas.</p></main><footer><a href="/x">Link Alternatif Togel Online HK Pools Sbobet Mix Parlay Bonus Deposit</a></footer></body></html>';

    $result = (new DeterministicResponseAnalyzer)->analyze([
        'response_status' => 200,
        'raw_html' => $html,
    ]);

    expect($result['status'])->toBe('suspicious_content')
        ->and($result['signals'])->toContain('footer_or_anchor_seo_spam')
        ->and(array_keys($result['zone_matches']))->toContain('footer');
});

test('detects gambling content even when navigation contains Berita menu (fixes v1.0.0 global educational bypass)', function () {
    $html = '<!doctype html><html lang="id"><head><title>Portal Resmi Daerah</title></head><body>'
        .'<nav><a href="/">Beranda</a> | <a href="/berita">Berita</a> | <a href="/edukasi">Edukasi</a> | <a href="/kontak">Kontak</a></nav>'
        .'<main><h1>Pengumuman Layanan</h1><p>Daftar slot88 gacor maxwin scatter pragmatic mahjong ways minimal deposit qris bonus new member withdraw cepat.</p></main>'
        .'</body></html>';

    $result = (new DeterministicResponseAnalyzer)->analyze([
        'response_status' => 200,
        'raw_html' => $html,
    ]);

    expect($result['status'])->toBe('suspicious_content')
        ->and($result['category'])->toBe('promotional_gambling');
});

test('guards against false positive on law enforcement news article about online gambling crackdown', function () {
    $html = '<!doctype html><html lang="id"><head><title>Berita Diskominfo: Satgas Pemberantasan Judi Online</title></head><body>'
        .'<main><h1>Polri dan Komdigi Menindak Tegas Situs Judi Online dan Slot</h1>'
        .'<p>Berita resmi: Satgas pemberantasan judi online bersama Bareskrim Polri telah melakukan pemblokiran dan pemutusan akses terhadap ribuan situs slot, togel, dan penipuan deposit. Pelaku dijerat Pasal UU ITE dengan sanksi pidana berat.</p></main>'
        .'</body></html>';

    $result = (new DeterministicResponseAnalyzer)->analyze([
        'response_status' => 200,
        'raw_html' => $html,
    ]);

    expect($result['status'])->toBe('no_signal')
        ->and($result['category'])->toBe('educational_or_news')
        ->and($result['signals'])->toBe([]);
});

test('guards against false positive on public anti-gambling educational content', function () {
    $html = '<!doctype html><html lang="id"><head><title>Edukasi Bahaya Judi Online</title></head><body>'
        .'<main><p>Sosialisasi dan penyuluhan bahaya kecanduan judi online (judol) serta dampak negatif permainan slot dan taruhan bagi ekonomi keluarga. Masyarakat diimbau waspada dan segera laporkan tautan mencurigakan melalui kanal aduan resmi.</p></main>'
        .'</body></html>';

    $result = (new DeterministicResponseAnalyzer)->analyze([
        'response_status' => 200,
        'raw_html' => $html,
    ]);

    expect($result['status'])->toBe('no_signal')
        ->and($result['category'])->toBe('educational_or_news')
        ->and($result['signals'])->toBe([]);
});

test('classifies normal public service page with ambiguous single words as benign no_signal', function () {
    $html = '<!doctype html><html lang="id"><head><title>Portal Layanan Publik Kabupaten Gresik</title></head><body>'
        .'<main><h1>Pendaftaran Antrean Pelayanan</h1>'
        .'<p>Silakan pilih slot waktu kunjungan layanan administrasi kependudukan. Daftar hadir peserta sosialisasi bonus demografi tersedia pada loket utama. Laporan deposit air tanah dikelola oleh dinas terkait.</p></main>'
        .'</body></html>';

    $result = (new DeterministicResponseAnalyzer)->analyze([
        'response_status' => 200,
        'raw_html' => $html,
    ]);

    expect($result['status'])->toBe('no_signal')
        ->and($result['category'])->toBe('benign_public_service')
        ->and($result['reason'])->toContain('bukan klaim aman');
});

test('returns inconclusive with explicit reason on empty body and HTTP errors', function () {
    $empty = (new DeterministicResponseAnalyzer)->analyze([
        'response_status' => 200,
        'raw_html' => '',
    ]);
    $http502 = (new DeterministicResponseAnalyzer)->analyze([
        'response_status' => 502,
        'raw_html' => '<html><body>Bad Gateway</body></html>',
    ]);

    expect($empty['status'])->toBe('inconclusive')
        ->and($empty['category'])->toBe('insufficient_signal')
        ->and($empty['reason'])->toContain('empty_body')
        ->and($http502['status'])->toBe('inconclusive')
        ->and($http502['category'])->toBe('insufficient_signal');
});

test('classifies JS-heavy SPA shell without visible content as inconclusive with spa_or_js_shell reason', function () {
    $spa = '<!doctype html><html><head><title>App</title><script src="/bundle.js"></script></head><body><div id="app"></div><script>window.__BOOT__={data:"'.str_repeat('x', 200).'"};</script></body></html>';

    $extracted = (new HtmlDocumentExtractor)->extract($spa, 'text/html; charset=utf-8');
    $result = (new DeterministicResponseAnalyzer)->analyze([
        'response_status' => 200,
        'raw_html' => $spa,
    ]);

    expect($extracted['parse_skip_reason'])->toBe('spa_or_js_shell')
        ->and($result['status'])->toBe('inconclusive')
        ->and($result['reason'])->toContain('spa_or_js_shell');
});

test('detects positive gambling content placed far beyond the 1,000 character display snippet', function () {
    $padding = str_repeat('Informasi layanan administrasi publik daerah secara berkala untuk masyarakat. ', 35); // > 2,600 chars
    $html = '<!doctype html><html lang="id"><head><title>Portal Informasi</title></head><body>'
        .'<main><p>'.$padding.'</p>'
        .'<section><p>Promo situs slot gacor maxwin rtp live pragmatic play deposit dana tanpa potongan wd cepat.</p></section>'
        .'</main></body></html>';

    $target = Target::factory()->create(['is_active' => true]);
    $scan = Scan::factory()->create([
        'target_id' => $target->id,
        'target_path' => '/',
        'status' => 'running',
        'configuration' => ['mode' => 'fixture', 'target_path' => '/'],
    ]);

    $obs = app(ObservationWriter::class)->write($scan, 'regular_user', 'https://example.test/', [
        'status' => 200,
        'body' => $html,
        'truncated' => false,
        'error' => null,
        'user_agent' => 'test-ua',
        'location' => null,
        'content_type' => 'text/html; charset=utf-8',
        'raw_content_type' => 'text/html; charset=utf-8',
    ], now()->utc(), hrtime(true));

    app(FindingSynchronizer::class)->analyze($scan);
    $obs->refresh();

    expect(mb_strlen((string) $obs->selected_text_snippet, 'UTF-8'))->toBeLessThanOrEqual(1000)
        ->and($obs->analyzed_char_count)->toBeGreaterThan(2000)
        ->and($obs->analysis_status)->toBe('suspicious_content')
        ->and(Finding::query()->count())->toBe(1);
});

test('analyzes HTML payload approaching the synchronized 2 MiB maximum limit without dropping body at 256 KiB', function () {
    $chunk = '<p>'.str_repeat('Pengumuman layanan publik kabupaten secara transparan dan akuntabel. ', 20).'</p>';
    $bodyHtml = '<!doctype html><html lang="id"><head><title>Portal Besar</title></head><body>'
        .str_repeat($chunk, 300) // ~410 KiB (> old 256 KiB ObservationWriter cutoff, < 2 MiB synchronized cap)
        .'<footer><p>Link alternatif situs slot gacor maxwin bonus new member depo qris.</p></footer>'
        .'</body></html>';

    expect(strlen($bodyHtml))->toBeGreaterThan(300000)
        ->and(strlen($bodyHtml))->toBeLessThan(2097152);

    $extracted = (new HtmlDocumentExtractor)->extract($bodyHtml, 'text/html; charset=utf-8');
    $result = (new DeterministicResponseAnalyzer)->analyze([
        'response_status' => 200,
        'raw_html' => $bodyHtml,
    ]);

    expect($extracted['parsed'])->toBeTrue()
        ->and($extracted['parse_skip_reason'])->toBeNull()
        ->and($result['status'])->toBe('suspicious_content');
});

test('path-aware fingerprint separates identical gambling content across two distinct paths on the same target', function () {
    $target = Target::factory()->create(['is_active' => true]);
    $spamHtml = '<!doctype html><html lang="id"><head><title>Promo</title></head><body><p>Daftar sekarang situs slot gacor maxwin bonus kemenangan deposit cepat.</p></body></html>';

    $scanA = Scan::factory()->create([
        'target_id' => $target->id,
        'target_path' => '/beranda',
        'status' => 'completed',
        'configuration' => ['mode' => 'fixture', 'target_path' => '/beranda'],
    ]);
    $scanB = Scan::factory()->create([
        'target_id' => $target->id,
        'target_path' => '/layanan',
        'status' => 'completed',
        'configuration' => ['mode' => 'fixture', 'target_path' => '/layanan'],
    ]);

    $response = [
        'status' => 200,
        'body' => $spamHtml,
        'truncated' => false,
        'error' => null,
        'user_agent' => 'test-ua',
        'location' => null,
        'content_type' => 'text/html; charset=utf-8',
        'raw_content_type' => 'text/html; charset=utf-8',
    ];

    app(ObservationWriter::class)->write($scanA, 'regular_user', 'https://example.test/beranda', $response, now()->utc(), hrtime(true));
    app(FindingSynchronizer::class)->analyze($scanA);

    app(ObservationWriter::class)->write($scanB, 'regular_user', 'https://example.test/layanan', $response, now()->utc(), hrtime(true));
    app(FindingSynchronizer::class)->analyze($scanB);

    expect(Finding::query()->where('target_id', $target->id)->count())->toBe(2)
        ->and(Finding::query()->distinct('fingerprint')->count('fingerprint'))->toBe(2);
});
