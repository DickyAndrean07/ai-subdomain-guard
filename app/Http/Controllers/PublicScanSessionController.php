<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\PublicScanSession;
use App\Scanning\DatasetGuard;
use App\Scanning\PublicNetworkConfigLoader;
use App\Scanning\PublicPilotGate;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class PublicScanSessionController extends Controller
{
    public function store(
        Request $request,
        PublicPilotGate $gate,
        DatasetGuard $dataset,
        PublicNetworkConfigLoader $configLoader,
    ): RedirectResponse {
        try {
            $dataset->assertMode('public');
        } catch (DomainException $exception) {
            throw ValidationException::withMessages(['public_session' => $exception->getMessage()]);
        }

        $preIssues = $gate->domainScopePreSessionIssues();
        if ($preIssues !== []) {
            throw ValidationException::withMessages(['public_session' => $preIssues[0]]);
        }

        $maxMinutes = $gate->maxSessionMinutes();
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

        $approval = $configLoader->resolve()['approval'];
        $reference = is_array($approval) && is_string($approval['reference'] ?? null)
            ? trim($approval['reference'])
            : 'Persetujuan cakupan domain publik privat';

        $startsAt = now()->utc()->toImmutable();
        $endsAt = $startsAt->addMinutes((int) $validated['duration_minutes']);
        $userId = $request->user()?->id;

        DB::transaction(function () use ($userId, $gate, $reference, $startsAt, $endsAt): void {
            PublicScanSession::query()
                ->whereNull('revoked_at')
                ->where('ends_at', '>', $startsAt)
                ->update(['revoked_at' => $startsAt]);

            PublicScanSession::query()->create([
                'user_id' => $userId,
                'actor_identifier' => 'operator:'.($userId ?? 'unknown'),
                'scope_domains' => $gate->approvedDomains(),
                'approval_reference' => $reference,
                'risk_accepted' => true,
                'risk_acknowledgement_text' => 'Operator menyetujui eksekusi HTTPS:443 GET / terbatas (maks 2 identitas, redirect off) pada cakupan domain resmi dalam sesi terbatas ini. Catatan keamanan: T05-publik (isolasi egress OS penuh) tetap BLOCKED dan bukan DONE.',
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
            ]);
        });

        return redirect()->back()->with(
            'status',
            'Sesi scan publik terbatas aktif hingga '.$endsAt->timezone('Asia/Jakarta')->format('d/m/Y H.i').' WIB (T05-publik tetap BLOCKED).'
        );
    }

    public function revoke(Request $request, PublicScanSession $session, DatasetGuard $dataset): RedirectResponse
    {
        try {
            $dataset->assertMode('public');
        } catch (DomainException $exception) {
            throw ValidationException::withMessages(['public_session' => $exception->getMessage()]);
        }

        if ($session->revoked_at === null) {
            $session->update(['revoked_at' => now()->utc()]);
        }

        return redirect()->back()->with(
            'status',
            'Sesi scan publik diakhiri. Scan baru dan antrean yang belum mulai akan dibatalkan sebelum DNS.'
        );
    }
}
