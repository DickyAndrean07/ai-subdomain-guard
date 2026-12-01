<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Exceptions\FindingReviewConflict;
use App\Models\Finding;
use App\Models\User;
use App\Scanning\FindingReviewService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class FindingReviewController extends Controller
{
    public function store(Request $request, Finding $finding, FindingReviewService $service): RedirectResponse
    {
        $data = $request->validate([
            'to_status' => ['required', 'string', 'max:32'],
            'note' => ['required', 'string', 'max:2000', 'regex:/\S/u'],
        ]);
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        try {
            $service->transition($finding, $data['to_status'], $data['note'], $actor);
        } catch (FindingReviewConflict $exception) {
            return back()->withErrors(['review' => $exception->getMessage()])->setStatusCode(409);
        } catch (\InvalidArgumentException $exception) {
            return back()->withErrors(['review' => $exception->getMessage()])->setStatusCode(422);
        }

        return back()->with('status', 'Review finding tersimpan.');
    }
}
