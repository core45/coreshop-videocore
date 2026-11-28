{{-- Bandwidth report (whole account). Variables from the page: $data (report), $query, $cell, $first, $figure, $chartKey. --}}
@php($report = $data['report'])
<x-filament::section :heading="__('videocore::analytics.bandwidth.title')" :description="__('videocore::analytics.bandwidth.grouped_by', ['by' => __('videocore::analytics.filters.by_values.'.$report->by)])">
    @if($report->rows === [])
        <p>{{ __('videocore::analytics.empty') }}</p>
    @else
        @livewire(\Core45\VideoCore\Filament\Widgets\AnalyticsChart::class, ['report' => 'bandwidth', 'filters' => $query->toPageQuery()], key($chartKey))
        <div style="overflow-x: auto; margin-top: 1rem;">
            <table style="width: 100%; border-collapse: collapse;">
                <thead>
                    <tr>
                        <th style="{{ $first }}">{{ __('videocore::analytics.dates.period') }}</th>
                        <th style="{{ $cell }}">{{ __('videocore::analytics.bandwidth.transfer') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($report->rows as $row)
                        <tr>
                            <td style="{{ $first }}">{{ $row->period }}@if($row->partial) <abbr title="{{ __('videocore::analytics.bandwidth.partial_note') }}">*</abbr>@endif</td>
                            <td style="{{ $cell }}">@include($figure, ['value' => $row->transferBytes, 'type' => 'bytes'])</td>
                        </tr>
                    @endforeach
                    <tr>
                        <th style="{{ $first }}">{{ __('videocore::analytics.total') }}</th>
                        <td style="{{ $cell }}">@include($figure, ['value' => $report->totalTransferBytes, 'type' => 'bytes'])</td>
                    </tr>
                </tbody>
            </table>
        </div>
    @endif
</x-filament::section>
