<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Scanning\PublicDatasetBootstrapper;
use DomainException;
use Illuminate\Console\Command;

final class InitPublicDatabase extends Command
{
    protected $signature = 'scan:init-public-database {path : Path file SQLite baru yang belum ada untuk dataset publik terpisah}';

    protected $description = 'Inisialisasi file SQLite BARU secara eksplisit untuk dataset publik sebelum migrasi (offline, tanpa DNS/HTTP).';

    public function handle(PublicDatasetBootstrapper $bootstrapper): int
    {
        $url = config('database.connections.sqlite.url');
        if (is_string($url) && trim($url) !== '') {
            $this->error('DB_URL harus kosong saat menginisialisasi database publik lokal.');

            return self::FAILURE;
        }

        $path = $this->argument('path');

        try {
            $result = $bootstrapper->initializePublicFile($path);
        } catch (DomainException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info('Database SQLite publik baru berhasil diinisialisasi sebelum migrasi.');
        $this->line('Path kanonis: '.$result['path']);
        $this->line('Hash path: '.$result['path_hash']);
        $this->line('Waktu UTC: '.$result['initialized_at']);
        $this->line('Langkah berikutnya: set DB_CONNECTION=sqlite, DB_DATABASE=<path tersebut>, DB_URL=, SCANNING_DATASET=public lalu jalankan php artisan migrate --no-interaction.');
        $this->line('Catatan: ini tidak mengaktifkan crawl publik dan tidak mengubah database demo.');

        return self::SUCCESS;
    }
}
