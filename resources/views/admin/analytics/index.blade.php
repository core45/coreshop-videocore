@extends('videocore::admin.layout')
@section('videocore-title', __('videocore::analytics.overview.title'))
@section('videocore-content')
    @include('videocore::admin.analytics.partials.head', ['meta' => $overview ?? null])

    @if(! $failure)
        @php
            $current = $overview->current;
            $previous = $overview->previous;
        @endphp
        <div class="row">
            @include('videocore::admin.analytics.partials.tile', [
                'label' => __('videocore::analytics.metrics.views'),
                'value' => $current->views, 'type' => 'int',
                'change' => $previous->viewsComparable ? \Core45\VideoCore\Analytics\Format::change($current->views, $previous->metrics->views) : null,
            ])
            @include('videocore::admin.analytics.partials.tile', [
                'label' => __('videocore::analytics.metrics.unique_viewers'),
                'value' => $current->uniqueViewers, 'type' => 'int', 'reason' => 'unique_viewers',
                'change' => $previous->uniqueViewersComparable && $current->uniqueViewers !== null && $previous->metrics->uniqueViewers !== null
                    ? \Core45\VideoCore\Analytics\Format::change($current->uniqueViewers, $previous->metrics->uniqueViewers) : null,
            ])
            @include('videocore::admin.analytics.partials.tile', [
                'label' => __('videocore::analytics.metrics.time_watched'),
                'value' => $current->watchedSeconds, 'type' => 'duration',
                'change' => $previous->viewsComparable ? \Core45\VideoCore\Analytics\Format::change($current->watchedSeconds, $previous->metrics->watchedSeconds) : null,
            ])
        </div>
        <p class="text-muted small">{{ __('videocore::analytics.tiles.previous_period', ['from' => $previous->from, 'to' => $previous->to]) }}</p>

        <div class="card mb-3">
            <div class="card-header">{{ __('videocore::analytics.overview.daily') }}</div>
            <div class="card-body">
                @if($overview->daily === [])
                    <p class="mb-0">{{ __('videocore::analytics.empty') }}</p>
                @else
                    @include('videocore::admin.analytics.partials.chart', [
                        'chartId' => 'videocore-overview-chart',
                        'chartLabel' => __('videocore::analytics.overview.chart_label'),
                        'type' => 'line',
                        'labels' => array_map(static fn ($day) => $day->period, $overview->daily),
                        'datasets' => [
                            ['label' => __('videocore::analytics.metrics.views'), 'data' => array_map(static fn ($day) => $day->metrics->views, $overview->daily)],
                            ['label' => __('videocore::analytics.metrics.impressions'), 'data' => array_map(static fn ($day) => $day->metrics->impressions, $overview->daily)],
                            ['label' => __('videocore::analytics.metrics.unique_viewers'), 'data' => array_map(static fn ($day) => $day->metrics->uniqueViewers, $overview->daily)],
                        ],
                    ])
                    <div class="table-responsive" style="max-height: 320px; overflow-y: auto;">
                        <table class="table table-bordered table-striped table-sm mb-0">
                            <thead>
                                <tr>
                                    <th>{{ __('videocore::analytics.dates.period') }}</th>
                                    <th class="text-right">{{ __('videocore::analytics.metrics.views') }}</th>
                                    <th class="text-right">{{ __('videocore::analytics.metrics.impressions') }}</th>
                                    <th class="text-right">{{ __('videocore::analytics.metrics.unique_viewers') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($overview->daily as $day)
                                    <tr>
                                        <td>{{ $day->period }}</td>
                                        <td class="text-right">@include('videocore::admin.analytics.partials.figure', ['value' => $day->metrics->views, 'type' => 'int'])</td>
                                        <td class="text-right">@include('videocore::admin.analytics.partials.figure', ['value' => $day->metrics->impressions, 'type' => 'int'])</td>
                                        <td class="text-right">@include('videocore::admin.analytics.partials.figure', ['value' => $day->metrics->uniqueViewers, 'type' => 'int', 'reason' => 'unique_viewers'])</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>

        @if($topVideos !== null && $topVideos->rows !== [])
            <div class="card mb-3">
                <div class="card-header d-flex justify-content-between">
                    <span>{{ __('videocore::analytics.overview.top_videos') }}</span>
                    <a href="{{ route('admin.videocore.analytics.videos', $query->toPageQuery()) }}">{{ __('videocore::analytics.overview.see_all') }}</a>
                </div>
                <div class="card-body">
                    <table class="table table-bordered table-striped table-sm mb-0">
                        <thead>
                            <tr>
                                <th>{{ __('videocore::analytics.videos.video') }}</th>
                                <th class="text-right">{{ __('videocore::analytics.metrics.views') }}</th>
                                <th class="text-right">{{ __('videocore::analytics.metrics.time_watched') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($topVideos->rows as $row)
                                <tr>
                                    <td>@include('videocore::admin.analytics.partials.video-title', ['videoId' => $row->videoId, 'title' => $row->title])</td>
                                    <td class="text-right">@include('videocore::admin.analytics.partials.figure', ['value' => $row->metrics->views, 'type' => 'int'])</td>
                                    <td class="text-right">@include('videocore::admin.analytics.partials.figure', ['value' => $row->metrics->watchedSeconds, 'type' => 'duration'])</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        <div class="row">
            @foreach([['report' => $topCountries, 'dimension' => \Core45\VideoCore\Analytics\Dimension::Country, 'route' => 'regions'], ['report' => $topDevices, 'dimension' => \Core45\VideoCore\Analytics\Dimension::Device, 'route' => 'devices'], ['report' => $topSources, 'dimension' => \Core45\VideoCore\Analytics\Dimension::Source, 'route' => 'sources']] as $block)
                @if($block['report'] !== null && $block['report']->rows !== [])
                    <div class="col-lg-4 mb-3">
                        <div class="card h-100">
                            <div class="card-header d-flex justify-content-between">
                                <span>{{ __('videocore::analytics.dimension.'.$block['dimension']->value.'.title') }}</span>
                                <a href="{{ route('admin.videocore.analytics.'.$block['route'], $query->toPageQuery()) }}">{{ __('videocore::analytics.overview.see_all') }}</a>
                            </div>
                            <div class="card-body">
                                @include('videocore::admin.analytics.partials.dimension-table', ['rows' => $block['report']->rows, 'dimension' => $block['dimension'], 'first' => 1, 'compact' => true])
                            </div>
                        </div>
                    </div>
                @endif
            @endforeach
        </div>
    @endif

    @if($account)
        <h2 class="h5 mt-2">{{ __('videocore::analytics.overview.quota') }}</h2>
        @include('videocore::admin.partials.quota-cards', ['account' => $account])
    @endif
@endsection
@section('scripts')
    @parent
    @include('videocore::admin.analytics.partials.chart-scripts')
@endsection
