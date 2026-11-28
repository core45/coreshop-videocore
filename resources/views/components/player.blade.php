{{--
    <x-videocore::player context="public" :url="$product->video" title="...">existing markup</x-videocore::player>
    <x-videocore::player context="lesson" :subject="$webinarPart" title="...">existing markup</x-videocore::player>

    The caller picks the context. A URL that is not a VideoCore embed yields the slot. See docs/player.md.
    In lesson mode with a signing secret, the HTML carries only the subject type, id and locale: no video id
    and no URL. The script (inlined once per page through the layout's "scripts" stack) fetches a signed URL.
--}}
@props(['context' => 'public', 'url' => null, 'subject' => null, 'locale' => null, 'title' => null])
@php
    $videoCorePlayer = \Core45\VideoCore\Player\PlayerView::make((string) $context, is_string($url) ? $url : null, $subject, is_string($locale) && $locale !== '' ? $locale : app()->getLocale());
    $videoCorePlayerTitle = is_string($title) && $title !== '' ? $title : __('videocore::player.default_title');
    $videoCoreFrameStyle = 'position:absolute;inset:0;width:100%;height:100%;border:0;';
    $videoCoreBoxStyle = 'position:relative;width:100%;aspect-ratio:16/9;overflow:hidden;border-radius:0.5rem;background:#000;';
@endphp
@if($videoCorePlayer->mode === \Core45\VideoCore\Player\PlayerView::MODE_SLOT)
{{ $slot }}
@elseif($videoCorePlayer->mode === \Core45\VideoCore\Player\PlayerView::MODE_PLAIN)
<div class="videocore-player" style="{{ $videoCoreBoxStyle }}">
    <iframe src="{{ $videoCorePlayer->src }}" title="{{ $videoCorePlayerTitle }}" style="{{ $videoCoreFrameStyle }}"
            allow="autoplay; fullscreen; picture-in-picture" referrerpolicy="no-referrer-when-downgrade"
            @if($context === 'public') loading="lazy" @endif allowfullscreen></iframe>
</div>
@else
<div class="videocore-player" style="{{ $videoCoreBoxStyle }}" data-videocore-player
     data-videocore-type="{{ $videoCorePlayer->type }}" data-videocore-id="{{ $videoCorePlayer->id }}"
     data-videocore-locale="{{ $videoCorePlayer->locale }}" data-videocore-title="{{ $videoCorePlayerTitle }}">
    <button type="button" data-videocore-play aria-label="{{ __('videocore::player.play', ['title' => $videoCorePlayerTitle]) }}"
            style="position:absolute;inset:0;width:100%;height:100%;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:0.75rem;border:0;background:#111;color:#fff;cursor:pointer;font:inherit;">
        <svg viewBox="0 0 68 48" width="80" height="56" aria-hidden="true" focusable="false">
            <rect x="0" y="0" width="68" height="48" rx="12" fill="#1f7f7a"/>
            <path d="M27 14v20l18-10z" fill="#fff"/>
        </svg>
        <span>{{ $videoCorePlayerTitle }}</span>
    </button>
    <p data-videocore-notice role="status" aria-live="polite" hidden
       style="position:absolute;left:0;right:0;bottom:0;margin:0;padding:0.75rem 1rem;background:rgba(0,0,0,0.8);color:#fff;text-align:center;"></p>
</div>
@once
@push('scripts')
<script>window.videoCorePlayerConfig = {{ \Illuminate\Support\Js::from([
    'endpoint' => route('customer.videocore.sign', absolute: false),
    'messages' => [
        'loading' => __('videocore::player.loading'),
        'unavailable' => __('videocore::player.unavailable'),
        'reload' => __('videocore::player.reload'),
        'throttled' => __('videocore::player.throttled'),
        'access_lost' => __('videocore::player.access_lost'),
    ],
]) }};</script>
<script>{!! \Core45\VideoCore\Player\PlayerScript::source() !!}</script>
@endpush
@endonce
@endif
