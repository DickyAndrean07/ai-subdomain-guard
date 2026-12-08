<?php

declare(strict_types=1);

namespace App\Scanning;

use App\Models\PublicScanSession;
use App\Models\User;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class PublicScanSessionActivator
{
    public const RISK_ACKNOWLEDGEMENT_TEXT = 'Operator menyetujui eksekusi Scan Terpadu publik terbatas pada halaman exact terdaftar (beranda maupun path terdaftar pada subdomain resmi): indikasi judol/SEO spam + ketersediaan akses (maks 2 GET per halaman dengan pemakaian ulang bukti HTTP) + 1 koneksi SSL/TLS port 443 per hostname, tanpa discovery, tanpa follow redirect, jeda >= 2 detik. Catatan keamanan: T05-publik (isolasi egress OS penuh) tetap BLOCKED dan bukan DONE.';

    public function __construct(
        private readonly PublicPilotGate $gate,
        private readonly DatasetGuard $dataset,
        private readonly PublicNetworkConfigLoader $configLoader,
    ) {}

    public function activateFromRequest(Request $request, ?User $actor, string $errorKey = 'public_session'): PublicScanSession
    {
        try {
            $this->dataset->assertMode('public');
        } catch (DomainException $exception) {
            throw ValidationException::withMessages([$errorKey => $exception->getMessage()]);
        }

        $preIssues = $this->gate->domainScopePreSessionIssues();
        if ($preIssues !== []) {
            throw ValidationException::withMessages([$errorKey => $preIssues[0]]);
        }

        $maxMinutes = $this->gate->maxSessionMinutes();
        $validated = $request->validate([
            'risk_accepted' => ['accepted'],
            'duration_minutes' => ['required', 'integer', 'min:1', 'max:'.$maxMinutes],
        ], [
            'risk_accepted.accepted' => 'Konfirmasi penerimaan risiko sesi scan publik terbatas wajib dicentang.',
            'duration_minutes.required' => 'Durasi sesi scan publik wajib dipilih.',
            'duration_minutes.integer' => 'Durasi sesi scan publik harus berupa angka menit.',
            'duration_minutes.min' => 'Durasi sesi scan publik minimal 1 menit.',
            'duration_minutes.max' => "Durasi sesi scan publik maksimal {$maxMinutes} menit.",
        ]);

        $approval = $this->configLoader->resolve()['approval'];
        $reference = is_array($approval) && is_string($approval['reference'] ?? null)
            ? trim($approval['reference'])
            : 'Persetujuan cakupan domain publik privat';

        $startsAt = now()->utc()->toImmutable();
        $endsAt = $startsAt->addMinutes((int) $validated['duration_minutes']);
        $userId = $actor?->id;

        return DB::transaction(function () use ($userId, $reference, $startsAt, $endsAt): PublicScanSession {
            PublicScanSession::query()
                ->whereNull('revoked_at')
                ->where('ends_at', '>', $startsAt)
                ->update(['revoked_at' => $startsAt]);

            return PublicScanSession::query()->create([
                'user_id' => $userId,
                'actor_identifier' => 'operator:'.($userId ?? 'unknown'),
                'scope_domains' => $this->gate->approvedDomains(),
                'approval_reference' => $reference,
                'risk_accepted' => true,
                'risk_acknowledgement_text' => self::RISK_ACKNOWLEDGEMENT_TEXT,
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
            ]);
        });
    }
}
