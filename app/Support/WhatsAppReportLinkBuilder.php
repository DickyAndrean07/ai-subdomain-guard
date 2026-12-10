<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\AvailabilityCheck;
use App\Models\CertificateCheck;
use App\Models\Finding;
use App\Models\IncidentContact;
use App\Models\Scan;
use App\Models\Target;
use Carbon\CarbonInterface;

/**
 * Builds sanitized, operator-reviewed https://wa.me/ report links routed to the
 * configured division PIC for each of the 3 separate monitoring tracks.
 */
final class WhatsAppReportLinkBuilder
{
    public static function normalizePhone(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }

        $trimmed = trim($raw);
        if ($trimmed === '') {
            return null;
        }

        $digits = preg_replace('/[^0-9]/', '', $trimmed) ?? '';
        if ($digits === '') {
            return null;
        }

        if (str_starts_with($digits, '0')) {
            $digits = '62'.substr($digits, 1);
        } elseif (str_starts_with($digits, '8')) {
            $digits = '62'.$digits;
        }

        if (preg_match('/\A[1-9][0-9]{9,14}\z/', $digits) !== 1) {
            return null;
        }

        return $digits;
    }

    public function forJudol(?IncidentContact $contact, Target $target, Finding $finding, ?int $scanId = null): ?string
    {
        if (! $contact instanceof IncidentContact || ! $contact->hasWhatsappNumber()) {
            return null;
        }

        $when = $this->formatWib($finding->last_seen_at ?? $finding->first_seen_at);
        $picGreeting = $this->greeting($contact);
        $refLine = $scanId !== null ? "Referensi: Scan #{$scanId} / Temuan #{$finding->id}" : "Referensi: Temuan #{$finding->id}";

        $lines = [
            $picGreeting,
            '',
            'Mohon izin melaporkan indikasi konten mencurigakan (judol/SEO spam) dari pemantauan Subdomain Guard:',
            '- Layanan: '.$this->cleanLine($target->displayName()),
            '- Subdomain: '.$target->host,
            '- Halaman diperiksa: '.$target->entryUrl(),
            '- Kategori temuan: '.$this->cleanLine($finding->category),
            '- Status tinjauan: '.$finding->review_status,
            '- Waktu terdeteksi: '.$when,
            '- '.$refLine,
            '',
            'Catatan: Bukti tersimpan tersedia di aplikasi internal Subdomain Guard (tautan/HTML mentah tidak disertakan dalam pesan ini demi keamanan).',
        ];

        return $this->buildUrl((string) $contact->whatsapp_number, implode("\n", $lines));
    }

    /**
     * @param  list<string>  $inconclusiveIdentities
     */
    public function forInconclusiveContent(
        ?IncidentContact $contact,
        Target $target,
        Scan $scan,
        array $inconclusiveIdentities,
        bool $hasNoSignal,
    ): ?string {
        if (! $contact instanceof IncidentContact || ! $contact->hasWhatsappNumber()) {
            return null;
        }

        $when = $this->formatWib($scan->finished_at ?? $scan->started_at);
        $picGreeting = $this->greeting($contact);
        $identitiesText = implode(', ', $inconclusiveIdentities);
        $statusLine = $hasNoSignal
            ? 'Sebagian belum pasti (respons '.$identitiesText.' belum cukup bukti/kosong, sedangkan identitas lain normal)'
            : 'Belum meyakinkan (respons '.$identitiesText.' belum cukup bukti/kosong)';

        $lines = [
            $picGreeting,
            '',
            'Mohon izin berkoordinasi terkait hasil pemantauan Subdomain Guard yang belum pasti pada salah satu identitas:',
            '- Layanan: '.$this->cleanLine($target->displayName()),
            '- Subdomain: '.$target->host,
            '- Halaman diperiksa: '.$target->entryUrl(),
            '- Kondisi: '.$this->cleanLine($statusLine),
            '- Waktu pemeriksaan: '.$when,
            '- Referensi: Scan #'.$scan->id,
            '',
            'Mohon bantuannya untuk pengecekan apakah hal ini merupakan pembatasan bot/WAF atau memerlukan pemeriksaan lebih lanjut.',
        ];

        return $this->buildUrl((string) $contact->whatsapp_number, implode("\n", $lines));
    }

    public function forAvailability(?IncidentContact $contact, Target $target, AvailabilityCheck $check): ?string
    {
        if (! $contact instanceof IncidentContact || ! $contact->hasWhatsappNumber()) {
            return null;
        }

        $when = $this->formatWib($check->finished_at ?? $check->started_at);
        $picGreeting = $this->greeting($contact);
        $detail = $check->http_status !== null
            ? 'HTTP '.$check->http_status
            : ($check->error_type ?: 'kegagalan koneksi/timeout');

        $lines = [
            $picGreeting,
            '',
            'Mohon izin melaporkan kendala ketersediaan akses layanan dari pemantauan Subdomain Guard:',
            '- Layanan: '.$this->cleanLine($target->displayName()),
            '- Subdomain: '.$target->host,
            '- URL diperiksa: '.$check->target_url,
            '- Klasifikasi: '.$check->classificationLabel(),
            '- Detail hasil: '.$this->cleanLine($detail).' ('.$check->attempt_count.'/'.$check->max_attempts.' percobaan)',
            '- Waktu pemeriksaan: '.$when,
            '- Referensi: Cek Ketersediaan #'.$check->id,
            '',
            'Mohon bantuannya untuk pengecekan status server/jaringan atau aplikasi terkait.',
        ];

        return $this->buildUrl((string) $contact->whatsapp_number, implode("\n", $lines));
    }

    public function forCertificate(?IncidentContact $contact, Target $target, CertificateCheck $check): ?string
    {
        if (! $contact instanceof IncidentContact || ! $contact->hasWhatsappNumber()) {
            return null;
        }

        $when = $this->formatWib($check->checked_at ?? $check->finished_at ?? $check->started_at);
        $picGreeting = $this->greeting($contact);
        $expiryDetail = $check->days_remaining !== null
            ? 'Sisa '.$check->days_remaining.' hari'
            : ($check->failure_code ?: 'Verifikasi sertifikat gagal');
        $validTo = $check->valid_to !== null
            ? $check->valid_to->copy()->timezone('Asia/Jakarta')->format('d M Y').' WIB'
            : 'Tidak tersedia';

        $lines = [
            $picGreeting,
            '',
            'Mohon izin melaporkan kondisi sertifikat SSL/TLS dari pemantauan Subdomain Guard:',
            '- Layanan: '.$this->cleanLine($target->displayName()),
            '- Hostname: '.$check->host_snapshot.':443',
            '- Klasifikasi: '.$check->classificationLabel(),
            '- Detail: '.$this->cleanLine($expiryDetail).' (berlaku s.d. '.$validTo.')',
            '- Hostname / Chain: '.($check->hostname_matches === true ? 'Cocok' : ($check->hostname_matches === false ? 'Tidak cocok' : 'Belum pasti'))
                .' / '.($check->chain_valid === true ? 'Valid' : ($check->chain_valid === false ? 'Tidak valid' : 'Belum pasti')),
            '- Waktu pemeriksaan: '.$when,
            '- Referensi: Cek Sertifikat #'.$check->id,
            '',
            'Mohon bantuannya untuk tindak lanjut pembaruan atau perbaikan konfigurasi SSL/TLS.',
        ];

        return $this->buildUrl((string) $contact->whatsapp_number, implode("\n", $lines));
    }

    private function greeting(IncidentContact $contact): string
    {
        $pic = trim((string) ($contact->pic_name ?? ''));
        $division = $contact->displayDivision();

        return $pic !== ''
            ? "Yth. {$pic} ({$division}),"
            : "Yth. {$division},";
    }

    private function formatWib(?CarbonInterface $at): string
    {
        return $at !== null
            ? $at->copy()->timezone('Asia/Jakarta')->format('d M Y, H:i').' WIB'
            : 'Tidak tersedia';
    }

    private function cleanLine(string $value): string
    {
        $stripped = strip_tags($value);
        $collapsed = preg_replace('/\s+/u', ' ', trim($stripped)) ?? '';

        return mb_substr($collapsed, 0, 140);
    }

    private function buildUrl(string $phone, string $message): string
    {
        return 'https://wa.me/'.$phone.'?text='.rawurlencode($message);
    }
}
