{{--
    Shared filter bar (a GET form, so every filter lives in the query string).
    Variables: $query, $failure (?AnalyticsFailure), $routeName, $bar (video: single|multi|none, by: offered values), $videos, $maxVideos (retention).
--}}
@php
    $rangeErrors = $failure?->errorsFor('range') ?? [];
    $selectedMany = $query->videoIds;
@endphp
<form method="GET" action="{{ route($routeName) }}" class="card mb-3" id="videocore-analytics-filters">
    <div class="card-body">
        <div class="form-row">
            <div class="form-group col-md-3">
                <label for="vc-range">{{ __('videocore::analytics.filters.range') }}</label>
                <select name="range" id="vc-range" class="form-control {{ $rangeErrors ? 'is-invalid' : '' }}">
                    @foreach(\Core45\VideoCore\Analytics\AnalyticsQuery::PRESETS as $preset)
                        <option value="{{ $preset }}" @selected($query->range === $preset)>{{ __('videocore::analytics.filters.presets.'.$preset) }}</option>
                    @endforeach
                </select>
                @foreach($rangeErrors as $message)<div class="invalid-feedback d-block">{{ $message }}</div>@endforeach
            </div>
            <div class="form-group col-md-2">
                <label for="vc-from">{{ __('videocore::analytics.filters.from') }}</label>
                <input type="date" name="from" id="vc-from" class="form-control {{ $failure?->errorsFor('from') ? 'is-invalid' : '' }}" value="{{ $query->range === 'custom' ? $query->from : '' }}">
                @foreach($failure?->errorsFor('from') ?? [] as $message)<div class="invalid-feedback d-block">{{ $message }}</div>@endforeach
            </div>
            <div class="form-group col-md-2">
                <label for="vc-to">{{ __('videocore::analytics.filters.to') }}</label>
                <input type="date" name="to" id="vc-to" class="form-control {{ $failure?->errorsFor('to') ? 'is-invalid' : '' }}" value="{{ $query->range === 'custom' ? $query->to : '' }}">
                @foreach($failure?->errorsFor('to') ?? [] as $message)<div class="invalid-feedback d-block">{{ $message }}</div>@endforeach
            </div>
            @if($bar['by'] !== [])
                <div class="form-group col-md-2">
                    <label for="vc-by">{{ __('videocore::analytics.filters.by') }}</label>
                    <select name="by" id="vc-by" class="form-control {{ $failure?->errorsFor('by') ? 'is-invalid' : '' }}">
                        <option value="">{{ __('videocore::analytics.filters.by_default') }}</option>
                        @foreach($bar['by'] as $by)
                            <option value="{{ $by }}" @selected($query->by === $by)>{{ __('videocore::analytics.filters.by_values.'.$by) }}</option>
                        @endforeach
                    </select>
                    @foreach($failure?->errorsFor('by') ?? [] as $message)<div class="invalid-feedback d-block">{{ $message }}</div>@endforeach
                </div>
            @endif
        </div>

        @if($bar['video'] === 'single')
            <div class="form-group">
                <label for="vc-video">{{ __('videocore::analytics.filters.video') }}</label>
                <select name="video_id" id="vc-video" class="form-control {{ $failure?->errorsFor('video_id') ? 'is-invalid' : '' }}">
                    <option value="">{{ __('videocore::analytics.filters.all_videos') }}</option>
                    @foreach($videos as $video)
                        <option value="{{ $video['id'] }}" @selected($query->videoId === $video['id'])>{{ $video['title'] }}</option>
                    @endforeach
                    @if($query->videoId !== null && ! collect($videos)->contains('id', $query->videoId))
                        <option value="{{ $query->videoId }}" selected>{{ $query->videoId }}</option>
                    @endif
                </select>
                @foreach($failure?->errorsFor('video_id') ?? [] as $message)<div class="invalid-feedback d-block">{{ $message }}</div>@endforeach
            </div>
        @elseif($bar['video'] === 'multi')
            <div class="form-group">
                <label for="vc-videos">{{ __('videocore::analytics.filters.videos_multi', ['max' => $maxVideos]) }}</label>
                <select name="video_ids[]" id="vc-videos" class="form-control {{ $failure?->errorsFor('video_id') ? 'is-invalid' : '' }}" multiple size="6">
                    @foreach($videos as $video)
                        <option value="{{ $video['id'] }}" @selected(in_array($video['id'], $selectedMany, true))>{{ $video['title'] }}</option>
                    @endforeach
                </select>
                <small class="form-text text-muted">{{ __('videocore::analytics.filters.videos_multi_hint', ['max' => $maxVideos]) }}</small>
                @foreach($failure?->errorsFor('video_id') ?? [] as $message)<div class="invalid-feedback d-block">{{ $message }}</div>@endforeach
            </div>
        @else
            <p class="text-muted small mb-2">{{ __('videocore::analytics.filters.video_unavailable') }}</p>
        @endif

        @if($query->perPage !== null)
            <input type="hidden" name="per_page" value="{{ $query->perPage }}">
        @endif
        @foreach(['page', 'per_page'] as $pagingField)
            @foreach($failure?->errorsFor($pagingField) ?? [] as $message)<div class="text-danger small">{{ $message }}</div>@endforeach
        @endforeach

        <button type="submit" class="btn btn-primary">{{ __('videocore::analytics.filters.apply') }}</button>
        <button type="submit" name="refresh" value="1" class="btn btn-outline-secondary">{{ __('videocore::analytics.filters.refresh') }}</button>
    </div>
</form>
<script>
    (function () {
        var form = document.getElementById('videocore-analytics-filters');
        if (!form) { return; }
        ['vc-from', 'vc-to'].forEach(function (id) {
            var input = document.getElementById(id);
            if (input) { input.addEventListener('change', function () { form.elements['range'].value = 'custom'; }); }
        });
    })();
</script>
