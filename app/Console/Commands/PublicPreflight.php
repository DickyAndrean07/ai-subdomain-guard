<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Scanning\DatasetGuard;
use App\Scanning\PublicPilotGate;
use Illuminate\Console\Command;
use Throwable;

final class PublicPreflight extends Command
{
    protected $signature = 'scan:public-preflight';

    protected $description = 'Periksa gate pilot secara offline, tanpa DNS atau HTTP.';

    public function handle(PublicPilotGate $gate, DatasetGuard $dataset): int
    {
        $issues = $gate->issues();
        try {
            $dataset->assertMode('public');
        } catch (Throwable) {
            $issues[] = 'Database publik terpisah belum siap.';
        }
        foreach ($issues as $issue) {
            $this->warn($issue);
        }
        $this->line('Pemeriksaan offline; tidak melakukan DNS/HTTP atau menjalankan pilot.');

        return $issues === [] ? self::SUCCESS : self::FAILURE;
    }
}
