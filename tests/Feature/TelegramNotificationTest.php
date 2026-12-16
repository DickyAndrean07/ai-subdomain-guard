<?php

declare(strict_types=1);

use App\Models\AttentionMute;
use App\Models\AvailabilityCheck;
use App\Models\CertificateCheck;
use App\Models\IncidentContact;
use App\Models\Observation;
use App\Models\Scan;
use App\Models\Target;
use App\Models\TelegramNotificationLog;
use App\Models\User;
use App\Scanning\DeterministicResponseAnalyzer;
use App\Scanning\FindingSynchronizer;
use App\Support\TelegramNotifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

test('finding synchronizer does not call telegram when globally disabled', function () {
    Http::fake();
    config()->set('telegram.enabled', false);
    config()->set('telegram.bot_token', '123456:FAKE-TOKEN-DO-NOT-SEND');

    IncidentContact::query()->create([
        'incident_type' => IncidentContact::TYPE_JUDOL,
        'division_name' => 'Tim Keamanan',
        'telegram_chat_id' => '987654321',
        'telegram_enabled' => true,
    ]);

    $target = Target::factory()->create(['host' => 'layanan.gresikkab.go.id', 'is_active' => true]);
    $scan = Scan::query()->create([
        'target_id' => $target->id,
        'target_path' => '/',
        'trigger' => 'scheduled',
        'status' => 'running',
        'started_at' => now(),
    ]);
    Observation::query()->create([
        'scan_id' => $scan->id,
        'identity' => 'regular_user',
        'requested_url' => 'https://layanan.gresikkab.go.id/',
        'response_status' => 200,
        'is_truncated' => false,
        'html_title' => 'Slot Gacor Bonus Kemenangan',
        'selected_text_snippet' => 'Promosi judi slot jackpot daftar dan deposit sekarang.',
    ]);

    app(FindingSynchronizer::class)->analyze($scan);

    Http::assertNothingSent();
    expect(TelegramNotificationLog::query()->count())->toBe(0);
});

test('finding synchronizer sends sanitized telegram alert once and suppresses duplicate within cooldown', function () {
    Http::fake([
        'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 42]], 200),
    ]);

    config()->set('telegram.enabled', true);
    config()->set('telegram.bot_token', '999999:SECRET-BOT-TOKEN-XYZ');
    config()->set('telegram.cooldown_minutes', 1440);

    IncidentContact::query()->create([
        'incident_type' => IncidentContact::TYPE_JUDOL,
        'division_name' => 'Tim Keamanan Diskominfo',
        'pic_name' => 'Mas Aris',
        'telegram_chat_id' => '-1001234567890',
        'telegram_enabled' => true,
    ]);

    $target = Target::factory()->create([
        'host' => 'layanan.gresikkab.go.id',
        'label' => 'Portal Layanan',
        'is_active' => true,
    ]);

    $scan1 = Scan::query()->create([
        'target_id' => $target->id,
        'target_path' => '/',
        'trigger' => 'scheduled',
        'status' => 'running',
        'started_at' => now()->subMinutes(5),
    ]);
    Observation::query()->create([
        'scan_id' => $scan1->id,
        'identity' => 'regular_user',
        'requested_url' => 'https://layanan.gresikkab.go.id/',
        'response_status' => 200,
        'is_truncated' => false,
        'html_title' => '<script>alert(1)</script> Slot Bonus Kemenangan',
        'selected_text_snippet' => 'Promosi judi slot menang jackpot daftar dan deposit sekarang.',
    ]);

    app(FindingSynchronizer::class)->analyze($scan1);
    $scan1->update(['status' => 'completed', 'finished_at' => now()->subMinutes(4)]);

    // Second scan of same target/signal within cooldown must NOT resend
    $scan2 = Scan::query()->create([
        'target_id' => $target->id,
        'target_path' => '/',
        'trigger' => 'scheduled',
        'status' => 'running',
        'started_at' => now(),
    ]);
    Observation::query()->create([
        'scan_id' => $scan2->id,
        'identity' => 'regular_user',
        'requested_url' => 'https://layanan.gresikkab.go.id/',
        'response_status' => 200,
        'is_truncated' => false,
        'html_title' => 'Slot Bonus Kemenangan',
        'selected_text_snippet' => 'Promosi judi slot menang jackpot daftar dan deposit sekarang.',
    ]);

    app(FindingSynchronizer::class)->analyze($scan2);

    Http::assertSentCount(1);
    Http::assertSent(function (HttpClientRequest $request): bool {
        $text = (string) ($request['text'] ?? '');

        return $request->url() === 'https://api.telegram.org/bot999999:SECRET-BOT-TOKEN-XYZ/sendMessage'
            && $request['chat_id'] === '-1001234567890'
            && $request['disable_web_page_preview'] === true
            && str_contains($text, 'layanan.gresikkab.go.id')
            && str_contains($text, 'Indikasi')
            && ! str_contains($text, '<script>')
            && ! str_contains($text, 'SECRET-BOT-TOKEN-XYZ');
    });

    expect(TelegramNotificationLog::query()->where('status', TelegramNotificationLog::STATUS_SENT)->count())->toBe(1);
});

test('telegram failure never breaks finding persistence and redacts bot token from error logs', function () {
    $token = '888888:TOP-SECRET-TOKEN-ABC';
    Http::fake([
        'https://api.telegram.org/*' => Http::response([
            'ok' => false,
            'description' => "Unauthorized for bot {$token}",
        ], 401),
    ]);

    config()->set('telegram.enabled', true);
    config()->set('telegram.bot_token', $token);

    IncidentContact::query()->create([
        'incident_type' => IncidentContact::TYPE_JUDOL,
        'division_name' => 'Tim Keamanan',
        'telegram_chat_id' => '123456789',
        'telegram_enabled' => true,
    ]);

    $target = Target::factory()->create(['host' => 'uji.gresikkab.go.id', 'is_active' => true]);
    $scan = Scan::query()->create([
        'target_id' => $target->id,
        'target_path' => '/',
        'trigger' => 'manual',
        'status' => 'running',
        'started_at' => now(),
    ]);
    Observation::query()->create([
        'scan_id' => $scan->id,
        'identity' => 'regular_user',
        'requested_url' => 'https://uji.gresikkab.go.id/',
        'response_status' => 200,
        'is_truncated' => false,
        'html_title' => 'Bonus Kemenangan Slot',
        'selected_text_snippet' => 'Promosi judi slot jackpot daftar dan deposit sekarang.',
    ]);

    (new FindingSynchronizer(new DeterministicResponseAnalyzer))->analyze($scan);

    expect($target->findings()->count())->toBe(1);
    $log = TelegramNotificationLog::query()->first();
    expect($log)->not->toBeNull()
        ->and($log?->status)->toBe(TelegramNotificationLog::STATUS_FAILED)
        ->and($log?->http_status)->toBe(401)
        ->and((string) $log?->error_summary)->not->toContain($token);
});

test('telegram notifier routes availability and certificate issues only for actionable classifications', function () {
    Http::fake([
        'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 99]], 200),
    ]);

    config()->set('telegram.enabled', true);
    config()->set('telegram.bot_token', '777777:TEST-TOKEN');
    config()->set('telegram.cooldown_minutes', 1440);

    IncidentContact::query()->create([
        'incident_type' => IncidentContact::TYPE_AVAILABILITY,
        'division_name' => 'Tim Infrastruktur',
        'telegram_chat_id' => '111111111',
        'telegram_enabled' => true,
    ]);
    IncidentContact::query()->create([
        'incident_type' => IncidentContact::TYPE_CERTIFICATE,
        'division_name' => 'Tim Server & SSL',
        'telegram_chat_id' => '222222222',
        'telegram_enabled' => true,
    ]);

    $target = Target::factory()->create(['host' => 'layanan.gresikkab.go.id', 'is_active' => true]);
    $notifier = app(TelegramNotifier::class);

    // Non-actionable checks (responding & valid) must NOT notify
    $okAvail = AvailabilityCheck::query()->create([
        'target_id' => $target->id,
        'target_path' => '/',
        'target_url' => 'https://layanan.gresikkab.go.id/',
        'trigger' => 'scheduled',
        'status' => 'completed',
        'classification' => 'responding',
        'http_status' => 200,
        'attempt_count' => 1,
        'max_attempts' => 2,
        'checker_version' => 'availability-1.0.0',
        'started_at' => now(),
        'finished_at' => now(),
    ]);
    $okCert = CertificateCheck::query()->create([
        'target_id' => $target->id,
        'host_snapshot' => 'layanan.gresikkab.go.id',
        'trigger' => 'scheduled',
        'status' => 'completed',
        'classification' => 'valid',
        'days_remaining' => 80,
        'checker_version' => 'certificate-1.0.0',
        'checked_at' => now(),
        'started_at' => now(),
        'finished_at' => now(),
    ]);
    $notifier->notifyAvailabilityIssue($target, $okAvail);
    $notifier->notifyCertificateIssue($target, $okCert);
    Http::assertNothingSent();

    // Actionable checks MUST notify to their respective division Chat IDs
    $downAvail = AvailabilityCheck::query()->create([
        'target_id' => $target->id,
        'target_path' => '/',
        'target_url' => 'https://layanan.gresikkab.go.id/',
        'trigger' => 'scheduled',
        'status' => 'completed',
        'classification' => 'unreachable_from_probe',
        'error_type' => 'connection_timeout',
        'attempt_count' => 2,
        'max_attempts' => 2,
        'checker_version' => 'availability-1.0.0',
        'started_at' => now(),
        'finished_at' => now(),
    ]);
    $expiringCert = CertificateCheck::query()->create([
        'target_id' => $target->id,
        'host_snapshot' => 'layanan.gresikkab.go.id',
        'trigger' => 'scheduled',
        'status' => 'completed',
        'classification' => 'expiring_soon',
        'days_remaining' => 12,
        'valid_to' => now()->addDays(12),
        'checker_version' => 'certificate-1.0.0',
        'checked_at' => now(),
        'started_at' => now(),
        'finished_at' => now(),
    ]);

    $notifier->notifyAvailabilityIssue($target, $downAvail);
    $notifier->notifyCertificateIssue($target, $expiringCert);

    Http::assertSentCount(2);
    Http::assertSent(fn (HttpClientRequest $r): bool => $r['chat_id'] === '111111111' && str_contains((string) $r['text'], 'Ketersediaan Akses'));
    Http::assertSent(fn (HttpClientRequest $r): bool => $r['chat_id'] === '222222222' && str_contains((string) $r['text'], 'Sertifikat SSL/TLS'));
});

test('contacts page saves telegram chat ids, validates format, and sends test telegram message', function () {
    Http::fake([
        'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 7]], 200),
    ]);

    config()->set('telegram.enabled', true);
    config()->set('telegram.bot_token', '555555:VALID-TOKEN');

    $user = User::factory()->create();

    // Guest rejected
    $this->post(route('contacts.test-telegram', ['type' => 'judol']))
        ->assertRedirect(route('login'));

    // Invalid Chat ID rejected
    $this->actingAs($user)
        ->put(route('contacts.update'), [
            'contacts' => [
                'judol' => ['division_name' => 'Tim Keamanan', 'telegram_chat_id' => '@username_bukan_id', 'telegram_enabled' => '1'],
                'availability' => ['division_name' => 'Tim Akses'],
                'certificate' => ['division_name' => 'Tim SSL'],
            ],
        ])
        ->assertSessionHasErrors('contacts.judol.telegram_chat_id');

    // Valid Chat IDs saved
    $this->actingAs($user)
        ->put(route('contacts.update'), [
            'contacts' => [
                'judol' => ['division_name' => 'Tim Keamanan', 'pic_name' => 'Mas Aris', 'whatsapp_number' => '081234567890', 'telegram_chat_id' => '123456789', 'telegram_enabled' => '1'],
                'availability' => ['division_name' => 'Tim Akses', 'telegram_chat_id' => '-1009876543210', 'telegram_enabled' => '1'],
                'certificate' => ['division_name' => 'Tim SSL', 'telegram_chat_id' => ''],
            ],
        ])
        ->assertRedirect(route('contacts.edit'));

    $judol = IncidentContact::query()->where('incident_type', 'judol')->firstOrFail();
    expect($judol->telegram_chat_id)->toBe('123456789')
        ->and($judol->telegram_enabled)->toBeTrue();

    // Test Telegram button sends test message
    $this->actingAs($user)
        ->post(route('contacts.test-telegram', ['type' => 'judol']))
        ->assertRedirect(route('contacts.edit'))
        ->assertSessionHas('status');

    Http::assertSentCount(1);
    Http::assertSent(fn (HttpClientRequest $r): bool => $r['chat_id'] === '123456789' && str_contains((string) $r['text'], 'Pesan Uji'));
    expect(TelegramNotificationLog::query()->where('incident_type', 'test')->where('status', 'sent')->count())->toBe(1);
});

test('inconclusive content and availability send honest telegram alerts until muted, while real findings still alert', function () {
    Http::fake([
        'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 101]], 200),
    ]);

    config()->set('telegram.enabled', true);
    config()->set('telegram.bot_token', '666666:TEST-TOKEN');
    config()->set('telegram.cooldown_minutes', 0);

    IncidentContact::query()->create([
        'incident_type' => IncidentContact::TYPE_JUDOL,
        'division_name' => 'Tim Keamanan',
        'telegram_chat_id' => '111111111',
        'telegram_enabled' => true,
    ]);
    IncidentContact::query()->create([
        'incident_type' => IncidentContact::TYPE_AVAILABILITY,
        'division_name' => 'Tim Infrastruktur',
        'telegram_chat_id' => '222222222',
        'telegram_enabled' => true,
    ]);

    $geo = Target::factory()->create(['host' => 'geodatabase.gresikkab.go.id', 'path' => '/', 'is_active' => true]);
    $scan1 = Scan::query()->create([
        'target_id' => $geo->id,
        'target_path' => '/',
        'trigger' => 'scheduled',
        'status' => 'completed',
        'started_at' => now()->subMinutes(10),
        'finished_at' => now()->subMinutes(9),
    ]);
    Observation::query()->create([
        'scan_id' => $scan1->id,
        'identity' => 'regular_user',
        'requested_url' => 'https://geodatabase.gresikkab.go.id/',
        'response_status' => 200,
        'is_truncated' => false,
        'html_title' => 'Geodatabase Tata Ruang',
        'selected_text_snippet' => 'Portal resmi geodatabase tata ruang daerah.',
    ]);
    Observation::query()->create([
        'scan_id' => $scan1->id,
        'identity' => 'bot_simulated',
        'requested_url' => 'https://geodatabase.gresikkab.go.id/',
        'response_status' => 200,
        'is_truncated' => false,
        'html_title' => null,
        'selected_text_snippet' => '',
    ]);

    // 1. Inconclusive content triggers honest Telegram alert
    app(FindingSynchronizer::class)->analyze($scan1);
    Http::assertSentCount(1);
    Http::assertSent(fn (HttpClientRequest $r): bool => $r['chat_id'] === '111111111' && str_contains((string) $r['text'], 'Perlu Cek Manual') && str_contains((string) $r['text'], 'bot_simulated'));

    // 2. Mute this exact inconclusive condition via dashboard action
    $user = User::factory()->create();
    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('geodatabase.gresikkab.go.id')
        ->assertSee('Bisukan');

    $conditionKey = AttentionMute::conditionKeyForInconclusiveContent(['bot_simulated']);
    $this->actingAs($user)
        ->post(route('attention-mutes.store'), [
            'target_id' => $geo->id,
            'incident_type' => IncidentContact::TYPE_JUDOL,
            'condition_key' => $conditionKey,
            'reason' => 'WAF membatasi bot, sudah dicek normal',
        ])
        ->assertRedirect(route('dashboard'));

    // Disappears from Perlu ditinjau
    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertViewHas('attentionCount', 0);

    // 3. Re-scanning same inconclusive condition must NOT send Telegram anymore
    $scan2 = Scan::query()->create([
        'target_id' => $geo->id,
        'target_path' => '/',
        'trigger' => 'scheduled',
        'status' => 'completed',
        'started_at' => now()->subMinutes(5),
        'finished_at' => now()->subMinutes(4),
    ]);
    Observation::query()->create([
        'scan_id' => $scan2->id,
        'identity' => 'regular_user',
        'requested_url' => 'https://geodatabase.gresikkab.go.id/',
        'response_status' => 200,
        'is_truncated' => false,
        'html_title' => 'Geodatabase Tata Ruang',
        'selected_text_snippet' => 'Portal resmi geodatabase tata ruang daerah.',
    ]);
    Observation::query()->create([
        'scan_id' => $scan2->id,
        'identity' => 'bot_simulated',
        'requested_url' => 'https://geodatabase.gresikkab.go.id/',
        'response_status' => 200,
        'is_truncated' => false,
        'html_title' => null,
        'selected_text_snippet' => '',
    ]);
    app(FindingSynchronizer::class)->analyze($scan2);
    Http::assertSentCount(1);

    // 4. If a REAL judol finding appears later on same host, Telegram MUST still fire!
    $scan3 = Scan::query()->create([
        'target_id' => $geo->id,
        'target_path' => '/',
        'trigger' => 'scheduled',
        'status' => 'completed',
        'started_at' => now()->subMinutes(2),
        'finished_at' => now()->subMinute(),
    ]);
    Observation::query()->create([
        'scan_id' => $scan3->id,
        'identity' => 'regular_user',
        'requested_url' => 'https://geodatabase.gresikkab.go.id/',
        'response_status' => 200,
        'is_truncated' => false,
        'html_title' => 'Slot Gacor Bonus Kemenangan',
        'selected_text_snippet' => 'Promosi judi slot jackpot daftar dan deposit sekarang.',
    ]);
    app(FindingSynchronizer::class)->analyze($scan3);
    Http::assertSentCount(2);

    // 5. Unmuting from /contacts restores visibility
    $mute = AttentionMute::query()->firstOrFail();
    $this->actingAs($user)
        ->get(route('contacts.edit'))
        ->assertOk()
        ->assertSee('geodatabase.gresikkab.go.id')
        ->assertSee('Aktifkan lagi');

    $this->actingAs($user)
        ->delete(route('attention-mutes.destroy', $mute))
        ->assertRedirect(route('contacts.edit'));

    expect(AttentionMute::query()->count())->toBe(0);

    // 6. Availability inconclusive also triggers honest Telegram alert
    $incAvail = AvailabilityCheck::query()->create([
        'target_id' => $geo->id,
        'target_path' => '/',
        'target_url' => 'https://geodatabase.gresikkab.go.id/',
        'trigger' => 'scheduled',
        'status' => 'completed',
        'classification' => 'inconclusive',
        'error_type' => 'request_denied_or_failed',
        'attempt_count' => 1,
        'max_attempts' => 2,
        'checker_version' => 'availability-1.0.0',
        'started_at' => now(),
        'finished_at' => now(),
    ]);
    app(TelegramNotifier::class)->notifyAvailabilityIssue($geo, $incAvail);
    Http::assertSentCount(3);
    Http::assertSent(fn (HttpClientRequest $r): bool => $r['chat_id'] === '222222222' && str_contains((string) $r['text'], 'Perlu Cek Manual'));
});
