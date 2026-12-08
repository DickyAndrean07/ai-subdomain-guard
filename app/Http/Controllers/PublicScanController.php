<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\PublicScanSession;
use App\Models\Target;
use App\Network\TargetEntryPolicy;
use App\Scanning\PublicPilotGate;
use App\Scanning\PublicScanDispatcher;
use App\Scanning\PublicScanSessionActivator;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class PublicScanController extends Controller
{
    public function store(
        Request $request,
        Target $target,
        PublicScanDispatcher $dispatcher,
        PublicPilotGate $gate,
        PublicScanSessionActivator $activator,
    ): RedirectResponse {
        $rawPath = $request->input('path');
        $path = is_string($rawPath) && trim($rawPath) !== '' ? trim($rawPath) : null;

        $activatedSession = null;
        if ($request->boolean('activate_session')) {
            $this->preValidateTargetAndPath($target, $path, $gate);
            if ($gate->activeRiskAcceptedSession() === null) {
                $activatedSession = $activator->activateFromRequest($request, $request->user(), 'scan');
            }
        }

        try {
            $scan = $dispatcher->dispatch($target, $request->user(), 'manual', $path);
        } catch (DomainException $exception) {
            $prefix = $activatedSession instanceof PublicScanSession
                ? 'Sesi scan publik berhasil diaktifkan hingga '.$activatedSession->ends_at->timezone('Asia/Jakarta')->format('d/m/Y H.i').' WIB, tetapi scan gagal diantrekan: '
                : '';

            throw ValidationException::withMessages(['scan' => $prefix.$exception->getMessage()]);
        }

        $url = 'https://'.$target->host.($scan->configuration['target_path'] ?? $target->normalizedPath());
        $sessionNote = $activatedSession instanceof PublicScanSession
            ? 'Sesi aktif s.d. '.$activatedSession->ends_at->timezone('Asia/Jakarta')->format('d/m/Y H.i').' WIB dan '
            : '';

        return redirect()->route('targets.show', $target)
            ->with('status', $sessionNote.'Scan terpadu (indikasi judol/SEO spam + ketersediaan akses untuk '.$url.' serta sertifikat SSL/TLS sekali untuk host '.$target->host.') masuk antrean. Worker queue akan memprosesnya.');
    }

    public function storeAll(
        Request $request,
        Target $target,
        PublicScanDispatcher $dispatcher,
        PublicPilotGate $gate,
        PublicScanSessionActivator $activator,
    ): RedirectResponse {
        $activatedSession = null;
        if ($request->boolean('activate_session')) {
            $this->preValidateTargetAndPath($target, null, $gate);
            if ($gate->activeRiskAcceptedSession() === null) {
                $activatedSession = $activator->activateFromRequest($request, $request->user(), 'scan');
            }
        }

        try {
            $result = $dispatcher->dispatchAllRegisteredPages($target, $request->user(), 'manual');
        } catch (DomainException $exception) {
            $prefix = $activatedSession instanceof PublicScanSession
                ? 'Sesi scan publik berhasil diaktifkan hingga '.$activatedSession->ends_at->timezone('Asia/Jakarta')->format('d/m/Y H.i').' WIB, tetapi scan gagal diantrekan: '
                : '';

            throw ValidationException::withMessages(['scan' => $prefix.$exception->getMessage()]);
        }

        $queuedCount = count($result['queued']);
        $skippedCount = count($result['skipped_paths']);
        $total = $result['total_pages'];

        $sessionNote = $activatedSession instanceof PublicScanSession
            ? 'Sesi aktif s.d. '.$activatedSession->ends_at->timezone('Asia/Jakarta')->format('d/m/Y H.i').' WIB dan '
            : '';

        $message = $skippedCount > 0
            ? "{$sessionNote}{$queuedCount} dari {$total} halaman terdaftar masuk antrean scan terpadu (indikasi judol & ketersediaan akses per halaman, sertifikat SSL/TLS sekali untuk host {$target->host}; {$skippedCount} halaman sudah antre/berjalan)."
            : "{$sessionNote}{$queuedCount} halaman terdaftar masuk antrean scan terpadu (indikasi judol & ketersediaan akses per halaman, sertifikat SSL/TLS sekali untuk host {$target->host}). Worker queue akan memprosesnya satu per satu.";

        return redirect()->route('targets.show', $target)->with('status', $message);
    }

    private function preValidateTargetAndPath(Target $target, ?string $path, PublicPilotGate $gate): void
    {
        if (! $target->is_active) {
            throw ValidationException::withMessages(['scan' => 'Target harus aktif sebelum scan publik dijadwalkan.']);
        }

        if (! $gate->isHostWithinConfiguredScope($target->host)) {
            throw ValidationException::withMessages(['scan' => 'Host '.$target->host.' berada di luar cakupan domain publik yang disetujui.']);
        }

        if ($path !== null) {
            try {
                $validatedPath = (new TargetEntryPolicy)->assertValidPath($path);
            } catch (DomainException $exception) {
                throw ValidationException::withMessages(['scan' => $exception->getMessage()]);
            }

            $registeredPaths = array_column($target->registeredPages(), 'path');
            if (! in_array($validatedPath, $registeredPaths, true)) {
                throw ValidationException::withMessages(['scan' => 'Path yang diminta belum terdaftar pada target ini.']);
            }
        }
    }
}
