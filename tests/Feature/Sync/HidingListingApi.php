<?php

declare(strict_types=1);

namespace Core45\VideoCore\Tests\Feature\Sync;

use Carbon\CarbonInterface;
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

/**
 * Wraps another API and drops the given video ids from every listing, to model a row that falls behind
 * the cursor while a full scan runs (contract section 14 step 3). Single reads are untouched.
 */
final class HidingListingApi implements VideoCoreApi
{
    /**
     * @param  list<string>  $hiddenIds
     */
    public function __construct(private readonly VideoCoreApi $inner, private readonly array $hiddenIds, private readonly ?string $forcedCursor = null) {}

    public function listVideos(?VideoState $state = null, ?string $query = null, ?CarbonInterface $updatedSince = null, ?string $cursor = null, ?int $limit = null): VideoPage
    {
        $page = $this->inner->listVideos($state, $query, $updatedSince, $this->forcedCursor === null ? $cursor : null, $limit);

        return new VideoPage(
            array_values(array_filter($page->items, fn (Video $video): bool => ! in_array($video->id, $this->hiddenIds, true))),
            $page->tombstones,
            $this->forcedCursor ?? $page->nextCursor,
        );
    }

    public function account(): Account
    {
        return $this->inner->account();
    }

    public function forgetCache(): void
    {
        $this->inner->forgetCache();
    }

    public function getVideo(string $videoId): Video
    {
        return $this->inner->getVideo($videoId);
    }

    public function updateVideo(string $videoId, array $fields): Video
    {
        return $this->inner->updateVideo($videoId, $fields);
    }

    public function deleteVideo(string $videoId): Video
    {
        return $this->inner->deleteVideo($videoId);
    }

    public function archiveVideo(string $videoId): Video
    {
        return $this->inner->archiveVideo($videoId);
    }

    public function reprocessVideo(string $videoId): Video
    {
        return $this->inner->reprocessVideo($videoId);
    }

    public function posterUrl(string $videoId): PosterUrl
    {
        return $this->inner->posterUrl($videoId);
    }

    public function listEmbedRules(string $videoId): array
    {
        return $this->inner->listEmbedRules($videoId);
    }

    public function addEmbedRule(string $videoId, string $origin, PathMode $pathMode = PathMode::Off, ?string $pathRule = null): EmbedRule
    {
        return $this->inner->addEmbedRule($videoId, $origin, $pathMode, $pathRule);
    }

    public function removeEmbedRule(string $videoId, string $ruleId): void
    {
        $this->inner->removeEmbedRule($videoId, $ruleId);
    }

    public function embedCode(string $videoId): EmbedCode
    {
        return $this->inner->embedCode($videoId);
    }

    public function createUploadTicket(string $parentOrigin, ?string $title = null, array $origins = [], ?string $resumeVideoId = null): UploadTicket
    {
        return $this->inner->createUploadTicket($parentOrigin, $title, $origins, $resumeVideoId);
    }

    public function signEmbed(string $videoId, string $origin, ?string $visitorIp = null, ?int $lifetimeSeconds = null): SignedEmbedUrl
    {
        return $this->inner->signEmbed($videoId, $origin, $visitorIp, $lifetimeSeconds);
    }

    public function listWebhookEndpoints(): array
    {
        return $this->inner->listWebhookEndpoints();
    }

    public function createWebhookEndpoint(string $url, array $events): WebhookEndpointWithSecret
    {
        return $this->inner->createWebhookEndpoint($url, $events);
    }

    public function getWebhookEndpoint(string $endpointId): WebhookEndpoint
    {
        return $this->inner->getWebhookEndpoint($endpointId);
    }

    public function updateWebhookEndpoint(string $endpointId, ?string $url = null, ?array $events = null, bool $reactivate = false): WebhookEndpoint
    {
        return $this->inner->updateWebhookEndpoint($endpointId, $url, $events, $reactivate);
    }

    public function deleteWebhookEndpoint(string $endpointId): void
    {
        $this->inner->deleteWebhookEndpoint($endpointId);
    }

    public function rotateWebhookSecret(string $endpointId): WebhookEndpointWithSecret
    {
        return $this->inner->rotateWebhookSecret($endpointId);
    }

    public function sendWebhookTest(string $endpointId): WebhookTestEvent
    {
        return $this->inner->sendWebhookTest($endpointId);
    }

    public function listWebhookDeliveries(string $endpointId, ?string $cursor = null, ?int $limit = null): WebhookDeliveryPage
    {
        return $this->inner->listWebhookDeliveries($endpointId, $cursor, $limit);
    }
}
