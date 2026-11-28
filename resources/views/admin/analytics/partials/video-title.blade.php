{{-- Video title linking to the library page when it exists. Variables: $videoId, $title (?string). --}}
@if(\Illuminate\Support\Facades\Route::has('admin.videocore.library.show'))
    <a href="{{ route('admin.videocore.library.show', ['video' => $videoId]) }}">{{ $title ?? $videoId }}</a>
@else
    {{ $title ?? $videoId }}
@endif
