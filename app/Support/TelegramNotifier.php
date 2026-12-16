<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\AttentionMute;
use App\Models\AvailabilityCheck;
use App\Models\CertificateCheck;
use App\Models\Finding;
use App\Models\IncidentContact;
use App\Models\Scan;
use App\Models\Target;
use App\Models\TelegramNotificationLog;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Sends sanitized, cooldown-protected automatic notifications via the official
 * Telegram Bot API without ever persisting or logging the bot token.
 */
final class TelegramNotifier
{
    public static function normalizeChatId(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }

        $trimmed = trim($raw);
        if ($trimmed === '') {
            return null;
        }

        if (preg_match('/\A-?[1-9][0-9]{4,19}\z/', $trimmed) !== 1) {
            return null;
        }

        return $trimmed;
    }

    public function isGloballyConfigured(): bool
    {
        if (! (bool) config('telegram.enabled', false)) {
            return false;
        }

        $token = config('telegram.bot_token');

        return is_string($token) && trim($token) !== '';
    }

    public function isSchemaReady(): bool
    {
        return Schema::hasTable('incident_contacts')
            && Schema::hasColumn('incident_contacts', 'telegram_chat_id')
            && Schema::hasColumn('incident_contacts', 'telegram_enabled')
            && Schema::hasTable('telegram_notification_logs');
    }

    public function notifyJudolFinding(Target $target, Finding $finding, Scan $scan): ?TelegramNotificationLog
    {
        if ($finding->review_status !== 'needs_review') {
            return null;
        }

        $contact = $this->resolveActiveContact(IncidentContact::TYPE_JUDOL);
        if ($contact === null) {
            return null;
        }

        $dedupeKey = 'judol:finding:'.$finding->id;
        if ($this->isWithinCooldown(IncidentContact::TYPE_JUDOL, $dedupeKey)) {
            return null;
        }

        $when = $this->formatWib($finding->last_seen_at ?? $finding->first_seen_at);
        $lines = [
            '[Subdomain Guard] Indikasi Konten Mencurigakan (Judol/SEO Spam)',
            '',
            'Divisi: '.$this->cleanLine($contact->displayDivision()),
            'Layanan: '.$this->cleanLine($target->displayName()),
            'Subdomain: '.$target->host,
            'Halaman diperiksa: '.$target->entryUrl(),
            'Kategori: '.$this->cleanLine($finding->category),
            'Waktu terdeteksi: '.$when,
            'Referensi: Scan #'.$scan->id.' / Temuan #'.$finding->id,
            '',
            'Catatan: Hasil ini adalah indikasi untuk ditinjau operator (bukan vonis otomatis). Tautan/HTML mentah tidak disertakan; silakan buka bukti di aplikasi Subdomain Guard.',
        ];

        return $this->deliver(
            incidentType: IncidentContact::TYPE_JUDOL,
            dedupeKey: $dedupeKey,
            chatId: (string) $contact->telegram_chat_id,
            text: implode("\n", $lines),
            targetId: $target->id,
            referenceType: 'finding',
            referenceId: $finding->id,
        );
    }

    /**
     * @param  list<string>  $inconclusiveIdentities
     */
    public function notifyInconclusiveContent(
        Target $target,
        Scan $scan,
        array $inconclusiveIdentities,
        bool $hasNoSignal,
    ): ?TelegramNotificationLog {
        if ($inconclusiveIdentities === []) {
            return null;
        }

        $conditionKey = AttentionMute::conditionKeyForInconclusiveContent($inconclusiveIdentities);
        if (AttentionMute::isMuted($target->id, IncidentContact::TYPE_JUDOL, $conditionKey)) {
            return null;
        }

        $contact = $this->resolveActiveContact(IncidentContact::TYPE_JUDOL);
        if ($contact === null) {
            return null;
        }

        $dedupeKey = 'judol:'.$target->id.':'.$conditionKey;
        if ($this->isWithinCooldown(IncidentContact::TYPE_JUDOL, $dedupeKey)) {
            return null;
        }

        $when = $this->formatWib($scan->finished_at ?? $scan->started_at);
        $identitiesText = implode(', ', $inconclusiveIdentities);
        $statusLine = $hasNoSignal
            ? 'Sebagian belum pasti (respons '.$identitiesText.' kosong/belum cukup bukti, sedangkan identitas lain normal)'
            : 'Belum meyakinkan (respons '.$identitiesText.' kosong/belum cukup bukti)';

        $lines = [
            '[Subdomain Guard] Pemeriksaan Konten Belum Pasti (Perlu Cek Manual)',
            '',
            'Divisi: '.$this->cleanLine($contact->displayDivision()),
            'Layanan: '.$this->cleanLine($target->displayName()),
            'Subdomain: '.$target->host,
            'Halaman diperiksa: '.$target->entryUrl(),
            'Kondisi: '.$this->cleanLine($statusLine),
            'Waktu pemeriksaan: '.$when,
            'Referensi: Scan #'.$scan->id,
            '',
            'Catatan: Bukan vonis judol/cloaking — kemungkinan pembatasan bot/WAF. Jika sudah dicek normal, klik "Bisukan" di dashboard agar tidak mengirim pesan ulang.',
        ];

        return $this->deliver(
            incidentType: IncidentContact::TYPE_JUDOL,
            dedupeKey: $dedupeKey,
            chatId: (string) $contact->telegram_chat_id,
            text: implode("\n", $lines),
            targetId: $target->id,
            referenceType: 'scan',
            referenceId: $scan->id,
        );
    }

    public function notifyAvailabilityIssue(Target $target, AvailabilityCheck $check): ?TelegramNotificationLog
    {
        if (! in_array($check->classification, ['unreachable_from_probe', 'responding_with_error', 'inconclusive'], true)) {
            return null;
        }

        $conditionKey = AttentionMute::conditionKeyForAvailability($check->target_path, (string) $check->classification);
        if (AttentionMute::isMuted($target->id, IncidentContact::TYPE_AVAILABILITY, $conditionKey)) {
            return null;
        }

        $contact = $this->resolveActiveContact(IncidentContact::TYPE_AVAILABILITY);
        if ($contact === null) {
            return null;
        }

        $dedupeKey = 'availability:target:'.$target->id.':'.$check->target_path.':'.$check->classification;
        if ($this->isWithinCooldown(IncidentContact::TYPE_AVAILABILITY, $dedupeKey)) {
            return null;
        }

        $isInconclusive = $check->classification === 'inconclusive';
        $when = $this->formatWib($check->finished_at ?? $check->started_at);
        $detail = $check->http_status !== null
            ? 'HTTP '.$check->http_status
            : ($check->error_type ?: 'kegagalan koneksi/timeout');

        $header = $isInconclusive
            ? '[Subdomain Guard] Akses Website Belum Pasti (Perlu Cek Manual)'
            : '[Subdomain Guard] Kendala Ketersediaan Akses Website';
        $footer = $isInconclusive
            ? 'Catatan: Gagal DNS/koneksi pra-HTTP dari titik pemeriksaan (bukan vonis situs down). Jika sudah dicek normal/intranet, klik "Bisukan" di dashboard agar tidak mengirim pesan ulang.'
            : 'Catatan: Hasil ini adalah observasi dari titik pemeriksaan (bukan vonis situs down global). Mohon pengecekan status layanan terkait.';

        $lines = [
            $header,
            '',
            'Divisi: '.$this->cleanLine($contact->displayDivision()),
            'Layanan: '.$this->cleanLine($target->displayName()),
            'Subdomain: '.$target->host,
            'URL diperiksa: '.$check->target_url,
            'Klasifikasi: '.$this->cleanLine($check->classificationLabel()),
            'Detail hasil: '.$this->cleanLine($detail).' ('.$check->attempt_count.'/'.$check->max_attempts.' percobaan)',
            'Waktu pemeriksaan: '.$when,
            'Referensi: Cek Ketersediaan #'.$check->id,
            '',
            $footer,
        ];

        return $this->deliver(
            incidentType: IncidentContact::TYPE_AVAILABILITY,
            dedupeKey: $dedupeKey,
            chatId: (string) $contact->telegram_chat_id,
            text: implode("\n", $lines),
            targetId: $target->id,
            referenceType: 'availability_check',
            referenceId: $check->id,
        );
    }

    public function notifyCertificateIssue(Target $target, CertificateCheck $check): ?TelegramNotificationLog
    {
        if (! in_array($check->classification, ['expiring_soon', 'invalid', 'inconclusive'], true)) {
            return null;
        }

        $isInconclusive = $check->classification === 'inconclusive';
        if ($isInconclusive) {
            $latestAvail = $target->latestAvailabilityCheck;
            if ($latestAvail instanceof AvailabilityCheck && $latestAvail->classification === 'inconclusive') {
                return null;
            }
        }

        $conditionKey = AttentionMute::conditionKeyForCertificate((string) $check->classification);
        if (AttentionMute::isMuted($target->id, IncidentContact::TYPE_CERTIFICATE, $conditionKey)) {
            return null;
        }

        $contact = $this->resolveActiveContact(IncidentContact::TYPE_CERTIFICATE);
        if ($contact === null) {
            return null;
        }

        $dedupeKey = 'certificate:target:'.$target->id.':'.$check->classification;
        if ($this->isWithinCooldown(IncidentContact::TYPE_CERTIFICATE, $dedupeKey)) {
            return null;
        }

        $when = $this->formatWib($check->checked_at ?? $check->finished_at ?? $check->started_at);
        $expiryDetail = $check->days_remaining !== null
            ? 'Sisa '.$check->days_remaining.' hari'
            : ($check->failure_code ?: 'Verifikasi sertifikat gagal');
        $validTo = $check->valid_to !== null
            ? $check->valid_to->copy()->timezone('Asia/Jakarta')->format('d M Y').' WIB'
            : 'Tidak tersedia';

        $header = $isInconclusive
            ? '[Subdomain Guard] Sertifikat SSL/TLS Belum Pasti (Perlu Cek Manual)'
            : '[Subdomain Guard] Peringatan Sertifikat SSL/TLS';
        $footer = $isInconclusive
            ? 'Catatan: Handshake SSL/TLS tidak selesai dari titik pemeriksaan. Jika sudah dicek normal, klik "Bisukan" di dashboard agar tidak mengirim pesan ulang.'
            : 'Mohon bantuannya untuk peninjauan atau pembaruan sertifikat SSL/TLS pada layanan terkait.';

        $lines = [
            $header,
            '',
            'Divisi: '.$this->cleanLine($contact->displayDivision()),
            'Layanan: '.$this->cleanLine($target->displayName()),
            'Subdomain: '.$target->host,
            'Klasifikasi: '.$this->cleanLine($check->classificationLabel()),
            'Detail: '.$this->cleanLine($expiryDetail),
            'Berlaku hingga: '.$validTo,
            'Waktu pemeriksaan: '.$when,
            'Referensi: Cek Sertifikat #'.$check->id,
            '',
            $footer,
        ];

        return $this->deliver(
            incidentType: IncidentContact::TYPE_CERTIFICATE,
            dedupeKey: $dedupeKey,
            chatId: (string) $contact->telegram_chat_id,
            text: implode("\n", $lines),
            targetId: $target->id,
            referenceType: 'certificate_check',
            referenceId: $check->id,
        );
    }

    public function sendTestMessage(IncidentContact $contact, string $actorIdentifier): TelegramNotificationLog
    {
        $defs = IncidentContact::definitions();
        $trackLabel = $defs[$contact->incident_type]['label'] ?? $contact->incident_type;
        $nowWib = now('Asia/Jakarta')->format('d/m/Y H.i').' WIB';

        $lines = [
            '[Subdomain Guard] Pesan Uji Notifikasi Telegram',
            '',
            'Jalur: '.$this->cleanLine($trackLabel),
            'Divisi: '.$this->cleanLine($contact->displayDivision()),
            'Dipicu oleh: '.$this->cleanLine($actorIdentifier),
            'Waktu: '.$nowWib,
            '',
            'Koneksi bot Telegram ke Chat ID ini berhasil. Notifikasi otomatis akan dikirim saat pemeriksaan mendeteksi indikasi pada jalur ini.',
        ];

        return $this->deliver(
            incidentType: 'test',
            dedupeKey: 'test:'.$contact->incident_type.':'.now()->timestamp,
            chatId: (string) $contact->telegram_chat_id,
            text: implode("\n", $lines),
            targetId: null,
            referenceType: 'test',
            referenceId: $contact->id,
        );
    }

    private function resolveActiveContact(string $incidentType): ?IncidentContact
    {
        if (! $this->isGloballyConfigured() || ! $this->isSchemaReady()) {
            return null;
        }

        $contact = IncidentContact::query()->where('incident_type', $incidentType)->first();
        if (! $contact instanceof IncidentContact || ! $contact->isTelegramActive()) {
            return null;
        }

        return $contact;
    }

    private function isWithinCooldown(string $incidentType, string $dedupeKey): bool
    {
        $cooldownMinutes = (int) config('telegram.cooldown_minutes', 1440);
        if ($cooldownMinutes <= 0) {
            return false;
        }

        $cutoff = now()->utc()->subMinutes($cooldownMinutes);

        return TelegramNotificationLog::query()
            ->where('incident_type', $incidentType)
            ->where('dedupe_key', $dedupeKey)
            ->where('status', TelegramNotificationLog::STATUS_SENT)
            ->where('created_at', '>=', $cutoff)
            ->exists();
    }

    private function deliver(
        string $incidentType,
        string $dedupeKey,
        string $chatId,
        string $text,
        ?int $targetId,
        ?string $referenceType,
        ?int $referenceId,
    ): TelegramNotificationLog {
        $token = trim((string) config('telegram.bot_token', ''));
        $baseUrl = rtrim((string) config('telegram.api_base_url', 'https://api.telegram.org'), '/');
        $timeout = max(2, min(15, (int) config('telegram.timeout_seconds', 8)));

        if ($token === '' || ! str_starts_with(strtolower($baseUrl), 'https://')) {
            return $this->recordLog(
                incidentType: $incidentType,
                dedupeKey: $dedupeKey,
                targetId: $targetId,
                referenceType: $referenceType,
                referenceId: $referenceId,
                chatId: $chatId,
                status: TelegramNotificationLog::STATUS_FAILED,
                httpStatus: null,
                errorSummary: 'Konfigurasi bot Telegram tidak lengkap atau endpoint tidak menggunakan HTTPS.',
                sentAt: null,
            );
        }

        $endpoint = $baseUrl.'/bot'.$token.'/sendMessage';

        try {
            $response = Http::timeout($timeout)
                ->acceptJson()
                ->asJson()
                ->post($endpoint, [
                    'chat_id' => $chatId,
                    'text' => mb_substr($text, 0, 3800),
                    'disable_web_page_preview' => true,
                ]);

            $httpStatus = $response->status();
            $body = $response->json();
            $ok = $response->successful() && is_array($body) && ($body['ok'] ?? false) === true;

            if ($ok) {
                return $this->recordLog(
                    incidentType: $incidentType,
                    dedupeKey: $dedupeKey,
                    targetId: $targetId,
                    referenceType: $referenceType,
                    referenceId: $referenceId,
                    chatId: $chatId,
                    status: TelegramNotificationLog::STATUS_SENT,
                    httpStatus: $httpStatus,
                    errorSummary: null,
                    sentAt: now()->utc(),
                );
            }

            $description = is_array($body) && is_string($body['description'] ?? null)
                ? $body['description']
                : 'Telegram API menolak permintaan (HTTP '.$httpStatus.').';

            return $this->recordLog(
                incidentType: $incidentType,
                dedupeKey: $dedupeKey,
                targetId: $targetId,
                referenceType: $referenceType,
                referenceId: $referenceId,
                chatId: $chatId,
                status: TelegramNotificationLog::STATUS_FAILED,
                httpStatus: $httpStatus,
                errorSummary: $this->sanitizeError($description, $token),
                sentAt: null,
            );
        } catch (Throwable $exception) {
            return $this->recordLog(
                incidentType: $incidentType,
                dedupeKey: $dedupeKey,
                targetId: $targetId,
                referenceType: $referenceType,
                referenceId: $referenceId,
                chatId: $chatId,
                status: TelegramNotificationLog::STATUS_FAILED,
                httpStatus: null,
                errorSummary: $this->sanitizeError($exception->getMessage(), $token),
                sentAt: null,
            );
        }
    }

    private function recordLog(
        string $incidentType,
        string $dedupeKey,
        ?int $targetId,
        ?string $referenceType,
        ?int $referenceId,
        string $chatId,
        string $status,
        ?int $httpStatus,
        ?string $errorSummary,
        ?CarbonInterface $sentAt,
    ): TelegramNotificationLog {
        return TelegramNotificationLog::query()->create([
            'incident_type' => $incidentType,
            'dedupe_key' => $dedupeKey,
            'target_id' => $targetId,
            'reference_type' => $referenceType,
            'reference_id' => $referenceId,
            'chat_id' => $chatId,
            'status' => $status,
            'http_status' => $httpStatus,
            'error_summary' => $errorSummary,
            'sent_at' => $sentAt,
        ]);
    }

    private function sanitizeError(string $message, string $token): string
    {
        $sanitized = $token !== '' ? str_replace($token, '[REDACTED]', $message) : $message;
        $sanitized = preg_replace('/bot[0-9]{4,}:[A-Za-z0-9_-]+/', 'bot[REDACTED]', $sanitized) ?? $sanitized;
        $sanitized = preg_replace('/[\r\n\t\p{C}]+/u', ' ', $sanitized) ?? '';
        $sanitized = trim($sanitized);

        return mb_substr($sanitized !== '' ? $sanitized : 'Gagal menghubungi Telegram API.', 0, 250);
    }

    private function cleanLine(string $value): string
    {
        $clean = strip_tags($value);
        $clean = preg_replace('/[\r\n\t\p{C}]+/u', ' ', $clean) ?? '';

        return trim($clean);
    }

    private function formatWib(?CarbonInterface $time): string
    {
        if ($time === null) {
            return '-';
        }

        return $time->copy()->timezone('Asia/Jakarta')->format('d/m/Y H.i').' WIB';
    }
}
