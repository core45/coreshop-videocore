<?php

declare(strict_types=1);

namespace Core45\VideoCore\Api;

/**
 * A successful (2xx) answer of the API: status, headers and the decoded JSON body (null for 204).
 */
final readonly class ApiResponse
{
    /**
     * @param  array<string, string>  $headers  Lower-case names, first value each.
     * @param  array<array-key, mixed>|null  $json
     */
    public function __construct(
        public int $status,
        public array $headers,
        public ?array $json,
    ) {}

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }

    public function requestId(): ?string
    {
        return $this->header('x-request-id');
    }
}
