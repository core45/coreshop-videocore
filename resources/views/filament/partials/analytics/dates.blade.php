{{-- By-date report. Variables from the page: $data (report), $query, $cell, $first, $figure, $chartKey. --}}
@php($report = $data['report'])
<x-filament::section :heading="__('videocore::analytics.dates.title')" :description="__('videocore::analytics.dates.grouped_by', ['by' => __('videocore::analytics.filters.by_values.'.$report->by)])">
    @if($report->rows === [])
        <p>{{ __('videocore::analytics.empty') }}</p>
    @else
        @livewire(\Core45\VideoCore\Filament\Widgets\AnalyticsChart::class, ['report' => 'dates', 'filters' => $query->toPageQuery()], key($chartKey))
        <div style="overflow-x: auto; margin-top: 1rem;">
            <table style="width: 100%; border-collapse: collapse;">
                <thead>
                    <tr>
                        <th style="{{ $first }}">{{ __('videocore::analytics.dates.period') }}</th>
                        @foreach(['impressions', 'views', 'unique_viewers', 'time_watched', 'average_watched', 'average_percent', 'completion_rate', 'play_rate'] as $metric)
                    <th style="{{ $cell }}">{{ __('videocore::analytics.metrics.'.$metric) }}</th>
                @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach($report->rows as $row)
                        <tr>
                            <td style="{{ $first }}">{{ $row->period }}</td>
                            @include('videocore::filament.partials.analytics.metric-cells', ['m' => $row->metrics])
                        </tr>
                    @endforeach
                    <tr>
                        <th style="{{ $first }}">{{ __('videocore::analytics.total') }}</th>
                        @include('videocore::filament.partials.analytics.metric-cells', ['m' => $report->total])
                    </tr>
                </tbody>
            </table>
        </div>
    @endif
</x-filament::section>
