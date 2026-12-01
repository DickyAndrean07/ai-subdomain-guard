<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

final class FindingReviewConflict extends RuntimeException
{
    // Conflict is intentionally distinct from unexpected database errors.
}
