<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Health\AvailabilityCheckDispatcher;
use App\Health\CertificateCheckDispatcher;
use App\Models\Target;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class TargetHealthCheckController extends Controller
{
    public function storeAvailability(Request $request, Target $target, AvailabilityCheckDispatcher $dispatcher): RedirectResponse
    {
        $rawPath = $request->input('path');
        $path = is_string($rawPath) && trim($rawPath) !== '' ? trim($rawPath) : null;

        try {
            $check = $dispatcher->dispatch($target, $request->user(), 'manual', $path);
        } catch (DomainException $exception) {
            throw ValidationException::withMessages(['availability' => $exception->getMessage()]);
        }

        return redirect()->route('targets.show', $target)
            ->with('status', 'Pemeriksaan ketersediaan (B03) untuk '.$check->target_url.' masuk antrean. Worker queue akan memprosesnya.');
    }

    public function storeCertificate(Request $request, Target $target, CertificateCheckDispatcher $dispatcher): RedirectResponse
    {
        try {
            $check = $dispatcher->dispatch($target, $request->user(), 'manual');
        } catch (DomainException $exception) {
            throw ValidationException::withMessages(['certificate' => $exception->getMessage()]);
        }

        return redirect()->route('targets.show', $target)
            ->with('status', 'Pemeriksaan sertifikat TLS (B04) untuk host '.$check->host_snapshot.' masuk antrean. Worker queue akan memprosesnya.');
    }
}
