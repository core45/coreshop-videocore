<?php

declare(strict_types=1);

namespace Core45\VideoCore\Data;

use Core45\VideoCore\Webhooks\WebhookEventType;

/**
 * The event types an endpoint can subscribe to: every type the receiver knows except `webhook.test`,
 * which VideoCore sends only on request (docs/api/v1-webhooks.md section 4).
 */
final class SubscribableWebhookEvents
{
    /**
     * @return list<string>
     */
    public static function all(): array
    {
        $types = array_map(
            static fn (WebhookEventType $type): string => $type->value,
            array_filter(WebhookEventType::cases(), static fn (WebhookEventType $type): bool => $type !== WebhookEventType::WebhookTest),
        );

        sort($types);

        return $types;
    }
}
