{{-- State badge. Variable: $video. The label comes from videocore::common.video_states, the colour from VideoState::badgeClass(). --}}
<span class="badge {{ $video->state->badgeClass() }}">{{ __('videocore::common.video_states.'.$video->state->value) }}</span>
