{{-- Title cell. Variables: $video, $items (UsedInReference, one per content item), $detailUrl. --}}
@php($label = $video->title !== null && trim($video->title) !== '' ? $video->title : __('videocore::library.untitled'))
@if($detailUrl)<a href="{{ $detailUrl }}">{{ $label }}</a>@else{{ $label }}@endif
@if($video->isTombstone() && count($items) > 0)
    <span class="badge badge-danger ml-1">{{ __('videocore::library.deleted_still_used') }}</span>
@endif
