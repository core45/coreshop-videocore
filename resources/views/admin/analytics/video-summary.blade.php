{{--
    Per-video analytics summary for other pages: @includeIf('videocore::admin.analytics.video-summary', ['videoId' => $id]).
    Works with only $videoId; never throws (the loader turns every failure into a quiet notice). The host page must
    print the 'scripts' section for the trend chart; without it the table beneath still carries the numbers.
--}}
@php
    $summary = \Core45\VideoCore\Analytics\VideoSummaryLoader::load((string) $videoId);
    $summaryLink = \Illuminate\Support\Facades\Route::has('admin.videocore.analytics.index')
        ? route('admin.videocore.analytics.index', ['video_id' => $videoId])
        : null;
@endphp
<div class="card mb-3" id="videocore-video-summary">
    <div class="card-header d-flex justify-content-between">
        <span>{{ __('videocore::analytics.summary.title') }}</span>
        @if($summaryLink)<a href="{{ $summaryLink }}">{{ __('videocore::analytics.summary.open') }}</a>@endif
    </div>
    <div class="card-body">
        @if(! $summary->isAvailable())
            <p class="text-muted mb-0">{{ __('videocore::analytics.summary.unavailable.'.(in_array($summary->failure?->kind, ['not_configured', 'ability_missing', 'unreachable', 'rate_limited'], true) ? $summary->failure->kind : 'other')) }}</p>
        @else
            @php($totals = $summary->overview->current)
            <p class="text-muted small">{{ __('videocore::analytics.notices.range', ['from' => $summary->overview->range->from, 'to' => $summary->overview->range->to]) }}</p>
            <div class="row">
                @include('videocore::admin.analytics.partials.tile', ['label' => __('videocore::analytics.metrics.views'), 'value' => $totals->views, 'type' => 'int'])
                @include('videocore::admin.analytics.partials.tile', ['label' => __('videocore::analytics.metrics.unique_viewers'), 'value' => $totals->uniqueViewers, 'type' => 'int', 'reason' => 'unique_viewers'])
                @include('videocore::admin.analytics.partials.tile', ['label' => __('videocore::analytics.metrics.time_watched'), 'value' => $totals->watchedSeconds, 'type' => 'duration'])
            </div>
            @if($summary->overview->daily !== [])
                @include('videocore::admin.analytics.partials.chart', [
                    'chartId' => 'videocore-summary-trend-'.md5((string) $videoId),
                    'chartLabel' => __('videocore::analytics.overview.chart_label'),
                    'type' => 'line',
                    'labels' => array_map(static fn ($day) => $day->period, $summary->overview->daily),
                    'datasets' => [['label' => __('videocore::analytics.metrics.views'), 'data' => array_map(static fn ($day) => $day->metrics->views, $summary->overview->daily)]],
                ])
                <details class="mb-3">
                    <summary>{{ __('videocore::analytics.summary.table') }}</summary>
                    <table class="table table-sm table-bordered mt-2">
                        <tbody>
                            @foreach($summary->overview->daily as $day)
                                <tr><td>{{ $day->period }}</td><td class="text-right">{{ \Core45\VideoCore\Analytics\Format::integer($day->metrics->views) }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </details>
            @endif
            @if($summary->retention)
                @include('videocore::admin.analytics.partials.chart', [
                    'chartId' => 'videocore-summary-retention-'.md5((string) $videoId),
                    'chartLabel' => __('videocore::analytics.retention.chart_label'),
                    'type' => 'line',
                    'percentAxis' => true,
                    'labels' => array_map(static fn (int $step): string => $step.' %', range(0, 99)),
                    'datasets' => [['label' => __('videocore::analytics.retention.title'), 'data' => array_map(static fn ($point) => round((float) $point, 2), $summary->retention->points)]],
                ])
                <details class="mb-3">
                    <summary>{{ __('videocore::analytics.summary.retention_table') }}</summary>
                    <table class="table table-sm table-bordered mt-2">
                        <tbody>
                            @foreach(range(0, 90, 10) as $step)
                                <tr><td>{{ $step }} %</td><td class="text-right">@include('videocore::admin.analytics.partials.figure', ['value' => isset($summary->retention->points[$step]) ? (float) $summary->retention->points[$step] : null, 'type' => 'percent'])</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </details>
            @endif
            <div class="row">
                @foreach([[$summary->countries, \Core45\VideoCore\Analytics\Dimension::Country], [$summary->devices, \Core45\VideoCore\Analytics\Dimension::Device], [$summary->sources, \Core45\VideoCore\Analytics\Dimension::Source]] as [$dimensionReport, $dimensionKind])
                    @if($dimensionReport !== null && $dimensionReport->rows !== [])
                        <div class="col-lg-4">
                            <h3 class="h6">{{ __('videocore::analytics.dimension.'.$dimensionKind->value.'.title') }}</h3>
                            @include('videocore::admin.analytics.partials.dimension-table', ['rows' => $dimensionReport->rows, 'dimension' => $dimensionKind, 'first' => 1, 'compact' => true])
                        </div>
                    @endif
                @endforeach
            </div>
        @endif
    </div>
</div>
@section('scripts')
    @parent
    @include('videocore::admin.analytics.partials.chart-scripts')
@endsection
