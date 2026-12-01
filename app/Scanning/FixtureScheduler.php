<?php

declare(strict_types=1);

namespace App\Scanning;

use App\Models\Target;

final class FixtureScheduler
{
    public function __construct(private FixtureScanDispatcher $dispatcher) {}

    public function dispatch(int $targetId): void
    {
        $this->dispatcher->dispatch(Target::query()->findOrFail($targetId), null, 'scheduled');
    }
}
