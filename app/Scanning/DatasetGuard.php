<?php

declare(strict_types=1);

namespace App\Scanning;

use DomainException;
use Illuminate\Support\Facades\DB;

final class DatasetGuard
{
    public function assertMode(string $mode): void
    {
        if (! in_array($mode, ['fixture', 'public'], true)
            || config('scanning.dataset') !== $mode
            || DB::table('scan_dataset')->where('id', 1)->value('mode') !== $mode) {
            throw new DomainException('Dataset fixture dan publik harus terpisah.');
        }
    }
}
