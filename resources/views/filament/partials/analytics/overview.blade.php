{{-- Overview section. Variables from the page: $data (overview, topVideos, topDimensions), $query, $cell, $first, $figure, $chartKey. --}}
@php
    $overview = $data['overview'];
    $current = $overview->current;
    $previous = $overview->previous;
    $tiles = [
        ['label' => __('videocore::analytics.metrics.views'), 'value' => $current->views, 'type' => 'int', 'reason' => 'not_available',
            'change' => $previous->viewsComparable ? \Core45\VideoCore\Analytics\Format::change($current->views, $previous->metrics->views) : null],
        ['label' => __('videocore::analytics.metrics.unique_viewers'), 'value' => $current->uniqueViewers, 'type' => 'int', 'reason' => 'unique_viewers',
            'change' => $previous->uniqueViewersComparable && $current->uniqueViewers !== null && $previous->metrics->uniqueViewers !== null ? \Core45\VideoCore\Analytics\Format::change($current->uniqueViewers, $previous->metrics->uniqueViewers) : null],
        ['label' => __('videocore::analytics.metrics.time_watched'), 'value' => $current->watchedSeconds, 'type' => 'duration', 'reason' => 'not_available',
            'change' => $previous->viewsComparable ? \Core45\VideoCore\Analytics\Format::change($current->watchedSeconds, $previous->metrics->watchedSeconds) : null],
        ['label' => __('videocore::analytics.metrics.impressions'), 'value' => $current->impressions, 'type' => 'int', 'reason' => 'not_available', 'change' => null],
        ['label' => __('videocore::analytics.metrics.completion_rate'), 'value' => $current->completionRate, 'type' => 'percent', 'reason' => 'no_views', 'change' => null],
        ['label' => __('videocore::analytics.metrics.play_rate'), 'value' => $current->playRate, 'type' => 'percent', 'reason' => 'no_impressions', 'change' => null],
    ];
@endphp
<div style="display: grid; gap: 1rem; grid-template-columns: repeat(auto-fit, minmax(12rem, 1fr));">
    @foreach($tiles as $tile)
        <x-filament::section compact>
            <p style="opacity: 0.7; font-size: 0.875rem;">{{ $tile['label'] }}</p>
            <p style="font-size: 1.5rem; font-weight: 600;">@include($figure, ['value' => $tile['value'], 'type' => $tile['type'], 'reason' => $tile['reason']])</p>
            @if($tile['change'])
                <p style="font-size: 0.875rem; color: {{ str_starts_with($tile['change'], '-') ? 'var(--danger-600)' : 'var(--success-600)' }};">{{ __('videocore::analytics.tiles.change', ['change' => $tile['change']]) }}</p>
            @endif
        </x-filament::section>
    @endforeach
</div>
<p style="opacity: 0.7; font-size: 0.875rem;">{{ __('videocore::analytics.tiles.previous_period', ['from' => $previous->from, 'to' => $previous->to]) }}</p>

@if($overview->daily === [])
    <x-filament::section :heading="__('videocore::analytics.overview.daily')"><p>{{ __('videocore::analytics.empty') }}</p></x-filament::section>
@else
    @livewire(\Core45\VideoCore\Filament\Widgets\AnalyticsChart::class, ['report' => 'overview', 'filters' => $query->toPageQuery()], key($chartKey))
@endif

@if($data['topVideos'] !== null && $data['topVideos']->rows !== [])
    <x-filament::section :heading="__('videocore::analytics.overview.top_videos')">
        <x-slot name="afterHeader">
            <x-filament::link tag="button" wire:click="$set('section', 'videos')">{{ __('videocore::analytics.overview.see_all') }}</x-filament::link>
        </x-slot>
        <table style="width: 100%; border-collapse: collapse;">
            <thead>
                <tr>
                    <th style="{{ $first }}">{{ __('videocore::analytics.videos.video') }}</th>
                    <th style="{{ $cell }}">{{ __('videocore::analytics.metrics.views') }}</th>
                    <th style="{{ $cell }}">{{ __('videocore::analytics.metrics.time_watched') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach($data['topVideos']->rows as $row)
                    <tr>
                        <td style="{{ $first }}">@include('videocore::filament.partials.analytics.video-title', ['videoId' => $row->videoId, 'title' => $row->title])</td>
                        <td style="{{ $cell }}">@include($figure, ['value' => $row->metrics->views, 'type' => 'int'])</td>
                        <td style="{{ $cell }}">@include($figure, ['value' => $row->metrics->watchedSeconds, 'type' => 'duration'])</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </x-filament::section>
@endif

<div style="display: grid; gap: 1rem; grid-template-columns: repeat(auto-fit, minmax(18rem, 1fr));">
    @foreach($data['topDimensions'] as $tab => [$dimension, $dimensionReport])
        @if($dimensionReport !== null && $dimensionReport->rows !== [])
            <x-filament::section :heading="__('videocore::analytics.dimension.'.$dimension->value.'.title')">
                <x-slot name="afterHeader">
                    <x-filament::link tag="button" wire:click="$set('section', '{{ $tab }}')">{{ __('videocore::analytics.overview.see_all') }}</x-filament::link>
                </x-slot>
                @include('videocore::filament.partials.analytics.dimension-table', ['rows' => $dimensionReport->rows, 'dimension' => $dimension, 'rank' => 1, 'compact' => true])
            </x-filament::section>
        @endif
    @endforeach
</div>

@if($this->account())
    <x-filament::section :heading="__('videocore::analytics.overview.quota')">
        @include('videocore::filament.partials.quota-cards', ['account' => $this->account()])
    </x-filament::section>
@endif
