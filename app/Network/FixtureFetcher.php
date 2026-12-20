<?php

declare(strict_types=1);

namespace App\Network;

interface FixtureFetcher
{
    public function url(): string;

    /** @return array{status: int|null, body: string, truncated: bool, error: string|null, user_agent: string, location: string|null, content_type: string|null, raw_content_type?: string|null, response_headers?: array<string, string>} */
    public function fetch(string $mode, string $url, string $identity): array;
}
