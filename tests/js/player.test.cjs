'use strict';

/*
 * Browser lifecycle of the lesson player script (resources/views/player/player.cjs), run under node with
 * the minimal DOM in dom-shim.cjs. Run: composer test:js (node --test tests/js).
 */

const test = require('node:test');
const assert = require('node:assert/strict');
const {createPage, placeholder, jsonResponse, flush} = require('./dom-shim.cjs');

const ORIGIN = 'https://app.videocore.test';
const VIDEO_ID = '0198c7a2-0000-7000-8000-000000000001';
const REQUEST_ID = '6f1c2b8e-1d2a-4c3b-9e8f-0a1b2c3d4e5f';
const SIG = 'ab'.repeat(32);
const SIGNED_URL = ORIGIN + '/embed/' + VIDEO_ID + '?vc_exp=1900000300&vc_sig=' + SIG;

function signed(exp) {
    return jsonResponse(200, {url: ORIGIN + '/embed/' + VIDEO_ID + '?vc_exp=' + exp + '&vc_sig=' + SIG, expires: Number(exp)});
}

function signatureNeeded(source, overrides) {
    return Object.assign({
        origin: ORIGIN,
        source,
        data: {type: 'videocore:player', version: 1, event: 'signature-needed', request_id: REQUEST_ID, video_id: VIDEO_ID},
    }, overrides || {});
}

/** Loads the script, inserts a placeholder, clicks it and answers the sign request: a playing player. */
async function playingPlayer(options) {
    const page = createPage(options);
    page.load();
    const player = placeholder(page.document, {type: 'part', id: 12, locale: 'pl'});
    page.document.body.appendChild(player.box);
    player.button.click();
    page.network.calls[0].resolve(signed('1900000300'));
    await flush();
    const iframe = player.stage.querySelector('iframe');
    assert.ok(iframe, 'the iframe is inserted');
    return {page, player, iframe};
}

test('a player inserted after the script loaded activates on click', async () => {
    const page = createPage();
    page.load();
    await flush();

    const player = placeholder(page.document, {type: 'part', id: 12, locale: 'pl'});
    page.document.body.appendChild(player.box);
    player.button.click();

    assert.equal(page.network.calls.length, 1);
    const call = page.network.calls[0];
    assert.equal(call.url, '/customer/videocore/sign');
    assert.deepEqual(call.body, {type: 'part', id: 12, locale: 'pl'});
    assert.equal(call.options.method, 'POST');
    assert.equal(call.options.cache, 'no-store');
    assert.equal(call.options.credentials, 'same-origin');
    assert.equal(call.options.redirect, 'error');
    assert.equal(call.options.headers['X-CSRF-TOKEN'], 'token-123');
    assert.equal(player.button.disabled, true);

    player.button.click();
    assert.equal(page.network.calls.length, 1, 'a second click while signing sends nothing');

    call.resolve(signed('1900000300'));
    await flush();

    const iframe = player.stage.querySelector('iframe');
    assert.ok(iframe, 'the iframe goes into the wire:ignore stage');
    assert.equal(iframe.src, SIGNED_URL);
    assert.equal(iframe.getAttribute('referrerpolicy'), 'no-referrer-when-downgrade');
    assert.equal(player.button.parentNode, null, 'the play button is removed');
    assert.equal(player.notice.hidden, true);
});

test('a click outside any player, or on a play button outside a player box, does nothing', async () => {
    const page = createPage();
    page.load();
    const stray = page.document.body.appendChild(page.document.createElement('button'));
    stray.setAttribute('data-videocore-play', '');
    stray.click();
    page.document.body.click();
    assert.equal(page.network.calls.length, 0);
});

test('loading the script twice binds its listeners once', async () => {
    const page = createPage();
    page.load();
    page.load();

    assert.equal(page.document.listeners.click.length, 1);
    assert.equal(page.windowListeners.message.length, 1);
    assert.equal(page.document.observers.length, 1);

    const player = placeholder(page.document, {type: 'element', id: 3});
    page.document.body.appendChild(player.box);
    player.button.click();
    assert.equal(page.network.calls.length, 1, 'one click, one sign request');
});

for (const mutationObserver of [true, false]) {
    const label = mutationObserver ? 'with' : 'without';

    test('a pending sign request of a removed player is cancelled and its answer ignored (' + label + ' MutationObserver)', async () => {
        const page = createPage({mutationObserver});
        page.load();
        const player = placeholder(page.document, {type: 'part', id: 12});
        page.document.body.appendChild(player.box);
        player.button.click();
        const call = page.network.calls[0];

        player.box.remove();
        await flush();
        if (mutationObserver) {
            assert.equal(call.aborted, true, 'the observer aborts the request');
        }

        call.resolve(signed('1900000300'));
        await flush();
        assert.equal(player.stage.querySelector('iframe'), null, 'no iframe in the removed player');
        assert.equal(page.timers.size, 0, 'no timer left behind');
    });

    test('a pending sign request of a player switched to another subject is ignored (' + label + ' MutationObserver)', async () => {
        const page = createPage({mutationObserver});
        page.load();
        const player = placeholder(page.document, {type: 'part', id: 12});
        page.document.body.appendChild(player.box);
        player.button.click();
        const call = page.network.calls[0];

        player.box.setAttribute('data-videocore-id', '13');
        await flush();
        call.resolve(signed('1900000300'));
        await flush();

        assert.equal(player.stage.querySelector('iframe'), null, 'the URL for part 12 is not shown for part 13');
        assert.equal(player.button.disabled, false, 'the new subject can be played');
        player.button.click();
        assert.deepEqual(page.network.calls[page.network.calls.length - 1].body, {type: 'part', id: 13, locale: 'en'});
    });
}

test('a renewal request is answered for an attached player, to the VideoCore origin only', async () => {
    const {page, iframe} = await playingPlayer();

    page.postMessage(signatureNeeded(iframe.contentWindow));
    assert.equal(page.network.calls.length, 2, 'the sign endpoint is asked again');
    page.network.calls[1].resolve(signed('1900000600'));
    await flush();

    assert.deepEqual(iframe.contentWindow.posted, [{
        data: {type: 'videocore:player-renewal', version: 1, request_id: REQUEST_ID, vc_exp: '1900000600', vc_sig: SIG},
        targetOrigin: ORIGIN,
    }]);
});

test('a renewal request from another origin or another window is ignored', async () => {
    const {page, iframe} = await playingPlayer();

    page.postMessage(signatureNeeded(iframe.contentWindow, {origin: 'https://evil.example'}));
    page.postMessage(signatureNeeded(iframe.contentWindow, {origin: ORIGIN + '.evil.example'}));
    page.postMessage(signatureNeeded({postMessage() {}}));
    await flush();

    assert.equal(page.network.calls.length, 1, 'only the first play was signed');
    assert.deepEqual(iframe.contentWindow.posted, []);
});

for (const mutationObserver of [true, false]) {
    const label = mutationObserver ? 'with' : 'without';

    test('a renewal request is not answered once the player left the page (' + label + ' MutationObserver)', async () => {
        const {page, player, iframe} = await playingPlayer({mutationObserver});

        player.box.remove();
        await flush();
        // The fake iframe keeps its contentWindow after removal, so only the attachment check can stop this.
        page.postMessage(signatureNeeded(iframe.contentWindow));
        await flush();

        assert.equal(page.network.calls.length, 1, 'no sign request for a removed player');
        assert.deepEqual(iframe.contentWindow.posted, []);
    });
}

test('a renewal that is pending when the player leaves posts nothing, not even a refusal', async () => {
    const {page, player, iframe} = await playingPlayer({mutationObserver: false});

    page.postMessage(signatureNeeded(iframe.contentWindow));
    assert.equal(page.network.calls.length, 2);
    player.box.remove();
    page.network.calls[1].resolve(signed('1900000600'));
    await flush();

    assert.deepEqual(iframe.contentWindow.posted, []);
});

test('a re-render of the same subject keeps the player and its renewal channel', async () => {
    const {page, player, iframe} = await playingPlayer();

    // A Livewire morph with the same wire:key rewrites the root attributes to the same values and leaves the
    // wire:ignore stage (with the iframe) alone.
    player.box.setAttribute('data-videocore-type', 'part');
    player.box.setAttribute('data-videocore-id', '12');
    player.box.setAttribute('data-videocore-locale', 'pl');
    await flush();

    page.postMessage(signatureNeeded(iframe.contentWindow));
    page.network.calls[1].resolve(signed('1900000600'));
    await flush();
    assert.equal(iframe.contentWindow.posted.length, 1);
    assert.equal(iframe.contentWindow.posted[0].data.vc_exp, '1900000600');
});

test('a refused renewal posts the declined answer and shows a notice', async () => {
    const {page, player, iframe} = await playingPlayer();

    page.postMessage(signatureNeeded(iframe.contentWindow));
    page.network.calls[1].resolve(jsonResponse(404, {code: 'not_found'}));
    await flush();

    assert.deepEqual(iframe.contentWindow.posted, [{
        data: {type: 'videocore:player-renewal', version: 1, request_id: REQUEST_ID, declined: true},
        targetOrigin: ORIGIN,
    }]);
    assert.equal(player.notice.textContent, 'Access lost');
    assert.equal(player.notice.hidden, false);
});

test('a refused first play re-enables the button and shows the notice', async () => {
    const page = createPage();
    page.load();
    const player = placeholder(page.document, {type: 'webinar', id: 5});
    page.document.body.appendChild(player.box);
    player.button.click();
    page.network.calls[0].resolve(jsonResponse(404, {code: 'not_found'}));
    await flush();

    assert.equal(player.stage.querySelector('iframe'), null);
    assert.equal(player.button.disabled, false);
    assert.equal(player.notice.textContent, 'Access lost');
});
