{{--
    "Upload video" button, its Bootstrap 4 modal and the script. Self-contained: include it once on a page,

        @includeIf('videocore::admin.uploads.button')

    It renders nothing for users without videocore_manage, and a disabled button with a hint when
    VideoCore is not configured. The widget URL is never rendered here: the script gets it from the
    ticket endpoint and sets the iframe src. The script is inlined (no build step, nothing to publish).
--}}
@can(config('videocore.permissions.manage'))
    @php
        $videoCoreUploadConfigured = trim((string) config('videocore.url')) !== '' && trim((string) config('videocore.api_key')) !== '';
    @endphp
    @if(! $videoCoreUploadConfigured)
        <button type="button" class="btn btn-primary" disabled title="{{ __('videocore::uploads.not_configured_hint') }}">
            <i class="fa fa-upload"></i> {{ __('videocore::uploads.button_not_configured') }}
        </button>
    @else
        <button type="button" class="btn btn-primary" data-toggle="modal" data-target="#videocore-upload-modal">
            <i class="fa fa-upload"></i> {{ __('videocore::uploads.button') }}
        </button>

        <div id="videocore-upload" data-config="{{ json_encode([
            'ticketUrl' => route('admin.videocore.uploads.ticket', absolute: false),
            'completedUrl' => route('admin.videocore.uploads.completed', absolute: false),
            'reasons' => trans('videocore::uploads.reasons'),
            'text' => [
                'iframeTitle' => __('videocore::uploads.iframe_title'),
                'loading' => __('videocore::uploads.loading'),
                'ready' => __('videocore::uploads.status.ready'),
                'started' => __('videocore::uploads.status.started'),
                'confirming' => __('videocore::uploads.status.confirming'),
                'done' => __('videocore::uploads.status.done'),
                'aborted' => __('videocore::uploads.status.aborted'),
                'error' => __('videocore::uploads.status.error'),
                'confirmFailed' => __('videocore::uploads.status.confirm_failed'),
                'confirmClose' => __('videocore::uploads.confirm_close'),
                'confirmLeave' => __('videocore::uploads.confirm_leave'),
            ],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) }}">
            <div class="modal fade" id="videocore-upload-modal" tabindex="-1" role="dialog" aria-labelledby="videocore-upload-modal-title" aria-hidden="true">
                <div class="modal-dialog modal-lg" role="document">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title" id="videocore-upload-modal-title">{{ __('videocore::uploads.modal_title') }}</h5>
                            <button type="button" class="close" data-dismiss="modal" aria-label="{{ __('videocore::uploads.close') }}">
                                <span aria-hidden="true">&times;</span>
                            </button>
                        </div>
                        <div class="modal-body">
                            <div data-role="status" class="alert alert-info d-none" role="status" aria-live="polite"></div>

                            <div data-step="intro">
                                <div class="form-group">
                                    <label for="videocore-upload-title">{{ __('videocore::uploads.title_label') }}</label>
                                    <input type="text" id="videocore-upload-title" class="form-control" maxlength="255" data-role="title" autocomplete="off">
                                    <small class="form-text text-muted">{{ __('videocore::uploads.title_help') }}</small>
                                </div>
                                <button type="button" class="btn btn-primary" data-action="start">{{ __('videocore::uploads.start') }}</button>
                            </div>

                            <div data-step="resume" class="d-none">
                                <p class="mb-1"><strong>{{ __('videocore::uploads.resume_heading') }}</strong></p>
                                <p class="text-muted">{{ __('videocore::uploads.resume_help') }}</p>
                                <button type="button" class="btn btn-primary" data-action="resume">{{ __('videocore::uploads.resume') }}</button>
                                <button type="button" class="btn btn-outline-secondary" data-action="start-new">{{ __('videocore::uploads.start_new') }}</button>
                            </div>

                            <div data-step="retry" class="d-none">
                                <button type="button" class="btn btn-outline-primary" data-action="retry">{{ __('videocore::uploads.try_again') }}</button>
                            </div>

                            <div data-role="frame" class="mt-3"></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <script>{!! \Core45\VideoCore\Uploads\UploadScript::source() !!}</script>
    @endif
@endcan
