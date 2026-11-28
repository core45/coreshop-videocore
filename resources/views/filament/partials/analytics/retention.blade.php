{{-- Retention report. Variables from the page: $data (report), $query, $cell, $first, $figure, $chartKey. --}}
@php($report = $data['report'])
<x-filament::section :heading="__('videocore::analytics.retention.title')" :description="__('videocore::analytics.retention.intro')">
    @if($report->curves === [])
        <p>{{ __('videocore::analytics.retention.empty') }}</p>
    @else
        @livewire(\Core45\VideoCore\Filament\Widgets\AnalyticsChart::class, ['report' => 'retention', 'filters' => $query->toPageQuery()], key($chartKey))
        <div style="overflow-x: auto; margin-top: 1rem;">
            <table style="width: 100%; border-collapse: collapse;">
                <thead>
                    <tr>
                        <th style="{{ $first }}">{{ __('videocore::analytics.videos.video') }}</th>
                        <th style="{{ $cell }}">{{ __('videocore::analytics.engagement.captured_views') }}</th>
                        @foreach(range(0, 90, 10) as $step)
                            <th style="{{ $cell }}">{{ $step }} %</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach($report->curves as $curve)
                        <tr>
                            <td style="{{ $first }}">@include('videocore::filament.partials.analytics.video-title', ['videoId' => $curve->videoId, 'title' => $curve->title])</td>
                            <td style="{{ $cell }}">{{ \Core45\VideoCore\Analytics\Format::integer($curve->capturedViews) }}</td>
                            @foreach(range(0, 90, 10) as $step)
                                <td style="{{ $cell }}">@include($figure, ['value' => isset($curve->points[$step]) ? (float) $curve->points[$step] : null, 'type' => 'percent'])</td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</x-filament::section>
