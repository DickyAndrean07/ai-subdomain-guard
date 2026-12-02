<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Target;
use App\Scanning\PublicScanRunner;
use DomainException;
use Illuminate\Console\Command;

final class ScanPublic extends Command
{
    protected $signature = 'scan:public {target : ID target dalam dataset publik terpisah}';

    protected $description = 'Jalankan satu scan berizin setelah gate T05 dan O-02 terpenuhi.';

    public function handle(PublicScanRunner $runner): int
    {
        $id = $this->argument('target');
        if (! ctype_digit($id) || ($target = Target::query()->find((int) $id)) === null) {
            $this->error('Target tidak ditemukan.');

            return self::FAILURE;
        }
        try {
            $scan = $runner->run($target);
        } catch (DomainException) {
            $this->error('Scan diblokir; periksa scan:public-preflight dan status target.');

            return self::FAILURE;
        }
        $this->line('Scan '.$scan->id.': '.$scan->status.'. Hasil bukan pernyataan situs aman.');

        return $scan->status === 'completed' ? self::SUCCESS : self::FAILURE;
    }
}
