<?php

declare(strict_types=1);

namespace App\Scanning;

/**
 * Process-local in-memory handoff of extracted full-DOM zones between ObservationWriter
 * and FindingSynchronizer so full-document analysis runs without persisting raw HTML blobs.
 */
final class ExtractedDocumentBuffer
{
    /** @var array<int, array<string, mixed>> */
    private array $documents = [];

    /** @param array<string, mixed> $extracted */
    public function put(int $observationId, array $extracted): void
    {
        $this->documents[$observationId] = $extracted;
    }

    /** @return array<string, mixed>|null */
    public function pull(int $observationId): ?array
    {
        if (! isset($this->documents[$observationId])) {
            return null;
        }

        $doc = $this->documents[$observationId];
        unset($this->documents[$observationId]);

        return $doc;
    }

    public function clear(): void
    {
        $this->documents = [];
    }
}
