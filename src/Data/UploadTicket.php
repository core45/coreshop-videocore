<?php

declare(strict_types=1);

namespace Core45\VideoCore\Data;

use Carbon\CarbonImmutable;
use SensitiveParameter;

/**
 * An upload ticket (contract section 9). `widgetUrl` carries the redemption code in its fragment:
 * put it in the iframe `src` as is and never store it, log it or send it anywhere else. dump() and
 * var_dump() show it redacted.
 */
final readonly class UploadTicket
{
    public function __construct(
        public string $ticketId,
        #[SensitiveParameter]
        public string $widgetUrl,
        public CarbonImmutable $expiresAt,
        public ?string $resumeVideoId,
    ) {}

    /**
     * @param  array<array-key, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            ticketId: (string) $data['ticket_id'],
            widgetUrl: (string) $data['widget_url'],
            expiresAt: Parse::timestamp($data['expires_at']),
            resumeVideoId: Parse::nullableString($data['resume_video_id'] ?? null),
        );
    }

    /**
     * @return array{ticketId: string, widgetUrl: string, expiresAt: CarbonImmutable, resumeVideoId: ?string}
     */
    public function __debugInfo(): array
    {
        return [
            'ticketId' => $this->ticketId,
            'widgetUrl' => '[redacted]',
            'expiresAt' => $this->expiresAt,
            'resumeVideoId' => $this->resumeVideoId,
        ];
    }
}
