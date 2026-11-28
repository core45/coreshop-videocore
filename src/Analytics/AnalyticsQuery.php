<?php

declare(strict_types=1);

namespace Core45\VideoCore\Analytics;

use Core45\VideoCore\Api\Reason;
use Core45\VideoCore\Exceptions\VideoCoreApiException;
use Core45\VideoCore\Support\Uuid;

/**
 * The filters of an analytics request (contract section 10), as one immutable value. The shop pages
 * build it from the query string with fromInput(), the client turns it into an API query with
 * toApiQuery() and refuses what the contract forbids outright with assertValid().
 */
final readonly class AnalyticsQuery
{
    public const string DEFAULT_RANGE = '30d';

    public const array PRESETS = ['7d', '30d', '90d', '12m', 'custom'];

    public const int MAX_RETENTION_VIDEOS = 5;

    private const string DATE_PATTERN = '/^(\d{4})-(\d{2})-(\d{2})$/';

    /**
     * @param  list<string>  $videoIds
     */
    public function __construct(
        public string $range = self::DEFAULT_RANGE,
        public ?string $from = null,
        public ?string $to = null,
        public ?string $videoId = null,
        public array $videoIds = [],
        public ?string $by = null,
        public ?int $page = null,
        public ?int $perPage = null,
        public bool $refresh = false,
    ) {}

    /**
     * Reads the shop page's query string leniently: an empty string is null, integers are cast only
     * when numeric, nothing is validated here (assertValid() does that).
     *
     * @param  array<array-key, mixed>  $input
     */
    public static function fromInput(array $input): self
    {
        return new self(
            range: self::text($input['range'] ?? null) ?? self::DEFAULT_RANGE,
            from: self::text($input['from'] ?? null),
            to: self::text($input['to'] ?? null),
            videoId: self::text($input['video_id'] ?? null),
            videoIds: self::idList($input['video_ids'] ?? null),
            by: self::text($input['by'] ?? null),
            page: self::number($input['page'] ?? null),
            perPage: self::number($input['per_page'] ?? null),
            refresh: in_array($input['refresh'] ?? null, [true, 1, '1', 'true', 'on', 'yes'], true),
        );
    }

    public function withPage(int $page): self
    {
        return $this->copy(page: $page);
    }

    public function withPerPage(?int $perPage): self
    {
        return $this->copy(perPage: $perPage, replacePerPage: true);
    }

    public function withVideoId(?string $videoId): self
    {
        return $this->copy(videoId: $videoId, replaceVideoId: true);
    }

    /**
     * @param  list<string>  $videoIds
     */
    public function withVideoIds(array $videoIds): self
    {
        return $this->copy(videoIds: $videoIds);
    }

    public function withBy(?string $by): self
    {
        return $this->copy(by: $by, replaceBy: true);
    }

    public function withRefresh(bool $refresh = true): self
    {
        return $this->copy(refresh: $refresh);
    }

    public function withoutRefresh(): self
    {
        return $this->withRefresh(false);
    }

    /**
     * What a shop page keeps in its URL. Never `refresh`; null and empty values are omitted, and
     * `range` is omitted when it is the default and not custom.
     *
     * @return array<string, string|int>
     */
    public function toPageQuery(): array
    {
        $query = [];

        if ($this->range !== self::DEFAULT_RANGE) {
            $query['range'] = $this->range;
        }

        if ($this->range === 'custom') {
            if ($this->from !== null && $this->from !== '') {
                $query['from'] = $this->from;
            }

            if ($this->to !== null && $this->to !== '') {
                $query['to'] = $this->to;
            }
        }

        if ($this->videoId !== null && $this->videoId !== '') {
            $query['video_id'] = $this->videoId;
        }

        if ($this->videoIds !== []) {
            $query['video_ids'] = implode(',', $this->videoIds);
        }

        if ($this->by !== null && $this->by !== '') {
            $query['by'] = $this->by;
        }

        if ($this->page !== null) {
            $query['page'] = $this->page;
        }

        if ($this->perPage !== null) {
            $query['per_page'] = $this->perPage;
        }

        return $query;
    }

    /**
     * The query string the API receives for one endpoint (contract section 10).
     *
     * @return array<string, scalar>
     */
    public function toApiQuery(AnalyticsEndpoint $endpoint): array
    {
        $query = ['range' => $this->range];

        if ($this->range === 'custom') {
            if ($this->from !== null) {
                $query['from'] = $this->from;
            }

            if ($this->to !== null) {
                $query['to'] = $this->to;
            }
        }

        if ($this->videoId !== null) {
            $query['video_id'] = $this->videoId;
        }

        if ($endpoint === AnalyticsEndpoint::Retention && $this->videoIds !== []) {
            $query['video_ids'] = implode(',', $this->videoIds);
        }

        if (in_array($endpoint, [AnalyticsEndpoint::Dates, AnalyticsEndpoint::Bandwidth], true) && $this->by !== null) {
            $query['by'] = $this->by;
        }

        if ($endpoint->isPaged()) {
            if ($this->page !== null) {
                $query['page'] = $this->page;
            }

            if ($this->perPage !== null) {
                $query['per_page'] = $this->perPage;
            }
        }

        return $query;
    }

    /**
     * Refuses locally what the contract forbids outright, with the API's own reason codes, so no
     * request is made. Everything else is the server's job.
     *
     * @throws VideoCoreApiException
     */
    public function assertValid(AnalyticsEndpoint $endpoint): void
    {
        $this->assertRange();

        if ($endpoint === AnalyticsEndpoint::Bandwidth && $this->videoId !== null) {
            throw VideoCoreApiException::forReason(Reason::VideoFilterNotSupported, 'Transfer is measured for the whole account; it cannot be filtered by video.');
        }

        if ($endpoint === AnalyticsEndpoint::Retention) {
            $this->assertVideoIds();
        }

        if ($this->videoId !== null && ! Uuid::isCanonical($this->videoId)) {
            throw VideoCoreApiException::forReason(Reason::VideoNotFound, 'No such video in this account.');
        }

        $this->assertBy($endpoint);

        if ($endpoint->isPaged()) {
            $this->assertPaging();
        }
    }

    /**
     * A stable key for caching: the page query without `refresh`.
     */
    public function cacheKey(): string
    {
        return sha1(json_encode($this->toPageQuery(), JSON_THROW_ON_ERROR));
    }

    private function assertRange(): void
    {
        if (! in_array($this->range, self::PRESETS, true)) {
            throw VideoCoreApiException::forReason(Reason::InvalidRange, 'The range must be one of '.implode(', ', self::PRESETS).'.');
        }

        if ($this->range !== 'custom') {
            if ($this->from !== null || $this->to !== null) {
                throw VideoCoreApiException::forReason(Reason::InvalidRange, 'from and to are only allowed with the custom range.');
            }

            return;
        }

        if (! $this->isDate($this->from) || ! $this->isDate($this->to)) {
            throw VideoCoreApiException::forReason(Reason::InvalidRange, 'A custom range needs a from and a to date in YYYY-MM-DD form.');
        }
    }

    private function assertVideoIds(): void
    {
        if ($this->videoIds === []) {
            return;
        }

        $errors = [];

        if ($this->videoId !== null) {
            $errors['video_ids'][] = 'Use either video_id or video_ids, not both.';
        }

        if (count($this->videoIds) > self::MAX_RETENTION_VIDEOS) {
            $errors['video_ids'][] = 'At most '.self::MAX_RETENTION_VIDEOS.' videos can be compared.';
        }

        if (in_array('', $this->videoIds, true)) {
            $errors['video_ids'][] = 'The list contains an empty entry.';
        }

        if (count(array_unique($this->videoIds)) !== count($this->videoIds)) {
            $errors['video_ids'][] = 'The list contains a duplicate.';
        }

        if ($errors !== []) {
            throw VideoCoreApiException::forReason(Reason::ValidationFailed, 'The video_ids filter is not valid.', errors: $errors);
        }

        foreach ($this->videoIds as $videoId) {
            if (! Uuid::isCanonical($videoId)) {
                throw VideoCoreApiException::forReason(Reason::VideoNotFound, 'No such video in this account.');
            }
        }
    }

    private function assertBy(AnalyticsEndpoint $endpoint): void
    {
        $allowed = match ($endpoint) {
            AnalyticsEndpoint::Dates => ['day', 'week', 'month'],
            AnalyticsEndpoint::Bandwidth => ['day', 'month'],
            default => null,
        };

        if ($allowed === null || $this->by === null || in_array($this->by, $allowed, true)) {
            return;
        }

        throw VideoCoreApiException::forReason(
            Reason::ValidationFailed,
            'The by filter is not valid.',
            errors: ['by' => ['by must be one of '.implode(', ', $allowed).'.']],
        );
    }

    private function assertPaging(): void
    {
        $errors = [];

        if ($this->page !== null && $this->page < 1) {
            $errors['page'] = ['page must be at least 1.'];
        }

        if ($this->perPage !== null && ($this->perPage < 1 || $this->perPage > 100)) {
            $errors['per_page'] = ['per_page must be between 1 and 100.'];
        }

        if ($errors !== []) {
            throw VideoCoreApiException::forReason(Reason::ValidationFailed, 'The paging parameters are not valid.', errors: $errors);
        }
    }

    private function isDate(?string $value): bool
    {
        if ($value === null || preg_match(self::DATE_PATTERN, $value, $parts) !== 1) {
            return false;
        }

        return checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
    }

    private static function text(mixed $value): ?string
    {
        if (! is_string($value) && ! is_int($value)) {
            return null;
        }

        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }

    private static function number(mixed $value): ?int
    {
        $text = self::text($value);

        return $text !== null && preg_match('/^-?\d+$/', $text) === 1 ? (int) $text : null;
    }

    /**
     * @return list<string>
     */
    private static function idList(mixed $value): array
    {
        if (is_string($value)) {
            $value = trim($value) === '' ? [] : explode(',', $value);
        }

        if (! is_array($value)) {
            return [];
        }

        return array_values(array_map(
            static fn (mixed $id): string => is_scalar($id) ? trim((string) $id) : '',
            $value,
        ));
    }

    /**
     * @param  list<string>|null  $videoIds
     */
    private function copy(
        ?string $videoId = null,
        ?array $videoIds = null,
        ?string $by = null,
        ?int $page = null,
        ?int $perPage = null,
        ?bool $refresh = null,
        bool $replaceVideoId = false,
        bool $replaceBy = false,
        bool $replacePerPage = false,
    ): self {
        return new self(
            range: $this->range,
            from: $this->from,
            to: $this->to,
            videoId: $replaceVideoId ? $videoId : $this->videoId,
            videoIds: $videoIds ?? $this->videoIds,
            by: $replaceBy ? $by : $this->by,
            page: $page ?? $this->page,
            perPage: $replacePerPage ? $perPage : $this->perPage,
            refresh: $refresh ?? $this->refresh,
        );
    }
}
