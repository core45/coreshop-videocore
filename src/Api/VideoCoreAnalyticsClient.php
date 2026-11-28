<?php

declare(strict_types=1);

namespace Core45\VideoCore\Api;

use Closure;
use Core45\VideoCore\Analytics\AnalyticsEndpoint;
use Core45\VideoCore\Analytics\AnalyticsQuery;
use Core45\VideoCore\Analytics\Dimension;
use Core45\VideoCore\Contracts\VideoCoreAnalyticsApi;
use Core45\VideoCore\Data\Analytics\AnalyticsOverview;
use Core45\VideoCore\Data\Analytics\BandwidthReport;
use Core45\VideoCore\Data\Analytics\DatesReport;
use Core45\VideoCore\Data\Analytics\DimensionReport;
use Core45\VideoCore\Data\Analytics\EngagementReport;
use Core45\VideoCore\Data\Analytics\RetentionReport;
use Core45\VideoCore\Data\Analytics\VideosReport;
use Core45\VideoCore\Exceptions\VideoCoreApiException;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Throwable;

/**
 * The real analytics client (contract section 10).
 *
 * Every call validates the query locally first (no request for what the contract forbids), then
 * asks the API. The raw JSON answer is cached for `videocore.cache.analytics_seconds` (0 disables)
 * under a key that contains the credential fingerprint, so another key never reads these figures.
 * A refresh query skips the read but still stores the fresh answer; failures are never cached.
 */
final readonly class VideoCoreAnalyticsClient implements VideoCoreAnalyticsApi
{
    public function __construct(
        private Transport $transport,
        private CacheRepository $cache,
        private ConfigRepository $config,
    ) {}

    public function overview(AnalyticsQuery $query): AnalyticsOverview
    {
        return $this->fetch(AnalyticsEndpoint::Overview, null, $query, '/analytics/overview', AnalyticsOverview::fromArray(...));
    }

    public function videos(AnalyticsQuery $query): VideosReport
    {
        return $this->fetch(AnalyticsEndpoint::Videos, null, $query, '/analytics/videos', VideosReport::fromArray(...));
    }

    public function engagement(AnalyticsQuery $query): EngagementReport
    {
        return $this->fetch(AnalyticsEndpoint::Engagement, null, $query, '/analytics/engagement', EngagementReport::fromArray(...));
    }

    public function retention(AnalyticsQuery $query): RetentionReport
    {
        return $this->fetch(AnalyticsEndpoint::Retention, null, $query, '/analytics/retention', RetentionReport::fromArray(...));
    }

    public function dimension(Dimension $dimension, AnalyticsQuery $query): DimensionReport
    {
        return $this->fetch(
            AnalyticsEndpoint::Dimension,
            $dimension,
            $query,
            '/analytics/dimensions/'.$dimension->value,
            DimensionReport::fromArray(...),
        );
    }

    public function dates(AnalyticsQuery $query): DatesReport
    {
        return $this->fetch(AnalyticsEndpoint::Dates, null, $query, '/analytics/dates', DatesReport::fromArray(...));
    }

    public function bandwidth(AnalyticsQuery $query): BandwidthReport
    {
        return $this->fetch(AnalyticsEndpoint::Bandwidth, null, $query, '/analytics/bandwidth', BandwidthReport::fromArray(...));
    }

    /**
     * @template T of object
     *
     * @param  Closure(array<string, mixed>): T  $mapper
     * @return T
     */
    private function fetch(AnalyticsEndpoint $endpoint, ?Dimension $dimension, AnalyticsQuery $query, string $path, Closure $mapper): object
    {
        $query->assertValid($endpoint);

        $ttl = (int) $this->config->get('videocore.cache.analytics_seconds', 300);
        $key = $ttl > 0 ? $this->cacheKey($endpoint, $dimension, $query) : null;

        if ($key !== null && ! $query->refresh) {
            $cached = $this->cache->get($key);

            if (is_array($cached)) {
                try {
                    /** @var array<string, mixed> $cached */
                    return $mapper($cached);
                } catch (Throwable) {
                    $this->cache->forget($key);
                }
            }
        }

        $json = $this->jsonOf($this->transport->get($path, $query->toApiQuery($endpoint)));
        $report = $this->map(static fn (): object => $mapper($json));

        if ($key !== null) {
            $this->cache->put($key, $json, $ttl);
        }

        /** @var T $report */
        return $report;
    }

    private function cacheKey(AnalyticsEndpoint $endpoint, ?Dimension $dimension, AnalyticsQuery $query): string
    {
        $name = $dimension instanceof Dimension ? $endpoint->value.':'.$dimension->value : $endpoint->value;

        return 'videocore:analytics:'.$this->transport->credentialFingerprint().':'.$name.':'.$query->cacheKey();
    }

    /**
     * @return array<string, mixed>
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
     * Runs a mapping and turns a body that does not match the contract into an
     * unrecognised_response error instead of a TypeError.
     *
     * @template R
     *
     * @param  Closure(): R  $mapping
     * @return R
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
