<?php

declare(strict_types=1);

namespace Core45\VideoCore\Testing;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Core45\VideoCore\Api\Reason;
use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Data\Account;
use Core45\VideoCore\Data\EmbedCode;
use Core45\VideoCore\Data\EmbedRule;
use Core45\VideoCore\Data\PosterUrl;
use Core45\VideoCore\Data\SignedEmbedUrl;
use Core45\VideoCore\Data\SubscribableWebhookEvents;
use Core45\VideoCore\Data\UploadTicket;
use Core45\VideoCore\Data\Video;
use Core45\VideoCore\Data\VideoPage;
use Core45\VideoCore\Data\WebhookDelivery;
use Core45\VideoCore\Data\WebhookDeliveryPage;
use Core45\VideoCore\Data\WebhookEndpoint;
use Core45\VideoCore\Data\WebhookEndpointWithSecret;
use Core45\VideoCore\Data\WebhookSecret;
use Core45\VideoCore\Data\WebhookTestEvent;
use Core45\VideoCore\Embed\EmbedSigner;
use Core45\VideoCore\Enums\Ability;
use Core45\VideoCore\Enums\EntitlementState;
use Core45\VideoCore\Enums\PathMode;
use Core45\VideoCore\Enums\VideoState;
use Core45\VideoCore\Exceptions\VideoCoreApiException;
use Core45\VideoCore\Exceptions\VideoCoreException;
use Core45\VideoCore\Exceptions\VideoCoreNotConfigured;
use Core45\VideoCore\Exceptions\VideoCoreUnavailable;
use Core45\VideoCore\Support\Uuid;
use Illuminate\Support\Str;
use InvalidArgumentException;
use PHPUnit\Framework\Assert;

/**
 * In-memory VideoCore API for tests (see docs/client.md). Bind it with
 * `app()->instance(VideoCoreApi::class, $fake = new FakeVideoCoreApi())`.
 *
 * It keeps data in the shape of the contract (docs/api/v1.md) and enforces the contract rules that
 * feature tests rely on, with the reason codes and HTTP statuses of section 13:
 *
 * - every call first consumes one queued failure (failNext*), then checks the key's abilities
 *   (ability_missing), then the rules below;
 * - a non-canonical or unknown video id is 404 video_not_found; a deleted video still resolves;
 * - GET /videos orders by (updated_at, id), returns full videos with `embed_rules` (ordered by
 *   origin), refuses state=deleted and a bad q or limit with 422 validation_failed, refuses a cursor
 *   made with other filters (or with one filter omitted or added) with 422 invalid_cursor, omits
 *   deleted videos, except that updated_since without state and q lists them as tombstones;
 * - PATCH is all or nothing, refuses unknown fields, embed.enabled and an empty embed object with 422
 *   validation_failed, writes on a deleted video give 409 already_deleted, and switching
 *   require_signed_embed on gives 409 signing_secret_missing unless withSigningSecret() was called;
 * - every video it returns carries failure_reason only in state failed, and null duration, width,
 *   height and source_bytes where the contract says so (see seedVideo() and deleteVideo());
 * - archive: already_archived, already_deleted; reprocess: video_not_failed (any state but failed),
 *   no_source (failed with source_bytes null), else state queued;
 * - embed rules: origins are normalised like the server does (https only, lowercase, default port
 *   and trailing slash removed, otherwise 422 invalid_origin); a duplicate is 409 embed_rule_exists;
 *   an unknown rule is 404 embed_rule_not_found; every rule change moves the video's updated_at;
 * - upload tickets: 422 no_current_billing_period when the seeded entitlement is no_current_period
 *   (checked before billing), billing_inactive when it is billing_inactive (new uploads only: a resume ticket skips
 *   that step, contract section 9), ability_missing for origins without videos:write, upload_not_resumable
 *   for a resume of a video that is not in state uploading or whose upload this key did not open
 *   (seedVideo() counts an `uploading` video as opened by this key unless `upload_opened_by_key` is
 *   false), too_many_open_tickets when this key holds 10 or the account 20 open tickets (an open ticket
 *   is unredeemed and unexpired: it expires 300 seconds after it was made);
 * - webhook endpoints (docs/api/v1-webhook-endpoints.md, ability webhooks:manage, granted with
 *   grantWebhookManagement()): https only, no credentials, port 443 only, no localhost or private
 *   address literal, hosts listed with withUnresolvableWebhookHost() do not resolve (answered webhook_url_not_public, like the server);
 *   a url over 2048 characters is validation_failed, a numeric or hex spelling of an address is webhook_url_invalid; at least one event
 *   and only subscribable ones (never webhook.test); at most 10 endpoints; the secret appears only in the
 *   answers of create and rotate; another account's id (seedForeignWebhookEndpoint()), an unknown id and
 *   a non-canonical id are all 404 webhook_endpoint_not_found; testing a disabled endpoint is 409
 *   webhook_endpoint_inactive; PATCH with an empty change set throws InvalidArgumentException before
 *   anything is recorded; the 429 webhook_action_rate_limited of test and reactivation is queued with
 *   failNextWithReason();
 * - listVideos(Unknown), addEmbedRule(PathMode::Unknown), updateVideo([]) and an empty `embed` throw
 *   InvalidArgumentException before anything is recorded, exactly like the real client.
 *
 * It does not model: usage accounting (storage and transfer never change), the exact embed HTML,
 * rate limits (queue a failure instead) and cache behaviour (the real client caches, the fake does not).
 * Timestamps come from CarbonImmutable::now(), so tests can freeze time with Carbon::setTestNow().
 */
final class FakeVideoCoreApi implements VideoCoreApi
{
    public const string BASE_URL = 'https://app.videocore.test';

    private const int MAX_SIGNED_LIFETIME_SECONDS = 300;

    private const int TICKET_LIFETIME_SECONDS = 300;

    private const int MAX_OPEN_TICKETS_PER_KEY = 10;

    private const int MAX_OPEN_TICKETS_PER_ACCOUNT = 20;

    private const int RATE_LIMIT_RETRY_AFTER_SECONDS = 60;

    private const int RATE_LIMITER_UNAVAILABLE_RETRY_AFTER_SECONDS = 5;

    private const string FAKE_SIGNING_SECRET = 'vcsk_fake_server_side_signing_secret';

    private const string TIMESTAMP_FORMAT = 'Y-m-d\TH:i:s\Z';

    private const int MAX_WEBHOOK_ENDPOINTS = 10;

    /**
     * @var array<string, mixed>
     */
    private array $accountData;

    /**
     * Videos in the contract's detail shape (with embed_rules), by id.
     *
     * @var array<string, array<string, mixed>>
     */
    private array $videos = [];

    /**
     * @var list<array{method: string, arguments: array<string, mixed>}>
     */
    private array $calls = [];

    /**
     * @var list<VideoCoreException>
     */
    private array $failures = [];

    /**
     * Failures queued for one method only, consumed by that method's next calls.
     *
     * @var array<string, list<VideoCoreException>>
     */
    private array $methodFailures = [];

    /**
     * Upload tickets made so far (and seeded): their expiry as a timestamp and whether this key made them.
     *
     * @var list<array{expires_at: int, own_key: bool}>
     */
    private array $tickets = [];

    /**
     * Ids of videos whose upload a ticket of this key opened (a resume ticket needs one).
     *
     * @var array<string, true>
     */
    private array $uploadsOpenedByKey = [];

    private bool $hasSigningSecret = false;

    private bool $cursorOnFullLastPage = false;

    /**
     * Webhook endpoints in the contract's shape, by id, oldest first.
     *
     * @var array<string, array<string, mixed>>
     */
    private array $webhookEndpoints = [];

    /**
     * The current signing secret of each endpoint, by endpoint id. Never part of an endpoint row.
     *
     * @var array<string, string>
     */
    private array $webhookSecrets = [];

    /**
     * Delivery log rows by endpoint id, oldest first.
     *
     * @var array<string, list<array<string, mixed>>>
     */
    private array $webhookDeliveries = [];

    /**
     * @var list<string>
     */
    private array $unresolvableWebhookHosts = [];

    private ?string $lastWebhookTestEventId = null;

    public function __construct()
    {
        $this->accountData = self::defaultAccountData();
    }

    // ---- Seeding and inspection ------------------------------------------------------------

    /**
     * The contract's example account, as an array.
     *
     * @return array<string, mixed>
     */
    public static function defaultAccountData(): array
    {
        return [
            'account' => ['id' => '0198c7a2-0000-7000-8000-0000000000ff', 'name' => 'Example Shop'],
            'api_key' => [
                'id' => '0198c7a2-0000-7000-8000-0000000000ee',
                'name' => 'Shop production',
                'abilities' => ['account:read', 'videos:read', 'videos:write', 'uploads:create', 'analytics:read'],
                'expires_at' => null,
            ],
            'entitlement' => ['state' => 'active'],
            'uploads_allowed' => true,
            'plan' => ['key' => 'creator', 'name' => 'Creator'],
            'period' => ['starts_at' => '2026-11-01T00:00:00Z', 'ends_at' => '2026-12-01T00:00:00Z'],
            'storage' => [
                'used_bytes' => 44236960972,
                'limit_bytes' => 107374182400,
                'purchased_bytes' => 0,
                'remaining_bytes' => 63137221428,
                'percent_used' => 41,
                'used_source_bytes' => 30000000000,
                'used_generated_bytes' => 14236960972,
            ],
            'transfer' => [
                'used_bytes' => 335007449088,
                'limit_bytes' => 1099511627776,
                'purchased_bytes' => 0,
                'remaining_bytes' => 764504178688,
                'percent_used' => 30,
            ],
        ];
    }

    /**
     * Replaces top-level parts of the current account answer (the contract example at first), for example
     * `seedAccount(['entitlement' => ['state' => 'billing_inactive'], 'uploads_allowed' => false])`.
     * The merge is shallow: pass a whole sub-object (`storage`, `api_key`, ...) to change it, or
     * null for `plan`, `period`, `storage` and `transfer` to model no_current_period.
     *
     * @param  array<string, mixed>  $overrides
     */
    public function seedAccount(array $overrides = []): self
    {
        $this->accountData = array_replace($this->accountData, $overrides);

        return $this;
    }

    /**
     * Adds a video. Pass contract fields (`state` may be a VideoState; `embed` is merged over the
     * defaults; `embed_rules` is a list of rule arrays, see seedRule()). Timestamps default to now.
     * A video seeded in `uploading`, `validating`, `queued`, `processing` or `failed` has no duration,
     * width, height or last_processed_at yet, and one in `uploading` or `deleted` has no source bytes
     * (contract section 5); pass the keys to override. `upload_opened_by_key` (default true, for state
     * `uploading` only) says whether a ticket of this key opened the upload, which a resume ticket needs.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function seedVideo(array $attributes = []): Video
    {
        $now = $this->timestamp(CarbonImmutable::now());
        $id = (string) ($attributes['id'] ?? Str::uuid()->toString());

        if (isset($attributes['state']) && $attributes['state'] instanceof VideoState) {
            $attributes['state'] = $attributes['state']->value;
        }

        $embed = array_replace([
            'enabled' => true,
            'require_signed_embed' => false,
            'sizing' => 'responsive',
            'width' => 640,
            'height' => 360,
            'autoplay' => false,
            'mute' => false,
            'loop' => false,
        ], is_array($attributes['embed'] ?? null) ? $attributes['embed'] : []);

        $state = (string) ($attributes['state'] ?? 'ready');
        $neverPublished = in_array($state, ['uploading', 'validating', 'queued', 'processing', 'failed'], true);
        $openedByKey = (bool) ($attributes['upload_opened_by_key'] ?? true);
        unset($attributes['upload_opened_by_key']);

        $video = array_replace([
            'id' => $id,
            'title' => 'Lesson '.(count($this->videos) + 1),
            'description' => null,
            'state' => 'ready',
            'failure_reason' => null,
            'duration_seconds' => $neverPublished ? null : 120.5,
            'width' => $neverPublished ? null : 1920,
            'height' => $neverPublished ? null : 1080,
            'source_bytes' => in_array($state, ['uploading', 'deleted'], true) ? null : 1048576,
            'has_poster' => true,
            'embed_rules' => [],
            'created_at' => $now,
            'updated_at' => $now,
            'last_processed_at' => $neverPublished ? null : $now,
        ], $attributes, ['embed' => $embed]);

        if ($video['state'] === 'deleted') {
            $video['has_poster'] = false;
        }

        $this->videos[$id] = $video;

        if ($video['state'] === 'uploading' && $openedByKey) {
            $this->uploadsOpenedByKey[$id] = true;
        }

        return $this->videoFrom($video);
    }

    /**
     * Adds an embed rule to a seeded video without touching its updated_at and without recording a call. The
     * origin is normalised like addEmbedRule() does (an invalid one throws 422 invalid_origin).
     */
    public function seedRule(string $videoId, string $origin, PathMode $pathMode = PathMode::Off, ?string $pathRule = null): EmbedRule
    {
        $video = $this->find($videoId);
        $rule = [
            'id' => Str::uuid()->toString(),
            'origin' => $this->normaliseOrigin($origin),
            'path_mode' => $pathMode->value,
            'path_rule' => $pathRule,
            'created_at' => $this->timestamp(CarbonImmutable::now()),
        ];
        $video['embed_rules'][] = $rule;
        $this->videos[$videoId] = $video;

        return EmbedRule::fromArray($rule);
    }

    /**
     * The stored video, in the detail shape, without recording a call.
     */
    public function video(string $videoId): Video
    {
        return $this->videoFrom($this->find($videoId));
    }

    /**
     * @return list<Video>
     */
    public function videos(): array
    {
        return array_values(array_map($this->videoFrom(...), $this->videos));
    }

    /**
     * Gives the account a signing secret, so `require_signed_embed: true` is accepted (contract
     * section 7). Without it the fake answers 409 signing_secret_missing, as the API does.
     */
    public function withSigningSecret(bool $present = true): self
    {
        $this->hasSigningSecret = $present;

        return $this;
    }

    /**
     * Lets the next ticket-limit check start from zero again, as if the widgets had redeemed.
     */
    public function releaseTickets(): self
    {
        $this->tickets = [];

        return $this;
    }

    /**
     * Adds open tickets (unredeemed, valid for 300 seconds from now) without a call, to reach the
     * limits of contract section 9: `$ofAnotherKey` tickets count for the account (20) but not for this
     * key (10).
     */
    public function seedOpenTickets(int $count, bool $ofAnotherKey = false): self
    {
        $expiresAt = CarbonImmutable::now()->addSeconds(self::TICKET_LIFETIME_SECONDS)->getTimestamp();

        for ($i = 0; $i < $count; $i++) {
            $this->tickets[] = ['expires_at' => $expiresAt, 'own_key' => ! $ofAnotherKey];
        }

        return $this;
    }

    /**
     * Makes listVideos() return a `next_cursor` whenever a page is full, even when no row follows (the
     * contract allows it: the next page is then empty and has no cursor).
     */
    public function withCursorOnFullLastPage(bool $enabled = true): self
    {
        $this->cursorOnFullLastPage = $enabled;

        return $this;
    }

    // ---- Failures --------------------------------------------------------------------------

    /**
     * The next API call (any method, forgetCache() excepted) throws this exception. Calls to this
     * method queue up: one failure per call, in order.
     */
    public function failNextWith(VideoCoreException $exception): self
    {
        $this->failures[] = $exception;

        return $this;
    }

    /**
     * Queues an API error as the server would send it. The status defaults to the contract's one, and
     * `rate_limited` carries Retry-After 60 and `rate_limiter_unavailable` carries 5 (contract section 4)
     * unless `$retryAfterSeconds` says otherwise.
     *
     * @param  array<string, list<string>>  $errors
     */
    public function failNextWithReason(string $reason, ?string $message = null, ?int $status = null, array $errors = [], ?int $retryAfterSeconds = null): self
    {
        $retryAfterSeconds ??= match ($reason) {
            Reason::RateLimited, Reason::WebhookActionRateLimited => self::RATE_LIMIT_RETRY_AFTER_SECONDS,
            Reason::RateLimiterUnavailable => self::RATE_LIMITER_UNAVAILABLE_RETRY_AFTER_SECONDS,
            default => null,
        };

        return $this->failNextWith(VideoCoreApiException::forReason($reason, $message, $status, $errors, $retryAfterSeconds));
    }

    /**
     * Queues an API error for the next call to one method only, so a command that makes several calls can
     * be failed at a chosen one. A failure queued with failNextWith() and friends still goes first.
     * `rate_limited` and `webhook_action_rate_limited` carry Retry-After 60 unless `$retryAfterSeconds` says otherwise.
     */
    public function failMethodWithReason(string $method, string $reason, ?string $message = null, ?int $retryAfterSeconds = null): self
    {
        $retryAfterSeconds ??= in_array($reason, [Reason::RateLimited, Reason::WebhookActionRateLimited], true) ? self::RATE_LIMIT_RETRY_AFTER_SECONDS : null;
        $this->methodFailures[$method][] = VideoCoreApiException::forReason($reason, $message, null, [], $retryAfterSeconds);

        return $this;
    }

    /**
     * Queues a transport failure (timeout, DNS, TLS).
     */
    public function failNextAsUnavailable(string $message = 'VideoCore could not be reached.'): self
    {
        return $this->failNextWith(new VideoCoreUnavailable($message));
    }

    /**
     * Queues the "not configured" failure.
     */
    public function failNextAsNotConfigured(): self
    {
        return $this->failNextWith(new VideoCoreNotConfigured(['url', 'api_key']));
    }

    // ---- Recorded calls --------------------------------------------------------------------

    /**
     * @return list<array{method: string, arguments: array<string, mixed>}>
     */
    public function calls(?string $method = null): array
    {
        return $method === null
            ? $this->calls
            : array_values(array_filter($this->calls, static fn (array $call): bool => $call['method'] === $method));
    }

    public function assertCalled(string $method, ?int $times = null): void
    {
        $count = count($this->calls($method));

        if ($times === null) {
            Assert::assertGreaterThan(0, $count, 'Expected '.$method.'() to be called.');

            return;
        }

        Assert::assertSame($times, $count, 'Expected '.$method.'() to be called '.$times.' time(s), got '.$count.'.');
    }

    public function assertNotCalled(string $method): void
    {
        Assert::assertCount(0, $this->calls($method), 'Expected '.$method.'() not to be called.');
    }

    public function assertNothingCalled(): void
    {
        Assert::assertSame([], $this->calls, 'Expected no calls to the API.');
    }

    // ---- VideoCoreApi: account -------------------------------------------------------------

    public function account(): Account
    {
        $this->begin('account', []);
        $this->requireAbility(Ability::AccountRead);

        return Account::fromArray($this->accountData);
    }

    public function forgetCache(): void
    {
        $this->calls[] = ['method' => 'forgetCache', 'arguments' => []];
    }

    // ---- VideoCoreApi: videos --------------------------------------------------------------

    public function listVideos(
        ?VideoState $state = null,
        ?string $query = null,
        ?CarbonInterface $updatedSince = null,
        ?string $cursor = null,
        ?int $limit = null,
    ): VideoPage {
        throw_if($state === VideoState::Unknown, InvalidArgumentException::class, 'VideoState::Unknown cannot be used as a filter.');

        $this->begin('listVideos', ['state' => $state, 'query' => $query, 'updatedSince' => $updatedSince, 'cursor' => $cursor, 'limit' => $limit]);
        $this->requireAbility(Ability::VideosRead);

        $errors = [];

        if ($state === VideoState::Deleted) {
            $errors['state'] = ['The selected state is invalid.'];
        }

        if ($query !== null && (mb_strlen($query) < 1 || mb_strlen($query) > 100)) {
            $errors['q'] = ['The q must be between 1 and 100 characters.'];
        }

        if ($limit !== null && ($limit < 1 || $limit > 100)) {
            $errors['limit'] = ['The limit must be between 1 and 100.'];
        }

        if ($errors !== []) {
            $this->validationFailed($errors);
        }

        $limit ??= 50;
        $since = $updatedSince instanceof CarbonInterface ? $this->timestamp(CarbonImmutable::instance($updatedSince)) : null;
        $filters = md5((string) json_encode([$state?->value, $query, $since]));
        $after = $cursor === null ? null : $this->decodeCursor($cursor, $filters);
        $withTombstones = $since !== null && ! $state instanceof VideoState && $query === null;

        $rows = array_values(array_filter($this->videos, function (array $video) use ($state, $query, $since, $withTombstones, $after): bool {
            if ($video['state'] === 'deleted' && ! $withTombstones) {
                return false;
            }

            if ($state instanceof VideoState && $video['state'] !== $state->value) {
                return false;
            }

            if ($query !== null && ! str_contains(mb_strtolower((string) $video['title']), mb_strtolower($query))) {
                return false;
            }

            if ($since !== null && $video['updated_at'] < $since) {
                return false;
            }

            return $after === null || [$video['updated_at'], $video['id']] > $after;
        }));

        usort($rows, static fn (array $a, array $b): int => [$a['updated_at'], $a['id']] <=> [$b['updated_at'], $b['id']]);

        $hasMore = count($rows) > $limit || ($this->cursorOnFullLastPage && count($rows) === $limit);
        $rows = array_slice($rows, 0, $limit);
        $last = $rows === [] ? null : $rows[array_key_last($rows)];

        return VideoPage::fromArray([
            'data' => array_map(function (array $video): array {
                if ($video['state'] === 'deleted') {
                    return ['id' => $video['id'], 'state' => 'deleted', 'updated_at' => $video['updated_at']];
                }

                return $this->normalised($video);
            }, $rows),
            'next_cursor' => $hasMore && $last !== null ? $this->encodeCursor($last, $filters) : null,
        ]);
    }

    public function getVideo(string $videoId): Video
    {
        $this->begin('getVideo', ['videoId' => $videoId]);
        $this->requireAbility(Ability::VideosRead);

        return $this->videoFrom($this->find($videoId));
    }

    public function updateVideo(string $videoId, array $fields): Video
    {
        throw_if($fields === [], InvalidArgumentException::class, 'updateVideo() needs at least one field.');
        throw_if(array_key_exists('embed', $fields) && $fields['embed'] === [], InvalidArgumentException::class, 'updateVideo() refuses an empty embed object.');

        $this->begin('updateVideo', ['videoId' => $videoId, 'fields' => $fields]);
        $this->requireAbility(Ability::VideosWrite);

        $video = $this->find($videoId);
        $this->refuseDeleted($video);

        $changes = $this->validatedPatch($fields);

        if (($changes['embed']['require_signed_embed'] ?? false) === true && ! $this->hasSigningSecret) {
            throw VideoCoreApiException::forReason(Reason::SigningSecretMissing, 'The account has no signing secret yet. Create it in the VideoCore panel first.');
        }

        foreach ($changes['top'] as $key => $value) {
            $video[$key] = $value;
        }

        $video['embed'] = array_replace($video['embed'], $changes['embed']);
        $video['updated_at'] = $this->timestamp(CarbonImmutable::now());
        $this->videos[$videoId] = $video;

        return $this->videoFrom($video);
    }

    public function deleteVideo(string $videoId): Video
    {
        $this->begin('deleteVideo', ['videoId' => $videoId]);
        $this->requireAbility(Ability::VideosWrite);

        $video = $this->find($videoId);
        $this->refuseDeleted($video);

        $video['state'] = 'deleted';
        $video['has_poster'] = false;
        $video['source_bytes'] = null;
        $video['updated_at'] = $this->timestamp(CarbonImmutable::now());
        $this->videos[$videoId] = $video;

        return $this->videoFrom($video);
    }

    public function archiveVideo(string $videoId): Video
    {
        $this->begin('archiveVideo', ['videoId' => $videoId]);
        $this->requireAbility(Ability::VideosWrite);

        $video = $this->find($videoId);
        $this->refuseDeleted($video);

        if ($video['state'] === 'archived') {
            throw VideoCoreApiException::forReason(Reason::AlreadyArchived, 'This video is already archived.');
        }

        $video['state'] = 'archived';
        $video['updated_at'] = $this->timestamp(CarbonImmutable::now());
        $this->videos[$videoId] = $video;

        return $this->videoFrom($video);
    }

    public function reprocessVideo(string $videoId): Video
    {
        $this->begin('reprocessVideo', ['videoId' => $videoId]);
        $this->requireAbility(Ability::VideosWrite);

        $video = $this->find($videoId);
        $this->refuseDeleted($video);

        if ($video['state'] !== 'failed') {
            throw VideoCoreApiException::forReason(Reason::VideoNotFailed, 'Only a failed video can be reprocessed.');
        }

        if ($video['source_bytes'] === null) {
            throw VideoCoreApiException::forReason(Reason::NoSource, 'This video has no stored source. Upload the file again.');
        }

        $video['state'] = 'queued';
        $video['failure_reason'] = null;
        $video['updated_at'] = $this->timestamp(CarbonImmutable::now());
        $this->videos[$videoId] = $video;

        return $this->videoFrom($video);
    }

    public function posterUrl(string $videoId): PosterUrl
    {
        $this->begin('posterUrl', ['videoId' => $videoId]);
        $this->requireAbility(Ability::VideosRead);

        $video = $this->find($videoId);

        if ($video['state'] === 'deleted' || $video['has_poster'] !== true) {
            throw VideoCoreApiException::forReason(Reason::PosterNotAvailable, 'No poster image can be issued for this video.');
        }

        return PosterUrl::fromArray([
            'url' => 'https://store.videocore.test/posters/'.$videoId.'.jpg?signature='.bin2hex(random_bytes(8)),
            'valid_until' => $this->timestamp(CarbonImmutable::now()->addSeconds(300)),
        ]);
    }

    // ---- VideoCoreApi: embed rules and embed code ------------------------------------------

    public function listEmbedRules(string $videoId): array
    {
        $this->begin('listEmbedRules', ['videoId' => $videoId]);
        $this->requireAbility(Ability::VideosRead);

        $rules = $this->find($videoId)['embed_rules'];
        usort($rules, static fn (array $a, array $b): int => strcmp((string) $a['origin'], (string) $b['origin']));

        return array_map(EmbedRule::fromArray(...), $rules);
    }

    public function addEmbedRule(string $videoId, string $origin, PathMode $pathMode = PathMode::Off, ?string $pathRule = null): EmbedRule
    {
        throw_if($pathMode === PathMode::Unknown, InvalidArgumentException::class, 'PathMode::Unknown cannot be sent to the API.');

        $this->begin('addEmbedRule', ['videoId' => $videoId, 'origin' => $origin, 'pathMode' => $pathMode, 'pathRule' => $pathRule]);
        $this->requireAbility(Ability::VideosWrite);

        $video = $this->find($videoId);
        $this->refuseDeleted($video);

        $normalised = $this->normaliseOrigin($origin);
        $errors = [];

        if ($pathMode === PathMode::Off && $pathRule !== null) {
            $errors['path_rule'] = ['The path rule must be absent when the path mode is off.'];
        } elseif ($pathMode !== PathMode::Off && ($pathRule === null || ! str_starts_with($pathRule, '/') || mb_strlen($pathRule) > 255)) {
            $errors['path_rule'] = ['The path rule is required, must start with / and be at most 255 characters.'];
        }

        if ($errors !== []) {
            $this->validationFailed($errors);
        }

        foreach ($video['embed_rules'] as $existing) {
            if ($existing['origin'] === $normalised) {
                throw VideoCoreApiException::forReason(Reason::EmbedRuleExists, 'This origin is already a rule of this video.');
            }
        }

        $rule = [
            'id' => Str::uuid()->toString(),
            'origin' => $normalised,
            'path_mode' => $pathMode->value,
            'path_rule' => $pathRule,
            'created_at' => $this->timestamp(CarbonImmutable::now()),
        ];
        $video['embed_rules'][] = $rule;
        $video['updated_at'] = $rule['created_at'];
        $this->videos[$videoId] = $video;

        return EmbedRule::fromArray($rule);
    }

    public function removeEmbedRule(string $videoId, string $ruleId): void
    {
        $this->begin('removeEmbedRule', ['videoId' => $videoId, 'ruleId' => $ruleId]);
        $this->requireAbility(Ability::VideosWrite);

        $video = $this->find($videoId);
        $this->refuseDeleted($video);

        $remaining = array_values(array_filter($video['embed_rules'], static fn (array $rule): bool => $rule['id'] !== $ruleId));

        if (count($remaining) === count($video['embed_rules'])) {
            throw VideoCoreApiException::forReason(Reason::EmbedRuleNotFound, 'No such rule on this video.');
        }

        $video['embed_rules'] = $remaining;
        $video['updated_at'] = $this->timestamp(CarbonImmutable::now());
        $this->videos[$videoId] = $video;
    }

    public function embedCode(string $videoId): EmbedCode
    {
        $this->begin('embedCode', ['videoId' => $videoId]);
        $this->requireAbility(Ability::VideosRead);

        $video = $this->find($videoId);
        $this->refuseDeleted($video);

        $embed = $video['embed'];
        $url = self::BASE_URL.'/embed/'.$videoId;
        $options = array_filter([
            $embed['autoplay'] ? 'autoplay=1' : null,
            $embed['mute'] ? 'mute=1' : null,
            $embed['loop'] ? 'loop=1' : null,
        ]);

        if ($options !== []) {
            $url .= '?'.implode('&', $options);
        }

        $attributes = 'src="'.e($url).'" title="'.e((string) $video['title']).'" allow="autoplay; fullscreen; picture-in-picture" allowfullscreen loading="lazy" referrerpolicy="no-referrer-when-downgrade"';
        $html = $embed['sizing'] === 'fixed'
            ? '<iframe '.$attributes.' width="'.$embed['width'].'" height="'.$embed['height'].'"></iframe>'
            : "<div style=\"position:relative;padding-top:56.25%\">\n  <iframe ".$attributes."></iframe>\n</div>";

        return new EmbedCode($url, $html);
    }

    // ---- VideoCoreApi: upload tickets ------------------------------------------------------

    public function createUploadTicket(
        string $parentOrigin,
        ?string $title = null,
        array $origins = [],
        ?string $resumeVideoId = null,
    ): UploadTicket {
        $this->begin('createUploadTicket', ['parentOrigin' => $parentOrigin, 'title' => $title, 'origins' => $origins, 'resumeVideoId' => $resumeVideoId]);
        $this->requireAbility(Ability::UploadsCreate);

        if ($origins !== []) {
            $this->requireAbility(Ability::VideosWrite);
        }

        if ($this->accountData['entitlement']['state'] === EntitlementState::NoCurrentPeriod->value) {
            throw VideoCoreApiException::forReason(Reason::NoCurrentBillingPeriod, 'The account has no current billing period: uploads are unavailable.');
        }

        if ($resumeVideoId === null && $this->accountData['entitlement']['state'] === EntitlementState::BillingInactive->value) {
            throw VideoCoreApiException::forReason(Reason::BillingInactive, 'No active subscription: uploads are refused.');
        }

        $errors = [];

        if ($title !== null && (mb_strlen($title) < 1 || mb_strlen($title) > 255)) {
            $errors['title'] = ['The title must be between 1 and 255 characters.'];
        }

        if (count($origins) > 10) {
            $errors['origins'] = ['At most 10 origins are accepted.'];
        }

        if ($errors !== []) {
            $this->validationFailed($errors);
        }

        $this->normaliseOrigin($parentOrigin);

        foreach ($origins as $origin) {
            $this->normaliseOrigin($origin);
        }

        if ($resumeVideoId !== null) {
            $video = $this->find($resumeVideoId);

            if ($video['state'] !== 'uploading' || ! isset($this->uploadsOpenedByKey[$resumeVideoId])) {
                throw VideoCoreApiException::forReason(Reason::UploadNotResumable, 'This video has no unfinished upload opened by a ticket of this key.');
            }
        }

        $now = CarbonImmutable::now();
        $this->tickets = array_values(array_filter($this->tickets, static fn (array $ticket): bool => $ticket['expires_at'] > $now->getTimestamp()));

        $ownOpen = count(array_filter($this->tickets, static fn (array $ticket): bool => $ticket['own_key']));

        if ($ownOpen >= self::MAX_OPEN_TICKETS_PER_KEY || count($this->tickets) >= self::MAX_OPEN_TICKETS_PER_ACCOUNT) {
            throw VideoCoreApiException::forReason(Reason::TooManyOpenTickets, 'Too many open upload tickets.');
        }

        $expiresAt = $now->addSeconds(self::TICKET_LIFETIME_SECONDS);
        $this->tickets[] = ['expires_at' => $expiresAt->getTimestamp(), 'own_key' => true];
        $ticketId = Str::uuid()->toString();

        return UploadTicket::fromArray([
            'ticket_id' => $ticketId,
            'widget_url' => self::BASE_URL.'/upload-widget/'.$ticketId.'#code='.bin2hex(random_bytes(32)),
            'expires_at' => $this->timestamp($expiresAt),
            'resume_video_id' => $resumeVideoId,
        ]);
    }

    // ---- VideoCoreApi: signed embeds -------------------------------------------------------

    /**
     * Applies the checks of docs/api/v1-signed-embed.md in the contract's order. A successful call gives
     * the account a signing secret, as the real endpoint does on first use. The signature is a real
     * HMAC made with a fixed fake secret, so `EmbedSigner::payload()` describes what it covers.
     */
    public function signEmbed(string $videoId, string $origin, ?string $visitorIp = null, ?int $lifetimeSeconds = null): SignedEmbedUrl
    {
        $this->begin('signEmbed', ['videoId' => $videoId, 'origin' => $origin, 'visitorIp' => $visitorIp, 'lifetimeSeconds' => $lifetimeSeconds]);
        $this->requireAbility(Ability::EmbedSign);

        $video = $this->find($videoId);
        $this->refuseDeleted($video);

        $errors = [];

        if (trim($origin) === '') {
            $errors['origin'] = ['The origin field is required.'];
        } elseif (mb_strlen($origin) > 255) {
            $errors['origin'] = ['The origin must not be greater than 255 characters.'];
        }

        if ($visitorIp !== null && EmbedSigner::canonicalAddress($visitorIp) === null) {
            $errors['visitor_ip'] = ['The visitor ip must be a valid IP address.'];
        }

        if ($lifetimeSeconds !== null && ($lifetimeSeconds < 1 || $lifetimeSeconds > self::MAX_SIGNED_LIFETIME_SECONDS)) {
            $errors['lifetime_seconds'] = ['The lifetime seconds must be between 1 and '.self::MAX_SIGNED_LIFETIME_SECONDS.'.'];
        }

        if ($errors !== []) {
            $this->validationFailed($errors);
        }

        if ($video['embed']['enabled'] !== true) {
            throw VideoCoreApiException::forReason(Reason::EmbeddingDisabled, 'Embedding is switched off for this video.');
        }

        $canonical = $this->normaliseOrigin($origin);

        if (! array_any($video['embed_rules'], static fn (array $rule): bool => $rule['origin'] === $canonical)) {
            throw VideoCoreApiException::forReason(Reason::OriginNotAllowed, 'This origin is not an embed rule of this video.');
        }

        $this->hasSigningSecret = true;

        $now = CarbonImmutable::now();
        $signed = new EmbedSigner(self::FAKE_SIGNING_SECRET, static fn (): int => $now->getTimestamp())
            ->sign($videoId, $canonical, $visitorIp, $lifetimeSeconds ?? self::MAX_SIGNED_LIFETIME_SECONDS);

        $embed = $video['embed'];
        $query = array_filter([
            'autoplay' => $embed['autoplay'] ? '1' : null,
            'mute' => $embed['mute'] ? '1' : null,
            'loop' => $embed['loop'] ? '1' : null,
        ]);

        return SignedEmbedUrl::fromArray([
            'embed_url' => self::BASE_URL.'/embed/'.$videoId.'?'.http_build_query([...$query, ...$signed->toQuery()]),
            'expires_at' => $this->timestamp(CarbonImmutable::createFromTimestampUTC($signed->expires)),
            'origin' => $canonical,
            'address_bound' => $signed->boundToAddress,
        ]);
    }

    // ---- Webhook endpoints: seeding and inspection -----------------------------------------

    /**
     * Gives (or takes away) the `webhooks:manage` ability of the fake key. The default key lacks it.
     */
    public function grantWebhookManagement(bool $granted = true): self
    {
        $abilities = array_values(array_diff($this->accountData['api_key']['abilities'] ?? [], [Ability::WebhooksManage->value]));

        if ($granted) {
            $abilities[] = Ability::WebhooksManage->value;
        }

        $this->accountData['api_key']['abilities'] = $abilities;

        return $this;
    }

    /**
     * Adds an endpoint of this account. Pass contract fields to override the defaults (`url`, `events`,
     * `active`, `disabled_reason`, `consecutive_failures`, ...); `secret` sets its signing secret. Seeding
     * `active => false` also sets `disabled_at` and, unless given, the reason `consecutive_failures`.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function seedWebhookEndpoint(array $attributes = []): WebhookEndpoint
    {
        $now = $this->timestamp(CarbonImmutable::now());
        $secret = is_string($attributes['secret'] ?? null) ? $attributes['secret'] : $this->newWebhookSecret();
        unset($attributes['secret']);

        $row = array_replace([
            'id' => (string) Str::uuid(),
            'url' => 'https://shop.example/videocore/webhook',
            'events' => SubscribableWebhookEvents::all(),
            'active' => true,
            'disabled_at' => null,
            'disabled_reason' => null,
            'consecutive_failures' => 0,
            'secret_hint' => $this->webhookSecretHint($secret),
            'secret_rotated_at' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ], $attributes);

        if ($row['active'] === false) {
            $row['disabled_at'] ??= $now;
            $row['disabled_reason'] ??= WebhookEndpoint::DISABLED_CONSECUTIVE_FAILURES;
        }

        $this->webhookEndpoints[(string) $row['id']] = $row;
        $this->webhookSecrets[(string) $row['id']] = $secret;

        return WebhookEndpoint::fromArray($row);
    }

    /**
     * Returns the id of an endpoint that belongs to another account. Another account's endpoint is
     * invisible to this one, so every call that names the id answers 404 webhook_endpoint_not_found,
     * exactly like an unknown id (docs/api/v1-webhook-endpoints.md section 1).
     */
    public function seedForeignWebhookEndpoint(): string
    {
        return (string) Str::uuid();
    }

    /**
     * Adds a delivery log row to an endpoint; the newest one added is listed first. Pass contract fields
     * (`event_type`, `status`, `attempts`, `last_status_code`, `last_error_class`, ...) to override.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function seedWebhookDelivery(string $endpointId, array $attributes = []): WebhookDelivery
    {
        $this->findWebhookEndpoint($endpointId);

        $now = $this->timestamp(CarbonImmutable::now());

        $row = array_replace([
            'id' => (string) Str::uuid(),
            'event_id' => 'evt_'.Str::lower((string) Str::ulid()),
            'event_type' => 'video.ready',
            'status' => 'succeeded',
            'attempts' => 1,
            'last_status_code' => 200,
            'last_error_class' => null,
            'last_duration_ms' => 120,
            'last_attempt_at' => $now,
            'next_attempt_at' => null,
            'succeeded_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ], $attributes);

        $this->webhookDeliveries[$endpointId][] = $row;

        return WebhookDelivery::fromArray($row);
    }

    /**
     * Changes fields of the delivery that carries this event id (in any endpoint), to model what happened
     * to it after it was queued.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function updateWebhookDelivery(string $eventId, array $attributes): void
    {
        foreach ($this->webhookDeliveries as $endpointId => $rows) {
            foreach ($rows as $index => $row) {
                if ($row['event_id'] === $eventId) {
                    $this->webhookDeliveries[$endpointId][$index] = array_replace($row, $attributes);
                }
            }
        }
    }

    /**
     * Makes creating or reactivating with this host answer 422 webhook_url_not_public, which is what the
     * real server answers for a host that does not resolve (docs/api/v1-webhook-endpoints.md section 5:
     * `webhook_url_unresolvable` is defined but no longer returned).
     */
    public function withUnresolvableWebhookHost(string $host): self
    {
        $this->unresolvableWebhookHosts[] = strtolower($host);

        return $this;
    }

    /**
     * @return list<WebhookEndpoint>
     */
    public function webhookEndpoints(): array
    {
        return array_values(array_map(WebhookEndpoint::fromArray(...), $this->webhookEndpoints));
    }

    /**
     * The current signing secret of an endpoint, for assertions. The API itself never returns it again.
     */
    public function webhookSecretOf(string $endpointId): string
    {
        Assert::assertArrayHasKey($endpointId, $this->webhookSecrets, 'No such seeded webhook endpoint.');

        return $this->webhookSecrets[$endpointId];
    }

    /**
     * The `event_id` of the newest test event queued by sendWebhookTest(), or null when none was.
     */
    public function lastWebhookTestEventId(): ?string
    {
        return $this->lastWebhookTestEventId;
    }

    // ---- VideoCoreApi: webhook endpoints -----------------------------------------------------

    public function listWebhookEndpoints(): array
    {
        $this->begin('listWebhookEndpoints', []);
        $this->requireAbility(Ability::WebhooksManage);

        return $this->webhookEndpoints();
    }

    public function createWebhookEndpoint(string $url, array $events): WebhookEndpointWithSecret
    {
        $this->begin('createWebhookEndpoint', ['url' => $url, 'events' => $events]);
        $this->requireAbility(Ability::WebhooksManage);

        $cleanEvents = $this->validatedWebhookEvents($events);
        $cleanUrl = $this->validatedWebhookUrl($url);

        if (count($this->webhookEndpoints) >= self::MAX_WEBHOOK_ENDPOINTS) {
            throw VideoCoreApiException::forReason(Reason::WebhookEndpointLimitReached, 'The account already has the maximum number of webhook endpoints.');
        }

        $secret = $this->newWebhookSecret();
        $now = $this->timestamp(CarbonImmutable::now());
        $row = [
            'id' => (string) Str::uuid(),
            'url' => $cleanUrl,
            'events' => $cleanEvents,
            'active' => true,
            'disabled_at' => null,
            'disabled_reason' => null,
            'consecutive_failures' => 0,
            'secret_hint' => $this->webhookSecretHint($secret),
            'secret_rotated_at' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ];

        $this->webhookEndpoints[$row['id']] = $row;
        $this->webhookSecrets[$row['id']] = $secret;

        return new WebhookEndpointWithSecret(WebhookEndpoint::fromArray($row), new WebhookSecret($secret));
    }

    public function getWebhookEndpoint(string $endpointId): WebhookEndpoint
    {
        $this->begin('getWebhookEndpoint', ['endpointId' => $endpointId]);
        $this->requireAbility(Ability::WebhooksManage);

        return WebhookEndpoint::fromArray($this->findWebhookEndpoint($endpointId));
    }

    public function updateWebhookEndpoint(string $endpointId, ?string $url = null, ?array $events = null, bool $reactivate = false): WebhookEndpoint
    {
        throw_if($url === null && $events === null && ! $reactivate, InvalidArgumentException::class, 'updateWebhookEndpoint() needs at least one change.');

        $this->begin('updateWebhookEndpoint', ['endpointId' => $endpointId, 'url' => $url, 'events' => $events, 'reactivate' => $reactivate]);
        $this->requireAbility(Ability::WebhooksManage);

        $row = $this->findWebhookEndpoint($endpointId);

        if ($url !== null) {
            $row['url'] = $this->validatedWebhookUrl($url);
        }

        if ($events !== null) {
            $row['events'] = $this->validatedWebhookEvents($events);
        }

        if ($reactivate && $row['active'] !== true) {
            $this->validatedWebhookUrl((string) $row['url']);
            $row['active'] = true;
            $row['disabled_at'] = null;
            $row['disabled_reason'] = null;
            $row['consecutive_failures'] = 0;
        }

        $row['updated_at'] = $this->timestamp(CarbonImmutable::now());
        $this->webhookEndpoints[$endpointId] = $row;

        return WebhookEndpoint::fromArray($row);
    }

    public function deleteWebhookEndpoint(string $endpointId): void
    {
        $this->begin('deleteWebhookEndpoint', ['endpointId' => $endpointId]);
        $this->requireAbility(Ability::WebhooksManage);

        $this->findWebhookEndpoint($endpointId);

        unset($this->webhookEndpoints[$endpointId], $this->webhookSecrets[$endpointId], $this->webhookDeliveries[$endpointId]);
    }

    public function rotateWebhookSecret(string $endpointId): WebhookEndpointWithSecret
    {
        $this->begin('rotateWebhookSecret', ['endpointId' => $endpointId]);
        $this->requireAbility(Ability::WebhooksManage);

        $row = $this->findWebhookEndpoint($endpointId);
        $secret = $this->newWebhookSecret();
        $now = $this->timestamp(CarbonImmutable::now());

        $row['secret_hint'] = $this->webhookSecretHint($secret);
        $row['secret_rotated_at'] = $now;
        $row['updated_at'] = $now;

        $this->webhookEndpoints[$endpointId] = $row;
        $this->webhookSecrets[$endpointId] = $secret;

        return new WebhookEndpointWithSecret(WebhookEndpoint::fromArray($row), new WebhookSecret($secret));
    }

    public function sendWebhookTest(string $endpointId): WebhookTestEvent
    {
        $this->begin('sendWebhookTest', ['endpointId' => $endpointId]);
        $this->requireAbility(Ability::WebhooksManage);

        $row = $this->findWebhookEndpoint($endpointId);

        if ($row['active'] !== true) {
            throw VideoCoreApiException::forReason(Reason::WebhookEndpointInactive, 'This webhook endpoint is disabled. Reactivate it first.');
        }

        $eventId = 'evt_'.Str::lower((string) Str::ulid());
        $this->lastWebhookTestEventId = $eventId;

        $this->seedWebhookDelivery($endpointId, [
            'event_id' => $eventId,
            'event_type' => 'webhook.test',
            'status' => 'pending',
            'attempts' => 0,
            'last_status_code' => null,
            'last_duration_ms' => null,
            'last_attempt_at' => null,
            'succeeded_at' => null,
        ]);

        return WebhookTestEvent::fromArray([
            'event_id' => $eventId,
            'event_type' => 'webhook.test',
            'created_at' => $this->timestamp(CarbonImmutable::now()),
        ]);
    }

    public function listWebhookDeliveries(string $endpointId, ?string $cursor = null, ?int $limit = null): WebhookDeliveryPage
    {
        $this->begin('listWebhookDeliveries', ['endpointId' => $endpointId, 'cursor' => $cursor, 'limit' => $limit]);
        $this->requireAbility(Ability::WebhooksManage);

        $this->findWebhookEndpoint($endpointId);

        if ($limit !== null && ($limit < 1 || $limit > 100)) {
            $this->validationFailed(['limit' => ['The limit must be between 1 and 100.']]);
        }

        $rows = array_reverse($this->webhookDeliveries[$endpointId] ?? []);

        if ($cursor !== null) {
            $after = $this->decodeWebhookCursor($cursor, $endpointId);
            $position = array_search($after, array_column($rows, 'id'), true);
            $rows = $position === false ? [] : array_slice($rows, $position + 1);
        }

        $size = $limit ?? 50;
        $page = array_slice($rows, 0, $size);
        $more = count($rows) > $size;

        return WebhookDeliveryPage::fromArray([
            'data' => $page,
            'next_cursor' => $more && $page !== [] ? $this->encodeWebhookCursor($endpointId, (string) $page[count($page) - 1]['id']) : null,
        ]);
    }

    // ---- Internals -------------------------------------------------------------------------

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function begin(string $method, array $arguments): void
    {
        $this->calls[] = ['method' => $method, 'arguments' => $arguments];

        $failure = array_shift($this->failures);

        if (! $failure instanceof VideoCoreException && isset($this->methodFailures[$method])) {
            $failure = array_shift($this->methodFailures[$method]);
        }

        throw_if($failure instanceof VideoCoreException, $failure);
    }

    private function requireAbility(Ability $ability): void
    {
        $abilities = $this->accountData['api_key']['abilities'] ?? [];

        if (! in_array($ability->value, $abilities, true)) {
            throw VideoCoreApiException::forReason(Reason::AbilityMissing, 'The API key lacks the ability '.$ability->value.'.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function find(string $videoId): array
    {
        if (! Uuid::isCanonical($videoId) || ! isset($this->videos[$videoId])) {
            throw VideoCoreApiException::forReason(Reason::VideoNotFound, 'No such video in this account.');
        }

        return $this->videos[$videoId];
    }

    /**
     * @param  array<string, mixed>  $video
     */
    private function refuseDeleted(array $video): void
    {
        if ($video['state'] === 'deleted') {
            throw VideoCoreApiException::forReason(Reason::AlreadyDeleted, 'This video is deleted.');
        }
    }

    /**
     * @param  array<string, mixed>  $video
     */
    private function videoFrom(array $video): Video
    {
        return Video::fromArray($this->normalised($video));
    }

    /**
     * The video as the API shows it: `failure_reason` only in state failed, rules ordered by origin.
     *
     * @param  array<string, mixed>  $video
     * @return array<string, mixed>
     */
    private function normalised(array $video): array
    {
        if ($video['state'] !== 'failed') {
            $video['failure_reason'] = null;
        }

        $rules = $video['embed_rules'];
        usort($rules, static fn (array $a, array $b): int => strcmp((string) $a['origin'], (string) $b['origin']));
        $video['embed_rules'] = $rules;

        return $video;
    }

    private function timestamp(CarbonImmutable $time): string
    {
        return $time->utc()->format(self::TIMESTAMP_FORMAT);
    }

    /**
     * @param  array<string, list<string>>  $errors
     */
    private function validationFailed(array $errors): never
    {
        throw VideoCoreApiException::forReason(Reason::ValidationFailed, 'The request is invalid.', errors: $errors);
    }

    /**
     * @param  array<string, mixed>  $fields
     * @return array{top: array<string, mixed>, embed: array<string, mixed>}
     */
    private function validatedPatch(array $fields): array
    {
        $errors = [];
        $top = [];
        $embed = [];

        foreach ($fields as $name => $value) {
            switch ($name) {
                case 'title':
                    $title = is_string($value) ? trim($value) : null;

                    if ($title === null || mb_strlen($title) < 1 || mb_strlen($title) > 255) {
                        $errors['title'] = ['The title must be 1 to 255 characters.'];
                    } else {
                        $top['title'] = $title;
                    }

                    break;
                case 'description':
                    if ($value !== null && (! is_string($value) || mb_strlen($value) > 5000)) {
                        $errors['description'] = ['The description must be at most 5000 characters.'];
                    } else {
                        $top['description'] = $value === '' ? null : $value;
                    }

                    break;
                case 'embed':
                    [$embed, $embedErrors] = $this->validatedEmbed($value);
                    $errors += $embedErrors;

                    break;
                default:
                    $errors[(string) $name] = ['This field is not accepted.'];
            }
        }

        if ($errors !== []) {
            $this->validationFailed($errors);
        }

        return ['top' => $top, 'embed' => $embed];
    }

    /**
     * @return array{0: array<string, mixed>, 1: array<string, list<string>>}
     */
    private function validatedEmbed(mixed $value): array
    {
        if (! is_array($value)) {
            return [[], ['embed' => ['The embed object needs at least one field.']]];
        }

        $errors = [];
        $embed = [];

        foreach ($value as $name => $option) {
            $path = 'embed.'.$name;
            $valid = match ($name) {
                'sizing' => in_array($option, ['responsive', 'fixed'], true),
                'width' => is_int($option) && $option >= 160 && $option <= 7680,
                'height' => is_int($option) && $option >= 90 && $option <= 4320,
                'autoplay', 'mute', 'loop', 'require_signed_embed' => is_bool($option),
                default => null,
            };

            if ($valid === null) {
                $errors[$path] = ['This field is not accepted.'];
            } elseif ($valid === false) {
                $errors[$path] = ['The '.$name.' is invalid.'];
            } else {
                $embed[$name] = $option;
            }
        }

        return [$embed, $errors];
    }

    /**
     * Normalises an origin like the server (contract section 8): https only, lowercase host, default
     * port and trailing dot or slash removed; a path, query, fragment, user info or wildcard is refused.
     */
    private function normaliseOrigin(string $origin): string
    {
        $parts = parse_url(trim($origin));

        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host']) || mb_strlen($origin) > 255) {
            throw VideoCoreApiException::forReason(Reason::InvalidOrigin, 'The origin must be an absolute https:// origin.');
        }

        if (strtolower($parts['scheme']) !== 'https') {
            throw VideoCoreApiException::forReason(Reason::InvalidOrigin, 'Only https:// origins are accepted.');
        }

        if (isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment']) || ! in_array($parts['path'] ?? '', ['', '/'], true)) {
            throw VideoCoreApiException::forReason(Reason::InvalidOrigin, 'The origin must not contain a path, query, fragment or user info.');
        }

        $host = rtrim(strtolower($parts['host']), '.');

        if ($host === '' || str_contains($host, '*')) {
            throw VideoCoreApiException::forReason(Reason::InvalidOrigin, 'The origin host is invalid; wildcards are not accepted.');
        }

        $port = $parts['port'] ?? 443;

        return 'https://'.$host.($port === 443 ? '' : ':'.$port);
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function encodeCursor(array $row, string $filters): string
    {
        return rtrim(strtr(base64_encode((string) json_encode(['u' => $row['updated_at'], 'i' => $row['id'], 'f' => $filters])), '+/', '-_'), '=');
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function decodeCursor(string $cursor, string $filters): array
    {
        $decoded = json_decode((string) base64_decode(strtr($cursor, '-_', '+/'), true), true);

        if (! is_array($decoded) || ! isset($decoded['u'], $decoded['i'], $decoded['f']) || $decoded['f'] !== $filters) {
            throw VideoCoreApiException::forReason(Reason::InvalidCursor, 'The cursor is malformed or was made with other filters.');
        }

        return [(string) $decoded['u'], (string) $decoded['i']];
    }

    /**
     * @return array<string, mixed>
     */
    private function findWebhookEndpoint(string $endpointId): array
    {
        if (! Uuid::isCanonical($endpointId) || ! isset($this->webhookEndpoints[$endpointId])) {
            throw VideoCoreApiException::forReason(Reason::WebhookEndpointNotFound, 'No such webhook endpoint in this account.');
        }

        return $this->webhookEndpoints[$endpointId];
    }

    private function newWebhookSecret(): string
    {
        return 'vcwh_'.bin2hex(random_bytes(24));
    }

    private function webhookSecretHint(string $secret): string
    {
        return substr($secret, 0, 9).'...';
    }

    /**
     * @param  array<array-key, mixed>  $events
     * @return list<string>
     */
    private function validatedWebhookEvents(array $events): array
    {
        $subscribable = SubscribableWebhookEvents::all();

        if ($events === [] || ! array_is_list($events)) {
            $this->validationFailed(['events' => ['The events field must be a list with at least one event type.']]);
        }

        $errors = [];

        foreach ($events as $index => $event) {
            if (! is_string($event) || ! in_array($event, $subscribable, true)) {
                $errors['events.'.$index] = ['The selected event type is invalid.'];
            } elseif (array_keys($events, $event, true) !== [$index]) {
                $errors['events.'.$index] = ['The event type has a duplicate value.'];
            }
        }

        if ($errors !== []) {
            $this->validationFailed($errors);
        }

        sort($events);

        return array_map(strval(...), $events);
    }

    /**
     * Applies the URL rules of docs/api/v1-webhook-endpoints.md section 3 and returns the trimmed URL.
     */
    private function validatedWebhookUrl(string $url): string
    {
        $url = trim($url);

        if ($url === '') {
            $this->validationFailed(['url' => ['The url field is required.']]);
        }

        if (mb_strlen($url) > 2048) {
            $this->validationFailed(['url' => ['The url field must not be greater than 2048 characters.']]);
        }

        $parts = preg_match('/[\x00-\x20\x7f\\\\]|[^\x00-\x7f]/', $url) === 1 ? false : parse_url($url);

        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host']) || $parts['host'] === '') {
            throw VideoCoreApiException::forReason(Reason::WebhookUrlInvalid, 'The webhook URL is not an absolute URL with a host.');
        }

        if (strtolower($parts['scheme']) !== 'https') {
            throw VideoCoreApiException::forReason(Reason::WebhookUrlNotHttps, 'The webhook URL must use https.');
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            throw VideoCoreApiException::forReason(Reason::WebhookUrlUserinfo, 'The webhook URL must not contain a user name or password.');
        }

        if (isset($parts['port']) && $parts['port'] !== 443) {
            throw VideoCoreApiException::forReason(Reason::WebhookUrlPort, 'The webhook URL must use port 443.');
        }

        $host = strtolower(trim($parts['host'], '[]'));

        $isAddress = filter_var($host, FILTER_VALIDATE_IP) !== false;

        if (! $isAddress && preg_match('/(?:^|\.)(?:0x[0-9a-f]*|[0-9]+)\.?$/i', $host) === 1) {
            throw VideoCoreApiException::forReason(Reason::WebhookUrlInvalid, 'The webhook URL host is a numeric spelling of an address.');
        }

        if (in_array($host, $this->unresolvableWebhookHosts, true)) {
            throw VideoCoreApiException::forReason(Reason::WebhookUrlNotPublic, 'The webhook URL host is not a public address.');
        }

        $isPublicAddress = $isAddress && filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;

        if ($host === 'localhost' || str_ends_with($host, '.localhost') || ($isAddress && ! $isPublicAddress)) {
            throw VideoCoreApiException::forReason(Reason::WebhookUrlNotPublic, 'The webhook URL host is not a public address.');
        }

        return $url;
    }

    private function encodeWebhookCursor(string $endpointId, string $lastDeliveryId): string
    {
        return rtrim(strtr(base64_encode((string) json_encode(['endpoint' => $endpointId, 'after' => $lastDeliveryId])), '+/', '-_'), '=');
    }

    private function decodeWebhookCursor(string $cursor, string $endpointId): string
    {
        $decoded = json_decode((string) base64_decode(strtr($cursor, '-_', '+/'), true), true);

        if (! is_array($decoded) || ($decoded['endpoint'] ?? null) !== $endpointId || ! is_string($decoded['after'] ?? null)) {
            throw VideoCoreApiException::forReason(Reason::InvalidCursor, 'The cursor is not valid for this endpoint.');
        }

        return $decoded['after'];
    }
}
