<?php

declare(strict_types=1);

namespace Core45\VideoCore\Testing;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Core45\VideoCore\Analytics\AnalyticsEndpoint;
use Core45\VideoCore\Analytics\AnalyticsQuery;
use Core45\VideoCore\Analytics\Dimension;
use Core45\VideoCore\Api\Reason;
use Core45\VideoCore\Contracts\VideoCoreAnalyticsApi;
use Core45\VideoCore\Data\Analytics\AnalyticsOverview;
use Core45\VideoCore\Data\Analytics\BandwidthReport;
use Core45\VideoCore\Data\Analytics\DatesReport;
use Core45\VideoCore\Data\Analytics\DimensionReport;
use Core45\VideoCore\Data\Analytics\EngagementReport;
use Core45\VideoCore\Data\Analytics\RetentionReport;
use Core45\VideoCore\Data\Analytics\VideosReport;
use Core45\VideoCore\Exceptions\VideoCoreApiException;
use Core45\VideoCore\Exceptions\VideoCoreException;
use Core45\VideoCore\Exceptions\VideoCoreNotConfigured;
use Core45\VideoCore\Exceptions\VideoCoreUnavailable;
use PHPUnit\Framework\Assert;

/**
 * In-memory analytics API for tests. Bind it with
 * `app()->instance(VideoCoreAnalyticsApi::class, $fake = new FakeVideoCoreAnalyticsApi())`.
 *
 * Figures are deterministic (same seed, same video ids and same dates give the same numbers) and
 * internally consistent: views >= captured_views, each share rounded alone (rows can sum to 100 +- 0.01), reached_25 >= ... >= reached_100,
 * the total row is the sum of all videos. Dates are relative to `CarbonImmutable::now()`, so tests
 * freeze time. It enforces the validation of contract section 10 through AnalyticsQuery::assertValid(),
 * `video_not_found` for an unknown id, range resolution (7d/30d/90d end today, 12m, custom clamped
 * into the 12-month window and reordered with `adjusted`), the default `by` rules, paging (a page
 * beyond the last has no rows but the true total_rows), the ordering rules, retention selection and
 * bandwidth buckets with partial months. It does not cache and applies no rate limits (queue a
 * failure instead).
 */
final class FakeVideoCoreAnalyticsApi implements VideoCoreAnalyticsApi
{
    public const string VIDEO_ONE = '0198c7a2-0000-7000-8000-000000000001';

    public const string VIDEO_TWO = '0198c7a2-0000-7000-8000-000000000002';

    public const string VIDEO_THREE = '0198c7a2-0000-7000-8000-000000000003';

    private const int DEFAULT_PER_PAGE = 25;

    /**
     * Retry-After seconds the API always sends with these reasons (contract sections 3 and 4); the
     * value of rate_limited is not fixed by the contract.
     *
     * @var array<string, int>
     */
    private const array DEFAULT_RETRY_AFTER = [Reason::RateLimited => 30, Reason::RateLimiterUnavailable => 5];

    private const int TRANSFER_BYTES_PER_VIEW = 52428800;

    /**
     * @var array<string, string|null>
     */
    private array $titles;

    private ?string $captureStartedOn = null;

    private bool $captureStartedOnGiven = false;

    private ?bool $viewsComparable = null;

    private ?bool $uniqueViewersComparable = null;

    private bool $abilityMissing = false;

    private bool $uploadedOnUnknown = false;

    private bool $updatedAtUnknown = false;

    /**
     * @var list<array{method: string, arguments: array<string, mixed>}>
     */
    private array $calls = [];

    /**
     * @var list<VideoCoreException>
     */
    private array $failures = [];

    private ?AnalyticsQuery $lastQuery = null;

    public function __construct(private readonly int $seed = 1)
    {
        $this->titles = [
            self::VIDEO_ONE => 'Lesson 1',
            self::VIDEO_TWO => 'Lesson 2',
            self::VIDEO_THREE => 'Lesson 3',
        ];
    }

    // ---- Seeding and inspection ------------------------------------------------------------

    /**
     * @return list<string>
     */
    public function videoIds(): array
    {
        return array_keys($this->titles);
    }

    /**
     * Replaces the known videos. A video id that is not listed is 404 video_not_found.
     *
     * @param  array<string, string|null>  $idToTitle
     */
    public function withVideos(array $idToTitle): self
    {
        $this->titles = $idToTitle;

        return $this;
    }

    public function withCaptureStartedOn(?string $date): self
    {
        $this->captureStartedOn = $date;
        $this->captureStartedOnGiven = true;

        return $this;
    }

    public function withViewsComparable(bool $comparable): self
    {
        $this->viewsComparable = $comparable;

        return $this;
    }

    public function withUniqueViewersComparable(bool $comparable): self
    {
        $this->uniqueViewersComparable = $comparable;

        return $this;
    }

    /**
     * Video rows carry `uploaded_on: null`, as the API does when the upload day is unknown.
     */
    public function withUnknownUploadedOn(bool $unknown = true): self
    {
        $this->uploadedOnUnknown = $unknown;

        return $this;
    }

    /**
     * Every report carries `coverage.updated_at: null`, as before the first roll-up.
     */
    public function withUnknownUpdatedAt(bool $unknown = true): self
    {
        $this->updatedAtUnknown = $unknown;

        return $this;
    }

    /**
     * No videos, no capture: every figure is 0 and every ratio null.
     */
    public function withEmptyAccount(): self
    {
        $this->titles = [];

        return $this->withCaptureStartedOn(null);
    }

    /**
     * Every call fails with ability_missing, as for a key without `analytics:read`.
     */
    public function withoutAbility(): self
    {
        $this->abilityMissing = true;

        return $this;
    }

    public function today(): CarbonImmutable
    {
        return CarbonImmutable::now('UTC')->startOfDay();
    }

    public function lastQuery(): ?AnalyticsQuery
    {
        return $this->lastQuery;
    }

    // ---- Failures --------------------------------------------------------------------------

    public function failNextWith(VideoCoreException $exception): self
    {
        $this->failures[] = $exception;

        return $this;
    }

    /**
     * @param  array<string, list<string>>  $errors
     */
    public function failNextWithReason(string $reason, ?string $message = null, ?int $status = null, array $errors = [], ?int $retryAfterSeconds = null): self
    {
        $retryAfterSeconds ??= self::DEFAULT_RETRY_AFTER[$reason] ?? null;

        return $this->failNextWith(VideoCoreApiException::forReason($reason, $message, $status, $errors, $retryAfterSeconds));
    }

    public function failNextAsUnavailable(string $message = 'VideoCore could not be reached.'): self
    {
        return $this->failNextWith(new VideoCoreUnavailable($message));
    }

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

    // ---- VideoCoreAnalyticsApi -------------------------------------------------------------

    public function overview(AnalyticsQuery $query): AnalyticsOverview
    {
        $this->begin('overview', ['query' => $query], AnalyticsEndpoint::Overview);
        [$from, $to, $adjusted] = $this->resolveRange($query);
        $ids = $this->scopeIds($query);
        $days = (int) $from->diffInDays($to) + 1;

        $previousTo = $from->subDay();
        $previousFrom = $previousTo->subDays($days - 1);

        $viewsComparable = $this->viewsComparable
            ?? ($this->captureStartedOn() === null || $previousFrom->format('Y-m-d') >= $this->captureStartedOn());
        $previousMetrics = $this->metricsArray($this->sumRange($ids, $previousFrom, $previousTo));
        if ($previousFrom->format('Y-m-d') < $this->uniqueViewersFrom()) {
            $previousMetrics['unique_viewers'] = null;
        }

        $uniqueComparable = $viewsComparable
            && $previousMetrics['unique_viewers'] !== null
            && ($this->uniqueViewersComparable ?? true);

        $daily = [];

        foreach ($this->eachDay($from, $to) as $day) {
            $daily[] = [
                'date' => $day->format('Y-m-d'),
                'metrics' => $this->metricsArray($this->sumRange($ids, $day, $day)),
            ];
        }

        return AnalyticsOverview::fromArray([
            ...$this->envelope($query, $from, $to, $adjusted, $days),
            'current' => $this->metricsArray($this->sumRange($ids, $from, $to)),
            'previous' => [
                'from' => $previousFrom->format('Y-m-d'),
                'to' => $previousTo->format('Y-m-d'),
                'metrics' => $previousMetrics,
                'views_comparable' => $viewsComparable,
                'unique_viewers_comparable' => $uniqueComparable,
            ],
            'daily' => $daily,
        ]);
    }

    public function videos(AnalyticsQuery $query): VideosReport
    {
        $this->begin('videos', ['query' => $query], AnalyticsEndpoint::Videos);
        [$from, $to, $adjusted] = $this->resolveRange($query);
        $ids = $this->scopeIds($query);

        $rows = [];

        foreach ($ids as $id) {
            $rows[] = [
                'id' => $id,
                'views' => $this->sumRange([$id], $from, $to)['views'],
                'row' => [
                    'video_id' => $id,
                    'title' => $this->titles[$id],
                    'uploaded_on' => $this->uploadedOnUnknown ? null : $this->uploadedOn($id)->format('Y-m-d'),
                    'metrics' => $this->metricsArray($this->sumRange([$id], $from, $to)),
                ],
            ];
        }

        $rows = $this->ordered($rows, 'views');
        [$page, $perPage, $slice] = $this->paginate($query, array_column($rows, 'row'));

        return VideosReport::fromArray([
            ...$this->envelope($query, $from, $to, $adjusted, (int) $from->diffInDays($to) + 1),
            'data' => $slice,
            'total' => $this->metricsArray($this->sumRange($ids, $from, $to)),
            'page' => $page,
            'per_page' => $perPage,
            'total_rows' => count($rows),
        ]);
    }

    public function engagement(AnalyticsQuery $query): EngagementReport
    {
        $this->begin('engagement', ['query' => $query], AnalyticsEndpoint::Engagement);
        [$from, $to, $adjusted] = $this->resolveRange($query);
        $ids = $this->scopeIds($query);

        $rows = [];

        foreach ($ids as $id) {
            $sum = $this->sumRange([$id], $from, $to);
            $rows[] = [
                'id' => $id,
                'views' => $sum['captured'],
                'row' => ['video_id' => $id, 'title' => $this->titles[$id], ...$this->engagementArray($sum)],
            ];
        }

        $rows = $this->ordered($rows, 'views');
        [$page, $perPage, $slice] = $this->paginate($query, array_column($rows, 'row'));

        return EngagementReport::fromArray([
            ...$this->envelope($query, $from, $to, $adjusted, (int) $from->diffInDays($to) + 1),
            'data' => $slice,
            'total' => $this->engagementArray($this->sumRange($ids, $from, $to)),
            'page' => $page,
            'per_page' => $perPage,
            'total_rows' => count($rows),
        ]);
    }

    public function retention(AnalyticsQuery $query): RetentionReport
    {
        $this->begin('retention', ['query' => $query], AnalyticsEndpoint::Retention);
        [$from, $to, $adjusted] = $this->resolveRange($query);

        foreach ($query->videoIds as $id) {
            $this->requireKnown($id);
        }

        $this->requireKnown($query->videoId);

        if ($query->videoIds !== []) {
            $ids = $query->videoIds;
        } elseif ($query->videoId !== null) {
            $ids = [$query->videoId];
        } else {
            $ranked = [];

            foreach (array_keys($this->titles) as $id) {
                $ranked[] = ['id' => $id, 'views' => $this->sumRange([$id], $from, $to)['captured']];
            }

            $ids = array_slice(array_column($this->ordered($ranked, 'views'), 'id'), 0, 3);
        }

        $curves = [];

        foreach ($ids as $id) {
            $captured = $this->sumRange([$id], $from, $to)['captured'];

            if ($captured === 0) {
                continue;
            }

            $slope = 0.4 + (crc32($this->seed.'|'.$id) % 30) / 100;
            $points = [];

            for ($i = 0; $i < 100; $i++) {
                $points[] = round(max(1.0, 100 - $i * $slope), 2);
            }

            $curves[] = ['video_id' => $id, 'title' => $this->titles[$id], 'captured_views' => $captured, 'points' => $points];
        }

        return RetentionReport::fromArray([
            ...$this->envelope($query, $from, $to, $adjusted, (int) $from->diffInDays($to) + 1),
            'curves' => $curves,
        ]);
    }

    public function dimension(Dimension $dimension, AnalyticsQuery $query): DimensionReport
    {
        $this->begin('dimension', ['dimension' => $dimension, 'query' => $query], AnalyticsEndpoint::Dimension);
        [$from, $to, $adjusted] = $this->resolveRange($query);
        $ids = $this->scopeIds($query);
        $sum = $this->sumRange($ids, $from, $to);
        $totalViews = $sum['captured'];
        $averagePercent = $this->metricsArray($sum)['average_percent_watched'];

        $rows = [];

        foreach ($this->dimensionShape($dimension, $totalViews) as [$key, $label, $views, $approved]) {
            if ($views === 0) {
                continue;
            }

            $rows[] = [
                'key' => $key,
                'label' => $label,
                'views' => $views,
                'share' => $totalViews > 0 ? round($views * 100 / $totalViews, 2) : 0.0,
                'watched_seconds' => $totalViews > 0 ? intdiv($sum['watched'] * $views, $totalViews) : 0,
                'average_percent_watched' => $averagePercent,
                'on_approved_list' => $approved,
            ];
        }

        usort($rows, static fn (array $a, array $b): int => [-$a['views'], mb_strtolower($a['label']), $a['key']] <=> [-$b['views'], mb_strtolower($b['label']), $b['key']]);

        [$page, $perPage, $slice] = $this->paginate($query, $rows);

        return DimensionReport::fromArray([
            ...$this->envelope($query, $from, $to, $adjusted, (int) $from->diffInDays($to) + 1),
            'dimension' => $dimension->value,
            'data' => $slice,
            'total_views' => $totalViews,
            'page' => $page,
            'per_page' => $perPage,
            'total_rows' => count($rows),
        ]);
    }

    public function dates(AnalyticsQuery $query): DatesReport
    {
        $this->begin('dates', ['query' => $query], AnalyticsEndpoint::Dates);
        [$from, $to, $adjusted] = $this->resolveRange($query);
        $ids = $this->scopeIds($query);
        $days = (int) $from->diffInDays($to) + 1;
        $by = $query->by ?? ($days <= 31 ? 'day' : ($days <= 92 ? 'week' : 'month'));

        $rows = [];

        foreach ($this->buckets($from, $to, $by) as [$period, $first, $last]) {
            $rows[] = [
                'period' => $period,
                'first_day' => $first->format('Y-m-d'),
                'last_day' => $last->format('Y-m-d'),
                'metrics' => $this->metricsArray($this->sumRange($ids, $first, $last)),
            ];
        }

        return DatesReport::fromArray([
            ...$this->envelope($query, $from, $to, $adjusted, $days),
            'by' => $by,
            'data' => $rows,
            'total' => $this->metricsArray($this->sumRange($ids, $from, $to)),
        ]);
    }

    public function bandwidth(AnalyticsQuery $query): BandwidthReport
    {
        $this->begin('bandwidth', ['query' => $query], AnalyticsEndpoint::Bandwidth);
        [$from, $to, $adjusted] = $this->resolveRange($query);
        $ids = array_keys($this->titles);
        $days = (int) $from->diffInDays($to) + 1;
        $by = $query->by ?? ($days > 92 ? 'month' : 'day');

        $rows = [];
        $total = 0;

        foreach ($this->buckets($from, $to, $by) as [$period, $first, $last]) {
            $bytes = $this->sumRange($ids, $first, $last)['views'] * self::TRANSFER_BYTES_PER_VIEW;
            $total += $bytes;
            $rows[] = [
                'period' => $period,
                'first_day' => $first->format('Y-m-d'),
                'last_day' => $last->format('Y-m-d'),
                'transfer_bytes' => $bytes,
                'partial' => $by === 'month'
                    && ($first->format('Y-m-d') !== $first->startOfMonth()->format('Y-m-d') || $last->format('Y-m-d') !== $last->endOfMonth()->format('Y-m-d')),
            ];
        }

        return BandwidthReport::fromArray([
            ...$this->envelope($query, $from, $to, $adjusted, $days),
            'by' => $by,
            'data' => $rows,
            'total_transfer_bytes' => $total,
        ]);
    }

    // ---- Internals -------------------------------------------------------------------------

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function begin(string $method, array $arguments, AnalyticsEndpoint $endpoint): void
    {
        $this->calls[] = ['method' => $method, 'arguments' => $arguments];

        $query = $arguments['query'];
        $this->lastQuery = $query instanceof AnalyticsQuery ? $query : null;

        $failure = array_shift($this->failures);

        throw_if($failure instanceof VideoCoreException, $failure);

        if ($this->abilityMissing) {
            throw VideoCoreApiException::forReason(Reason::AbilityMissing, 'The API key lacks the analytics:read ability.');
        }

        if ($query instanceof AnalyticsQuery) {
            $query->assertValid($endpoint);
            $this->requireKnown($query->videoId);
        }
    }

    private function requireKnown(?string $videoId): void
    {
        if ($videoId !== null && ! array_key_exists($videoId, $this->titles)) {
            throw VideoCoreApiException::forReason(Reason::VideoNotFound, 'No such video in this account.');
        }
    }

    /**
     * @return list<string>
     */
    private function scopeIds(AnalyticsQuery $query): array
    {
        return $query->videoId !== null ? [$query->videoId] : array_keys($this->titles);
    }

    private function captureStartedOn(): ?string
    {
        if ($this->captureStartedOnGiven) {
            return $this->captureStartedOn;
        }

        return $this->titles === [] ? null : $this->today()->subYears(2)->format('Y-m-d');
    }

    private function uniqueViewersFrom(): string
    {
        return $this->today()->subDays(395)->format('Y-m-d');
    }

    private function uploadedOn(string $videoId): CarbonImmutable
    {
        $index = (int) array_search($videoId, array_keys($this->titles), true);

        return $this->today()->subDays(400 + $index * 30);
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable, 2: bool}
     */
    private function resolveRange(AnalyticsQuery $query): array
    {
        $today = $this->today();
        $windowFrom = $today->subMonthsNoOverflow(12)->addDay();

        return match ($query->range) {
            '7d' => [$today->subDays(6), $today, false],
            '90d' => [$today->subDays(89), $today, false],
            '12m' => [$windowFrom, $today, false],
            'custom' => $this->resolveCustom($query, $windowFrom, $today),
            default => [$today->subDays(29), $today, false],
        };
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable, 2: bool}
     */
    private function resolveCustom(AnalyticsQuery $query, CarbonImmutable $windowFrom, CarbonImmutable $today): array
    {
        $from = CarbonImmutable::parse((string) $query->from, 'UTC')->startOfDay();
        $to = CarbonImmutable::parse((string) $query->to, 'UTC')->startOfDay();
        $adjusted = false;

        if ($from->greaterThan($to)) {
            [$from, $to] = [$to, $from];
            $adjusted = true;
        }

        $clamped = [];

        foreach ([$from, $to] as $value) {
            if ($value->lessThan($windowFrom)) {
                $value = $windowFrom;
                $adjusted = true;
            } elseif ($value->greaterThan($today)) {
                $value = $today;
                $adjusted = true;
            }

            $clamped[] = $value;
        }

        [$from, $to] = $clamped;

        return [$from, $to, $adjusted];
    }

    /**
     * @return array<string, mixed>
     */
    private function envelope(AnalyticsQuery $query, CarbonImmutable $from, CarbonImmutable $to, bool $adjusted, int $days): array
    {
        $capture = $this->captureStartedOn();
        $uniqueFrom = $this->uniqueViewersFrom();

        return [
            'range' => [
                'preset' => $query->range,
                'from' => $from->format('Y-m-d'),
                'to' => $to->format('Y-m-d'),
                'days' => $days,
                'adjusted' => $adjusted,
            ],
            'video_id' => $query->videoId,
            'coverage' => [
                'capture_started_on' => $capture,
                'starts_before_capture' => $capture !== null && $from->format('Y-m-d') < $capture,
                'unique_viewers_from' => $uniqueFrom,
                'unique_viewers_partial' => $from->format('Y-m-d') < $uniqueFrom,
                'updated_at' => $this->updatedAtUnknown ? null : CarbonImmutable::now('UTC')->format('Y-m-d\TH:i:s\Z'),
            ],
        ];
    }

    /**
     * @return iterable<CarbonImmutable>
     */
    private function eachDay(CarbonImmutable $from, CarbonImmutable $to): iterable
    {
        for ($day = $from; $day->lessThanOrEqualTo($to); $day = $day->addDay()) {
            yield $day;
        }
    }

    /**
     * @return list<array{0: string, 1: CarbonImmutable, 2: CarbonImmutable}>
     */
    private function buckets(CarbonImmutable $from, CarbonImmutable $to, string $by): array
    {
        $buckets = [];

        if ($by === 'day') {
            foreach ($this->eachDay($from, $to) as $day) {
                $buckets[] = [$day->format('Y-m-d'), $day, $day];
            }

            return $buckets;
        }

        $cursor = $by === 'week' ? $from->startOfWeek(CarbonInterface::MONDAY) : $from->startOfMonth();

        while ($cursor->lessThanOrEqualTo($to)) {
            $end = $by === 'week' ? $cursor->endOfWeek(CarbonInterface::SUNDAY)->startOfDay() : $cursor->endOfMonth()->startOfDay();
            $buckets[] = [
                $by === 'week' ? $cursor->format('Y-m-d') : $cursor->format('Y-m'),
                $cursor->lessThan($from) ? $from : $cursor,
                $end->greaterThan($to) ? $to : $end,
            ];
            $cursor = $by === 'week' ? $cursor->addWeek() : $cursor->addMonthNoOverflow()->startOfMonth();
        }

        return $buckets;
    }

    /**
     * Base figures of one video on one day. Nothing before the video was uploaded; no captured
     * views before the capture start day.
     *
     * @return array{impressions: int, views: int, captured: int, watched: int, finishes: int}
     */
    private function dayFigures(string $videoId, CarbonImmutable $day): array
    {
        $date = $day->format('Y-m-d');
        $capture = $this->captureStartedOn();

        if ($day->lessThan($this->uploadedOn($videoId))) {
            return ['impressions' => 0, 'views' => 0, 'captured' => 0, 'watched' => 0, 'finishes' => 0];
        }

        $hash = crc32($this->seed.'|'.$videoId.'|'.$date);
        $impressions = 20 + $hash % 80;
        $views = intdiv($impressions * (30 + ($hash >> 8) % 40), 100);
        $captured = $capture !== null && $date >= $capture ? $views : 0;

        return [
            'impressions' => $impressions,
            'views' => $views,
            'captured' => $captured,
            'watched' => $captured * (60 + ($hash >> 4) % 120),
            'finishes' => intdiv($captured * (20 + ($hash >> 12) % 29), 100),
        ];
    }

    /**
     * @param  list<string>  $ids
     * @return array{impressions: int, views: int, captured: int, watched: int, finishes: int}
     */
    private function sumRange(array $ids, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $sum = ['impressions' => 0, 'views' => 0, 'captured' => 0, 'watched' => 0, 'finishes' => 0];

        foreach ($ids as $id) {
            foreach ($this->eachDay($from, $to) as $day) {
                foreach ($this->dayFigures($id, $day) as $name => $value) {
                    $sum[$name] += $value;
                }
            }
        }

        return $sum;
    }

    /**
     * @param  array{impressions: int, views: int, captured: int, watched: int, finishes: int}  $sum
     * @return array<string, int|float|null>
     */
    private function metricsArray(array $sum): array
    {
        $captured = $sum['captured'];

        return [
            'impressions' => $sum['impressions'],
            'views' => $sum['views'],
            'captured_views' => $captured,
            'unique_viewers' => $sum['views'] > 0 ? max(1, intdiv($sum['views'] * 7, 10)) : 0,
            'watched_seconds' => $sum['watched'],
            'finishes' => $sum['finishes'],
            'average_watched_seconds' => $captured > 0 ? intdiv($sum['watched'], $captured) : null,
            'average_percent_watched' => $captured > 0 ? round(min(100, intdiv($sum['watched'], $captured) / 3), 2) : null,
            'completion_rate' => $captured > 0 ? round($sum['finishes'] * 100 / $captured, 2) : null,
            'play_rate' => $sum['impressions'] > 0 ? round($sum['views'] * 100 / $sum['impressions'], 2) : null,
        ];
    }

    /**
     * @param  array{impressions: int, views: int, captured: int, watched: int, finishes: int}  $sum
     * @return array<string, int|float|null>
     */
    private function engagementArray(array $sum): array
    {
        $captured = $sum['captured'];
        $metrics = $this->metricsArray($sum);

        return [
            'captured_views' => $captured,
            'average_percent_watched' => $metrics['average_percent_watched'],
            'completion_rate' => $metrics['completion_rate'],
            'reached_25' => intdiv($captured * 85, 100),
            'reached_50' => intdiv($captured * 65, 100),
            'reached_75' => intdiv($captured * 55, 100),
            'reached_100' => $sum['finishes'],
        ];
    }

    /**
     * Orders rows by a figure descending, then title case-insensitively (null or empty sorts as
     * "Untitled video"), then video id.
     *
     * @param  list<array<string, mixed>>  $rows  Each with `id` and the figure under `$figure`.
     * @return list<array<string, mixed>>
     */
    private function ordered(array $rows, string $figure): array
    {
        usort($rows, function (array $a, array $b) use ($figure): int {
            $titleA = mb_strtolower($this->titles[$a['id']] ?: 'Untitled video');
            $titleB = mb_strtolower($this->titles[$b['id']] ?: 'Untitled video');

            return [-$a[$figure], $titleA, $a['id']] <=> [-$b[$figure], $titleB, $b['id']];
        });

        return $rows;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array{0: int, 1: int, 2: list<array<string, mixed>>}
     */
    private function paginate(AnalyticsQuery $query, array $rows): array
    {
        $page = $query->page ?? 1;
        $perPage = $query->perPage ?? self::DEFAULT_PER_PAGE;

        return [$page, $perPage, array_slice($rows, ($page - 1) * $perPage, $perPage)];
    }

    /**
     * Splits the captured views into the rows of a dimension; the first row takes the remainder so
     * the rows add up to $totalViews.
     *
     * @return list<array{0: string, 1: string, 2: int, 3: bool|null}>
     */
    private function dimensionShape(Dimension $dimension, int $totalViews): array
    {
        $definitions = match ($dimension) {
            Dimension::Country => [['PL', 'Poland', 50, null], ['DE', 'Germany', 30, null], ['GB', 'United Kingdom', 15, null], ['unknown', 'Unknown', 5, null]],
            Dimension::Device => [['desktop', 'Desktop', 55, null], ['mobile', 'Mobile', 35, null], ['tablet', 'Tablet', 8, null], ['tv', 'TV', 2, null]],
            Dimension::Source => [['shop.example', 'shop.example', 60, true], ['blog.example', 'blog.example', 30, false], ['unknown', 'Unknown', 10, null]],
        };

        $rows = [];
        $assigned = 0;

        foreach ($definitions as [$key, $label, $weight, $approved]) {
            $views = intdiv($totalViews * $weight, 100);
            $assigned += $views;
            $rows[] = [$key, $label, $views, $approved];
        }

        $rows[0][2] += $totalViews - $assigned;

        return $rows;
    }
}
