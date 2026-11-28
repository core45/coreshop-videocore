{{-- Videos report. Variables from the page: $data (report), $cell, $first, $figure. --}}
@php($report = $data['report'])
<x-filament::section :heading="__('videocore::analytics.videos.title')" :description="__('videocore::analytics.videos.order_note')">
    @if($report->rows === [])
        <p>{{ __('videocore::analytics.empty') }}</p>
    @else
        <div style="overflow-x: auto;">
            <table style="width: 100%; border-collapse: collapse;">
                <thead>
                    <tr>
                        <th style="{{ $first }}">{{ __('videocore::analytics.videos.video') }}</th>
                        <th style="{{ $cell }}">{{ __('videocore::analytics.videos.uploaded_on') }}</th>
                        @foreach(['impressions', 'views', 'unique_viewers', 'time_watched', 'average_watched', 'average_percent', 'completion_rate', 'play_rate'] as $metric)
                    <th style="{{ $cell }}">{{ __('videocore::analytics.metrics.'.$metric) }}</th>
                @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach($report->rows as $row)
                        <tr>
                            <td style="{{ $first }}">@include('videocore::filament.partials.analytics.video-title', ['videoId' => $row->videoId, 'title' => $row->title])</td>
                            <td style="{{ $cell }}">{{ $row->uploadedOn ?? '–' }}</td>
                            @include('videocore::filament.partials.analytics.metric-cells', ['m' => $row->metrics])
                        </tr>
                    @endforeach
                    <tr>
                        <th style="{{ $first }}">{{ __('videocore::analytics.total') }}</th>
                        <td style="{{ $cell }}"></td>
                        @include('videocore::filament.partials.analytics.metric-cells', ['m' => $report->total])
                    </tr>
                </tbody>
            </table>
        </div>
        @include('videocore::filament.partials.analytics.pager', ['report' => $report])
    @endif
</x-filament::section>
