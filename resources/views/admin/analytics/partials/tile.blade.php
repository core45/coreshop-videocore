{{--
    One headline tile. Variables: $label, $value (null = not available), $type (int|duration), $reason,
    $change (?string, signed percent against the previous period; shown only when the caller passes it).
--}}
<div class="col-md-4 mb-3">
    <div class="card h-100">
        <div class="card-body">
            <div class="text-muted small">{{ $label }}</div>
            <div class="h3 mb-1">@include('videocore::admin.analytics.partials.figure', ['value' => $value, 'type' => $type, 'reason' => $reason ?? 'not_available'])</div>
            @if(! empty($change))
                <small class="{{ str_starts_with($change, '-') ? 'text-danger' : 'text-success' }}">{{ __('videocore::analytics.tiles.change', ['change' => $change]) }}</small>
            @endif
        </div>
    </div>
</div>
