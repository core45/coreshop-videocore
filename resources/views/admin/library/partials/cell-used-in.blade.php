{{-- "Used in" cell. Variable: $items (UsedInReference, one per content item). The count, then the first item. --}}
@if(count($items) === 0)
    <span class="text-muted">{{ __('videocore::library.used_in.none') }}</span>
@else
    @php($first = $items[0])
    <strong>{{ number_format(count($items), 0, ',', ' ') }}</strong>:
    @if($first->editUrl)<a href="{{ $first->editUrl }}">{{ $first->title }}</a>@else{{ $first->title }}@endif
    <small class="text-muted">({{ __('videocore::library.used_in.types.'.$first->type->value) }})</small>
    @if(count($items) > 1)
        <small class="text-muted">{{ __('videocore::library.used_in.more', ['count' => number_format(count($items) - 1, 0, ',', ' ')]) }}</small>
    @endif
@endif
