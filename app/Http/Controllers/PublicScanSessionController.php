<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\PublicScanSession;
use App\Scanning\DatasetGuard;
use App\Scanning\PublicScanSessionActivator;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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

        if ($session->revoked_at === null) {
            $session->update(['revoked_at' => now()->utc()]);
        }

        return redirect()->back()->with(
            'status',
            'Sesi scan publik diakhiri. Scan baru dan antrean yang belum mulai akan dibatalkan sebelum DNS.'
        );
    }
}
