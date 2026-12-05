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
        try {
            $dispatcher->dispatch($target, $request->user(), 'manual');
        } catch (DomainException $exception) {
            throw ValidationException::withMessages(['scan' => $exception->getMessage()]);
        }

        return redirect()->route('targets.show', $target)
            ->with('status', 'Scan publik masuk antrean. Jalankan worker queue untuk memprosesnya.');
    }
}
