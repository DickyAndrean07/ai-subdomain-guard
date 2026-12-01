<?php

use App\Models\Target;
use App\Scanning\FixtureScanDispatcher;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('scan:fixture {target}', function (int $target, FixtureScanDispatcher $dispatcher) {
    try {
        $scan = $dispatcher->dispatch(Target::query()->findOrFail($target), null, 'manual');
    } catch (DomainException $exception) {
        $this->error($exception->getMessage());

        return self::FAILURE;
    }

    $this->info("Scan fixture #{$scan->id} masuk antrean. Jalankan worker queue untuk memprosesnya.");

    return self::SUCCESS;
})->purpose('Queue a fixture-only scan for an active target');
