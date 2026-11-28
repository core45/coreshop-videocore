<?php

declare(strict_types=1);

namespace Core45\VideoCore\Contracts;

use Carbon\CarbonInterface;
use Core45\VideoCore\Data\Account;
use Core45\VideoCore\Data\EmbedCode;
use Core45\VideoCore\Data\EmbedRule;
use Core45\VideoCore\Data\PosterUrl;
use Core45\VideoCore\Data\SignedEmbedUrl;
use Core45\VideoCore\Data\UploadTicket;
use Core45\VideoCore\Data\Video;
use Core45\VideoCore\Data\VideoPage;
use Core45\VideoCore\Data\WebhookDeliveryPage;
use Core45\VideoCore\Data\WebhookEndpoint;
use Core45\VideoCore\Data\WebhookEndpointWithSecret;
use Core45\VideoCore\Data\WebhookTestEvent;
use Core45\VideoCore\Enums\PathMode;
use Core45\VideoCore\Enums\VideoState;
use Core45\VideoCore\Exceptions\VideoCoreApiException;
use Core45\VideoCore\Exceptions\VideoCoreNotConfigured;
use Core45\VideoCore\Exceptions\VideoCoreUnavailable;

/**
 * The VideoCore API v1 operations the shop needs (docs/api/v1.md in the VideoCore repository).
 * Every method may throw:
 *
 * - VideoCoreNotConfigured before any request, when the URL or the key is missing;
 * - VideoCoreUnavailable when no HTTP answer arrives;
 * - VideoCoreApiException for every non-2xx answer (read its `reason`, never its message).
 *
 * Analytics is intentionally absent: it lives in a separate VideoCoreAnalyticsApi contract so this
 * one never has to change when analytics grows. The host can override this binding; the default
 * is Core45\VideoCore\Api\VideoCoreClient and tests bind Core45\VideoCore\Testing\FakeVideoCoreApi.
 *
 * Retries after a lost answer (contract section 14): treat 409 already_deleted on deleteVideo,
 * 409 already_archived on archiveVideo and 404 embed_rule_not_found on removeEmbedRule as "the
 * desired state already holds". 409 embed_rule_exists on addEmbedRule is NOT success: it only means
 * the origin is present, with whatever path settings; use Support\EmbedRuleEnsurer to compare them.
 */
interface VideoCoreApi
{
    // ---- Account ---------------------------------------------------------------------------

    /**
     * GET /account (ability account:read). Cached for config('videocore.cache.account_seconds').
     *
     * @throws VideoCoreNotConfigured|VideoCoreUnavailable|VideoCoreApiException
     */
    public function account(): Account;

    /**
     * Forgets the cached account answer of the configured credentials. The next account() call
     * asks the server.
     */
    public function forgetCache(): void;

    // ---- Videos ----------------------------------------------------------------------------

    /**
     * GET /videos (ability videos:read). Items are full videos, `embed_rules` included. Pass `$cursor`
     * from the previous page's nextCursor together with exactly the same `$state`, `$query` and
     * `$updatedSince` as the first request (omitting or adding one gives 422 invalid_cursor);
     * `$limit` may change. Never decode a cursor. `$query` is matched literally by the server.
     * `$updatedSince` is sent in the `Z` form (whole seconds). VideoState::Deleted is refused by the
     * server (422 validation_failed). Order is ascending by updated_at, then id. Use
     * Support\VideoPager to walk every page with the filters resent for you.
     *
     * @throws VideoCoreNotConfigured|VideoCoreUnavailable|VideoCoreApiException
     */
    public function listVideos(
        ?VideoState $state = null,
        ?string $query = null,
        ?CarbonInterface $updatedSince = null,
        ?string $cursor = null,
        ?int $limit = null,
    ): VideoPage;

    /**
     * GET /videos/{videoId} (ability videos:read). A deleted video answers with state deleted.
     *
     * @throws VideoCoreNotConfigured|VideoCoreUnavailable|VideoCoreApiException
     */
    public function getVideo(string $videoId): Video;

    /**
     * PATCH /videos/{videoId} (ability videos:write). Only the keys present are changed, all or
     * nothing. A key set to null is sent as null (only `description` accepts it). At least one key
     * is required, and `embed`, when present, needs at least one key: an empty `$fields` or an empty
     * `embed` throws InvalidArgumentException before any request (the server refuses both). Switching
     * `embed.require_signed_embed` on answers 409 signing_secret_missing while the account has no signing
     * secret; a deleted video answers 409 already_deleted.
     *
     * @param  array{title?: string, description?: string|null, embed?: array{sizing?: string, width?: int, height?: int, autoplay?: bool, mute?: bool, loop?: bool, require_signed_embed?: bool}}  $fields
     *
     * @throws VideoCoreNotConfigured|VideoCoreUnavailable|VideoCoreApiException
     */
    public function updateVideo(string $videoId, array $fields): Video;

    /**
     * DELETE /videos/{videoId} (ability videos:write). Cannot be undone; returns the video in state deleted.
     *
     * @throws VideoCoreNotConfigured|VideoCoreUnavailable|VideoCoreApiException
     */
    public function deleteVideo(string $videoId): Video;

    /**
     * POST /videos/{videoId}/archive (ability videos:write). There is no un-archive.
     *
     * @throws VideoCoreNotConfigured|VideoCoreUnavailable|VideoCoreApiException
     */
    public function archiveVideo(string $videoId): Video;

    /**
     * POST /videos/{videoId}/reprocess (ability videos:write). Answers 202; the video is queued.
     *
     * @throws VideoCoreNotConfigured|VideoCoreUnavailable|VideoCoreApiException
     */
    public function reprocessVideo(string $videoId): Video;

    /**
     * GET /videos/{videoId}/poster (ability videos:read). The API presigns a new URL on every call;
     * `validUntil` is that URL's exact expiry (300 s). A bearer link: use it at once, never store,
     * cache or show it on a customer page.
     *
     * @throws VideoCoreNotConfigured|VideoCoreUnavailable|VideoCoreApiException
     */
    public function posterUrl(string $videoId): PosterUrl;

    // ---- Embed rules and embed code --------------------------------------------------------

    /**
     * GET /videos/{videoId}/embed-rules (ability videos:read), ordered by origin.
     *
     * @return list<EmbedRule>
     *
     * @throws VideoCoreNotConfigured|VideoCoreUnavailable|VideoCoreApiException
     */
    public function listEmbedRules(string $videoId): array;

    /**
     * POST /videos/{videoId}/embed-rules (ability videos:write). `$pathRule` is required when
     * `$pathMode` is not Off and must be null when it is Off. 409 embed_rule_exists only says the
     * origin is present; the stored rule may have other path settings (see Support\EmbedRuleEnsurer).
     *
     * @throws VideoCoreNotConfigured|VideoCoreUnavailable|VideoCoreApiException
     */
    public function addEmbedRule(string $videoId, string $origin, PathMode $pathMode = PathMode::Off, ?string $pathRule = null): EmbedRule;

    /**
     * DELETE /videos/{videoId}/embed-rules/{ruleId} (ability videos:write).
     *
     * @throws VideoCoreNotConfigured|VideoCoreUnavailable|VideoCoreApiException
     */
    public function removeEmbedRule(string $videoId, string $ruleId): void;

    /**
     * GET /videos/{videoId}/embed (ability videos:read).
     *
     * @throws VideoCoreNotConfigured|VideoCoreUnavailable|VideoCoreApiException
     */
    public function embedCode(string $videoId): EmbedCode;

    // ---- Upload tickets --------------------------------------------------------------------

    /**
     * POST /upload-tickets (ability uploads:create, and videos:write when `$origins` is sent).
     * Pass `$resumeVideoId` to resume that video's unfinished upload; `$title` and `$origins` are
     * ignored by the server for a resume ticket. Each call makes a new ticket. Refusals are checked in
     * this order: account suspended, 422 no_current_billing_period, 403 billing_inactive.
     *
     * @param  list<string>  $origins  Up to 10 origins added as embed rules when the upload completes.
     *
     * @throws VideoCoreNotConfigured|VideoCoreUnavailable|VideoCoreApiException
     */
    public function createUploadTicket(
        string $parentOrigin,
        ?string $title = null,
        array $origins = [],
        ?string $resumeVideoId = null,
    ): UploadTicket;

    // ---- Signed embeds ---------------------------------------------------------------------

    /**
     * POST /videos/{videoId}/signed-embed (ability embed:sign). VideoCore signs and returns the player
     * URL; the shop must have decided that the visitor may watch before asking. Pass `$visitorIp` only
     * to bind the signature to the visitor's address; `$lifetimeSeconds` null asks for the server's
     * maximum (300 by default). Every call issues a new signature, so a retry is safe. The result is a
     * bearer value: never store, cache or log it.
     *
     * @throws VideoCoreNotConfigured|VideoCoreUnavailable|VideoCoreApiException
     */
    public function signEmbed(string $videoId, string $origin, ?string $visitorIp = null, ?int $lifetimeSeconds = null): SignedEmbedUrl;

    // ---- Webhook endpoints (docs/api/v1-webhook-endpoints.md, ability webhooks:manage) -----------

    /**
     * GET /webhook-endpoints. Every endpoint of the account, active and disabled, oldest first. Not paged.
     *
     * @return list<WebhookEndpoint>
     *
     * @throws VideoCoreNotConfigured|VideoCoreUnavailable|VideoCoreApiException
     */
    public function listWebhookEndpoints(): array;

    /**
     * POST /webhook-endpoints. Registers an endpoint; the answer carries its signing secret, once. NOT
     * idempotent: after a lost answer, list the endpoints and delete the duplicate. Refusals: 409
     * webhook_endpoint_limit_reached, 422 validation_failed, 422 webhook_url_* (https only, port 443,
     * no credentials, publicly routable host).
     *
     * @param  list<string>  $events  One or more subscribable event types, each once.
     *
     * @throws VideoCoreNotConfigured|VideoCoreUnavailable|VideoCoreApiException
     */
    public function createWebhookEndpoint(string $url, array $events): WebhookEndpointWithSecret;

    /**
     * GET /webhook-endpoints/{endpointId}. The secret is never part of the answer. Another account's id
     * and an unknown id are both 404 webhook_endpoint_not_found.
     *
     * @throws VideoCoreNotConfigured|VideoCoreUnavailable|VideoCoreApiException
     */
    public function getWebhookEndpoint(string $endpointId): WebhookEndpoint;

    /**
     * PATCH /webhook-endpoints/{endpointId}. Changes only what is passed, all or nothing. `$reactivate`
     * sends `active: true`, which re-checks the URL and resets the failure count; it may answer 429
     * webhook_action_rate_limited with Retry-After. Passing nothing throws InvalidArgumentException before
     * any request (the server refuses an empty body). Retry is safe.
     *
     * @param  list<string>|null  $events  Replaces the whole list.
     *
     * @throws VideoCoreNotConfigured|VideoCoreUnavailable|VideoCoreApiException
     */
    public function updateWebhookEndpoint(string $endpointId, ?string $url = null, ?array $events = null, bool $reactivate = false): WebhookEndpoint;

    /**
     * DELETE /webhook-endpoints/{endpointId}. Deletes the endpoint and its delivery log; cannot be undone.
     * A retry after a lost answer is 404 webhook_endpoint_not_found: treat that as success.
     *
     * @throws VideoCoreNotConfigured|VideoCoreUnavailable|VideoCoreApiException
     */
    public function deleteWebhookEndpoint(string $endpointId): void;

    /**
     * POST /webhook-endpoints/{endpointId}/rotate-secret. The old secret stops signing at once (no overlap
     * window). NOT idempotent: every call issues another secret and only the last one signs.
     *
     * @throws VideoCoreNotConfigured|VideoCoreUnavailable|VideoCoreApiException
     */
    public function rotateWebhookSecret(string $endpointId): WebhookEndpointWithSecret;

    /**
     * POST /webhook-endpoints/{endpointId}/test. Queues one `webhook.test` event for this endpoint only (202).
     * 409 webhook_endpoint_inactive for a disabled endpoint; 429 webhook_action_rate_limited with Retry-After
     * when asked too often. Each call records another event.
     *
     * @throws VideoCoreNotConfigured|VideoCoreUnavailable|VideoCoreApiException
     */
    public function sendWebhookTest(string $endpointId): WebhookTestEvent;

    /**
     * GET /webhook-endpoints/{endpointId}/deliveries. One page of the delivery log, newest first. Pass the
     * previous page's nextCursor unchanged; `$limit` is 1-100 (server default 50).
     *
     * @throws VideoCoreNotConfigured|VideoCoreUnavailable|VideoCoreApiException
     */
    public function listWebhookDeliveries(string $endpointId, ?string $cursor = null, ?int $limit = null): WebhookDeliveryPage;
}
