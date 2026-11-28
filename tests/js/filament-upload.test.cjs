'use strict';

/*
 * The pure parts of the Filament upload page script (resources/views/filament/upload.cjs) and the helpers it
 * reuses from the Blade modal script. Run: composer test:js.
 */

const test = require('node:test');
const assert = require('node:assert/strict');
const {videoCoreFilamentUploadTarget} = require('../../resources/views/filament/upload.cjs');
const modal = require('../../resources/views/admin/uploads/upload-modal.cjs');

const PLACEHOLDER = '00000000-0000-0000-0000-000000000000';
const TEMPLATE = 'https://shop.example/admin/videocore/videos/' + PLACEHOLDER;
const VIDEO_ID = '0198c7a2-0000-7000-8000-000000000001';

test('the video page of a canonical id on the same origin is the target', () => {
    assert.equal(
        videoCoreFilamentUploadTarget(TEMPLATE, PLACEHOLDER, VIDEO_ID, 'https://shop.example/admin/videocore/upload'),
        'https://shop.example/admin/videocore/videos/' + VIDEO_ID,
    );
    assert.equal(
        videoCoreFilamentUploadTarget('/admin/videocore/videos/' + PLACEHOLDER, PLACEHOLDER, VIDEO_ID, 'https://shop.example/admin'),
        'https://shop.example/admin/videocore/videos/' + VIDEO_ID,
    );
});

test('an id that is not a canonical uuid gives no target', () => {
    for (const id of ['', VIDEO_ID.toUpperCase(), VIDEO_ID + '/../x', '../../evil', null, 42]) {
        assert.equal(videoCoreFilamentUploadTarget(TEMPLATE, PLACEHOLDER, id, 'https://shop.example/'), null);
    }
});

test('a template on another origin, or without the placeholder, gives no target', () => {
    assert.equal(videoCoreFilamentUploadTarget('https://evil.example/' + PLACEHOLDER, PLACEHOLDER, VIDEO_ID, 'https://shop.example/'), null);
    assert.equal(videoCoreFilamentUploadTarget('//evil.example/' + PLACEHOLDER, PLACEHOLDER, VIDEO_ID, 'https://shop.example/'), null);
    assert.equal(videoCoreFilamentUploadTarget('https://shop.example/admin', PLACEHOLDER, VIDEO_ID, 'https://shop.example/'), null);
    assert.equal(videoCoreFilamentUploadTarget(TEMPLATE, '', VIDEO_ID, 'https://shop.example/'), null);
});

test('the Blade modal script still exports the helpers the Filament page reuses', () => {
    assert.equal(typeof modal.videoCoreUploadAcceptMessage, 'function');
    assert.equal(typeof modal.videoCoreUploadWidgetOrigin, 'function');
    assert.equal(typeof modal.videoCoreUploadWatchReady, 'function');
    assert.equal(modal.VIDEOCORE_UPLOAD_READY_TIMEOUT_MS, 20000);
});
