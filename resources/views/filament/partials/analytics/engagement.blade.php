{{-- Engagement report. Variables from the page: $data (report), $cell, $first, $figure. --}}
@php($report = $data['report'])
<x-filament::section :heading="__('videocore::analytics.engagement.title')" :description="__('videocore::analytics.engagement.intro').' '.__('videocore::analytics.engagement.order_note')">
    @if($report->rows === [])
        <p>{{ __('videocore::analytics.empty') }}</p>
    @else
        <div style="overflow-x: auto;">
            <table style="width: 100%; border-collapse: collapse;">
                <thead>
                    <tr>
                        <th style="{{ $first }}">{{ __('videocore::analytics.videos.video') }}</th>
                        <th style="{{ $cell }}">{{ __('videocore::analytics.engagement.captured_views') }}</th>
                        <th style="{{ $cell }}">{{ __('videocore::analytics.metrics.average_percent') }}</th>
                        <th style="{{ $cell }}">{{ __('videocore::analytics.metrics.completion_rate') }}</th>
                        @foreach([25, 50, 75, 100] as $percent)
                            <th style="{{ $cell }}">{{ __('videocore::analytics.engagement.reached', ['percent' => $percent]) }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach([...array_map(static fn ($row) => [$row->videoId, $row->title, $row->figures], $report->rows), [null, null, $report->total]] as [$videoId, $title, $f])
                        <tr>
                            <td style="{{ $first }}">
                                @if($videoId === null)
                                    <strong>{{ __('videocore::analytics.total') }}</strong>
                                @else
                                    @include('videocore::filament.partials.analytics.video-title', ['videoId' => $videoId, 'title' => $title])
                                @endif
                            </td>
                            <td style="{{ $cell }}">@include($figure, ['value' => $f->capturedViews, 'type' => 'int'])</td>
                            <td style="{{ $cell }}">@include($figure, ['value' => $f->averagePercentWatched, 'type' => 'percent', 'reason' => 'no_captured_views'])</td>
                            <td style="{{ $cell }}">@include($figure, ['value' => $f->completionRate, 'type' => 'percent', 'reason' => 'no_captured_views'])</td>
                            @foreach(['reached25', 'reached50', 'reached75', 'reached100'] as $field)
                                <td style="{{ $cell }}">@include($figure, ['value' => $f->{$field}, 'type' => 'int'])</td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @include('videocore::filament.partials.analytics.pager', ['report' => $report])
    @endif
</x-filament::section>
