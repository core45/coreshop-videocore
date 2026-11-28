/*
 * VideoCore upload modal. Plain JavaScript, no build step. The Blade partial inlines this file.
 *
 * The first function, videoCoreUploadAcceptMessage(), is pure and is unit-tested under node
 * (tests/Feature/VideoCore/Uploads/UploadMessageFilterTest.php). Everything below it needs a browser.
 */
(function (root) {
    'use strict';

    var MESSAGE_TYPE = 'videocore:upload';
    var MESSAGE_VERSION = 1;
    var UUID_PATTERN = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/;
    var REASON_PATTERN = /^[a-z_]{1,64}$/;

    /**
     * Decides whether a window message is one the page acts on. Returns a clean
     * {event, videoId, reason} object, or null for everything else (ignored silently).
     * ctx = {origin: the VideoCore origin returned with the ticket, source: the iframe's contentWindow}.
     */
    function videoCoreUploadAcceptMessage(event, ctx) {
        // 1. No ticket in flight (no origin or no iframe window): nothing may be accepted.
        if (!ctx || typeof ctx.origin !== 'string' || ctx.origin === '' || !ctx.source) {
            return null;
        }
        // 2. The sender's origin must be exactly the VideoCore origin of this ticket.
        if (!event || event.origin !== ctx.origin) {
            return null;
        }
        // 3. The sender must be this very iframe, not another frame or window on the VideoCore origin.
        if (event.source !== ctx.source) {
            return null;
        }
        // 4. The payload must be an object with the contract's type and version.
        var data = event.data;
        if (!data || typeof data !== 'object' || data.type !== MESSAGE_TYPE || data.version !== MESSAGE_VERSION) {
            return null;
        }
        // 5. Only the contract's events, each with the fields it needs; a video id must be a canonical uuid.
        switch (data.event) {
            case 'ready':
                return {event: 'ready', videoId: null, reason: null};
            case 'started':
            case 'complete':
            case 'aborted':
                if (typeof data.video_id !== 'string' || !UUID_PATTERN.test(data.video_id)) {
                    return null;
                }
                return {event: data.event, videoId: data.video_id, reason: null};
            case 'error':
                return {
                    event: 'error',
                    videoId: null,
                    reason: typeof data.reason === 'string' && REASON_PATTERN.test(data.reason) ? data.reason : 'unknown'
                };
            default:
                return null;
        }
    }

    /**
     * Returns the origin of the widget URL when it is https, has no credentials or backslash, lives under
     * /upload-widget/ and its origin is exactly the ticket's VideoCore origin; otherwise null.
     */
    function videoCoreUploadWidgetOrigin(widgetUrl, expectedOrigin) {
        if (typeof widgetUrl !== 'string' || typeof expectedOrigin !== 'string' || /[\\\u0000-\u0020\u007f]/.test(widgetUrl)) {
            return null;
        }
        try {
            var url = new URL(widgetUrl);
            return url.protocol === 'https:' && url.username === '' && url.password === ''
                && url.pathname.indexOf('/upload-widget/') === 0 && url.origin === expectedOrigin ? url.origin : null;
        } catch (e) {
            return null;
        }
    }

    /**
     * How long the modal waits for the widget's `ready` message before it gives up. The widget page can answer
     * 404, 429 or 503 (contract section 9) or fail to load at all; none of these ever posts a message, and an
     * iframe has no error event for an HTTP status, so a timer is the only way to notice.
     */
    var READY_TIMEOUT_MS = 20000;

    /**
     * Starts a timer that calls onTimeout once, unless cancel() is called first. Pure: the timer functions are
     * passed in (timers = {setTimeout, clearTimeout}), so it runs under node.
     */
    function videoCoreUploadWatchReady(timers, ms, onTimeout) {
        var handle = timers.setTimeout(function () {
            handle = null;
            onTimeout();
        }, ms);

        return {
            cancel: function () {
                if (handle !== null) {
                    timers.clearTimeout(handle);
                    handle = null;
                }
            }
        };
    }

    root.videoCoreUploadAcceptMessage = videoCoreUploadAcceptMessage;
    // The Filament upload page (resources/views/filament/upload.cjs) reuses these instead of copying them.
    root.videoCoreUploadWidgetOrigin = videoCoreUploadWidgetOrigin;
    root.videoCoreUploadWatchReady = videoCoreUploadWatchReady;
    root.VIDEOCORE_UPLOAD_READY_TIMEOUT_MS = READY_TIMEOUT_MS;

    if (typeof module !== 'undefined' && module.exports) {
        module.exports = {
            videoCoreUploadAcceptMessage: videoCoreUploadAcceptMessage,
            videoCoreUploadWidgetOrigin: videoCoreUploadWidgetOrigin,
            videoCoreUploadWatchReady: videoCoreUploadWatchReady,
            VIDEOCORE_UPLOAD_READY_TIMEOUT_MS: READY_TIMEOUT_MS
        };
    }

    if (typeof document === 'undefined') {
        return;
    }

    var PENDING_KEY = 'videocore.upload.pending';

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

    function init() {
        var rootEl = document.getElementById('videocore-upload');
        var $ = root.jQuery;

        if (!rootEl || !$) {
            return;
        }

        var config = JSON.parse(rootEl.getAttribute('data-config') || '{}');
        var text = config.text || {};
        var reasons = config.reasons || {};
        var $modal = $('#videocore-upload-modal');
        var els = {
            intro: rootEl.querySelector('[data-step="intro"]'),
            resume: rootEl.querySelector('[data-step="resume"]'),
            frameBox: rootEl.querySelector('[data-role="frame"]'),
            status: rootEl.querySelector('[data-role="status"]'),
            title: rootEl.querySelector('[data-role="title"]'),
            retry: rootEl.querySelector('[data-step="retry"]')
        };

        var state = {origin: null, iframe: null, uploading: false, closeConfirmed: false, requesting: false, readyWatch: null};

        function setStatus(message, kind) {
            els.status.textContent = message || '';
            els.status.className = 'alert alert-' + (kind || 'info') + (message ? '' : ' d-none');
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
            els.intro.classList.toggle('d-none', step !== 'intro');
            els.resume.classList.toggle('d-none', step !== 'resume');
            els.retry.classList.toggle('d-none', step !== 'retry');
        }

        function resetModal() {
            removeFrame();
            state.uploading = false;
            state.closeConfirmed = false;
            state.requesting = false;
            setStatus('');
            els.title.value = '';
            showStep(readPending() ? 'resume' : 'intro');
        }

        function csrfToken() {
            var meta = document.querySelector('meta[name="csrf-token"]');
            return meta ? meta.getAttribute('content') : '';
        }

        function postJson(url, body) {
            return root.fetch(url, {
                method: 'POST',
                credentials: 'same-origin',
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
            var origin = videoCoreUploadWidgetOrigin(ticket.widget_url, ticket.videocore_origin);
            if (!origin) {
                failWith(reasonText('unexpected_widget'));
                return;
            }

            removeFrame();
            var iframe = document.createElement('iframe');
            iframe.setAttribute('title', text.iframeTitle || '');
            iframe.setAttribute('referrerpolicy', 'no-referrer');
            // allow-scripts: the widget is a script app. allow-same-origin: it keeps its real origin, which its
            // fetch/XHR part uploads to object storage (CORS) and history.replaceState need; an opaque origin would
            // break them. No forms token (the widget has no <form>; only type=button controls and a file input, and
            // the file picker needs no token), nothing that lets the frame navigate the admin window or open pop-ups.
            iframe.setAttribute('sandbox', 'allow-scripts allow-same-origin');
            iframe.setAttribute('class', 'w-100 border-0');
            iframe.setAttribute('style', 'height: 420px;');
            // The widget needs no `allow` features (contract section 9), so none is granted.
            els.frameBox.appendChild(iframe);
            state.iframe = iframe;
            state.origin = origin;
            // Set last, from script only: the URL (with its one-time code) never appears in server-rendered HTML.
            iframe.src = ticket.widget_url;
            // A widget page that is refused (404, 429, 503) or never loads posts no `ready`: say so, do not wait forever.
            state.readyWatch = videoCoreUploadWatchReady(root, READY_TIMEOUT_MS, function () {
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

            var body = {title: els.title.value};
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
                var target = null;
                try {
                    // A null redirect (no Blade video page, for example under the Filament admin) stays on the page.
                    var redirect = result.json && typeof result.json.redirect === 'string' ? result.json.redirect : '';
                    var url = redirect === '' ? null : new URL(redirect, root.location.href);
                    target = url !== null && url.origin === root.location.origin ? url.href : null;
                } catch (e) {
                    target = null;
                }
                if (target) {
                    state.closeConfirmed = true;
                    root.location.assign(target);
                }
            }).catch(function () {
                failWith(text.confirmFailed);
            });
        }

        root.addEventListener('message', function (event) {
            var message = videoCoreUploadAcceptMessage(event, {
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
                    // The widget shows its own message inside the frame; the page repeats it in the shop's language.
                    state.uploading = false;
                    setStatus(text.error + ' ' + reasonText(message.reason), 'danger');
                    showStep('retry');
                    break;
            }
        });

        $modal.on('show.bs.modal', resetModal);

        $modal.on('hide.bs.modal', function (event) {
            if (state.uploading && !state.closeConfirmed) {
                if (!root.confirm(text.confirmClose)) {
                    event.preventDefault();
                    return;
                }
                state.closeConfirmed = true;
            }
        });

        $modal.on('hidden.bs.modal', function () {
            removeFrame();
            state.uploading = false;
        });

        root.addEventListener('beforeunload', function (event) {
            if (state.uploading && !state.closeConfirmed) {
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
        els.retry.querySelector('[data-action="retry"]').addEventListener('click', function () {
            showStep(readPending() ? 'resume' : 'intro');
            setStatus('');
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
}(typeof window !== 'undefined' ? window : globalThis));
