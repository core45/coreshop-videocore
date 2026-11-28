<?php

declare(strict_types=1);

namespace Core45\VideoCore\Data;

use LogicException;
use SensitiveParameter;
use Stringable;

/**
 * The signing secret of a webhook endpoint (`vcwh_` plus 48 hex characters). VideoCore shows it once,
 * in the answers of creating an endpoint and of rotating its secret. It is a credential: nothing in
 * this class prints it. dump(), var_dump(), string casts and serialization show or refuse it redacted;
 * only reveal() returns the value, and only the command that shows it to the owner once calls that.
 */
final readonly class WebhookSecret implements Stringable
{
    public function __construct(#[SensitiveParameter] private string $value) {}

    public function reveal(): string
    {
        return $this->value;
    }

    public function __toString(): string
    {
        return '[redacted]';
    }

    /**
     * @return array{value: string}
     */
    public function __debugInfo(): array
    {
        return ['value' => '[redacted]'];
    }

    /**
     * @return array<string, mixed>
     */
    public function __serialize(): array
    {
        throw new LogicException('A webhook secret is never serialized.');
    }
}
