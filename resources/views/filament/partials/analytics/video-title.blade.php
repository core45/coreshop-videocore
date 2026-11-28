{{-- A video title, linked to its page in the panel when the video is in the account's mirror. Variables: $videoId, $title. --}}
@php($videoUrl = $this->videoUrl($videoId))
@if($videoUrl)
    <x-filament::link :href="$videoUrl">{{ $title ?? $videoId }}</x-filament::link>
@else
    {{ $title ?? $videoId }}
@endif
