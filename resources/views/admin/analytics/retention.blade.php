@extends('videocore::admin.layout')
@section('videocore-title', __('videocore::analytics.retention.title'))
@section('videocore-content')
    @include('videocore::admin.analytics.partials.head', ['meta' => $report ?? null, 'maxVideos' => $maxVideos])

    @if(! $failure)
        <div class="card">
            <div class="card-body">
                <p class="text-muted small">{{ __('videocore::analytics.retention.intro') }}</p>
                @if($report->curves === [])
                    <p class="mb-0">{{ __('videocore::analytics.retention.empty') }}</p>
                @else
                    @php
                        $steps = range(0, 90, 10);
                        $labels = array_map(static fn (int $step): string => $step.' %', range(0, 99));
                    @endphp
                    @include('videocore::admin.analytics.partials.chart', [
                        'chartId' => 'videocore-retention-chart',
                        'chartLabel' => __('videocore::analytics.retention.chart_label'),
                        'type' => 'line',
                        'percentAxis' => true,
                        'labels' => $labels,
                        'datasets' => array_map(static fn ($curve) => ['label' => $curve->title ?? $curve->videoId, 'data' => array_map(static fn ($point) => round((float) $point, 2), $curve->points)], $report->curves),
                    ])
                    <div class="table-responsive">
                        <table class="table table-bordered table-striped table-sm">
                            <thead>
                                <tr>
                                    <th>{{ __('videocore::analytics.videos.video') }}</th>
                                    <th class="text-right">{{ __('videocore::analytics.engagement.captured_views') }}</th>
                                    @foreach($steps as $step)
                                        <th class="text-right">{{ $step }} %</th>
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($report->curves as $curve)
                                    <tr>
                                        <td>@include('videocore::admin.analytics.partials.video-title', ['videoId' => $curve->videoId, 'title' => $curve->title])</td>
                                        <td class="text-right">{{ \Core45\VideoCore\Analytics\Format::integer($curve->capturedViews) }}</td>
                                        @foreach($steps as $step)
                                            <td class="text-right">@include('videocore::admin.analytics.partials.figure', ['value' => isset($curve->points[$step]) ? (float) $curve->points[$step] : null, 'type' => 'percent'])</td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>
    @endif
@endsection
@section('scripts')
    @parent
    @include('videocore::admin.analytics.partials.chart-scripts')
@endsection
