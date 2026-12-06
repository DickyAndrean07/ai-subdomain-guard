<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Scanning\PublicDailyScheduler;
use Illuminate\Console\Command;

final class RunPublicDailySchedule extends Command
{
    protected $signature = 'scan:public-daily-tick';

    protected $description = 'Evaluasi jadwal scan publik harian (WIB) tanpa catch-up; hanya berjalan bila diaktifkan eksplisit oleh operator.';

    public function handle(PublicDailyScheduler $scheduler): int
    {
        $run = $scheduler->evaluate();
        if ($run === null) {
            $this->line('Tidak ada siklus jadwal publik harian yang dijalankan pada tick ini.');

            return self::SUCCESS;
        }

        $this->info("Siklus {$run->scheduled_date_wib} ({$run->scheduled_time_wib} WIB): {$run->status}"
            .($run->skip_reason ? ' — '.$run->skip_reason : ''));

        return self::SUCCESS;
    }
}
