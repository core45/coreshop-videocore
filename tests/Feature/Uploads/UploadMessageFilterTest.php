<?php

declare(strict_types=1);

use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * Runs the shipped videoCoreUploadAcceptMessage() under node against a list of cases.
 *
 * @return list<array<string, mixed>|null>
 */
function uploadsRunFilter(): array
{
    $file = dirname(__DIR__, 3).'/resources/views/admin/uploads/upload-modal.cjs';
    $script = <<<'JS'
const { videoCoreUploadAcceptMessage: accept } = require(process.argv[1]);
const ORIGIN = 'https://app.videocore.test';
const frame = {};
const ctx = { origin: ORIGIN, source: frame };
const ID = '0198c7a2-0000-7000-8000-000000000001';
const msg = (data, over = {}) => ({ origin: ORIGIN, source: frame, data, ...over });
const base = (extra) => ({ type: 'videocore:upload', version: 1, ...extra });
const cases = [
  accept(msg(base({ event: 'ready' })), ctx),
  accept(msg(base({ event: 'started', video_id: ID })), ctx),
  accept(msg(base({ event: 'complete', video_id: ID, state: 'validating' })), ctx),
  accept(msg(base({ event: 'aborted', video_id: ID })), ctx),
  accept(msg(base({ event: 'error', reason: 'ticket_expired' })), ctx),
  accept(msg(base({ event: 'error', reason: '<img onerror=x>' })), ctx),
  accept(msg(base({ event: 'ready' }), { origin: 'https://evil.example' }), ctx),
  accept(msg(base({ event: 'ready' }), { origin: ORIGIN + '.evil.example' }), ctx),
  accept(msg(base({ event: 'ready' }), { source: {} }), ctx),
  accept(msg(base({ event: 'ready' }), { source: null }), ctx),
  accept(msg(base({ event: 'ready', type: 'videocore:player' })), ctx),
  accept(msg(base({ event: 'ready', version: 2 })), ctx),
  accept(msg(base({ event: 'ready', version: '1' })), ctx),
  accept(msg(base({ event: 'complete', video_id: 'nope' })), ctx),
  accept(msg(base({ event: 'complete', video_id: ID.toUpperCase() })), ctx),
  accept(msg(base({ event: 'complete' })), ctx),
  accept(msg(base({ event: 'launch' })), ctx),
  accept(msg('a string'), ctx),
  accept(msg(null), ctx),
  accept(msg(base({ event: 'ready' })), { origin: null, source: frame }),
  accept(msg(base({ event: 'ready' })), { origin: ORIGIN, source: null }),
  accept(msg(base({ event: 'ready' })), null),
];
console.log(JSON.stringify(cases));
JS;

    $process = new Process(['node', '-e', $script, '--', $file]);
    $process->mustRun();

    return json_decode(trim($process->getOutput()), true, flags: JSON_THROW_ON_ERROR);
}

it('accepts only a message from the ticket origin and this iframe with the right type and version', function (): void {
    if ((new ExecutableFinder)->find('node') === null) {
        $this->markTestSkipped('node is not installed; run the manual browser checks.');
    }

    $id = '0198c7a2-0000-7000-8000-000000000001';
    $results = uploadsRunFilter();

    expect($results[0])->toBe(['event' => 'ready', 'videoId' => null, 'reason' => null])
        ->and($results[1])->toBe(['event' => 'started', 'videoId' => $id, 'reason' => null])
        ->and($results[2])->toBe(['event' => 'complete', 'videoId' => $id, 'reason' => null])
        ->and($results[3])->toBe(['event' => 'aborted', 'videoId' => $id, 'reason' => null])
        ->and($results[4])->toBe(['event' => 'error', 'videoId' => null, 'reason' => 'ticket_expired'])
        ->and($results[5])->toBe(['event' => 'error', 'videoId' => null, 'reason' => 'unknown']);

    // Everything else is ignored: wrong origin, look-alike origin, wrong or missing source, wrong type or
    // version, bad or upper-case or missing video id, unknown event, non-object data, no ticket in flight.
    foreach (range(6, 21) as $index) {
        expect($results[$index])->toBeNull("case {$index} must be ignored");
    }
});

it('mounts the widget only for an https widget URL without credentials, backslash or control characters on the ticket origin', function (): void {
    if ((new ExecutableFinder)->find('node') === null) {
        $this->markTestSkipped('node is not installed; run the manual browser checks in docs/uploads.md.');
    }

    $file = dirname(__DIR__, 3).'/resources/views/admin/uploads/upload-modal.cjs';
    $script = <<<'JS'
const { videoCoreUploadWidgetOrigin: origin } = require(process.argv[1]);
const O = 'https://app.videocore.test';
const urls = [
  'https://app.videocore.test/upload-widget/x#code=1',
  'https://evil.example\\@app.videocore.test/upload-widget/x#code=1',
  'https://user:pass@app.videocore.test/upload-widget/x',
  'https://evil.example@app.videocore.test/upload-widget/x',
  'http://app.videocore.test/upload-widget/x',
  'javascript:alert(1)',
  'https://app.videocore.test/admin/x',
  'https://app.videocore.test/upload-widget',
  'https://evil.example/upload-widget/x',
  'https://app.videocore.test/upload-widget/x\n',
  'https://app.videocore.test/upload-widget/\tx',
];
const out = urls.map((u) => origin(u, O));
out.push(origin('https://app.videocore.test/upload-widget/x', 'https://other.test'));
out.push(origin(null, O));
console.log(JSON.stringify(out));
JS;

    $process = new Process(['node', '-e', $script, '--', $file]);
    $process->mustRun();
    $results = json_decode(trim($process->getOutput()), true, flags: JSON_THROW_ON_ERROR);

    expect($results[0])->toBe('https://app.videocore.test');

    foreach (range(1, 12) as $index) {
        expect($results[$index])->toBeNull("case {$index} must be refused");
    }
});

it('sandboxes the upload iframe without top navigation or popups', function (): void {
    $source = file_get_contents(dirname(__DIR__, 3).'/resources/views/admin/uploads/upload-modal.cjs');

    expect($source)->toContain("setAttribute('sandbox', 'allow-scripts allow-same-origin')")
        ->not->toContain('allow-top-navigation')
        ->not->toContain('allow-popups');
});

/**
 * Runs the shipped videoCoreUploadWatchReady() under node with a fake timer pair.
 *
 * @return array<string, mixed>
 */
function uploadsRunReadyWatch(): array
{
    $file = dirname(__DIR__, 3).'/resources/views/admin/uploads/upload-modal.cjs';
    $script = <<<'JS'
const { videoCoreUploadWatchReady: watch, VIDEOCORE_UPLOAD_READY_TIMEOUT_MS: ms } = require(process.argv[1]);
const timers = { pending: null, cleared: 0, setTimeout(fn, delay) { this.pending = { fn, delay }; return 1; }, clearTimeout() { this.cleared++; this.pending = null; } };
let fired = 0;
const first = watch(timers, ms, () => { fired++; });
const armedWith = timers.pending.delay;
first.cancel();
first.cancel();
const clearedOnce = timers.cleared;
const second = watch(timers, ms, () => { fired++; });
timers.pending.fn();
second.cancel();
console.log(JSON.stringify({ ms, armedWith, clearedOnce, fired, clearedAfterFire: timers.cleared }));
JS;

    $process = new Process(['node', '-e', $script, '--', $file]);
    $process->mustRun();

    return json_decode(trim($process->getOutput()), true, flags: JSON_THROW_ON_ERROR);
}

it('arms a ready watch that cancels once and never cancels after it fired', function (): void {
    $result = uploadsRunReadyWatch();

    expect($result['ms'])->toBeGreaterThanOrEqual(10000)->toBeLessThanOrEqual(60000)
        ->and($result['armedWith'])->toBe($result['ms'])
        ->and($result['clearedOnce'])->toBe(1)
        ->and($result['fired'])->toBe(1)
        ->and($result['clearedAfterFire'])->toBe(1);
});
