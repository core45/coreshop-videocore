<?php

declare(strict_types=1);

namespace Core45\VideoCore\Enums;

/**
 * Abilities of an API key (API contract section 2). Unknown future abilities map to Unknown. `embed:sign` lets a key ask VideoCore to sign an embed URL (docs/api/v1-signed-embed.md). `webhooks:manage` lets a key manage webhook endpoints and read their delivery log (docs/api/v1-webhook-endpoints.md).
 */
enum Ability: string
{
    case AccountRead = 'account:read';
    case VideosRead = 'videos:read';
    case VideosWrite = 'videos:write';
    case UploadsCreate = 'uploads:create';
    case AnalyticsRead = 'analytics:read';
    case EmbedSign = 'embed:sign';
    case WebhooksManage = 'webhooks:manage';
    case Unknown = 'unknown';

    public static function fromApi(string $code): self
    {
        return self::tryFrom($code) ?? self::Unknown;
    }
}
