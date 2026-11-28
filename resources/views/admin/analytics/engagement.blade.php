@extends('videocore::admin.layout')
@section('videocore-title', __('videocore::analytics.engagement.title'))
@section('videocore-content')
    @include('videocore::admin.analytics.partials.head', ['meta' => $report ?? null])

    @if(! $failure)
        @php
            $milestones = ['reached25' => '25', 'reached50' => '50', 'reached75' => '75', 'reached100' => '100'];
        @endphp
        <div class="card">
            <div class="card-body">
                <p class="text-muted small">{{ __('videocore::analytics.engagement.intro') }}</p>
                <p class="text-muted small">{{ __('videocore::analytics.engagement.order_note') }}</p>
                @if($report->rows === [])
                    <p class="mb-0">{{ __('videocore::analytics.empty') }}</p>
                @else
                    <div class="table-responsive">
                        <table class="table table-bordered table-striped table-sm">
                            <thead>
                                <tr>
                                    <th>{{ __('videocore::analytics.videos.video') }}</th>
                                    <th class="text-right">{{ __('videocore::analytics.engagement.captured_views') }}</th>
                                    <th class="text-right">{{ __('videocore::analytics.metrics.average_percent') }}</th>
                                    <th class="text-right">{{ __('videocore::analytics.metrics.completion_rate') }}</th>
                                    @foreach($milestones as $label)
                                        <th class="text-right">{{ __('videocore::analytics.engagement.reached', ['percent' => $label]) }}</th>
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($report->rows as $row)
                                    <tr>
                                        <td>@include('videocore::admin.analytics.partials.video-title', ['videoId' => $row->videoId, 'title' => $row->title])</td>
                                        @include('videocore::admin.analytics.partials.engagement-cells', ['f' => $row->figures])
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot>
                                <tr>
                                    <th>{{ __('videocore::analytics.total') }}</th>
                                    @include('videocore::admin.analytics.partials.engagement-cells', ['f' => $report->total])
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                @endif
                @include('videocore::admin.analytics.partials.pager')
            </div>
        </div>
    @endif
@endsection
