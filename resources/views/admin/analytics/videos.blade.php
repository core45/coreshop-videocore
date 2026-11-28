@extends('videocore::admin.layout')
@section('videocore-title', __('videocore::analytics.videos.title'))
@section('videocore-content')
    @include('videocore::admin.analytics.partials.head', ['meta' => $report ?? null])

    @if(! $failure)
        <div class="card">
            <div class="card-body">
                <p class="text-muted small">{{ __('videocore::analytics.videos.order_note') }}</p>
                @if($report->rows === [])
                    <p class="mb-0">{{ __('videocore::analytics.empty') }}</p>
                @else
                    <div class="table-responsive">
                        <table class="table table-bordered table-striped table-sm">
                            <thead>
                                <tr>
                                    <th>{{ __('videocore::analytics.videos.video') }}</th>
                                    <th>{{ __('videocore::analytics.videos.uploaded_on') }}</th>
                                    @include('videocore::admin.analytics.partials.metric-heads')
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($report->rows as $row)
                                    <tr>
                                        <td>@include('videocore::admin.analytics.partials.video-title', ['videoId' => $row->videoId, 'title' => $row->title])</td>
                                        <td>{{ $row->uploadedOn }}</td>
                                        @include('videocore::admin.analytics.partials.metric-cells', ['m' => $row->metrics])
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot>
                                <tr>
                                    <th colspan="2">{{ __('videocore::analytics.total') }}</th>
                                    @include('videocore::admin.analytics.partials.metric-cells', ['m' => $report->total])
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
