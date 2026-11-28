<?php

declare(strict_types=1);

namespace Core45\VideoCore\Analytics;

use Closure;
use Core45\VideoCore\Contracts\VideoCoreAnalyticsApi;
use Core45\VideoCore\Data\Analytics\DimensionReport;
use Core45\VideoCore\Data\Analytics\RetentionCurve;
use Core45\VideoCore\Exceptions\VideoCoreException;
use Throwable;

/**
 * Loads the figures of one video for the library's summary panel. load() never throws: the overview is the
 * only required answer (its failure becomes the summary's failure); the side reports are best effort.
 */
final class VideoSummaryLoader
{
    private const string RANGE = '30d';

    private const int TOP_ROWS = 5;

    public static function load(string $videoId, ?VideoCoreAnalyticsApi $api = null): VideoSummary
    {
        try {
            $api ??= resolve(VideoCoreAnalyticsApi::class);
            $query = new AnalyticsQuery(range: self::RANGE, videoId: $videoId);

            $overview = $api->overview($query);
        } catch (VideoCoreException $exception) {
            return new VideoSummary($videoId, failure: AnalyticsFailure::fromException($exception));
        } catch (Throwable $throwable) {
            report($throwable);

            return new VideoSummary($videoId, failure: AnalyticsFailure::unknown());
        }

        return new VideoSummary(
            videoId: $videoId,
            overview: $overview,
            retention: self::optional(static fn (): ?RetentionCurve => $api->retention(new AnalyticsQuery(range: self::RANGE, videoIds: [$videoId]))->curves[0] ?? null),
            countries: self::optional(static fn (): DimensionReport => $api->dimension(Dimension::Country, $query->withPage(1)->withPerPage(self::TOP_ROWS))),
            devices: self::optional(static fn (): DimensionReport => $api->dimension(Dimension::Device, $query->withPage(1)->withPerPage(self::TOP_ROWS))),
            sources: self::optional(static fn (): DimensionReport => $api->dimension(Dimension::Source, $query->withPage(1)->withPerPage(self::TOP_ROWS))),
        );
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $load
     * @return T|null
     */
    private static function optional(Closure $load): mixed
    {
        try {
            return $load();
        } catch (VideoCoreException) {
            return null;
        } catch (Throwable $throwable) {
            report($throwable);

            return null;
        }
    }
}
