<?php

declare(strict_types=1);

namespace Illuminate\Http;

/**
 * Minimal stand-in for Laravel's response, loaded only in an isolated test process.
 */
class Response
{
    /**
     * @param array<string, string> $headers
     */
    public function __construct(
        public string $content = '',
        public int $status = 200,
        public array $headers = [],
    ) {
    }
}
