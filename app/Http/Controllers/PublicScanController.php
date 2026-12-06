<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Target;
use App\Scanning\PublicScanDispatcher;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class PublicScanController extends Controller
{
    public function store(Request $request, Target $target, PublicScanDispatcher $dispatcher): RedirectResponse
    {
        $rawPath = $request->input('path');
        $path = is_string($rawPath) && trim($rawPath) !== '' ? trim($rawPath) : null;

        try {
            $scan = $dispatcher->dispatch($target, $request->user(), 'manual', $path);
        } catch (DomainException $exception) {
            throw ValidationException::withMessages(['scan' => $exception->getMessage()]);
        }

        $url = 'https://'.$target->host.($scan->configuration['target_path'] ?? $target->normalizedPath());

        return redirect()->route('targets.show', $target)
            ->with('status', 'Scan terpadu (judol/SEO spam + B03 untuk '.$url.' serta B04 sekali untuk host '.$target->host.') masuk antrean. Worker queue akan memprosesnya.');
    }

    public function storeAll(Request $request, Target $target, PublicScanDispatcher $dispatcher): RedirectResponse
    {
        try {
            $result = $dispatcher->dispatchAllRegisteredPages($target, $request->user(), 'manual');
        } catch (DomainException $exception) {
            throw ValidationException::withMessages(['scan' => $exception->getMessage()]);
        }

        $queuedCount = count($result['queued']);
        $skippedCount = count($result['skipped_paths']);
        $total = $result['total_pages'];

        $message = $skippedCount > 0
            ? "{$queuedCount} dari {$total} halaman terdaftar masuk antrean scan terpadu (judol + B03 per halaman, B04 sekali untuk host {$target->host}; {$skippedCount} halaman sudah antre/berjalan)."
            : "{$queuedCount} halaman terdaftar masuk antrean scan terpadu (judol + B03 per halaman, B04 sekali untuk host {$target->host}). Worker queue akan memprosesnya satu per satu.";

        return redirect()->route('targets.show', $target)->with('status', $message);
    }
}
