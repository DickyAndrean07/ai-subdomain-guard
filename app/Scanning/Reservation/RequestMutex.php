<?php

declare(strict_types=1);

namespace App\Scanning\Reservation;

use Closure;
use DomainException;

class RequestMutex
{
    public function __construct(private string $path, private int $delay = 2) {}

    /** @template T
     * @param  Closure(): T  $request
     * @return T
     */
    public function run(Closure $request): mixed
    {
        if ($this->delay < 2 || $this->delay > 3600) {
            throw new DomainException('Batas laju tidak valid.');
        }
        $handle = @fopen($this->path, 'c+b');
        if ($handle === false) {
            throw new DomainException('Mutex jaringan tidak tersedia.');
        }
        $locked = false;
        try {
            $locked = flock($handle, LOCK_EX | LOCK_NB);
            if (! $locked) {
                throw new DomainException('Request lain sedang berjalan.');
            }
            $state = stream_get_contents($handle);
            if ($state === false || ($state !== '' && ! ctype_digit($state))) {
                throw new DomainException('State mutex jaringan tidak valid.');
            }
            $now = (int) ceil(microtime(true) * 1000);
            if ($state !== '' && (int) $state > $now) {
                throw new DomainException('Cooldown jaringan belum selesai.');
            }
            // Persist a conservative deadline BEFORE I/O; a killed process still leaves cooldown.
            $this->write($handle, $now + (20 + $this->delay) * 1000);
            try {
                return $request();
            } finally {
                $this->write($handle, (int) ceil(microtime(true) * 1000) + $this->delay * 1000);
            }
        } finally {
            if ($locked) {
                flock($handle, LOCK_UN);
            }
            fclose($handle);
        }
    }

    /** @param resource $handle */
    private function write($handle, int $deadline): void
    {
        rewind($handle);
        $state = (string) $deadline;
        if (fwrite($handle, $state) !== strlen($state) || ! fflush($handle) || ! fsync($handle)) {
            throw new DomainException('State mutex tidak dapat disimpan.');
        }
    }
}
