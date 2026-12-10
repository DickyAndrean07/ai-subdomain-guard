<?php

namespace App\Http\Controllers;

use App\Models\AvailabilityCheck;
use App\Models\CertificateCheck;
use App\Models\Finding;
use App\Models\IncidentContact;
use App\Models\PublicScanSession;
use App\Models\Target;
use App\Network\SameHostRedirectSuggestion;
use App\Network\TargetEntryPolicy;
use App\Scanning\DatasetGuard;
use App\Scanning\PublicPilotGate;
use App\Support\ServiceCategory;
use App\Support\WhatsAppReportLinkBuilder;
use DomainException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TargetController extends Controller
{
    public function index(Request $request): View
    {
        $rawCategory = $request->query('category');
        $selectedCategory = null;
        if (is_string($rawCategory)) {
            if ($rawCategory === ServiceCategory::UNCATEGORIZED_KEY || ServiceCategory::find($rawCategory) !== null) {
                $selectedCategory = $rawCategory;
            }
        }

        $rawSearch = $request->query('q');
        $searchQuery = is_string($rawSearch) ? trim($rawSearch) : '';

        $totalTargetCount = Target::count();
        $rawCategoryCounts = Target::query()
            ->selectRaw('service_category, count(*) as total')
            ->groupBy('service_category')
            ->get();

        $countsByKey = [];
        $uncategorizedCount = 0;
        foreach ($rawCategoryCounts as $row) {
            $rawKey = $row->getAttribute('service_category');
            $total = (int) $row->getAttribute('total');
            if (is_string($rawKey) && ServiceCategory::find($rawKey) !== null) {
                $countsByKey[$rawKey] = ($countsByKey[$rawKey] ?? 0) + $total;
            } else {
                $uncategorizedCount += $total;
            }
        }

        $activeCats = [];
        $emptyCats = [];
        foreach (ServiceCategory::all() as $cat) {
            $count = $countsByKey[$cat['key']] ?? 0;
            $item = [...$cat, 'count' => $count];
            if ($count > 0) {
                $activeCats[] = $item;
            } else {
                $emptyCats[] = $item;
            }
        }
        usort($activeCats, static fn (array $a, array $b): int => $b['count'] <=> $a['count'] ?: strcmp($a['label'], $b['label']));
        if ($uncategorizedCount > 0 || $selectedCategory === ServiceCategory::UNCATEGORIZED_KEY) {
            $activeCats[] = [
                'key' => ServiceCategory::UNCATEGORIZED_KEY,
                'label' => ServiceCategory::UNCATEGORIZED_LABEL,
                'color' => ServiceCategory::UNCATEGORIZED_COLOR,
                'count' => $uncategorizedCount,
            ];
        }
        $categorySidebar = [...$activeCats, ...$emptyCats];

        $query = Target::with('pages:id,target_id,path')->orderBy('host');
        if ($selectedCategory === ServiceCategory::UNCATEGORIZED_KEY) {
            $query->where(function ($builder): void {
                $builder->whereNull('service_category')
                    ->orWhereNotIn('service_category', ServiceCategory::keys());
            });
        } elseif ($selectedCategory !== null) {
            $query->where('service_category', $selectedCategory);
        }

        if ($searchQuery !== '') {
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $searchQuery);
            $like = '%'.$escaped.'%';
            $query->where(function ($builder) use ($like): void {
                $builder->where('host', 'like', $like)
                    ->orWhere('label', 'like', $like);
            });
        }

        $selectedCategoryMeta = $selectedCategory === null
            ? ['label' => 'Semua Kategori', 'color' => '#ceed93']
            : ServiceCategory::metaFor($selectedCategory);

        return view('targets.index', [
            'targets' => $query->get(),
            'totalTargetCount' => $totalTargetCount,
            'categorySidebar' => $categorySidebar,
            'selectedCategory' => $selectedCategory,
            'selectedCategoryMeta' => $selectedCategoryMeta,
            'searchQuery' => $searchQuery,
        ]);
    }

    public function create(): View
    {
        return view('targets.form', [
            'serviceCategories' => ServiceCategory::all(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'host' => ['required', 'string', 'max:512'],
            'label' => ['nullable', 'string', 'max:255'],
            'service_category' => ['nullable', 'string', Rule::in(ServiceCategory::keys())],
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
        $publicContext = $this->publicUiContext($target->host);
        $isPublicDataset = $publicContext['isPublicDataset'];
        $target->load('pages');
        $latestScan = $target->scans()->latest('id')->first();

        $allScans = $target->scans()
            ->with('observations:id,scan_id,analysis_status')
            ->latest('id')
            ->get(['id', 'target_id', 'target_path', 'status', 'configuration', 'started_at', 'finished_at', 'created_at']);

        $latestEvaluatedScan = $allScans->first(
            static fn ($scan): bool => in_array($scan->status, ['completed', 'partial', 'failed'], true)
        );
        $judolSummary = ['label' => 'Belum dicek', 'state' => 'none'];
        if ($latestEvaluatedScan !== null) {
            $statuses = $latestEvaluatedScan->observations
                ->pluck('analysis_status')
                ->filter(static fn (mixed $value): bool => is_string($value) && $value !== '')
                ->values();
            if ($statuses->contains('suspicious_content')) {
                $judolSummary = ['label' => 'Terindikasi mencurigakan', 'state' => 'danger'];
            } elseif ($statuses->contains('no_signal') && ! $statuses->contains('inconclusive') && $latestEvaluatedScan->status === 'completed') {
                $judolSummary = ['label' => 'Tidak ada indikasi judol', 'state' => 'ok'];
            } elseif ($statuses->contains('no_signal')) {
                $judolSummary = ['label' => 'Sebagian belum pasti', 'state' => 'warn'];
            } else {
                $judolSummary = ['label' => 'Belum meyakinkan', 'state' => 'warn'];
            }
        }

        $latestByPath = [];
        $activeByPath = [];
        foreach ($allScans as $scan) {
            $scanPath = is_string($scan->getAttribute('target_path')) && $scan->getAttribute('target_path') !== ''
                ? (string) $scan->getAttribute('target_path')
                : (is_array($scan->configuration) && is_string($scan->configuration['target_path'] ?? null)
                    ? $scan->configuration['target_path']
                    : '/');
            if (! isset($latestByPath[$scanPath])) {
                $latestByPath[$scanPath] = $scan;
            }
            if (in_array($scan->status, ['queued', 'running'], true)) {
                $activeByPath[$scanPath] = true;
            }
        }

        $targetInPublicScope = $publicContext['targetInPublicScope'];

        $availabilityTableReady = Schema::hasTable('availability_checks');
        $certificateTableReady = Schema::hasTable('certificate_checks');

        $availabilityHistory = $availabilityTableReady
            ? $target->availabilityChecks()->latest('id')->limit(15)->get()
            : collect();
        $latestAvailabilityByPath = [];
        $activeAvailabilityByPath = [];
        foreach ($availabilityHistory as $check) {
            if (! isset($latestAvailabilityByPath[$check->target_path])) {
                $latestAvailabilityByPath[$check->target_path] = $check;
            }
            if (in_array($check->status, ['queued', 'running'], true)) {
                $activeAvailabilityByPath[$check->target_path] = true;
            }
        }
        $latestAvailabilityCheck = $availabilityHistory->first();

        $certificateHistory = $certificateTableReady
            ? $target->certificateChecks()->latest('id')->limit(10)->get()
            : collect();
        $latestCertificateCheck = $certificateHistory->first();
        $hasActiveCertificateCheck = $certificateTableReady
            && $target->certificateChecks()->whereIn('status', ['queued', 'running'])->exists();

        $contacts = IncidentContact::indexedByType();
        $waBuilder = new WhatsAppReportLinkBuilder;
        $availContact = $contacts[IncidentContact::TYPE_AVAILABILITY] ?? null;
        $certContact = $contacts[IncidentContact::TYPE_CERTIFICATE] ?? null;
        $judolContact = $contacts[IncidentContact::TYPE_JUDOL] ?? null;
        $contactDefs = IncidentContact::definitions();

        $registeredPages = [];
        $idlePageCount = 0;
        $activePageCount = 0;
        foreach ($target->registeredPages() as $page) {
            $hasActive = isset($activeByPath[$page['path']]);
            if ($hasActive) {
                $activePageCount++;
            } else {
                $idlePageCount++;
            }
            $pageAvail = $latestAvailabilityByPath[$page['path']] ?? null;
            $availWaUrl = $pageAvail instanceof AvailabilityCheck
                && in_array($pageAvail->classification, ['unreachable_from_probe', 'responding_with_error'], true)
                ? $waBuilder->forAvailability($availContact, $target, $pageAvail)
                : null;
            $registeredPages[] = [
                ...$page,
                'latest_scan' => $latestByPath[$page['path']] ?? null,
                'has_active_scan' => $hasActive,
                'latest_availability' => $pageAvail,
                'has_active_availability' => isset($activeAvailabilityByPath[$page['path']]),
                'availability_wa_url' => $availWaUrl,
                'availability_needs_report' => $pageAvail instanceof AvailabilityCheck
                    && in_array($pageAvail->classification, ['unreachable_from_probe', 'responding_with_error'], true),
            ];
        }

        $certNeedsReport = $latestCertificateCheck instanceof CertificateCheck
            && in_array($latestCertificateCheck->classification, ['expiring_soon', 'invalid'], true);
        $certWaUrl = $certNeedsReport
            ? $waBuilder->forCertificate($certContact, $target, $latestCertificateCheck)
            : null;
        $latestPendingFinding = Finding::needsReview()
            ->where('target_id', $target->id)
            ->with('latestOccurrence')
            ->latest('id')
            ->first();
        $judolWaUrl = $latestPendingFinding instanceof Finding
            ? $waBuilder->forJudol($judolContact, $target, $latestPendingFinding, $latestPendingFinding->latestOccurrence?->scan_id)
            : null;

        $healthGateDenialReason = null;
        if (! $isPublicDataset) {
            $healthGateDenialReason = 'Dataset saat ini adalah mode fixture sintetis; pemeriksaan ketersediaan akses dan sertifikat SSL/TLS publik dinonaktifkan.';
        } elseif (! $availabilityTableReady || ! $certificateTableReady) {
            $healthGateDenialReason = 'Skema tabel pemeriksaan ketersediaan akses dan sertifikat SSL/TLS belum dimigrasikan pada database aktif ini.';
        } elseif (! $target->is_active) {
            $healthGateDenialReason = 'Aktifkan target terlebih dahulu sebelum menjalankan pemeriksaan ketersediaan atau sertifikat TLS.';
        } elseif (! $targetInPublicScope) {
            $healthGateDenialReason = 'Host '.$target->host.' berada di luar cakupan domain publik yang disetujui sehingga pemeriksaan diblokir.';
        } elseif ($publicContext['activePublicSession'] === null) {
            $healthGateDenialReason = 'Aktifkan Sesi Scan Publik Terbatas terlebih dahulu sebelum menjalankan pemeriksaan ketersediaan atau sertifikat TLS.';
        }

        return view('targets.show', [
            'target' => $target,
            'latestScan' => $latestScan,
            'latestEvaluatedScan' => $latestEvaluatedScan,
            'judolSummary' => $judolSummary,
            'registeredPages' => $registeredPages,
            'idlePageCount' => $idlePageCount,
            'activePageCount' => $activePageCount,
            'redirectSuggestion' => (new SameHostRedirectSuggestion)->suggest($target, $latestScan),
            'hasActiveScan' => $activePageCount > 0,
            'targetInPublicScope' => $targetInPublicScope,
            'healthTablesReady' => $availabilityTableReady && $certificateTableReady,
            'healthGateDenialReason' => $healthGateDenialReason,
            'latestAvailabilityCheck' => $latestAvailabilityCheck,
            'availabilityHistory' => $availabilityHistory,
            'latestCertificateCheck' => $latestCertificateCheck,
            'certificateHistory' => $certificateHistory,
            'hasActiveCertificateCheck' => $hasActiveCertificateCheck,
            'certificateWarningThresholdDays' => CertificateCheck::EXPIRING_SOON_THRESHOLD_DAYS,
            'availabilityMaxAttempts' => AvailabilityCheck::MAX_ATTEMPTS,
            'waDivisions' => [
                'judol' => $judolContact?->displayDivision() ?? $contactDefs[IncidentContact::TYPE_JUDOL]['default_division'],
                'availability' => $availContact?->displayDivision() ?? $contactDefs[IncidentContact::TYPE_AVAILABILITY]['default_division'],
                'certificate' => $certContact?->displayDivision() ?? $contactDefs[IncidentContact::TYPE_CERTIFICATE]['default_division'],
            ],
            'judolNeedsReport' => $latestPendingFinding instanceof Finding,
            'judolWaUrl' => $judolWaUrl,
            'certNeedsReport' => $certNeedsReport,
            'certWaUrl' => $certWaUrl,
            ...$publicContext,
        ]);
    }

    public function edit(Target $target): View
    {
        return view('targets.form', [
            'target' => $target,
            'serviceCategories' => ServiceCategory::all(),
        ]);
    }

    public function update(Request $request, Target $target): RedirectResponse
    {
        $data = $request->validate([
            'version' => ['required', 'integer', 'min:0'],
            'path' => ['sometimes', 'nullable', 'string', 'max:512'],
            'label' => ['nullable', 'string', 'max:255'],
            'service_category' => ['sometimes', 'nullable', 'string', Rule::in(ServiceCategory::keys())],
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

        if (! $query->update([...$data, 'version' => DB::raw('version + 1')])) {
            throw ValidationException::withMessages(['version' => 'Target telah berubah. Muat ulang dan periksa kembali.']);
        }

        if (isset($data['path']) && is_string($data['path'])) {
            $target->pages()->where('path', $data['path'])->delete();
        }

        return redirect()->route('targets.show', $target)->with('status', 'Metadata target diperbarui.');
    }

    public function applyRedirectPath(Request $request, Target $target): RedirectResponse
    {
        $validated = $request->validate([
            'version' => ['required', 'integer', 'min:0'],
            'scan_id' => ['required', 'integer', 'min:1'],
            'return_to' => ['nullable', 'in:dashboard'],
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

        $target->pages()->where('path', $suggestion['path'])->delete();

        $statusMessage = 'Halaman utama target diperbarui ke '.$suggestion['url'].'. Belum menjalankan scan ulang.';

        if (($validated['return_to'] ?? null) === 'dashboard') {
            return redirect()->route('dashboard')->with('status', $statusMessage);
        }

        return redirect()->route('targets.show', $target)->with('status', $statusMessage);
    }

    public function activate(Request $request, Target $target): RedirectResponse
    {
        $version = $request->validate(['version' => ['required', 'integer', 'min:0']])['version'];

        if (! Target::whereKey($target->id)->where('version', $version)->where('is_active', false)->update(['is_active' => true, 'version' => DB::raw('version + 1')])) {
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
     *     publicMaxSessionMinutes: int,
     *     targetInPublicScope: bool
     * }
     */
    private function publicUiContext(?string $targetHost = null): array
    {
        $isPublicDataset = app(DatasetGuard::class)->diagnose('public') === null;
        if (! $isPublicDataset) {
            return [
                'isPublicDataset' => false,
                'activePublicSession' => null,
                'publicScopeDomains' => [],
                'publicPreSessionIssues' => [],
                'publicMaxSessionMinutes' => PublicPilotGate::MAX_SESSION_MINUTES,
                'targetInPublicScope' => false,
            ];
        }

        return [
            'isPublicDataset' => true,
            ...app(PublicPilotGate::class)->uiSnapshot($targetHost),
        ];
    }
}
