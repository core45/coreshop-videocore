<?php

declare(strict_types=1);

namespace Core45\VideoCore\Data;

use SensitiveParameter;

/**
 * The answer of creating a webhook endpoint or rotating its secret: the endpoint plus the new signing
 * secret, which VideoCore never shows again. The secret is a WebhookSecret, so it stays out of dumps.
 */
final readonly class WebhookEndpointWithSecret
{
    public function __construct(
        public WebhookEndpoint $endpoint,
        public WebhookSecret $secret,
    ) {}

    /**
     * @param  array<array-key, mixed>  $data
     */
    public static function fromArray(#[SensitiveParameter] array $data): self
    {
        return new self(
            WebhookEndpoint::fromArray($data),
            new WebhookSecret((string) $data['secret']),
        );
    }
}
