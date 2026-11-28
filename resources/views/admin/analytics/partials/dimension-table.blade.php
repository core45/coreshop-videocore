{{-- Ranked rows with share bars. Variables: $rows (list<DimensionRow>), $dimension (Dimension), $first (rank of the first row), $compact (bool, optional). --}}
<div class="table-responsive">
    <table class="table table-bordered table-striped table-sm">
        <thead>
            <tr>
                <th style="width: 3rem">#</th>
                <th>{{ __('videocore::analytics.dimension.'.$dimension->value.'.label') }}</th>
                <th class="text-right">{{ __('videocore::analytics.metrics.views') }}</th>
                <th style="min-width: 160px">{{ __('videocore::analytics.dimension.share') }}</th>
                @if(! ($compact ?? false))
                    <th class="text-right">{{ __('videocore::analytics.metrics.time_watched') }}</th>
                    <th class="text-right">{{ __('videocore::analytics.metrics.average_percent') }}</th>
                @endif
            </tr>
        </thead>
        <tbody>
            @foreach($rows as $index => $row)
                <tr>
                    <td>{{ $first + $index }}</td>
                    <td>
                        {{ $row->label }}
                        @if($dimension === \Core45\VideoCore\Analytics\Dimension::Source && $row->onApprovedList === false)
                            <span class="badge badge-warning">{{ __('videocore::analytics.dimension.source.not_approved') }}</span>
                        @endif
                    </td>
                    <td class="text-right">{{ \Core45\VideoCore\Analytics\Format::integer($row->views) }}</td>
                    <td>
                        <div class="progress" style="height: 0.9rem;" aria-hidden="true">
                            <div class="progress-bar" style="width: {{ max(0, min(100, $row->share ?? 0)) }}%"></div>
                        </div>
                        <small>@include('videocore::admin.analytics.partials.figure', ['value' => $row->share, 'type' => 'percent', 'reason' => 'no_captured_views'])</small>
                    </td>
                    @if(! ($compact ?? false))
                        <td class="text-right">@include('videocore::admin.analytics.partials.figure', ['value' => $row->watchedSeconds, 'type' => 'duration'])</td>
                        <td class="text-right">@include('videocore::admin.analytics.partials.figure', ['value' => $row->averagePercentWatched, 'type' => 'percent', 'reason' => 'no_captured_views'])</td>
                    @endif
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
