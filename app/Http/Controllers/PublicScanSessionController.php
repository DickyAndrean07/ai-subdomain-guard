<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\AvailabilityCheck;
use App\Models\CertificateCheck;
use App\Models\PublicScanSession;
use App\Models\Scan;
use App\Scanning\DatasetGuard;
use App\Scanning\PublicScanSessionActivator;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class PublicScanSessionController extends Controller
{
    public function store(Request $request, PublicScanSessionActivator $activator): RedirectResponse
    {
        $session = $activator->activateFromRequest($request, $request->user(), 'public_session');

        return redirect()->back()->with(
            'status',
            'Sesi scan publik terbatas aktif hingga '.$session->ends_at->timezone('Asia/Jakarta')->format('d/m/Y H.i').' WIB (T05-publik tetap BLOCKED).'
        );
    }

    public function revoke(Request $request, PublicScanSession $session, DatasetGuard $dataset): RedirectResponse
    {
        try {
            $dataset->assertMode('public');
        } catch (DomainException $exception) {
            throw ValidationException::withMessages(['public_session' => $exception->getMessage()]);
        }

        $cancelledCount = DB::transaction(function () use ($session): int {
            $nowUtc = now()->utc();
            if ($session->revoked_at === null) {
                $session->update(['revoked_at' => $nowUtc]);
            }

            $noActiveSessionLeft = PublicScanSession::activeLatest($nowUtc) === null;
            $reason = 'Sesi scan publik diakhiri oleh operator sebelum pemeriksaan dimulai.';

            $queuedScanIds = Scan::query()
                ->where('trigger', 'manual')
                ->where('status', 'queued')
                ->get(['id', 'configuration'])
                ->filter(static fn (Scan $scan): bool => is_array($scan->configuration)
                    && ($scan->configuration['mode'] ?? null) === 'public'
                    && (($scan->configuration['public_session_id'] ?? null) === $session->id || $noActiveSessionLeft))
                ->pluck('id')
                ->all();

            $cancelled = 0;
            if ($queuedScanIds !== []) {
                $cancelled = Scan::query()
                    ->whereIn('id', $queuedScanIds)
                    ->where('status', 'queued')
                    ->update([
                        'status' => 'cancelled',
                        'finished_at' => $nowUtc,
                        'failure_reason' => $reason,
                    ]);
            }

            if (Schema::hasTable('availability_checks')) {
                $availQuery = AvailabilityCheck::query()
                    ->where('trigger', 'manual')
                    ->where('status', 'queued');
                if (! $noActiveSessionLeft) {
                    $availQuery->where('public_session_id', $session->id);
                }
                $availQuery->update([
                    'status' => 'cancelled',
                    'classification' => 'inconclusive',
                    'finished_at' => $nowUtc,
                    'reason' => $reason,
                ]);
            }

            if (Schema::hasTable('certificate_checks')) {
                $certQuery = CertificateCheck::query()
                    ->where('trigger', 'manual')
                    ->where('status', 'queued');
                if (! $noActiveSessionLeft) {
                    $certQuery->where('public_session_id', $session->id);
                }
                $certQuery->update([
                    'status' => 'cancelled',
                    'classification' => 'inconclusive',
                    'finished_at' => $nowUtc,
                    'reason' => $reason,
                ]);
            }

            return $cancelled;
        });

        $suffix = $cancelledCount > 0
            ? " {$cancelledCount} scan manual yang masih dalam antrean langsung dibatalkan."
            : ' Scan baru dan antrean yang belum mulai akan dibatalkan sebelum DNS.';

        return redirect()->back()->with(
            'status',
            'Sesi scan publik diakhiri.'.$suffix
        );
    }
}
