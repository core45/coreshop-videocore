<?php

declare(strict_types=1);

namespace Core45\VideoCore\Filament\Pages;

use BackedEnum;
use Closure;
use Core45\VideoCore\Analytics\AnalyticsFailure;
use Core45\VideoCore\Analytics\AnalyticsQuery;
use Core45\VideoCore\Analytics\Dimension;
use Core45\VideoCore\Contracts\VideoCoreAnalyticsApi;
use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Data\Account;
use Core45\VideoCore\Exceptions\VideoCoreException;
use Core45\VideoCore\Filament\Widgets\AnalyticsChart;
use Core45\VideoCore\Library\CurrentAccount;
use Core45\VideoCore\Support\ConnectionStatus;
use Filament\Support\Components\Attributes\Unexposed;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;

/**
 * The analytics reports in one page: overview (tiles, daily chart, top videos and dimensions, quota), videos,
 * engagement, retention, regions, devices, sources, by date and bandwidth. The filters live in the URL; every
 * figure comes from the analytics API (cached by the client), the video chooser from the account's mirror.
 * Charts are Filament chart widgets ({@see AnalyticsChart}); no script is
 * loaded from a CDN.
 */
final class AnalyticsPage extends VideoCorePage
{
    /** @var list<string> */
    public const array SECTIONS = ['overview', 'videos', 'engagement', 'retention', 'regions', 'devices', 'sources', 'dates', 'bandwidth'];

    private const int TOP_ROWS = 5;

    protected static ?string $slug = 'videocore/analytics';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static ?int $navigationSort = 2;

    protected string $view = 'videocore::filament.pages.analytics';

    #[Url]
    public string $section = 'overview';

    #[Url]
    public string $range = AnalyticsQuery::DEFAULT_RANGE;

    #[Url]
    public ?string $from = null;

    #[Url]
    public ?string $to = null;

    #[Url(as: 'video_id')]
    public ?string $videoId = null;

    /** @var list<string> */
    #[Url(as: 'video_ids')]
    public array $videoIds = [];

    #[Url]
    public ?string $by = null;

    #[Url]
    public int $page = 1;

    /** Set by "Refresh figures" for the current request only (never part of the Livewire state). */
    private bool $refreshNow = false;

    public static function getNavigationLabel(): string
    {
        return (string) __('videocore::common.menu.analytics');
    }

    public function getTitle(): string
    {
        return (string) __('videocore::analytics.overview.title');
    }

    public function updated(string $property): void
    {
        if ($property !== 'page') {
            $this->page = 1;
        }

        if ($property === 'section') {
            $this->by = null;
        }
    }

    /**
     * Asks the API again, bypassing the cache, for this request only.
     */
    public function refreshFigures(): void
    {
        $this->refreshNow = true;
        unset($this->report);
    }

    /**
     * The section shown: an unknown one falls back to the overview.
     */
    #[Unexposed]
    public function currentSection(): string
    {
        return in_array($this->section, self::SECTIONS, true) ? $this->section : 'overview';
    }

    /**
     * The filters as the API reads them, normalised as the Blade pages do: dates only with the custom range,
     * no video filter where the report has none, at most five videos to compare.
     */
    #[Unexposed]
    public function query(): AnalyticsQuery
    {
        $section = $this->currentSection();
        $query = AnalyticsQuery::fromInput([
            'range' => $this->range,
            'from' => $this->range === 'custom' ? $this->from : null,
            'to' => $this->range === 'custom' ? $this->to : null,
            'video_id' => in_array($section, ['retention', 'bandwidth'], true) ? null : $this->videoId,
            'video_ids' => $section === 'retention' ? array_slice(array_values(array_filter($this->videoIds, is_string(...))), 0, AnalyticsQuery::MAX_RETENTION_VIDEOS) : [],
            'by' => in_array($section, ['dates', 'bandwidth'], true) ? $this->by : null,
            'page' => in_array($section, ['videos', 'engagement', 'regions', 'devices', 'sources'], true) ? max(1, $this->page) : null,
        ]);

        return $query->withRefresh($this->refreshNow);
    }

    /**
     * The data of the current section, or the failure that stopped it.
     *
     * @return array{data: array<string, mixed>, failure: AnalyticsFailure|null}
     */
    #[Computed]
    public function report(): array
    {
        $query = $this->query();
        $api = resolve(VideoCoreAnalyticsApi::class);

        try {
            $data = match ($this->currentSection()) {
                'overview' => $this->overview($api, $query),
                'videos' => ['report' => $api->videos($query)],
                'engagement' => ['report' => $api->engagement($query)],
                'retention' => ['report' => $api->retention($query)],
                'regions' => ['report' => $api->dimension(Dimension::Country, $query), 'dimension' => Dimension::Country],
                'devices' => ['report' => $api->dimension(Dimension::Device, $query), 'dimension' => Dimension::Device],
                'sources' => ['report' => $api->dimension(Dimension::Source, $query), 'dimension' => Dimension::Source],
                'dates' => ['report' => $api->dates($query)],
                default => ['report' => $api->bandwidth($query)],
            };
        } catch (VideoCoreException $exception) {
            return ['data' => [], 'failure' => AnalyticsFailure::fromException($exception)];
        }

        return ['data' => $data, 'failure' => null];
    }

    /**
     * The videos of the filter, from the current account's mirror (never the API).
     *
     * @return array<string, string>
     */
    #[Computed]
    public function videoChoices(): array
    {
        $choices = [];

        foreach (self::mirror()->query()->whereNull('deleted_at_remote')->orderBy('title')->get(['video_id', 'title']) as $video) {
            $choices[$video->video_id] = (string) ($video->title ?? $video->video_id);
        }

        return $choices;
    }

    #[Computed]
    public function account(): ?Account
    {
        $status = ConnectionStatus::check(resolve(VideoCoreApi::class));

        if ($status->account instanceof Account) {
            CurrentAccount::remember($status->account->accountId);
        }

        return $status->account;
    }

    /**
     * The link of a video title: its page in the panel, when the video is in the current account's mirror.
     */
    #[Unexposed]
    public function videoUrl(string $videoId): ?string
    {
        return array_key_exists($videoId, $this->videoChoices()) ? VideoPage::getUrl(['video' => $videoId]) : null;
    }

    /**
     * @return array<string, mixed>
     *
     * @throws VideoCoreException
     */
    private function overview(VideoCoreAnalyticsApi $api, AnalyticsQuery $query): array
    {
        $overview = $api->overview($query);
        $top = $query->withPage(1)->withPerPage(self::TOP_ROWS);

        return [
            'overview' => $overview,
            'topVideos' => $query->videoId === null ? self::optional(static fn (): mixed => $api->videos($top)) : null,
            'topDimensions' => [
                'regions' => [Dimension::Country, self::optional(static fn (): mixed => $api->dimension(Dimension::Country, $top))],
                'devices' => [Dimension::Device, self::optional(static fn (): mixed => $api->dimension(Dimension::Device, $top))],
                'sources' => [Dimension::Source, self::optional(static fn (): mixed => $api->dimension(Dimension::Source, $top))],
            ],
        ];
    }

    /**
     * A block of the overview beyond the headline figures fails quietly to null.
     *
     * @param  Closure(): mixed  $load
     */
    private static function optional(Closure $load): mixed
    {
        try {
            return $load();
        } catch (VideoCoreException) {
            return null;
        }
    }
}
