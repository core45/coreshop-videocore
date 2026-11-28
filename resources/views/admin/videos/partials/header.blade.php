{{-- Status header of the video page. Variables: $video (VideoSnapshot), $posterUrl (admin-only poster route or null; never a signed URL). Also rendered by the polling route. --}}
@php
    $badgeClass = $video->state->badgeClass();
    $stateLabel = $video->state === \Core45\VideoCore\Enums\VideoState::Unknown
        ? __('videocore::common.video_states.unknown').' ('.$video->stateCode.')'
        : __('videocore::common.video_states.'.$video->state->value);
    $seconds = $video->durationSeconds === null ? null : (int) round($video->durationSeconds);
    $unknown = __('videocore::videos.header.unknown_value');
    $shown = static fn (?\Carbon\CarbonImmutable $time): string => $time === null ? '-' : $time->timezone((string) config('app.timezone'))->format('d.m.Y H:i');
@endphp
<div class="row">
    <div class="col-md-3 mb-2">
        @if($posterUrl)
            <img src="{{ $posterUrl }}" alt="" class="img-fluid rounded border">
        @else
            <div class="border rounded text-muted text-center p-4">{{ __('videocore::videos.header.no_poster') }}</div>
        @endif
    </div>
    <div class="col-md-9">
        <table class="table table-sm table-borderless mb-0">
            <tr>
                <th style="width: 30%">{{ __('videocore::videos.header.state') }}</th>
                <td data-videocore-state="{{ $video->stateCode }}"><span class="badge {{ $badgeClass }}">{{ $stateLabel }}</span></td>
            </tr>
            @if($video->state === \Core45\VideoCore\Enums\VideoState::Failed && $video->failureReason)
                <tr>
                    <th>{{ __('videocore::videos.header.failure_reason') }}</th>
                    <td class="text-danger">{{ $video->failureReason }}</td>
                </tr>
            @endif
            <tr>
                <th>{{ __('videocore::videos.header.duration') }}</th>
                <td>{{ $seconds === null ? $unknown : sprintf('%d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds % 3600, 60), $seconds % 60) }}</td>
            </tr>
            <tr>
                <th>{{ __('videocore::videos.header.size') }}</th>
                <td>{{ $video->sourceBytes === null ? $unknown : \Core45\VideoCore\Support\ByteFormatter::format($video->sourceBytes) }}</td>
            </tr>
            <tr>
                <th>{{ __('videocore::videos.header.dimensions') }}</th>
                <td>{{ $video->width === null || $video->height === null ? $unknown : number_format($video->width, 0, ',', ' ').' × '.number_format($video->height, 0, ',', ' ') }}</td>
            </tr>
            {{-- The mirror does not store the creation date, so the saved copy shown while the API is unavailable has none. --}}
            @if($video->createdAt !== null)
            <tr>
                <th>{{ __('videocore::videos.header.created') }}</th>
                <td>{{ $shown($video->createdAt) }}</td>
            </tr>
            @endif
            <tr>
                <th>{{ __('videocore::videos.header.updated') }}</th>
                <td>{{ $shown($video->updatedAt) }}</td>
            </tr>
        </table>
        @if($video->isTransitional())
            <p class="text-muted small mt-2 mb-0">{{ __('videocore::videos.header.refreshing') }}</p>
        @endif
    </div>
</div>
