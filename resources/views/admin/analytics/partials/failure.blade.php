{{-- A failed analytics call. Variable: $failure (AnalyticsFailure). Never shows a stack trace or the key. --}}
@php($failureClass = in_array($failure->kind, ['invalid_filter'], true) ? 'alert-warning' : ($failure->kind === 'unreachable' || $failure->kind === 'rate_limited' ? 'alert-info' : 'alert-danger'))
<div class="alert {{ $failureClass }}" role="alert">
    <p class="mb-0">{{ __('videocore::analytics.failure.'.$failure->kind) }}
        @if($failure->kind === 'rate_limited' && $failure->retryAfterSeconds !== null)
            {{ __('videocore::analytics.failure.retry_after', ['seconds' => $failure->retryAfterSeconds]) }}
        @endif
    </p>
    @foreach($failure->otherErrors() as $message)
        <small class="d-block">{{ $message }}</small>
    @endforeach
    @if($failure->requestId)
        <small class="d-block mt-1">{{ __('videocore::analytics.failure.request_id', ['id' => $failure->requestId]) }}</small>
    @endif
</div>
