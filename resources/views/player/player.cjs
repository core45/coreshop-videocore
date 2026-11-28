/*
 * VideoCore lesson player (protection level 2). Plain JavaScript, no build step. The Blade component
 * <x-videocore::player context="lesson"> inlines this file once per page.
 *
 * The functions before the browser code are pure and are unit-tested under node
 * (tests/Feature/VideoCore/Player/PlayerScriptTest.php). Everything below them needs a browser.
 *
 * The page holds no video id and no URL. A click asks the shop's sign endpoint (which runs the access
 * check) for a signed embed URL and creates the iframe with it. When the player later posts
 * "signature-needed" (contract v1 section 11), the endpoint is asked again and the new vc_exp, vc_sig and
 * vc_ip are posted back to the VideoCore origin only. A throttled answer (429) or a network error / 5xx is
 * retried (3 attempts at most, Retry-After honoured and bounded; a renewal stays inside RENEWAL_BUDGET_MS, safely
 * below the 10 s the VideoCore player waits). Only when that fails does a renewal post the declined answer and
 * show a notice.
 */
(function (root) {
    'use strict';

    var PLAYER_TYPE = 'videocore:player';
    var RENEWAL_TYPE = 'videocore:player-renewal';
    var VERSION = 1;
    var UUID_PATTERN = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/;
    var REQUEST_ID_PATTERN = /^[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}$/;
    var EXP_PATTERN = /^[1-9][0-9]{0,11}$/;
    var SIG_PATTERN = /^[0-9a-f]{64}$/;
    var EMBED_PATH_PATTERN = /^\/embed\/([0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})$/;

    /**
     * Reads a signed embed URL returned by the sign endpoint. Returns {url, origin, videoId, signature}
     * (signature = {vc_exp, vc_sig[, vc_ip]}) or null when it is not exactly one well-formed signed embed URL.
     */
    function videoCorePlayerParseSignedUrl(value) {
        if (typeof value !== 'string' || value === '') {
            return null;
        }
        var url;
        try {
            url = new URL(value);
        } catch (error) {
            return null;
        }
        if (url.protocol !== 'https:' || url.username !== '' || url.password !== '' || url.hash !== '') {
            return null;
        }
        var path = EMBED_PATH_PATTERN.exec(url.pathname);
        if (!path) {
            return null;
        }
        var exp = url.searchParams.getAll('vc_exp');
        var sig = url.searchParams.getAll('vc_sig');
        var ip = url.searchParams.getAll('vc_ip');
        if (exp.length !== 1 || sig.length !== 1 || ip.length > 1) {
            return null;
        }
        if (!EXP_PATTERN.test(exp[0]) || !SIG_PATTERN.test(sig[0]) || (ip.length === 1 && ip[0] !== '1')) {
            return null;
        }
        var signature = {vc_exp: exp[0], vc_sig: sig[0]};
        if (ip.length === 1) {
            signature.vc_ip = '1';
        }
        return {url: url.href, origin: url.origin, videoId: path[1], signature: signature};
    }

    /**
     * Decides whether a window message is this player's "signature-needed" request. Returns {requestId}
     * or null for everything else (ignored silently).
     * ctx = {origin: the VideoCore origin, source: this player's iframe contentWindow, videoId}.
     */
    function videoCorePlayerAcceptSignatureRequest(event, ctx) {
        if (!ctx || typeof ctx.origin !== 'string' || ctx.origin === '' || !ctx.source
            || typeof ctx.videoId !== 'string' || !UUID_PATTERN.test(ctx.videoId)) {
            return null;
        }
        if (!event || event.origin !== ctx.origin || event.source !== ctx.source) {
            return null;
        }
        var data = event.data;
        if (!data || typeof data !== 'object' || data.type !== PLAYER_TYPE || data.version !== VERSION
            || data.event !== 'signature-needed') {
            return null;
        }
        if (typeof data.request_id !== 'string' || !REQUEST_ID_PATTERN.test(data.request_id)) {
            return null;
        }
        if (data.video_id !== ctx.videoId) {
            return null;
        }
        return {requestId: data.request_id};
    }

    /**
     * The renewal answer with exactly the fields the player accepts, or null when the signature is malformed.
     */
    function videoCorePlayerRenewalAnswer(requestId, signature) {
        if (typeof requestId !== 'string' || !REQUEST_ID_PATTERN.test(requestId) || !signature
            || typeof signature.vc_exp !== 'string' || !EXP_PATTERN.test(signature.vc_exp)
            || typeof signature.vc_sig !== 'string' || !SIG_PATTERN.test(signature.vc_sig)
            || (signature.vc_ip !== undefined && signature.vc_ip !== '1')) {
            return null;
        }
        var answer = {type: RENEWAL_TYPE, version: VERSION, request_id: requestId, vc_exp: signature.vc_exp, vc_sig: signature.vc_sig};
        if (signature.vc_ip === '1') {
            answer.vc_ip = '1';
        }
        return answer;
    }

    /**
     * The refusal answer (contract section 11): the player stops waiting at once. Null for a malformed id.
     */
    function videoCorePlayerDeclinedAnswer(requestId) {
        if (typeof requestId !== 'string' || !REQUEST_ID_PATTERN.test(requestId)) {
            return null;
        }
        return {type: RENEWAL_TYPE, version: VERSION, request_id: requestId, declined: true};
    }

    var MAX_ATTEMPTS = 3;
    var DEFAULT_RETRY_MS = 2000;
    var MAX_WAIT_MS = 10000;
    var TRANSIENT_WAIT_MS = 500;
    var JITTER_MS = 250;
    var MIN_ATTEMPT_MS = 1000;
    var RETRY_AFTER_PATTERN = /^[1-9][0-9]{0,2}$/;

    /**
     * How long to wait before retrying a throttled answer: the Retry-After seconds when the header is a small
     * positive integer, else 2 s, plus up to 250 ms of jitter, and never more than 10 s in total.
     * random is a function returning a number in [0, 1).
     */
    function videoCorePlayerRetryDelayMs(retryAfter, random) {
        var base = DEFAULT_RETRY_MS;
        if (typeof retryAfter === 'string' && RETRY_AFTER_PATTERN.test(retryAfter.trim())) {
            base = Number(retryAfter.trim()) * 1000;
        }
        var jitter = Math.floor((typeof random === 'function' ? random() : 0) * JITTER_MS);
        return Math.min(MAX_WAIT_MS, base + jitter);
    }

    /**
     * Decides whether a failed attempt is tried again. failure = {kind: 'throttled' | 'transient' | 'final',
     * retryAfter}. Returns the wait in milliseconds, or null to give up. attemptsDone counts attempts so far
     * (at most 3 in total), transientRetries the retries already spent on a network error or 5xx (one allowed),
     * elapsedMs and budgetMs (null = unlimited) keep a renewal inside the time the VideoCore player waits.
     */
    function videoCorePlayerPlanRetry(failure, attemptsDone, transientRetries, elapsedMs, budgetMs, random) {
        if (!failure || attemptsDone >= MAX_ATTEMPTS) {
            return null;
        }
        var delay;
        if (failure.kind === 'throttled') {
            delay = videoCorePlayerRetryDelayMs(failure.retryAfter, random);
        } else if (failure.kind === 'transient' && transientRetries < 1) {
            delay = TRANSIENT_WAIT_MS + Math.floor((typeof random === 'function' ? random() : 0) * JITTER_MS);
        } else {
            return null;
        }
        if (typeof budgetMs === 'number' && elapsedMs + delay + MIN_ATTEMPT_MS > budgetMs) {
            return null;
        }
        return delay;
    }

    /**
     * Runs attempt(maxMs) until it resolves, fails for good, or the retry plan says stop. attempt returns a
     * promise that rejects with {key, kind, retryAfter}. options = {budgetMs, now, setTimer, clearTimer, random}.
     * Returns {promise, cancel}; cancel clears the pending timer and rejects with key 'cancelled'.
     */
    function videoCorePlayerRunWithRetry(attempt, options) {
        var opts = options || {};
        var budgetMs = typeof opts.budgetMs === 'number' ? opts.budgetMs : null;
        var now = opts.now || Date.now;
        var setTimer = opts.setTimer || setTimeout;
        var clearTimer = opts.clearTimer || clearTimeout;
        var random = opts.random || Math.random;
        var started = now();
        var attempts = 0;
        var transientRetries = 0;
        var timer = null;
        var cancelled = false;
        var rejectOuter = null;

        var promise = new Promise(function (resolve, reject) {
            rejectOuter = reject;
            function run() {
                if (cancelled) {
                    return;
                }
                attempts++;
                var remaining = budgetMs === null ? null : Math.max(1, budgetMs - (now() - started));
                attempt(remaining).then(resolve, function (failure) {
                    if (cancelled) {
                        return;
                    }
                    var known = failure && typeof failure === 'object' && typeof failure.key === 'string'
                        ? failure
                        : {key: 'unavailable', kind: 'final'};
                    var delay = videoCorePlayerPlanRetry(known, attempts, transientRetries, now() - started, budgetMs, random);
                    if (delay === null) {
                        reject(known);
                        return;
                    }
                    if (known.kind === 'transient') {
                        transientRetries++;
                    }
                    timer = setTimer(function () {
                        timer = null;
                        run();
                    }, delay);
                });
            }
            run();
        });

        return {
            promise: promise,
            cancel: function () {
                cancelled = true;
                if (timer !== null) {
                    clearTimer(timer);
                    timer = null;
                }
                rejectOuter({key: 'cancelled', kind: 'final'});
            },
        };
    }

    /**
     * The renewal answer for a (possibly retried) signed URL, or null when it is not for this player's
     * VideoCore origin and video. ctx = {origin, videoId}.
     */
    function videoCorePlayerRenewalFromParsed(parsed, ctx, requestId) {
        if (!parsed || !ctx || parsed.origin !== ctx.origin || parsed.videoId !== ctx.videoId) {
            return null;
        }
        return videoCorePlayerRenewalAnswer(requestId, parsed.signature);
    }

    if (typeof module !== 'undefined' && module.exports) {
        module.exports = {
            videoCorePlayerDeclinedAnswer: videoCorePlayerDeclinedAnswer,
            videoCorePlayerParseSignedUrl: videoCorePlayerParseSignedUrl,
            videoCorePlayerAcceptSignatureRequest: videoCorePlayerAcceptSignatureRequest,
            videoCorePlayerRenewalAnswer: videoCorePlayerRenewalAnswer,
            videoCorePlayerRetryDelayMs: videoCorePlayerRetryDelayMs,
            videoCorePlayerPlanRetry: videoCorePlayerPlanRetry,
            videoCorePlayerRunWithRetry: videoCorePlayerRunWithRetry,
            videoCorePlayerRenewalFromParsed: videoCorePlayerRenewalFromParsed,
        };
    }

    if (typeof document === 'undefined' || root.videoCorePlayerStarted) {
        return;
    }
    root.videoCorePlayerStarted = true;

    var TIMEOUT_MS = 8000;
    var config = root.videoCorePlayerConfig || {};
    var messages = config.messages || {};
    var players = [];
    var runs = [];
    /** The VideoCore player waits 10 s for a renewal answer (player-renewal.js RENEWAL_TIMEOUT_MS); keep 1.5 s spare. */
    var RENEWAL_BUDGET_MS = 8500;

    function notice(box, key) {
        var element = box.querySelector('[data-videocore-notice]');
        if (!element) {
            return;
        }
        var text = messages[key] || messages.unavailable || '';
        element.textContent = text;
        element.hidden = text === '';
    }

    function csrfToken() {
        var meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.getAttribute('content') || '' : '';
    }

    /**
     * Asks the sign endpoint for the box's subject. Resolves with the parsed signed URL; rejects with a
     * notice key. Any non-2xx answer, redirect, non-JSON body or malformed URL is a refusal.
     */
    function requestSignature(box, maxMs) {
        var controller = typeof AbortController === 'function' ? new AbortController() : null;
        var limit = typeof maxMs === 'number' ? Math.min(TIMEOUT_MS, maxMs) : TIMEOUT_MS;
        var timer = controller ? root.setTimeout(function () { controller.abort(); }, limit) : null;
        var options = {
            method: 'POST',
            credentials: 'same-origin',
            redirect: 'error',
            cache: 'no-store',
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken(),
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify({
                type: box.getAttribute('data-videocore-type'),
                id: Number(box.getAttribute('data-videocore-id')),
                locale: box.getAttribute('data-videocore-locale'),
            }),
        };
        if (controller) {
            options.signal = controller.signal;
        }

        function failure(key, kind, retryAfter) {
            return {key: key, kind: kind, retryAfter: retryAfter || null};
        }

        return root.fetch(config.endpoint, options).then(function (response) {
            var status = response.status;
            var retryAfter = response.headers.get('Retry-After');
            var isJson = (response.headers.get('Content-Type') || '').indexOf('application/json') !== -1;
            if (status === 429) {
                throw failure('throttled', 'throttled', retryAfter);
            }
            if (status >= 500) {
                throw failure('unavailable', 'transient');
            }
            if (!isJson) {
                throw failure('unavailable', 'final');
            }
            return response.json().then(function (body) {
                if (response.ok) {
                    var parsed = videoCorePlayerParseSignedUrl(body && body.url);
                    if (!parsed) {
                        throw failure('unavailable', 'final');
                    }
                    return parsed;
                }
                var code = body && body.code;
                if (code === 'throttled') {
                    throw failure('throttled', 'throttled', retryAfter);
                }
                if (status === 401 || status === 404 || status === 419) {
                    throw failure('access_lost', 'final');
                }
                if (code === 'not_videocore' || code === 'no_video' || code === 'signing_disabled') {
                    throw failure('reload', 'final');
                }
                throw failure('unavailable', 'final');
            }, function () {
                throw failure('unavailable', 'final');
            });
        }, function () {
            throw failure('unavailable', 'transient');
        }).then(function (parsed) {
            if (timer) {
                root.clearTimeout(timer);
            }
            return parsed;
        }, function (error) {
            if (timer) {
                root.clearTimeout(timer);
            }
            throw error && typeof error.key === 'string' ? error : failure('unavailable', 'final');
        });
    }

    /**
     * Signs with retries. budgetMs null = silent retries on first play; a number = the renewal budget.
     * The run is registered so removing the box cancels its timers.
     */
    function signWithRetry(box, budgetMs) {
        var run = videoCorePlayerRunWithRetry(function (maxMs) { return requestSignature(box, maxMs); }, {budgetMs: budgetMs});
        runs.push({box: box, run: run});
        function forget() {
            runs = runs.filter(function (entry) { return entry.run !== run; });
        }
        run.promise.then(forget, forget);
        return run.promise;
    }

    function cancelDetachedRuns() {
        runs.slice().forEach(function (entry) {
            if (!entry.box.isConnected) {
                entry.run.cancel();
            }
        });
    }

    function start(box, button) {
        if (box.getAttribute('data-videocore-busy') === '1') {
            return;
        }
        box.setAttribute('data-videocore-busy', '1');
        button.disabled = true;
        notice(box, 'loading');

        signWithRetry(box, null).then(function (parsed) {
            var iframe = document.createElement('iframe');
            iframe.setAttribute('title', box.getAttribute('data-videocore-title') || '');
            iframe.setAttribute('allow', 'autoplay; fullscreen; picture-in-picture');
            iframe.setAttribute('referrerpolicy', 'no-referrer-when-downgrade');
            iframe.setAttribute('allowfullscreen', '');
            iframe.setAttribute('style', 'position:absolute;inset:0;width:100%;height:100%;border:0;');
            iframe.src = parsed.url;
            button.remove();
            notice(box, '');
            box.appendChild(iframe);
            players.push({box: box, iframe: iframe, origin: parsed.origin, videoId: parsed.videoId});
        }, function (error) {
            if (error && error.key === 'cancelled') {
                return;
            }
            box.removeAttribute('data-videocore-busy');
            button.disabled = false;
            notice(box, error && error.key);
        });
    }

    function decline(player, requestId) {
        var answer = videoCorePlayerDeclinedAnswer(requestId);
        if (answer && player.iframe.contentWindow) {
            player.iframe.contentWindow.postMessage(answer, player.origin);
        }
    }

    function renew(player, requestId) {
        signWithRetry(player.box, RENEWAL_BUDGET_MS).then(function (parsed) {
            var answer = videoCorePlayerRenewalFromParsed(parsed, {origin: player.origin, videoId: player.videoId}, requestId);
            if (!answer || !player.iframe.contentWindow) {
                decline(player, requestId);
                notice(player.box, 'unavailable');
                return;
            }
            player.iframe.contentWindow.postMessage(answer, player.origin);
        }, function (error) {
            if (error && error.key === 'cancelled') {
                return;
            }
            decline(player, requestId);
            notice(player.box, error && error.key === 'throttled' ? 'throttled' : 'access_lost');
        });
    }

    root.addEventListener('message', function (event) {
        for (var index = 0; index < players.length; index++) {
            var player = players[index];
            var request = videoCorePlayerAcceptSignatureRequest(event, {
                origin: player.origin,
                source: player.iframe.contentWindow,
                videoId: player.videoId,
            });
            if (request) {
                renew(player, request.requestId);
                return;
            }
        }
    });

    function init() {
        if (typeof MutationObserver === 'function') {
            new MutationObserver(cancelDetachedRuns).observe(document.documentElement, {childList: true, subtree: true});
        }
        root.addEventListener('pagehide', function () { runs.slice().forEach(function (entry) { entry.run.cancel(); }); });
        var boxes = document.querySelectorAll('[data-videocore-player]');
        Array.prototype.forEach.call(boxes, function (box) {
            var button = box.querySelector('[data-videocore-play]');
            if (button) {
                button.addEventListener('click', function () { start(box, button); });
            }
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
}(typeof window !== 'undefined' ? window : globalThis));
