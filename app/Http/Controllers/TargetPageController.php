<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Target;
use App\Models\TargetPage;
use App\Network\TargetEntryPolicy;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class TargetPageController extends Controller
{
    public const MAX_EXTRA_PAGES_PER_TARGET = 20;

    public function store(Request $request, Target $target): RedirectResponse
    {
        $validated = $request->validate([
            'path' => ['required', 'string', 'max:512'],
            'label' => ['nullable', 'string', 'max:255'],
        ], [
            'path.required' => 'Path atau URL HTTPS halaman wajib diisi.',
        ]);

        try {
            $path = (new TargetEntryPolicy)->normalizePathForHost($validated['path'], $target->host);
        } catch (DomainException $exception) {
            throw ValidationException::withMessages(['page_path' => $exception->getMessage()]);
        }

        if ($path === $target->normalizedPath()) {
            throw ValidationException::withMessages([
                'page_path' => 'Path ini sudah terdaftar sebagai halaman utama target.',
            ]);
        }

        if ($target->pages()->where('path', $path)->exists()) {
            throw ValidationException::withMessages([
                'page_path' => 'Path ini sudah terdaftar pada daftar halaman target.',
            ]);
        }

        if ($target->pages()->count() >= self::MAX_EXTRA_PAGES_PER_TARGET) {
            throw ValidationException::withMessages([
                'page_path' => 'Batas maksimal '.self::MAX_EXTRA_PAGES_PER_TARGET.' halaman tambahan per target telah tercapai.',
            ]);
        }

        $label = isset($validated['label']) && trim($validated['label']) !== ''
            ? trim($validated['label'])
            : null;

        TargetPage::query()->create([
            'target_id' => $target->id,
            'path' => $path,
            'label' => $label,
        ]);

        return redirect()->route('targets.show', $target)
            ->with('status', 'Halaman https://'.$target->host.$path.' ditambahkan ke target.');
    }

    public function destroy(Target $target, TargetPage $page): RedirectResponse
    {
        if ((int) $page->target_id !== (int) $target->getKey()) {
            abort(404);
        }

        $removedPath = $page->path;
        $page->delete();

        return redirect()->route('targets.show', $target)
            ->with('status', 'Halaman '.$removedPath.' dihapus dari daftar target. Riwayat scan lama tetap tersimpan.');
    }
}
