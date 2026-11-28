@extends('videocore::admin.layout')
@section('videocore-title', __('videocore::analytics.bandwidth.title'))
@section('videocore-content')
    @include('videocore::admin.analytics.partials.head', ['meta' => $report ?? null])

    @if(! $failure)
        <div class="card">
            <div class="card-header">{{ __('videocore::analytics.bandwidth.grouped_by', ['by' => __('videocore::analytics.filters.by_values.'.$report->by)]) }}</div>
            <div class="card-body">
                <p class="text-muted small">{{ __('videocore::analytics.bandwidth.no_per_video') }}</p>
                @if($report->rows === [])
                    <p>{{ __('videocore::analytics.empty') }}</p>
                @else
                    @include('videocore::admin.analytics.partials.chart', [
                        'chartId' => 'videocore-bandwidth-chart',
                        'chartLabel' => __('videocore::analytics.bandwidth.chart_label'),
                        'type' => 'bar',
                        'labels' => array_map(static fn ($row) => $row->period, $report->rows),
                        'datasets' => [['label' => __('videocore::analytics.bandwidth.transfer_mb'), 'data' => array_map(static fn ($row) => round($row->transferBytes / 1048576, 2), $report->rows)]],
                    ])
                    <div class="table-responsive">
                        <table class="table table-bordered table-striped table-sm">
                            <thead>
                                <tr>
                                    <th>{{ __('videocore::analytics.dates.period') }}</th>
                                    <th class="text-right">{{ __('videocore::analytics.bandwidth.transfer') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($report->rows as $row)
                                    <tr>
                                        <td>
                                            {{ $row->period }}
                                            @if($row->partial)<sup>*</sup>@endif
                                            @if($row->firstDay !== $row->lastDay)
                                                <small class="text-muted d-block">{{ $row->firstDay }} &ndash; {{ $row->lastDay }}</small>
                                            @endif
                                        </td>
                                        <td class="text-right">{{ \Core45\VideoCore\Analytics\Format::bytes($row->transferBytes) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot>
                                <tr>
                                    <th>{{ __('videocore::analytics.total') }}</th>
                                    <th class="text-right">{{ \Core45\VideoCore\Analytics\Format::bytes($report->totalTransferBytes) }}</th>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                    @if(collect($report->rows)->contains(fn ($row) => $row->partial))
                        <p class="small text-muted mb-0">* {{ __('videocore::analytics.bandwidth.partial_note') }}</p>
                    @endif
                @endif
            </div>
        </div>
    @endif
@endsection
@section('scripts')
    @parent
    @include('videocore::admin.analytics.partials.chart-scripts')
@endsection
