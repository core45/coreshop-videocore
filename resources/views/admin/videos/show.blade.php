@extends('videocore::admin.layout')
@section('videocore-title', $video->displayTitle())
@section('videocore-actions')
    <a class="btn btn-default" href="{{ $indexUrl }}">{{ __('videocore::videos.back') }}</a>
@endsection
@section('videocore-content')

@if($notice)
    <div class="alert alert-warning" role="alert">
        {{ __('videocore::videos.offline_notice', ['reason' => $notice]) }}
        <div class="small">{{ __('videocore::videos.offline_readonly') }}</div>
    </div>
@endif

@if($video->isDeleted())
    <div class="alert alert-secondary" role="alert">{{ __('videocore::videos.deleted_notice') }}</div>
@endif

<div class="card" id="status">
    <div class="card-body" id="videocore-video-header">
        @include('videocore::admin.videos.partials.header', ['video' => $video, 'posterUrl' => $posterUrl])
    </div>
</div>

@if($video->isEditable())
    @unless($canManage)
        <div class="alert alert-info" role="alert">{{ __('videocore::videos.no_access_to_change') }}</div>
    @endunless

    @include('videocore::admin.videos.partials.forms')

    <div class="card" id="embed">
        <div class="card-header">{{ __('videocore::videos.embed.heading') }}</div>
        <div class="card-body">
            @if($embedCode)
                @if($video->requireSignedEmbed)
                    <div class="alert alert-info">{{ __('videocore::videos.embed.signed_note') }}</div>
                @endif
                <div class="form-group">
                    <label for="vc-embed-url">{{ __('videocore::videos.embed.url') }}</label>
                    <div class="input-group">
                        <input type="text" id="vc-embed-url" class="form-control" readonly value="{{ $embedCode->url }}">
                        <div class="input-group-append">
                            <button type="button" class="btn btn-outline-secondary videocore-copy" data-target="#vc-embed-url" data-done="{{ __('videocore::videos.embed.copied') }}">{{ __('videocore::videos.embed.copy') }}</button>
                        </div>
                    </div>
                </div>
                <div class="form-group mb-0">
                    <label for="vc-embed-html">{{ __('videocore::videos.embed.code') }}</label>
                    <textarea id="vc-embed-html" class="form-control" rows="6" readonly>{{ $embedCode->html }}</textarea>
                    <button type="button" class="btn btn-outline-secondary mt-2 videocore-copy" data-target="#vc-embed-html" data-done="{{ __('videocore::videos.embed.copied') }}">{{ __('videocore::videos.embed.copy') }}</button>
                </div>
            @else
                <p class="text-muted mb-0">{{ __('videocore::videos.embed.unavailable') }}</p>
            @endif
        </div>
    </div>
@elseif($video->rules !== [])
    <div class="card" id="rules">
        <div class="card-header">{{ __('videocore::videos.rules.heading') }}</div>
        <div class="card-body">
            <table class="table table-bordered table-striped mb-0">
                <tbody>
                    @foreach($video->rules as $rule)
                        <tr>
                            <td>{{ $rule->origin }}</td>
                            <td>{{ __('videocore::videos.rules.mode.'.$rule->pathMode->value) }}</td>
                            <td>{{ $rule->pathRule ?? '-' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endif

@includeIf('videocore::admin.library.used-in', ['videoId' => $video->id])
@includeIf('videocore::admin.analytics.video-summary', ['videoId' => $video->id])

@if($video->isEditable() && $canManage)
    <div class="card border-danger" id="danger">
        <div class="card-header text-danger">{{ __('videocore::videos.danger.heading') }}</div>
        <div class="card-body">
            @if($video->isFailed())
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <span>{{ __('videocore::videos.danger.reprocess_help') }}</span>
                    <form method="POST" action="{{ route('admin.videocore.videos.reprocess', ['video' => $video->id]) }}">
                        @csrf
                        <button type="submit" class="btn btn-outline-primary">{{ __('videocore::videos.danger.reprocess') }}</button>
                    </form>
                </div>
            @endif
            @if($video->state !== \Core45\VideoCore\Enums\VideoState::Archived)
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <span>{{ __('videocore::videos.danger.archive_help') }}</span>
                    <button type="button" class="btn btn-outline-danger" data-toggle="modal" data-target="#videocore-archive-modal">{{ __('videocore::videos.danger.archive') }}</button>
                </div>
            @endif
            <div class="d-flex justify-content-between align-items-center">
                <span>{{ __('videocore::videos.danger.delete_help') }}</span>
                <button type="button" class="btn btn-danger" data-toggle="modal" data-target="#videocore-delete-modal">{{ __('videocore::videos.danger.delete') }}</button>
            </div>
        </div>
    </div>

    <div class="modal fade" id="videocore-archive-modal" tabindex="-1" role="dialog" aria-hidden="true">
        <div class="modal-dialog" role="document">
            <form class="modal-content" method="POST" action="{{ route('admin.videocore.videos.archive', ['video' => $video->id]) }}">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title">{{ __('videocore::videos.danger.archive_confirm_title') }}</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="{{ __('videocore::videos.danger.cancel') }}"><span aria-hidden="true">&times;</span></button>
                </div>
                <div class="modal-body">{{ __('videocore::videos.danger.archive_confirm') }}</div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-default" data-dismiss="modal">{{ __('videocore::videos.danger.cancel') }}</button>
                    <button type="submit" class="btn btn-danger">{{ __('videocore::videos.danger.archive') }}</button>
                </div>
            </form>
        </div>
    </div>

    <div class="modal fade" id="videocore-delete-modal" tabindex="-1" role="dialog" aria-hidden="true">
        <div class="modal-dialog" role="document">
            <form class="modal-content" method="POST" action="{{ route('admin.videocore.videos.destroy', ['video' => $video->id]) }}">
                @csrf
                @method('DELETE')
                <div class="modal-header">
                    <h5 class="modal-title">{{ __('videocore::videos.danger.delete_confirm_title') }}</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="{{ __('videocore::videos.danger.cancel') }}"><span aria-hidden="true">&times;</span></button>
                </div>
                <div class="modal-body">
                    <p>{{ __('videocore::videos.danger.delete_confirm') }}</p>
                    @if(! empty($references))
                        <p class="mb-0">{{ __('videocore::videos.danger.delete_used_in', ['content' => collect($references)->map(fn ($reference) => $reference->label)->take(10)->implode(', ')]) }}</p>
                    @endif
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-default" data-dismiss="modal">{{ __('videocore::videos.danger.cancel') }}</button>
                    <button type="submit" class="btn btn-danger">{{ __('videocore::videos.danger.delete') }}</button>
                </div>
            </form>
        </div>
    </div>
@endif

@endsection

@section('scripts')
    @parent
    <script>
        (function () {
            document.querySelectorAll('.videocore-copy').forEach(function (button) {
                button.addEventListener('click', function () {
                    var field = document.querySelector(button.getAttribute('data-target'));
                    if (!field) { return; }
                    field.focus();
                    field.select();
                    var done = function () {
                        var label = button.textContent;
                        button.textContent = button.getAttribute('data-done');
                        setTimeout(function () { button.textContent = label; }, 1500);
                    };
                    if (navigator.clipboard && navigator.clipboard.writeText) {
                        navigator.clipboard.writeText(field.value).then(done, function () { document.execCommand('copy'); done(); });
                    } else {
                        document.execCommand('copy');
                        done();
                    }
                });
            });
        })();
    </script>
    @if($poll)
        <script>
            (function () {
                var config = @json($poll);
                var header = document.getElementById('videocore-video-header');
                var startedAt = Date.now();

                function tick() {
                    if (Date.now() - startedAt > config.limit) { return; }
                    fetch(config.url, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
                        .then(function (response) { return response.ok ? response.json() : null; })
                        .then(function (data) {
                            if (data && data.html) {
                                header.innerHTML = data.html;
                                if (data.terminal) { window.location.reload(); return; }
                            }
                            setTimeout(tick, config.interval);
                        })
                        .catch(function () { setTimeout(tick, config.interval); });
                }

                setTimeout(tick, config.interval);
            })();
        </script>
    @endif
@endsection
