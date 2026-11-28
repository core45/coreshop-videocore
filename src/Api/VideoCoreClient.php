<?php

declare(strict_types=1);

namespace Core45\VideoCore\Api;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Closure;
use Core45\VideoCore\Contracts\VideoCoreApi;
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
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use InvalidArgumentException;
use Throwable;

/**
 * The real VideoCore API v1 client. See docs/client.md in the package.
 *
 * Only GET /account is cached. The cache key contains a fingerprint of the base URL and the API
 * key, so changing the credentials never serves another account's data. Every successful write
 * forgets the entry, because a write can change the usage figures.
 */
final readonly class VideoCoreClient implements VideoCoreApi
{
    public function __construct(
        private Transport $transport,
        private CacheRepository $cache,
        private ConfigRepository $config,
    ) {}

    public function account(): Account
    {
        $key = $this->accountCacheKey();
        $ttl = (int) $this->config->get('videocore.cache.account_seconds', 0);

        $cached = $ttl > 0 ? $this->cache->get($key) : null;

        if (is_array($cached)) {
            try {
                return Account::fromArray($cached);
            } catch (Throwable) {
                $this->cache->forget($key);
            }
        }

        $json = $this->jsonOf($this->transport->get('/account'));
        $account = $this->map(static fn (): Account => Account::fromArray($json));

        if ($ttl > 0) {
            $this->cache->put($key, $json, $ttl);
        }

        return $account;
    }

    public function forgetCache(): void
    {
        if ($this->transport->isConfigured()) {
            $this->cache->forget($this->accountCacheKey());
        }
    }

    public function listVideos(
        ?VideoState $state = null,
        ?string $query = null,
        ?CarbonInterface $updatedSince = null,
        ?string $cursor = null,
        ?int $limit = null,
    ): VideoPage {
        throw_if($state === VideoState::Unknown, InvalidArgumentException::class, 'VideoState::Unknown cannot be used as a filter.');

        $response = $this->transport->get('/videos', [
            'state' => $state?->value,
            'q' => $query,
            'updated_since' => $updatedSince instanceof CarbonInterface
                ? CarbonImmutable::instance($updatedSince)->utc()->format('Y-m-d\TH:i:s\Z')
                : null,
            'cursor' => $cursor,
            'limit' => $limit,
        ]);

        $json = $this->jsonOf($response);

        return $this->map(static fn (): VideoPage => VideoPage::fromArray($json));
    }

    public function getVideo(string $videoId): Video
    {
        return $this->videoFrom($this->transport->get($this->videoPath($videoId)));
    }

    public function updateVideo(string $videoId, array $fields): Video
    {
        throw_if($fields === [], InvalidArgumentException::class, 'updateVideo() needs at least one field.');
        throw_if(array_key_exists('embed', $fields) && $fields['embed'] === [], InvalidArgumentException::class, 'updateVideo() refuses an empty embed object.');

        $response = $this->transport->patch($this->videoPath($videoId), $fields);
        $this->forgetCache();

        return $this->videoFrom($response);
    }

    public function deleteVideo(string $videoId): Video
    {
        $response = $this->transport->delete($this->videoPath($videoId));
        $this->forgetCache();

        return $this->videoFrom($response);
    }

    public function archiveVideo(string $videoId): Video
    {
        $response = $this->transport->post($this->videoPath($videoId).'/archive');
        $this->forgetCache();

        return $this->videoFrom($response);
    }

    public function reprocessVideo(string $videoId): Video
    {
        $response = $this->transport->post($this->videoPath($videoId).'/reprocess');
        $this->forgetCache();

        return $this->videoFrom($response);
    }

    public function posterUrl(string $videoId): PosterUrl
    {
        $json = $this->jsonOf($this->transport->get($this->videoPath($videoId).'/poster'));

        return $this->map(static fn (): PosterUrl => PosterUrl::fromArray($json));
    }

    public function listEmbedRules(string $videoId): array
    {
        $json = $this->jsonOf($this->transport->get($this->videoPath($videoId).'/embed-rules'));

        return $this->map(static fn (): array => array_values(array_map(
            EmbedRule::fromArray(...),
            $json['data'],
        )));
    }

    public function addEmbedRule(string $videoId, string $origin, PathMode $pathMode = PathMode::Off, ?string $pathRule = null): EmbedRule
    {
        throw_if($pathMode === PathMode::Unknown, InvalidArgumentException::class, 'PathMode::Unknown cannot be sent to the API.');

        $body = ['origin' => $origin, 'path_mode' => $pathMode->value];

        if ($pathRule !== null) {
            $body['path_rule'] = $pathRule;
        }

        $json = $this->jsonOf($this->transport->post($this->videoPath($videoId).'/embed-rules', $body));
        $this->forgetCache();

        return $this->map(static fn (): EmbedRule => EmbedRule::fromArray($json));
    }

    public function removeEmbedRule(string $videoId, string $ruleId): void
    {
        $this->transport->delete($this->videoPath($videoId).'/embed-rules/'.rawurlencode($ruleId));
        $this->forgetCache();
    }

    public function embedCode(string $videoId): EmbedCode
    {
        $json = $this->jsonOf($this->transport->get($this->videoPath($videoId).'/embed'));

        return $this->map(static fn (): EmbedCode => EmbedCode::fromArray($json));
    }

    public function createUploadTicket(
        string $parentOrigin,
        ?string $title = null,
        array $origins = [],
        ?string $resumeVideoId = null,
    ): UploadTicket {
        $body = ['parent_origin' => $parentOrigin];

        if ($title !== null) {
            $body['title'] = $title;
        }

        if ($origins !== []) {
            $body['origins'] = $origins;
        }

        if ($resumeVideoId !== null) {
            $body['resume_video_id'] = $resumeVideoId;
        }

        $json = $this->jsonOf($this->transport->post('/upload-tickets', $body));
        $this->forgetCache();

        return $this->map(static fn (): UploadTicket => UploadTicket::fromArray($json));
    }

    public function signEmbed(string $videoId, string $origin, ?string $visitorIp = null, ?int $lifetimeSeconds = null): SignedEmbedUrl
    {
        $body = ['origin' => $origin];

        if ($visitorIp !== null) {
            $body['visitor_ip'] = $visitorIp;
        }

        if ($lifetimeSeconds !== null) {
            $body['lifetime_seconds'] = $lifetimeSeconds;
        }

        $json = $this->jsonOf($this->transport->post($this->videoPath($videoId).'/signed-embed', $body));

        return $this->map(static fn (): SignedEmbedUrl => SignedEmbedUrl::fromArray($json['data']));
    }

    public function listWebhookEndpoints(): array
    {
        $json = $this->jsonOf($this->transport->get('/webhook-endpoints'));

        return $this->map(static fn (): array => array_values(array_map(WebhookEndpoint::fromArray(...), $json['data'])));
    }

    public function createWebhookEndpoint(string $url, array $events): WebhookEndpointWithSecret
    {
        $json = $this->jsonOf($this->transport->post('/webhook-endpoints', ['url' => $url, 'events' => $events]));

        return $this->map(static fn (): WebhookEndpointWithSecret => WebhookEndpointWithSecret::fromArray($json));
    }

    public function getWebhookEndpoint(string $endpointId): WebhookEndpoint
    {
        return $this->webhookEndpointFrom($this->transport->get($this->webhookEndpointPath($endpointId)));
    }

    public function updateWebhookEndpoint(string $endpointId, ?string $url = null, ?array $events = null, bool $reactivate = false): WebhookEndpoint
    {
        $body = [];

        if ($url !== null) {
            $body['url'] = $url;
        }

        if ($events !== null) {
            $body['events'] = $events;
        }

        if ($reactivate) {
            $body['active'] = true;
        }

        throw_if($body === [], InvalidArgumentException::class, 'updateWebhookEndpoint() needs at least one change.');

        return $this->webhookEndpointFrom($this->transport->patch($this->webhookEndpointPath($endpointId), $body));
    }

    public function deleteWebhookEndpoint(string $endpointId): void
    {
        $this->transport->delete($this->webhookEndpointPath($endpointId));
    }

    public function rotateWebhookSecret(string $endpointId): WebhookEndpointWithSecret
    {
        $json = $this->jsonOf($this->transport->post($this->webhookEndpointPath($endpointId).'/rotate-secret'));

        return $this->map(static fn (): WebhookEndpointWithSecret => WebhookEndpointWithSecret::fromArray($json));
    }

    public function sendWebhookTest(string $endpointId): WebhookTestEvent
    {
        $json = $this->jsonOf($this->transport->post($this->webhookEndpointPath($endpointId).'/test'));

        return $this->map(static fn (): WebhookTestEvent => WebhookTestEvent::fromArray($json));
    }

    public function listWebhookDeliveries(string $endpointId, ?string $cursor = null, ?int $limit = null): WebhookDeliveryPage
    {
        $json = $this->jsonOf($this->transport->get($this->webhookEndpointPath($endpointId).'/deliveries', [
            'cursor' => $cursor,
            'limit' => $limit,
        ]));

        return $this->map(static fn (): WebhookDeliveryPage => WebhookDeliveryPage::fromArray($json));
    }

    private function webhookEndpointPath(string $endpointId): string
    {
        return '/webhook-endpoints/'.rawurlencode($endpointId);
    }

    private function webhookEndpointFrom(ApiResponse $response): WebhookEndpoint
    {
        $json = $this->jsonOf($response);

        return $this->map(static fn (): WebhookEndpoint => WebhookEndpoint::fromArray($json));
    }

    private function accountCacheKey(): string
    {
        return 'videocore:account:'.$this->transport->credentialFingerprint();
    }

    private function videoPath(string $videoId): string
    {
        return '/videos/'.rawurlencode($videoId);
    }

    private function videoFrom(ApiResponse $response): Video
    {
        $json = $this->jsonOf($response);

        return $this->map(static fn (): Video => Video::fromArray($json));
    }

    /**
     * @return array<array-key, mixed>
     */
    private function jsonOf(ApiResponse $response): array
    {
        if ($response->json === null) {
            throw new VideoCoreApiException(
                status: $response->status,
                reason: Reason::UnrecognisedResponse,
                message: 'VideoCore answered HTTP '.$response->status.' without a body where one was expected.',
                requestId: $response->requestId(),
                headers: $response->headers,
            );
        }

        return $response->json;
    }

    /**
     * Runs a mapping and turns a body that does not match the contract (a missing field, a wrong
     * type, an unparsable date) into an unrecognised_response error instead of a TypeError.
     *
     * @template T
     *
     * @param  Closure(): T  $mapping
     * @return T
     */
    private function map(Closure $mapping): mixed
    {
        try {
            return $mapping();
        } catch (Throwable $exception) {
            throw new VideoCoreApiException(
                status: 200,
                reason: Reason::UnrecognisedResponse,
                message: 'VideoCore answered with a body that does not match the API contract ('.$exception::class.').',
            );
        }
    }
}
