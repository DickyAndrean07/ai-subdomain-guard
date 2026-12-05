<?php

declare(strict_types=1);

namespace App\Network;

use App\Models\Observation;
use App\Models\Scan;
use App\Models\Target;
use DomainException;

/**
 * Pure read-only advisor that derives a safe same-host HTTPS redirect path suggestion
 * ONLY from stored HTTP 301/302 observations of an existing scan. Performs zero network I/O.
 */
final class SameHostRedirectSuggestion
{
    public function __construct(
        private readonly TargetEntryPolicy $entryPolicy = new TargetEntryPolicy,
    ) {}

    /**
     * @return array{scan_id: int, status: int, path: string, url: string}|null
     */
    public function suggest(Target $target, ?Scan $scan): ?array
    {
        if (! $scan instanceof Scan || (int) $scan->target_id !== (int) $target->getKey()) {
            return null;
        }

        $observations = Observation::query()
            ->where('scan_id', $scan->getKey())
            ->orderByRaw("case identity when 'regular_user' then 0 when 'bot_simulated' then 1 else 2 end")
            ->get(['response_status', 'redirect_location', 'requested_url', 'error_type']);

        if ($observations->isEmpty()) {
            return null;
        }

        $candidatePath = null;
        $candidateStatus = null;

        foreach ($observations as $observation) {
            $status = $observation->getAttribute('response_status');
            $location = $observation->getAttribute('redirect_location');
            $errorType = $observation->getAttribute('error_type');

            $isRedirect = in_array($status, [301, 302], true);
            $hasLocation = is_string($location) && trim($location) !== '';

            if (! $isRedirect && ! $hasLocation) {
                continue;
            }

            if (! $isRedirect || ! $hasLocation || $errorType !== null) {
                return null;
            }

            $requestedUrl = $observation->getAttribute('requested_url');
            $resolvedPath = $this->resolveSameHostHttpsPath(
                $target->host,
                trim($location),
                is_string($requestedUrl) ? $requestedUrl : null,
            );

            if ($resolvedPath === null) {
                return null;
            }

            if ($candidatePath !== null && $candidatePath !== $resolvedPath) {
                return null;
            }

            $candidatePath = $resolvedPath;
            $candidateStatus = (int) $status;
        }

        if ($candidatePath === null || $candidateStatus === null) {
            return null;
        }

        if ($candidatePath === $target->normalizedPath()) {
            return null;
        }

        return [
            'scan_id' => (int) $scan->getKey(),
            'status' => $candidateStatus,
            'path' => $candidatePath,
            'url' => 'https://'.$target->host.$candidatePath,
        ];
    }

    private function resolveSameHostHttpsPath(string $targetHost, string $location, ?string $requestedUrl): ?string
    {
        if (str_starts_with(strtolower($location), 'https://')) {
            try {
                $parsed = $this->entryPolicy->parseTargetInput($location);
            } catch (DomainException) {
                return null;
            }

            return $parsed['host'] === $targetHost ? $parsed['path'] : null;
        }

        if (str_starts_with($location, '/') && ! str_starts_with($location, '//')
            && $requestedUrl !== null
            && str_starts_with(strtolower($requestedUrl), 'https://'.$targetHost.'/')) {
            try {
                return $this->entryPolicy->assertValidPath($location);
            } catch (DomainException) {
                return null;
            }
        }

        return null;
    }
}
