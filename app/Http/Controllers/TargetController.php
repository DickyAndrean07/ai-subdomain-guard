<?php

namespace App\Http\Controllers;

use App\Models\PublicScanSession;
use App\Models\Target;
use App\Network\SameHostRedirectSuggestion;
use App\Network\TargetEntryPolicy;
use App\Scanning\DatasetGuard;
use App\Scanning\PublicPilotGate;
use DomainException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class TargetController extends Controller
{
    public function index(): View
    {
        return view('targets.index', [
            'targets' => Target::orderBy('host')->get(),
            ...$this->publicUiContext(),
        ]);
    }

    public function create(): View
    {
        return view('targets.form');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'host' => ['required', 'string', 'max:512'],
            'label' => ['nullable', 'string', 'max:255'],
            'scope_notes' => ['nullable', 'string', 'max:10000'],
        ]);

        try {
            $parsed = (new TargetEntryPolicy)->parseTargetInput($data['host']);
        } catch (DomainException $exception) {
            throw ValidationException::withMessages(['host' => $exception->getMessage()]);
        }

        $data['host'] = $parsed['host'];
        $data['path'] = $parsed['path'];
        Validator::make($data, ['host' => ['unique:targets,host']])->validate();
        $data['is_active'] = false;
        try {
            $target = Target::create($data);
        } catch (UniqueConstraintViolationException $exception) {
            $connection = (new Target)->getConnection();
            if ($exception->getConnectionName() !== $connection->getName()
                || $connection->getDriverName() !== 'sqlite'
                || ! str_ends_with($exception->getPrevious()?->getMessage() ?? '', 'UNIQUE constraint failed: targets.host')) {
                throw $exception;
            }

            throw ValidationException::withMessages(['host' => __('validation.unique', ['attribute' => 'host'])]);
        }

        return redirect()->route('targets.show', $target)->with('status', 'Target ditambahkan dalam keadaan nonaktif.');
    }

    public function show(Target $target): View
    {
        $publicContext = $this->publicUiContext();
        $isPublicDataset = $publicContext['isPublicDataset'];
        $latestScan = $target->scans()->latest()->first();

        return view('targets.show', [
            'target' => $target,
            'latestScan' => $latestScan,
            'redirectSuggestion' => (new SameHostRedirectSuggestion)->suggest($target, $latestScan),
            'hasActiveScan' => $target->scans()->whereIn('status', ['queued', 'running'])->exists(),
            'targetInPublicScope' => $isPublicDataset
                ? app(PublicPilotGate::class)->isHostWithinConfiguredScope($target->host)
                : false,
            ...$publicContext,
        ]);
    }

    public function edit(Target $target): View
    {
        return view('targets.form', compact('target'));
    }

    public function update(Request $request, Target $target): RedirectResponse
    {
        $data = $request->validate([
            'version' => ['required', 'integer', 'min:0'],
            'path' => ['sometimes', 'nullable', 'string', 'max:512'],
            'label' => ['nullable', 'string', 'max:255'],
            'scope_notes' => [$target->is_active ? 'required' : 'nullable', 'string', 'max:10000', 'regex:/\S/u'],
        ], [
            'scope_notes.required' => 'Catatan scope dan persetujuan wajib diisi untuk target aktif.',
            'scope_notes.regex' => 'Catatan scope dan persetujuan tidak boleh hanya berisi spasi.',
        ]);

        if (array_key_exists('path', $data)) {
            try {
                $data['path'] = (new TargetEntryPolicy)->normalizePathForHost($data['path'], $target->host);
            } catch (DomainException $exception) {
                throw ValidationException::withMessages(['path' => $exception->getMessage()]);
            }
        }

        $version = $data['version'];
        unset($data['version']);
        $query = Target::whereKey($target->id)->where('version', $version);
        if (array_key_exists('scope_notes', $data) && ($data['scope_notes'] === null || $data['scope_notes'] === '')) {
            $query->where('is_active', false);
        }

        if (! $query->update([...$data, 'version' => DB::raw('version + 1')])) {
            throw ValidationException::withMessages(['version' => 'Target telah berubah. Muat ulang dan periksa kembali.']);
        }

        return redirect()->route('targets.show', $target)->with('status', 'Metadata target diperbarui.');
    }

    public function applyRedirectPath(Request $request, Target $target): RedirectResponse
    {
        $validated = $request->validate([
            'version' => ['required', 'integer', 'min:0'],
            'scan_id' => ['required', 'integer', 'min:1'],
        ]);

        $scan = $target->scans()->find((int) $validated['scan_id']);
        $suggestion = (new SameHostRedirectSuggestion)->suggest($target, $scan);
        if ($suggestion === null) {
            throw ValidationException::withMessages([
                'path' => 'Tidak ada saran redirect HTTPS pada host yang sama yang valid dari scan tersebut.',
            ]);
        }

        if (! Target::whereKey($target->id)
            ->where('version', (int) $validated['version'])
            ->update([
                'path' => $suggestion['path'],
                'version' => DB::raw('version + 1'),
            ])) {
            throw ValidationException::withMessages([
                'version' => 'Target telah berubah. Muat ulang dan periksa kembali.',
            ]);
        }

        return redirect()->route('targets.show', $target)->with(
            'status',
            'Halaman utama target diperbarui ke '.$suggestion['url'].'. Belum menjalankan scan ulang.'
        );
    }

    public function activate(Request $request, Target $target): RedirectResponse
    {
        $version = $request->validate(['version' => ['required', 'integer', 'min:0']])['version'];
        Validator::make(['scope_notes' => $target->scope_notes], [
            'scope_notes' => ['required', 'string', 'regex:/\S/u'],
        ], ['scope_notes.required' => 'Catatan scope dan persetujuan wajib diisi sebelum aktivasi.',
            'scope_notes.regex' => 'Catatan scope dan persetujuan wajib diisi sebelum aktivasi.',
        ])->validate();

        if (! Target::whereKey($target->id)->where('version', $version)->where('is_active', false)->where('scope_notes', $target->scope_notes)->update(['is_active' => true, 'version' => DB::raw('version + 1')])) {
            throw ValidationException::withMessages(['version' => 'Target telah berubah. Muat ulang dan periksa kembali.']);
        }

        return redirect()->route('targets.show', $target)->with('status', 'Target diaktifkan. Aktivasi bukan izin melakukan crawl.');
    }

    public function destroy(Request $request, Target $target): RedirectResponse
    {
        $version = $request->validate(['version' => ['required', 'integer', 'min:0']])['version'];
        if (! Target::whereKey($target->id)->where('version', $version)->where('is_active', true)->update(['is_active' => false, 'version' => DB::raw('version + 1')])) {
            throw ValidationException::withMessages(['version' => 'Target telah berubah. Muat ulang dan periksa kembali.']);
        }

        return redirect()->route('targets.show', $target)->with('status', 'Target dinonaktifkan. Riwayat tetap tersimpan.');
    }

    /**
     * @return array{
     *     isPublicDataset: bool,
     *     activePublicSession: PublicScanSession|null,
     *     publicScopeDomains: list<string>,
     *     publicPreSessionIssues: list<string>,
     *     publicMaxSessionMinutes: int
     * }
     */
    private function publicUiContext(): array
    {
        $isPublicDataset = app(DatasetGuard::class)->diagnose('public') === null;
        if (! $isPublicDataset) {
            return [
                'isPublicDataset' => false,
                'activePublicSession' => null,
                'publicScopeDomains' => [],
                'publicPreSessionIssues' => [],
                'publicMaxSessionMinutes' => PublicPilotGate::MAX_SESSION_MINUTES,
            ];
        }

        $gate = app(PublicPilotGate::class);

        return [
            'isPublicDataset' => true,
            'activePublicSession' => $gate->activeRiskAcceptedSession(),
            'publicScopeDomains' => $gate->approvedDomains(),
            'publicPreSessionIssues' => $gate->domainScopePreSessionIssues(),
            'publicMaxSessionMinutes' => $gate->maxSessionMinutes(),
        ];
    }
}
