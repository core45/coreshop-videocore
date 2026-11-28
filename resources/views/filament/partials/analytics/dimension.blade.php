{{-- A dimension report (regions, devices or sources). Variables from the page: $data (report, dimension), $cell, $first, $figure. --}}
@php($report = $data['report'])
<x-filament::section :heading="__('videocore::analytics.dimension.'.$data['dimension']->value.'.title')" :description="__('videocore::analytics.dimension.'.$data['dimension']->value.'.intro')">
    @if($report->rows === [])
        <p>{{ __('videocore::analytics.empty') }}</p>
    @else
        @include('videocore::filament.partials.analytics.dimension-table', ['rows' => $report->rows, 'dimension' => $data['dimension'], 'rank' => ($report->page - 1) * $report->perPage + 1, 'compact' => false])
        @include('videocore::filament.partials.analytics.pager', ['report' => $report])
    @endif
</x-filament::section>
