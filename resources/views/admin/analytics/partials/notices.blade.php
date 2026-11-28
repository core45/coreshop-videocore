{{-- Range actually used and coverage caveats. Variables: $range (AnalyticsRange), $coverage (AnalyticsCoverage). --}}
<p class="text-muted mb-2">
    {{ __('videocore::analytics.notices.range', ['from' => $range->from, 'to' => $range->to]) }}
    @if($coverage->updatedAt)
        &middot; {{ __('videocore::analytics.notices.updated_at', ['time' => $coverage->updatedAt->timezone((string) config('app.timezone'))->format('d.m.Y H:i')]) }}
    @endif
</p>
@if($range->adjusted)
    <div class="alert alert-info py-2">{{ __('videocore::analytics.notices.adjusted') }}</div>
@endif
@if($coverage->startsBeforeCapture)
    <div class="alert alert-warning py-2">{{ __('videocore::analytics.notices.starts_before_capture', ['date' => $coverage->captureStartedOn ?? '']) }}</div>
@endif
@if($coverage->uniqueViewersPartial)
    <div class="alert alert-warning py-2">{{ __('videocore::analytics.notices.unique_viewers_partial', ['date' => $coverage->uniqueViewersFrom ?? '']) }}</div>
@endif
