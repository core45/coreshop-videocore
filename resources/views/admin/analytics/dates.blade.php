@extends('videocore::admin.layout')
@section('videocore-title', __('videocore::analytics.dates.title'))
@section('videocore-content')
    @include('videocore::admin.analytics.partials.head', ['meta' => $report ?? null])

    @if(! $failure)
        <div class="card">
            <div class="card-header">{{ __('videocore::analytics.dates.grouped_by', ['by' => __('videocore::analytics.filters.by_values.'.$report->by)]) }}</div>
            <div class="card-body">
                @if($report->rows === [])
                    <p class="mb-0">{{ __('videocore::analytics.empty') }}</p>
                @else
                    @include('videocore::admin.analytics.partials.chart', [
                        'chartId' => 'videocore-dates-chart',
                        'chartLabel' => __('videocore::analytics.dates.chart_label'),
                        'type' => 'line',
                        'labels' => array_map(static fn ($row) => $row->period, $report->rows),
                        'datasets' => [
                            ['label' => __('videocore::analytics.metrics.views'), 'data' => array_map(static fn ($row) => $row->metrics->views, $report->rows)],
                            ['label' => __('videocore::analytics.metrics.impressions'), 'data' => array_map(static fn ($row) => $row->metrics->impressions, $report->rows)],
                            ['label' => __('videocore::analytics.metrics.unique_viewers'), 'data' => array_map(static fn ($row) => $row->metrics->uniqueViewers, $report->rows)],
                        ],
                    ])
                    <div class="table-responsive">
                        <table class="table table-bordered table-striped table-sm">
                            <thead>
                                <tr>
                                    <th>{{ __('videocore::analytics.dates.period') }}</th>
                                    @include('videocore::admin.analytics.partials.metric-heads')
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($report->rows as $row)
                                    <tr>
                                        <td>
                                            {{ $row->period }}
                                            @if($row->firstDay !== $row->lastDay)
                                                <small class="text-muted d-block">{{ $row->firstDay }} &ndash; {{ $row->lastDay }}</small>
                                            @endif
                                        </td>
                                        @include('videocore::admin.analytics.partials.metric-cells', ['m' => $row->metrics])
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot>
                                <tr>
                                    <th>{{ __('videocore::analytics.total') }}</th>
                                    @include('videocore::admin.analytics.partials.metric-cells', ['m' => $report->total])
                                </tr>
                            </tfoot>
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
