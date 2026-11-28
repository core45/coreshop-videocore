{{-- Ranked dimension rows. Variables: $rows (list<DimensionRow>), $dimension (Dimension), $rank (first rank), $compact, $cell, $first, $figure. --}}
<div style="overflow-x: auto;">
    <table style="width: 100%; border-collapse: collapse;">
        <thead>
            <tr>
                <th style="{{ $first }}">#</th>
                <th style="{{ $first }}">{{ __('videocore::analytics.dimension.'.$dimension->value.'.label') }}</th>
                <th style="{{ $cell }}">{{ __('videocore::analytics.metrics.views') }}</th>
                <th style="{{ $cell }}">{{ __('videocore::analytics.dimension.share') }}</th>
                @if(! $compact)
                    <th style="{{ $cell }}">{{ __('videocore::analytics.metrics.time_watched') }}</th>
                    <th style="{{ $cell }}">{{ __('videocore::analytics.metrics.average_percent') }}</th>
                @endif
            </tr>
        </thead>
        <tbody>
            @foreach($rows as $index => $row)
                <tr>
                    <td style="{{ $first }}">{{ $rank + $index }}</td>
                    <td style="{{ $first }}">
                        {{ $row->label }}
                        @if($dimension === \Core45\VideoCore\Analytics\Dimension::Source && $row->onApprovedList === false)
                            <x-filament::badge color="warning" style="display: inline-flex;">{{ __('videocore::analytics.dimension.source.not_approved') }}</x-filament::badge>
                        @endif
                    </td>
                    <td style="{{ $cell }}">{{ \Core45\VideoCore\Analytics\Format::integer($row->views) }}</td>
                    <td style="{{ $cell }}">@include($figure, ['value' => $row->share, 'type' => 'percent', 'reason' => 'no_captured_views'])</td>
                    @if(! $compact)
                        <td style="{{ $cell }}">@include($figure, ['value' => $row->watchedSeconds, 'type' => 'duration'])</td>
                        <td style="{{ $cell }}">@include($figure, ['value' => $row->averagePercentWatched, 'type' => 'percent', 'reason' => 'no_captured_views'])</td>
                    @endif
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
