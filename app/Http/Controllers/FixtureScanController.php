<?php

namespace App\Http\Controllers;

use App\Models\Target;
use App\Scanning\FixtureScanDispatcher;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class FixtureScanController extends Controller
{
    public function store(Request $request, Target $target, FixtureScanDispatcher $dispatcher): RedirectResponse
    {
        try {
            $dispatcher->dispatch($target, $request->user(), 'manual');
        } catch (DomainException $exception) {
            throw ValidationException::withMessages(['scan' => $exception->getMessage()]);
        }

        return redirect()->route('targets.show', $target)
            ->with('status', 'Scan fixture masuk antrean. Jalankan worker queue untuk memprosesnya.');
    }
}
