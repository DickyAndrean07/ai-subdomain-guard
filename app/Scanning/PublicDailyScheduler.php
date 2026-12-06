<?php

declare(strict_types=1);

namespace App\Scanning;

use App\Models\PublicScheduleRun;
use App\Models\PublicScheduleSetting;
use App\Models\Target;
use App\Network\PublicHostPolicy;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Once-daily WIB public scan scheduler (no catch-up, no duplicate per WIB date).
 *
 * Strictly gated by explicit unattended schedule contract (scheduled_daily) AND operator-configured
 * PublicScheduleSetting with bounded authorized_until expiry.
 */
final class PublicDailyScheduler
{
    public function __construct(
        private readonly PublicPilotGate $gate,
        private readonly DatasetGuard $dataset,
        private readonly PublicScanDispatcher $dispatcher,
    ) {}

    public function evaluate(?CarbonInterface $moment = null): ?PublicScheduleRun
    {
        if ($this->dataset->diagnose('public') !== null) {
            return null;
        }

        if (! Schema::hasTable('public_schedule_settings') || ! Schema::hasTable('public_schedule_runs')) {
            return null;
        }

        $setting = PublicScheduleSetting::query()->find(PublicScheduleSetting::SINGLETON_ID);
        if (! $setting instanceof PublicScheduleSetting || ! $setting->is_enabled) {
            return null;
        }

        $nowWib = ($moment ?? CarbonImmutable::now())->toImmutable()->timezone('Asia/Jakarta');
        $nowUtc = $nowWib->utc();
        $todayWib = $nowWib->format('Y-m-d');

        $setting->update(['last_evaluated_at' => $nowUtc]);

        if (PublicScheduleRun::query()->where('scheduled_date_wib', $todayWib)->exists()) {
            return null;
        }

        $slot = $setting->scheduledTimeTodayWib($nowWib);
        $windowEnd = $slot->addMinutes(PublicScheduleSetting::TRIGGER_WINDOW_MINUTES);

        if ($nowWib->lessThan($slot)) {
            return null;
        }

        if ($nowWib->greaterThanOrEqualTo($windowEnd)) {
            return $this->recordTerminalRun(
                $todayWib,
                $setting->run_time_wib,
                'missed',
                "Jadwal pukul {$setting->run_time_wib} WIB terlewat (jendela 15 menit berakhir pada {$windowEnd->format('H:i')} WIB; scheduler aktif pukul {$nowWib->format('H:i')} WIB). Siklus hari ini dilewati tanpa catch-up.",
                $nowUtc,
            );
        }

        $contractIssues = $this->gate->scheduledContractIssues();
        if ($contractIssues !== []) {
            return $this->recordTerminalRun(
                $todayWib,
                $setting->run_time_wib,
                'skipped',
                'Dilewati oleh gate kesiapan jadwal otomatis: '.$contractIssues[0],
                $nowUtc,
            );
        }

        if (! $setting->unattended_risk_accepted) {
            return $this->recordTerminalRun(
                $todayWib,
                $setting->run_time_wib,
                'skipped',
                'Dilewati: persetujuan risiko operasi terjadwal tanpa operator belum tercatat.',
                $nowUtc,
            );
        }

        if ($setting->authorized_until === null || $setting->authorized_until->lessThanOrEqualTo($nowUtc)) {
            return $this->recordTerminalRun(
                $todayWib,
                $setting->run_time_wib,
                'skipped',
                'Dilewati: izin jadwal otomatis telah kedaluwarsa. Perpanjang tanggal berakhir izin secara eksplisit di panel Jadwal Otomatis bila masih diperlukan.',
                $nowUtc,
            );
        }

        $contract = $this->gate->scheduledContract();
        $approvedDomains = $this->gate->approvedDomains();
        if ($contract === null || $approvedDomains === []) {
            return $this->recordTerminalRun(
                $todayWib,
                $setting->run_time_wib,
                'skipped',
                'Dilewati: kontrak jadwal harian atau cakupan domain publik tidak valid.',
                $nowUtc,
            );
        }

        $eligibleTargets = $this->eligibleTargets($approvedDomains);
        $targetCount = count($eligibleTargets);
        $pageCount = 0;
        foreach ($eligibleTargets as $target) {
            $pageCount += count($target->registeredPages());
        }

        if ($targetCount === 0 || $pageCount === 0) {
            return $this->recordTerminalRun(
                $todayWib,
                $setting->run_time_wib,
                'skipped',
                'Dilewati: tidak ada target aktif di dalam cakupan domain publik yang disetujui.',
                $nowUtc,
            );
        }

        if ($targetCount > $contract['max_targets_per_run'] || $pageCount > $contract['max_pages_per_run']) {
            return $this->recordTerminalRun(
                $todayWib,
                $setting->run_time_wib,
                'skipped',
                "Dilewati: jumlah target/halaman ({$targetCount} target, {$pageCount} halaman) melebihi batas kontrak jadwal harian (maks {$contract['max_targets_per_run']} target / {$contract['max_pages_per_run']} halaman).",
                $nowUtc,
            );
        }

        $unifiedRunId = (string) Str::uuid();
        $worstCaseHttp = $pageCount * 2;
        $worstCaseTls = $targetCount;

        try {
            $run = PublicScheduleRun::query()->create([
                'scheduled_date_wib' => $todayWib,
                'scheduled_time_wib' => $setting->run_time_wib,
                'status' => 'queued',
                'unified_run_id' => $unifiedRunId,
                'target_count' => $targetCount,
                'page_count' => $pageCount,
                'worst_case_http_requests' => $worstCaseHttp,
                'worst_case_tls_checks' => $worstCaseTls,
                'queued_scans_count' => 0,
                'completed_scans_count' => 0,
                'failed_scans_count' => 0,
                'triggered_at' => $nowUtc,
            ]);
        } catch (UniqueConstraintViolationException) {
            return null;
        }

        $queuedScans = 0;
        $skippedNotes = [];
        foreach ($eligibleTargets as $target) {
            try {
                $dispatched = $this->dispatcher->dispatchScheduledTarget($target, $unifiedRunId, $approvedDomains);
                $queuedScans += count($dispatched['queued']);
            } catch (DomainException $exception) {
                $skippedNotes[] = $target->host.': '.$exception->getMessage();
            }
        }

        if ($queuedScans === 0) {
            $run->update([
                'status' => 'skipped',
                'skip_reason' => $skippedNotes !== []
                    ? 'Tidak ada halaman yang dapat diantrekan: '.implode('; ', $skippedNotes)
                    : 'Semua halaman terdaftar sedang antre atau berjalan.',
                'finished_at' => CarbonImmutable::now()->utc(),
            ]);

            return $run;
        }

        $run->update([
            'queued_scans_count' => $queuedScans,
            'skip_reason' => $skippedNotes !== [] ? implode('; ', $skippedNotes) : null,
        ]);

        return $run;
    }

    /**
     * @param  list<string>  $approvedDomains
     * @return list<Target>
     */
    public function eligibleTargets(array $approvedDomains): array
    {
        if ($approvedDomains === []) {
            return [];
        }

        $policy = new PublicHostPolicy;
        $targets = Target::query()
            ->with('pages')
            ->where('is_active', true)
            ->orderBy('id')
            ->get();

        $eligible = [];
        foreach ($targets as $target) {
            foreach ($approvedDomains as $domain) {
                if ($policy->isSubdomainOf($target->host, $domain)) {
                    $eligible[] = $target;
                    break;
                }
            }
        }

        return $eligible;
    }

    private function recordTerminalRun(
        string $todayWib,
        string $scheduledTimeWib,
        string $status,
        string $reason,
        CarbonImmutable $nowUtc,
    ): ?PublicScheduleRun {
        try {
            return PublicScheduleRun::query()->create([
                'scheduled_date_wib' => $todayWib,
                'scheduled_time_wib' => $scheduledTimeWib,
                'status' => $status,
                'skip_reason' => $reason,
                'triggered_at' => $nowUtc,
                'finished_at' => $nowUtc,
            ]);
        } catch (UniqueConstraintViolationException) {
            return null;
        }
    }
}
