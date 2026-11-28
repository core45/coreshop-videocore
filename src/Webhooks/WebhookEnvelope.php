<?php

declare(strict_types=1);

namespace Core45\VideoCore\Webhooks;

use Core45\VideoCore\Support\Uuid;
use JsonException;

/**
 * The envelope of a verified webhook body (VideoCore `DispatchWebhookEvent::envelope()`, ADR 0013
 * section 3): `{id, type, api_version, created_at, account_id, data}`. Read only after the signature
 * matched, and only these fields are taken; everything else in the body is a hint the receiver
 * never stores. The ids are validated (UUIDs in canonical form, contract section "Identifiers"), so a
 * value that reaches a query or a column is always well-formed.
 */
final readonly class WebhookEnvelope
{
    public const string API_VERSION = 'v1';

    private const string EVENT_ID_PATTERN = '/\A[A-Za-z0-9_-]{1,100}\z/';

    private const string EVENT_TYPE_PATTERN = '/\A[a-z0-9_.]{1,100}\z/';

    /**
     * @param  array<array-key, mixed>  $data
     */
    public function __construct(
        public string $id,
        public string $type,
        public ?string $apiVersion,
        public ?string $accountId,
        public array $data,
    ) {}

    /**
     * The envelope, or null when the body is not JSON or lacks a usable `id` or `type`.
     */
    public static function fromBody(string $body): ?self
    {
        try {
            $decoded = json_decode($body, true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }

        if (! is_array($decoded)) {
            return null;
        }

        $id = $decoded['id'] ?? null;
        $type = $decoded['type'] ?? null;

        if (! is_string($id) || preg_match(self::EVENT_ID_PATTERN, $id) !== 1 || ! is_string($type) || preg_match(self::EVENT_TYPE_PATTERN, $type) !== 1) {
            return null;
        }

        $data = $decoded['data'] ?? [];

        return new self(
            id: $id,
            type: $type,
            apiVersion: is_string($decoded['api_version'] ?? null) ? $decoded['api_version'] : null,
            accountId: self::uuid($decoded['account_id'] ?? null),
            data: is_array($data) ? $data : [],
        );
    }

    /**
     * `data.video.id` of a video event, or null when absent or not a canonical UUID.
     */
    public function videoId(): ?string
    {
        $video = $this->data['video'] ?? null;

        return is_array($video) ? self::uuid($video['id'] ?? null) : null;
    }

    /**
     * The quota fields of an account event, validated, or an empty array.
     *
     * @return array{quota_type?: string, threshold?: int, period_starts_at?: string, period_ends_at?: string}
     */
    public function quotaDetails(): array
    {
        $details = [];
        $quotaType = $this->data['quota_type'] ?? null;
        $threshold = $this->data['threshold'] ?? null;
        $period = $this->data['period'] ?? null;

        if (is_string($quotaType) && preg_match('/\A[a-z_]{1,50}\z/', $quotaType) === 1) {
            $details['quota_type'] = $quotaType;
        }

        if (is_int($threshold) && $threshold >= 0 && $threshold <= 1000) {
            $details['threshold'] = $threshold;
        }

        if (is_array($period)) {
            foreach (['starts_at' => 'period_starts_at', 'ends_at' => 'period_ends_at'] as $field => $key) {
                $value = $period[$field] ?? null;

                if (is_string($value) && preg_match('/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(\.\d{1,6})?Z\z/', $value) === 1) {
                    $details[$key] = $value;
                }
            }
        }

        return $details;
    }

    private static function uuid(mixed $value): ?string
    {
        return is_string($value) && Uuid::isCanonical($value) ? $value : null;
    }
}
