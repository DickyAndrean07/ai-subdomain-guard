<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/**
 * @property int $id
 * @property string $scheduled_date_wib
 * @property string $scheduled_time_wib
 * @property string $status
 * @property string|null $skip_reason
 * @property string|null $unified_run_id
 * @property int $target_count
 * @property int $page_count
 * @property int $worst_case_http_requests
 * @property int $worst_case_tls_checks
 * @property int $queued_scans_count
 * @property int $completed_scans_count
 * @property int $failed_scans_count
 * @property CarbonImmutable|null $triggered_at
 * @property CarbonImmutable|null $finished_at
 */
class PublicScheduleRun extends Model
{
    protected $fillable = [
        'scheduled_date_wib',
        'scheduled_time_wib',
        'status',
        'skip_reason',
        'unified_run_id',
        'target_count',
        'page_count',
        'worst_case_http_requests',
        'worst_case_tls_checks',
        'queued_scans_count',
        'completed_scans_count',
        'failed_scans_count',
        'triggered_at',
        'finished_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'triggered_at' => 'immutable_datetime',
            'finished_at' => 'immutable_datetime',
        ];
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'queued' => 'Dalam antrean',
            'running' => 'Sedang berjalan',
            'completed' => 'Selesai',
            'partial' => 'Parsial',
            'failed' => 'Gagal',
            'missed' => 'Terlewat',
            'skipped' => 'Dilewati',
            default => $this->status,
        };
    }

    public static function syncProgressForUnifiedRun(?string $unifiedRunId): void
    {
        if ($unifiedRunId === null || $unifiedRunId === '' || ! Schema::hasTable('public_schedule_runs')) {
            return;
        }

        $run = self::query()->where('unified_run_id', $unifiedRunId)->first();
        if (! $run instanceof self || in_array($run->status, ['missed', 'skipped'], true)) {
            return;
        }

        $scans = Scan::query()
            ->where('trigger', 'scheduled')
            ->get(['id', 'status', 'configuration'])
            ->filter(static fn (Scan $scan): bool => is_array($scan->configuration)
                && ($scan->configuration['unified_run_id'] ?? null) === $unifiedRunId)
            ->values();

        if ($scans->isEmpty()) {
            return;
        }

        $activeScans = $scans->whereIn('status', ['queued', 'running'])->count();
        $completedScans = $scans->where('status', 'completed')->count();
        $partialScans = $scans->where('status', 'partial')->count();
        $failedScans = $scans->whereIn('status', ['failed', 'cancelled'])->count();

        $activeCerts = Schema::hasTable('certificate_checks') && Schema::hasColumn('certificate_checks', 'unified_run_id')
            ? CertificateCheck::query()
                ->where('unified_run_id', $unifiedRunId)
                ->whereIn('status', ['queued', 'running'])
                ->count()
            : 0;

        $status = 'running';
        $finishedAt = null;
        if ($activeScans === 0 && $activeCerts === 0) {
            $finishedAt = CarbonImmutable::now()->utc();
            if ($completedScans === $scans->count()) {
                $status = 'completed';
            } elseif ($completedScans > 0 || $partialScans > 0) {
                $status = 'partial';
            } else {
                $status = 'failed';
            }
        } elseif ($scans->where('status', 'queued')->count() === $scans->count()) {
            $status = 'queued';
        }

        $run->update([
            'status' => $status,
            'completed_scans_count' => $completedScans,
            'failed_scans_count' => $failedScans,
            'finished_at' => $finishedAt,
        ]);
    }
}
