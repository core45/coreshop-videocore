{{-- The lesson player's config and script. Included by the component, once per page. See docs/player.md. --}}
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
