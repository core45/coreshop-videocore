<?php

declare(strict_types=1);

namespace Core45\VideoCore\Uploads;

/**
 * The outcome of an upload endpoint, independent of HTTP: either the data to answer with, or a refusal.
 */
final readonly class UploadOutcome
{
    /**
     * @param  array<string, mixed>  $data
     */
    private function __construct(public array $data, public ?UploadRefusal $refusal) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function ok(array $data): self
    {
        return new self($data, null);
    }

    public static function refused(UploadRefusal $refusal): self
    {
        return new self([], $refusal);
    }

    public function isRefused(): bool
    {
        return $this->refusal instanceof UploadRefusal;
    }
}
