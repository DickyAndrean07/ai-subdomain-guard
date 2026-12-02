<?php

declare(strict_types=1);

namespace App\Scanning\Reservation;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/** SQLite leases. Every mutation obtains the same write guard as its first statement. */
class ReservationGate
{
    public function __construct(private int $hostLimit = 1, private int $globalLimit = 1, private int $cooldownSeconds = 2, private int $hardTimeoutSeconds = 15, private int $leaseMarginSeconds = 10) {}

    public function reserve(string $host, int $scanId, ?int $now = null): ?Reservation
    {
        if (! $this->valid($host, $scanId)) {
            return null;
        }
        $now ??= time();
        $token = (string) Str::uuid();
        $expires = $now + $this->hardTimeoutSeconds + $this->leaseMarginSeconds;

        try {
            return DB::transaction(function () use ($host, $scanId, $now, $token, $expires): ?Reservation {
                $db = DB::connection();
                $this->guard();
                $row = $db->table('scan_reservations')->where('host', $host)->first();
                if ($row && ((int) $row->expires_at > $now || (int) $row->next_allowed_at > $now)) {
                    return null;
                }
                if ($db->table('scan_reservations')->where('expires_at', '>', $now)->count() >= $this->globalLimit) {
                    return null;
                }
                // One row per host makes the per-host limit exactly one.
                $values = ['token' => $token, 'scan_id' => $scanId, 'expires_at' => $expires,
                    'next_allowed_at' => max((int) ($row->next_allowed_at ?? 0), $now + $this->cooldownSeconds),
                    'updated_at' => now()];
                if ($row) {
                    if ($db->table('scan_reservations')->where('host', $host)->update($values) !== 1) {
                        throw new \RuntimeException('Reservation conflict.');
                    }
                } else {
                    $db->table('scan_reservations')->insert($values + ['host' => $host, 'created_at' => now()]);
                }

                return new Reservation($host, $token, $scanId, $expires);
            }, 1);
        } catch (Throwable) {
            return null;
        }
    }

    public function owns(Reservation $reservation, ?int $now = null): bool
    {
        try {
            return DB::table('scan_reservations')->where('host', $reservation->host)
                ->where('token', $reservation->token)->where('scan_id', $reservation->scanId)
                ->where('expires_at', '>', $now ?? time())->exists();
        } catch (Throwable) {
            return false;
        }
    }

    public function renew(Reservation $reservation, ?int $now = null): ?Reservation
    {
        try {
            return DB::transaction(function () use ($reservation, $now): ?Reservation {
                $this->guard();
                $now ??= time();
                $expires = $now + $this->hardTimeoutSeconds + $this->leaseMarginSeconds;
                $changed = DB::table('scan_reservations')->where('host', $reservation->host)
                    ->where('token', $reservation->token)->where('scan_id', $reservation->scanId)
                    ->where('expires_at', '>', $now)->update(['expires_at' => $expires, 'updated_at' => now()]);

                return $changed === 1 ? new Reservation($reservation->host, $reservation->token, $reservation->scanId, $expires) : null;
            }, 1);
        } catch (Throwable) {
            return null;
        }
    }

    /** Recheck the fencing token and extend the lease for one bounded request. */
    public function authorizeForRequest(Reservation $reservation, ?int $now = null): ?Reservation
    {
        return $this->renew($reservation, $now);
    }

    public function release(Reservation $reservation): bool
    {
        try {
            return DB::transaction(function () use ($reservation): bool {
                $this->guard();

                return DB::table('scan_reservations')->where('host', $reservation->host)
                    ->where('token', $reservation->token)->where('scan_id', $reservation->scanId)
                    ->update(['expires_at' => 0, 'updated_at' => now()]) === 1;
            }, 1);
        } catch (Throwable) {
            return false;
        }
    }

    private function guard(): void
    {
        if (DB::connection()->getDriverName() !== 'sqlite'
            || DB::table('scan_reservation_guard')->where('id', 1)->update(['version' => DB::raw('version + 1')]) !== 1) {
            throw new \RuntimeException('Reservation serialization unavailable.');
        }
    }

    private function valid(string $host, int $scanId): bool
    {
        return in_array(app()->environment(), ['local', 'testing'], true)
            && (bool) config('scanning.reservations_enabled', false)
            && preg_match('/\A[a-z0-9.-]+\z/iD', $host) === 1 && $scanId > 0
            && $this->hostLimit === 1 && $this->globalLimit > 0
            && $this->cooldownSeconds >= 0 && $this->hardTimeoutSeconds > 0 && $this->leaseMarginSeconds > 0;
    }
}
