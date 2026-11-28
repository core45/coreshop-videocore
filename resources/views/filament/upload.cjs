/*
 * VideoCore upload page of the Filament plugin. Plain JavaScript, no build step: the page inlines
 * upload-modal.cjs first (its pure message filter, widget URL check and ready timer, unit-tested under node),
 * then this file.
 *
 * The widget URL carries a one-time redemption code. It is fetched from the ticket endpoint by this script
 * and set as the iframe src from here only: it never passes through Livewire, the server-rendered HTML or a log.
 * The container is wire:ignore, so a Livewire update never touches the iframe.
 *
 * videoCoreFilamentUploadTarget() is pure and runs under node (tests/js/filament-upload.test.cjs).
 */
(function (root) {
    'use strict';

    var UUID_PATTERN = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/;
    var PENDING_KEY = 'videocore.upload.pending';

    /**
     * The video page to open after an upload: the page's URL template with the placeholder id replaced by the
     * uploaded video's id. Null unless the id is a canonical UUID and the result is on the current origin.
     */
    function videoCoreFilamentUploadTarget(template, placeholder, videoId, currentHref) {
        if (typeof template !== 'string' || typeof placeholder !== 'string' || placeholder === ''
            || typeof videoId !== 'string' || !UUID_PATTERN.test(videoId) || template.indexOf(placeholder) === -1) {
            return null;
        }
        try {
            var current = new URL(currentHref);
            var target = new URL(template.split(placeholder).join(videoId), current.href);
            return target.origin === current.origin ? target.href : null;
        } catch (e) {
            return null;
        }
    }

    if (typeof module !== 'undefined' && module.exports) {
        module.exports = {videoCoreFilamentUploadTarget: videoCoreFilamentUploadTarget};
    }

    if (typeof document === 'undefined') {
        return;
    }

    function readPending() {
        try {
            var parsed = JSON.parse(root.sessionStorage.getItem(PENDING_KEY) || 'null');
            return parsed && typeof parsed.video_id === 'string' && UUID_PATTERN.test(parsed.video_id) ? parsed.video_id : null;
        } catch (e) {
            return null;
        }
    }

    function writePending(videoId) {
        try {
            if (videoId) {
                // Only the video id: never the ticket URL or code.
                root.sessionStorage.setItem(PENDING_KEY, JSON.stringify({video_id: videoId}));
            } else {
                root.sessionStorage.removeItem(PENDING_KEY);
            }
        } catch (e) {
            /* storage unavailable: resume is simply not offered */
        }
    }

    function init(rootEl) {
        if (!rootEl || rootEl.getAttribute('data-videocore-ready') === '1'
            || typeof root.videoCoreUploadAcceptMessage !== 'function' || typeof root.videoCoreUploadWidgetOrigin !== 'function') {
            return;
        }
        rootEl.setAttribute('data-videocore-ready', '1');

        var config = JSON.parse(rootEl.getAttribute('data-config') || '{}');
        var text = config.text || {};
        var reasons = config.reasons || {};
        var els = {
            intro: rootEl.querySelector('[data-step="intro"]'),
            resume: rootEl.querySelector('[data-step="resume"]'),
            retry: rootEl.querySelector('[data-step="retry"]'),
            frameBox: rootEl.querySelector('[data-role="frame"]'),
            status: rootEl.querySelector('[data-role="status"]'),
            title: rootEl.querySelector('[data-role="title"]')
        };
        var state = {origin: null, iframe: null, uploading: false, leaving: false, requesting: false, readyWatch: null};

        var STATUS_COLORS = {info: 'var(--primary-600)', success: 'var(--success-600)', warning: 'var(--warning-600)', danger: 'var(--danger-600)'};

        function setStatus(message, kind) {
            els.status.textContent = message || '';
            els.status.setAttribute('data-kind', kind || 'info');
            els.status.style.color = STATUS_COLORS[kind || 'info'] || '';
            els.status.hidden = !message;
        }

        function reasonText(reason) {
            return reasons[reason] || reasons.unknown || '';
        }

        function cancelReadyWatch() {
            if (state.readyWatch) {
                state.readyWatch.cancel();
                state.readyWatch = null;
            }
        }

        function removeFrame() {
            cancelReadyWatch();
            state.origin = null;
            if (state.iframe && state.iframe.parentNode) {
                state.iframe.parentNode.removeChild(state.iframe);
            }
            state.iframe = null;
            els.frameBox.innerHTML = '';
        }

        function showStep(step) {
            els.intro.hidden = step !== 'intro';
            els.resume.hidden = step !== 'resume';
            els.retry.hidden = step !== 'retry';
        }

        function csrfToken() {
            var meta = document.querySelector('meta[name="csrf-token"]');
            return meta ? meta.getAttribute('content') : '';
        }

        function postJson(url, body) {
            return root.fetch(url, {
                method: 'POST',
                credentials: 'same-origin',
                cache: 'no-store',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken(),
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify(body)
            }).then(function (response) {
                return response.json().catch(function () {
                    return {};
                }).then(function (json) {
                    return {ok: response.ok, status: response.status, json: json};
                });
            });
        }

        function failWith(message) {
            removeFrame();
            state.uploading = false;
            state.requesting = false;
            setStatus(message, 'danger');
            showStep('retry');
        }

        function mountFrame(ticket) {
            var origin = root.videoCoreUploadWidgetOrigin(ticket.widget_url, ticket.videocore_origin);
            if (!origin) {
                failWith(reasonText('unexpected_widget'));
                return;
            }

            removeFrame();
            var iframe = document.createElement('iframe');
            iframe.setAttribute('title', text.iframeTitle || '');
            iframe.setAttribute('referrerpolicy', 'no-referrer');
            // Same sandbox as the Blade modal (upload-modal.cjs explains each token).
            iframe.setAttribute('sandbox', 'allow-scripts allow-same-origin');
            iframe.setAttribute('style', 'width: 100%; height: 420px; border: 0;');
            els.frameBox.appendChild(iframe);
            state.iframe = iframe;
            state.origin = origin;
            // Set last, from script only: the URL (with its one-time code) never appears in server-rendered HTML.
            iframe.src = ticket.widget_url;
            state.readyWatch = root.videoCoreUploadWatchReady(root, root.VIDEOCORE_UPLOAD_READY_TIMEOUT_MS || 20000, function () {
                state.readyWatch = null;
                failWith(reasonText('widget_not_ready'));
            });
        }

        function requestTicket(resumeVideoId) {
            if (state.requesting) {
                return;
            }
            state.requesting = true;
            showStep('none');
            setStatus(text.loading, 'info');

            var body = {title: els.title ? els.title.value : ''};
            if (resumeVideoId) {
                body.resume_video_id = resumeVideoId;
            }

            postJson(config.ticketUrl, body).then(function (result) {
                state.requesting = false;
                if (!result.ok) {
                    if (result.json && result.json.reason === 'upload_not_resumable') {
                        writePending(null);
                    }
                    failWith((result.json && result.json.message) || reasonText('unknown'));
                    return;
                }
                setStatus('');
                mountFrame(result.json);
            }).catch(function () {
                state.requesting = false;
                failWith(reasonText('unreachable'));
            });
        }

        function onComplete(videoId) {
            state.uploading = false;
            setStatus(text.confirming, 'info');
            postJson(config.completedUrl, {video_id: videoId}).then(function (result) {
                if (!result.ok) {
                    failWith((result.json && result.json.message) || text.confirmFailed);
                    return;
                }
                writePending(null);
                setStatus(text.done, 'success');
                var confirmedId = result.json && typeof result.json.video_id === 'string' ? result.json.video_id : videoId;
                var target = videoCoreFilamentUploadTarget(config.videoUrlTemplate, config.videoUrlPlaceholder, confirmedId, root.location.href);
                if (target) {
                    state.leaving = true;
                    root.location.assign(target);
                }
            }).catch(function () {
                failWith(text.confirmFailed);
            });
        }

        root.addEventListener('message', function (event) {
            var message = root.videoCoreUploadAcceptMessage(event, {
                origin: state.origin,
                source: state.iframe ? state.iframe.contentWindow : null
            });

            if (!message) {
                return;
            }

            cancelReadyWatch();

            switch (message.event) {
                case 'ready':
                    setStatus(text.ready, 'info');
                    break;
                case 'started':
                    state.uploading = true;
                    writePending(message.videoId);
                    setStatus(text.started, 'info');
                    break;
                case 'complete':
                    onComplete(message.videoId);
                    break;
                case 'aborted':
                    state.uploading = false;
                    writePending(null);
                    removeFrame();
                    setStatus(text.aborted, 'warning');
                    showStep('retry');
                    break;
                case 'error':
                    state.uploading = false;
                    setStatus(text.error + ' ' + reasonText(message.reason), 'danger');
                    showStep('retry');
                    break;
            }
        });

        root.addEventListener('beforeunload', function (event) {
            if (state.uploading && !state.leaving && rootEl.isConnected) {
                event.preventDefault();
                event.returnValue = text.confirmLeave;
                return text.confirmLeave;
            }
            return undefined;
        });

        rootEl.querySelector('[data-action="start"]').addEventListener('click', function () {
            writePending(null);
            requestTicket(null);
        });
        rootEl.querySelector('[data-action="resume"]').addEventListener('click', function () {
            requestTicket(readPending());
        });
        rootEl.querySelector('[data-action="start-new"]').addEventListener('click', function () {
            writePending(null);
            showStep('intro');
        });
        rootEl.querySelector('[data-action="retry"]').addEventListener('click', function () {
            showStep(readPending() ? 'resume' : 'intro');
            setStatus('');
        });

        setStatus('');
        showStep(readPending() ? 'resume' : 'intro');
    }

    var containers = document.querySelectorAll('[data-videocore-filament-upload]');
    for (var i = 0; i < containers.length; i++) {
        init(containers[i]);
    }
}(typeof window !== 'undefined' ? window : globalThis));
