<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\PublicScheduleRun;
use App\Models\PublicScheduleSetting;
use App\Scanning\DatasetGuard;
use App\Scanning\PublicDailyScheduler;
use App\Scanning\PublicPilotGate;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class PublicScheduleController extends Controller
{
    public const RISK_TEXT = 'Saya memahami T05-publik (isolasi egress OS penuh) tetap BLOCKED, dan menyetujui operasi jadwal scan publik otomatis sekali sehari tanpa operator untuk seluruh target aktif beserta halaman terdaftar dalam cakupan domain resmi hingga tanggal berakhir izin.';

    public function show(DatasetGuard $dataset, PublicPilotGate $gate, PublicDailyScheduler $scheduler): View
    {
        $isPublicDataset = $dataset->diagnose('public') === null;
        $tablesReady = Schema::hasTable('public_schedule_settings') && Schema::hasTable('public_schedule_runs');

        $contractIssues = $isPublicDataset ? $gate->scheduledContractIssues() : ['Dataset saat ini adalah mode fixture sintetis; jadwal publik otomatis tidak tersedia.'];
        $contract = $isPublicDataset ? $gate->scheduledContract() : null;
        $approvedDomains = $isPublicDataset ? $gate->approvedDomains() : [];

        $setting = $tablesReady
            ? PublicScheduleSetting::current()
            : new PublicScheduleSetting(['id' => 1, 'is_enabled' => false, 'run_time_wib' => '02:00', 'version' => 0]);

        $recentRuns = $tablesReady
            ? PublicScheduleRun::query()->orderByDesc('scheduled_date_wib')->limit(14)->get()
            : collect();

        $latestRun = $recentRuns->first();
        $nowWib = CarbonImmutable::now('Asia/Jakarta');
        $todayWib = $nowWib->format('Y-m-d');
        $alreadyRecordedToday = $tablesReady
            && PublicScheduleRun::query()->where('scheduled_date_wib', $todayWib)->exists();

        $eligibleTargets = $isPublicDataset ? $scheduler->eligibleTargets($approvedDomains) : [];
        $activeTargetCount = count($eligibleTargets);
        $activePageCount = 0;
        foreach ($eligibleTargets as $target) {
            $activePageCount += count($target->registeredPages());
        }

        $worstCaseHttp = $activePageCount * 2;
        $worstCaseTls = $activeTargetCount;
        $nextRunAtWib = ($isPublicDataset && $contractIssues === [] && $tablesReady)
            ? $setting->nextRunAtWib($nowWib, $alreadyRecordedToday)
            : null;

        $denialReason = null;
        if (! $isPublicDataset) {
            $denialReason = 'Dataset saat ini adalah mode fixture sintetis; Jadwal Otomatis publik hanya tersedia pada dataset publik.';
        } elseif (! $tablesReady) {
            $denialReason = 'Skema tabel Jadwal Otomatis belum dimigrasikan pada database aktif ini.';
        } elseif ($contractIssues !== []) {
            $denialReason = $contractIssues[0];
        }

        return view('schedule.index', [
            'isPublicDataset' => $isPublicDataset,
            'tablesReady' => $tablesReady,
            'denialReason' => $denialReason,
            'contractIssues' => $contractIssues,
            'contract' => $contract,
            'approvedDomains' => $approvedDomains,
            'setting' => $setting,
            'latestRun' => $latestRun,
            'recentRuns' => $recentRuns,
            'nextRunAtWib' => $nextRunAtWib,
            'nowWib' => $nowWib,
            'activeTargetCount' => $activeTargetCount,
            'activePageCount' => $activePageCount,
            'worstCaseHttp' => $worstCaseHttp,
            'worstCaseTls' => $worstCaseTls,
            'riskText' => self::RISK_TEXT,
            'triggerWindowMinutes' => PublicScheduleSetting::TRIGGER_WINDOW_MINUTES,
        ]);
    }

    public function update(Request $request, DatasetGuard $dataset, PublicPilotGate $gate): RedirectResponse
    {
        if ($dataset->diagnose('public') !== null) {
            throw ValidationException::withMessages([
                'schedule' => 'Jadwal Otomatis publik hanya dapat diubah pada dataset publik.',
            ]);
        }

        if (! Schema::hasTable('public_schedule_settings')) {
            throw ValidationException::withMessages([
                'schedule' => 'Skema tabel Jadwal Otomatis belum dimigrasikan pada database aktif ini.',
            ]);
        }

        $validated = $request->validate([
            'version' => ['required', 'integer', 'min:0'],
            'is_enabled' => ['nullable', 'boolean'],
            'run_time_wib' => ['required', 'string', 'regex:/\A([01]\d|2[0-3]):([0-5]\d)\z/'],
            'authorized_until_date' => ['nullable', 'date_format:Y-m-d'],
            'unattended_risk_accepted' => ['nullable', 'boolean'],
        ], [
            'run_time_wib.regex' => 'Jam jadwal WIB harus berformat JJ:MM (00:00 sampai 23:59).',
            'authorized_until_date.date_format' => 'Tanggal berakhir izin harus berformat YYYY-MM-DD.',
        ]);

        $enable = (bool) ($validated['is_enabled'] ?? false);
        $riskAccepted = (bool) ($validated['unattended_risk_accepted'] ?? false);
        $version = (int) $validated['version'];
        $runTimeWib = (string) $validated['run_time_wib'];
        $rawDate = is_string($validated['authorized_until_date'] ?? null) ? $validated['authorized_until_date'] : null;

        $authorizedUntilUtc = null;
        $approvalReference = null;

        if ($enable) {
            $issues = $gate->scheduledContractIssues();
            $contract = $gate->scheduledContract();
            if ($issues !== [] || $contract === null) {
                throw ValidationException::withMessages([
                    'schedule' => $issues[0] ?? 'Kontrak izin jadwal harian tanpa operator tidak valid.',
                ]);
            }

            if (! $riskAccepted) {
                throw ValidationException::withMessages([
                    'unattended_risk_accepted' => 'Persetujuan risiko operasi terjadwal tanpa operator wajib dicentang untuk mengaktifkan Jadwal Otomatis.',
                ]);
            }

            if ($rawDate === null || $rawDate === '') {
                throw ValidationException::withMessages([
                    'authorized_until_date' => 'Tanggal berakhir izin wajib diisi saat mengaktifkan Jadwal Otomatis.',
                ]);
            }

            $todayWib = CarbonImmutable::now('Asia/Jakarta')->startOfDay();
            $chosenWib = CarbonImmutable::createFromFormat('!Y-m-d', $rawDate, 'Asia/Jakarta');
            if (! $chosenWib instanceof CarbonImmutable) {
                throw ValidationException::withMessages([
                    'authorized_until_date' => 'Tanggal berakhir izin tidak valid.',
                ]);
            }

            $maxDateWib = $todayWib->addDays($contract['max_days']);
            if ($chosenWib->lessThan($todayWib)) {
                throw ValidationException::withMessages([
                    'authorized_until_date' => 'Tanggal berakhir izin tidak boleh di masa lalu (WIB).',
                ]);
            }

            if ($chosenWib->greaterThan($maxDateWib)) {
                throw ValidationException::withMessages([
                    'authorized_until_date' => "Tanggal berakhir izin melebihi batas kontrak ({$contract['max_days']} hari, maks {$maxDateWib->format('Y-m-d')} WIB).",
                ]);
            }

            $authorizedUntilUtc = $chosenWib->endOfDay()->utc();
            $approvalReference = $contract['reference'];
        } elseif ($rawDate !== null && $rawDate !== '') {
            $parsed = CarbonImmutable::createFromFormat('!Y-m-d', $rawDate, 'Asia/Jakarta');
            if ($parsed instanceof CarbonImmutable) {
                $authorizedUntilUtc = $parsed->endOfDay()->utc();
            }
        }

        $actor = $request->user();
        $actorIdentifier = $actor ? ($actor->email.' (#'.$actor->id.')') : 'operator';

        $payload = [
            'is_enabled' => $enable,
            'run_time_wib' => $runTimeWib,
            'authorized_until' => $authorizedUntilUtc,
            'unattended_risk_accepted' => $enable ? true : false,
            'unattended_risk_text' => $enable ? self::RISK_TEXT : null,
            'approval_reference' => $approvalReference,
            'updated_by_user_id' => $actor?->id,
            'updated_by_identifier' => $actorIdentifier,
        ];

        $saved = DB::transaction(function () use ($version, $payload): bool {
            $exists = PublicScheduleSetting::query()->whereKey(PublicScheduleSetting::SINGLETON_ID)->exists();
            if (! $exists) {
                if ($version !== 0) {
                    return false;
                }

                try {
                    PublicScheduleSetting::query()->create([
                        'id' => PublicScheduleSetting::SINGLETON_ID,
                        ...$payload,
                        'version' => 1,
                    ]);

                    return true;
                } catch (UniqueConstraintViolationException) {
                    return false;
                }
            }

            return PublicScheduleSetting::query()
                ->whereKey(PublicScheduleSetting::SINGLETON_ID)
                ->where('version', $version)
                ->update([
                    ...$payload,
                    'version' => DB::raw('version + 1'),
                ]) === 1;
        });

        if (! $saved) {
            throw ValidationException::withMessages([
                'version' => 'Pengaturan jadwal telah berubah oleh permintaan lain. Muat ulang halaman dan periksa kembali.',
            ]);
        }

        $message = $enable
            ? "Jadwal Otomatis diaktifkan untuk pukul {$runTimeWib} WIB (berlaku s.d. {$rawDate} WIB). Scheduler dan queue worker tetap harus dijalankan terpisah."
            : 'Jadwal Otomatis dinonaktifkan. Tidak ada siklus scan otomatis yang akan dijadwalkan.';

        return redirect()->route('public-schedule.show')->with('status', $message);
    }
}
