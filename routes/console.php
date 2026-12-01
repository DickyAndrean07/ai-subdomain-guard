<?php

use App\Models\Target;
use App\Scanning\FixtureScanDispatcher;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Symfony\Component\Console\Command\Command;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('scan:fixture {target} {--scheduled}', function (int $target, FixtureScanDispatcher $dispatcher) {
    try {
        $trigger = $this->option('scheduled') ? 'scheduled' : 'manual';
        $scan = $dispatcher->dispatch(Target::query()->findOrFail($target), null, $trigger);
    } catch (DomainException $exception) {
        $this->error($exception->getMessage());

        return Command::FAILURE;
    }

    $this->info("Scan fixture #{$scan->id} masuk antrean. Jalankan worker queue untuk memprosesnya.");

    return Command::SUCCESS;
})->purpose('Queue a fixture-only scan for an active target; scheduler uses --scheduled');
