@extends('videocore::admin.layout')
@section('videocore-title', __('videocore::analytics.dimension.'.$dimension->value.'.title'))
@section('videocore-content')
    @include('videocore::admin.analytics.partials.head', ['meta' => $report ?? null])

    @if(! $failure)
        <div class="card">
            <div class="card-body">
                <p class="text-muted small">{{ __('videocore::analytics.dimension.'.$dimension->value.'.intro') }}</p>
                @if($report->rows === [])
                    <p class="mb-0">{{ __('videocore::analytics.empty') }}</p>
                @else
                    @include('videocore::admin.analytics.partials.dimension-table', ['rows' => $report->rows, 'first' => ($report->page - 1) * $report->perPage + 1])
                @endif
                @include('videocore::admin.analytics.partials.pager')
            </div>
        </div>
    @endif
@endsection
