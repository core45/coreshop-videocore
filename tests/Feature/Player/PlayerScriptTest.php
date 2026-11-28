<?php

declare(strict_types=1);

use Core45\VideoCore\Player\PlayerScript;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

beforeEach(function (): void {
    if ((new ExecutableFinder)->find('node') === null) {
        $this->markTestSkipped('node is not installed; run the manual browser checks in docs/player.md.');
    }
});

/**
 * Runs the shipped pure functions of player.cjs under node and returns their results.
 *
 * @return array<string, mixed>
 */
function playerRunScript(): array
{
    $script = <<<'JS_WRAP'
    const p = require(process.argv[1]);
    const ORIGIN = 'https://app.videocore.test';
    const ID = '0198c7a2-0000-7000-8000-000000000001';
    const REQ = '6f1c2b8e-1d2a-4c3b-9e8f-0a1b2c3d4e5f';
    const SIG = 'ab'.repeat(32);
    const frame = {};
    const ctx = { origin: ORIGIN, source: frame, videoId: ID };
    const req = (over = {}) => ({ type: 'videocore:player', version: 1, event: 'signature-needed', request_id: REQ, video_id: ID, ...over });
    const msg = (data, over = {}) => ({ origin: ORIGIN, source: frame, data, ...over });
    const signed = (q) => ORIGIN + '/embed/' + ID + q;
    console.log(JSON.stringify({
      accept: [
        p.videoCorePlayerAcceptSignatureRequest(msg(req()), ctx),
        p.videoCorePlayerAcceptSignatureRequest(msg(req(), { origin: 'https://evil.example' }), ctx),
        p.videoCorePlayerAcceptSignatureRequest(msg(req(), { origin: ORIGIN + '.evil.example' }), ctx),
        p.videoCorePlayerAcceptSignatureRequest(msg(req(), { source: {} }), ctx),
        p.videoCorePlayerAcceptSignatureRequest(msg(req(), { source: null }), ctx),
        p.videoCorePlayerAcceptSignatureRequest(msg(req({ type: 'videocore:upload' })), ctx),
        p.videoCorePlayerAcceptSignatureRequest(msg(req({ version: '1' })), ctx),
        p.videoCorePlayerAcceptSignatureRequest(msg(req({ version: 2 })), ctx),
        p.videoCorePlayerAcceptSignatureRequest(msg(req({ event: 'error' })), ctx),
        p.videoCorePlayerAcceptSignatureRequest(msg(req({ request_id: 'x' })), ctx),
        p.videoCorePlayerAcceptSignatureRequest(msg(req({ request_id: undefined })), ctx),
        p.videoCorePlayerAcceptSignatureRequest(msg(req({ video_id: '0198c7a2-0000-7000-8000-000000000002' })), ctx),
        p.videoCorePlayerAcceptSignatureRequest(msg('a string'), ctx),
        p.videoCorePlayerAcceptSignatureRequest(msg(null), ctx),
        p.videoCorePlayerAcceptSignatureRequest(msg(req()), null),
        p.videoCorePlayerAcceptSignatureRequest(msg(req()), { origin: ORIGIN, source: null, videoId: ID }),
      ],
      parse: [
        p.videoCorePlayerParseSignedUrl(signed('?autoplay=1&vc_exp=1900000300&vc_sig=' + SIG)),
        p.videoCorePlayerParseSignedUrl(signed('?vc_exp=1900000300&vc_sig=' + SIG + '&vc_ip=1')),
        p.videoCorePlayerParseSignedUrl(signed('?vc_exp=1900000300')),
        p.videoCorePlayerParseSignedUrl(signed('?vc_exp=0123&vc_sig=' + SIG)),
        p.videoCorePlayerParseSignedUrl(signed('?vc_exp=1900000300&vc_sig=' + SIG.toUpperCase())),
        p.videoCorePlayerParseSignedUrl(signed('?vc_exp=1900000300&vc_sig=' + SIG + '&vc_ip=0')),
        p.videoCorePlayerParseSignedUrl(signed('?vc_exp=1&vc_exp=2&vc_sig=' + SIG)),
        p.videoCorePlayerParseSignedUrl('http://app.videocore.test/embed/' + ID + '?vc_exp=1900000300&vc_sig=' + SIG),
        p.videoCorePlayerParseSignedUrl(ORIGIN + '/watch/' + ID + '?vc_exp=1900000300&vc_sig=' + SIG),
        p.videoCorePlayerParseSignedUrl('not a url'),
        p.videoCorePlayerParseSignedUrl(null),
      ],
      answer: [
        p.videoCorePlayerRenewalAnswer(REQ, { vc_exp: '1900000300', vc_sig: SIG }),
        p.videoCorePlayerRenewalAnswer(REQ, { vc_exp: '1900000300', vc_sig: SIG, vc_ip: '1' }),
        p.videoCorePlayerRenewalAnswer(REQ, { vc_exp: 1900000300, vc_sig: SIG }),
        p.videoCorePlayerRenewalAnswer(REQ, { vc_exp: '1900000300', vc_sig: 'zz' }),
        p.videoCorePlayerRenewalAnswer('x', { vc_exp: '1900000300', vc_sig: SIG }),
        p.videoCorePlayerRenewalAnswer(REQ, null),
      ],
      declined: [p.videoCorePlayerDeclinedAnswer(REQ), p.videoCorePlayerDeclinedAnswer('x'), p.videoCorePlayerDeclinedAnswer(undefined)],
    }));
    JS_WRAP;

    $process = new Process(['node', '-e', $script, '--', PlayerScript::path()]);
    $process->mustRun();

    return json_decode(trim($process->getOutput()), true, flags: JSON_THROW_ON_ERROR);
}

it('accepts only this player\'s signature-needed request from the VideoCore origin', function (): void {
    $accept = playerRunScript()['accept'];

    expect($accept[0])->toBe(['requestId' => '6f1c2b8e-1d2a-4c3b-9e8f-0a1b2c3d4e5f']);

    foreach (range(1, count($accept) - 1) as $index) {
        expect($accept[$index])->toBeNull("case {$index} must be ignored");
    }
});

it('extracts vc_exp, vc_sig and vc_ip from a well-formed signed URL only', function (): void {
    $parse = playerRunScript()['parse'];
    $sig = str_repeat('ab', 32);

    expect($parse[0])->toBe([
        'url' => 'https://app.videocore.test/embed/0198c7a2-0000-7000-8000-000000000001?autoplay=1&vc_exp=1900000300&vc_sig='.$sig,
        'origin' => 'https://app.videocore.test',
        'videoId' => '0198c7a2-0000-7000-8000-000000000001',
        'signature' => ['vc_exp' => '1900000300', 'vc_sig' => $sig],
    ])->and($parse[1]['signature'])->toBe(['vc_exp' => '1900000300', 'vc_sig' => $sig, 'vc_ip' => '1']);

    foreach (range(2, count($parse) - 1) as $index) {
        expect($parse[$index])->toBeNull("case {$index} must be refused");
    }
});

it('builds the renewal answer with exactly the contract fields', function (): void {
    $answer = playerRunScript()['answer'];
    $sig = str_repeat('ab', 32);
    $base = ['type' => 'videocore:player-renewal', 'version' => 1, 'request_id' => '6f1c2b8e-1d2a-4c3b-9e8f-0a1b2c3d4e5f', 'vc_exp' => '1900000300', 'vc_sig' => $sig];

    expect($answer[0])->toBe($base)
        ->and($answer[1])->toBe([...$base, 'vc_ip' => '1'])
        ->and($answer[2])->toBeNull()
        ->and($answer[3])->toBeNull()
        ->and($answer[4])->toBeNull()
        ->and($answer[5])->toBeNull();
});

it('builds the declined answer with exactly the contract keys, and nothing for a malformed request id', function (): void {
    $declined = playerRunScript()['declined'];

    expect($declined[0])->toBe(['type' => 'videocore:player-renewal', 'version' => 1, 'request_id' => '6f1c2b8e-1d2a-4c3b-9e8f-0a1b2c3d4e5f', 'declined' => true])
        ->and($declined[1])->toBeNull()
        ->and($declined[2])->toBeNull();
});

it('posts the declined answer on every renewal failure path', function (): void {
    expect(substr_count(PlayerScript::source(), 'decline(player, requestId);'))->toBe(2);
});

/**
 * Runs the retry helpers of player.cjs under node with a fake clock and returns the scenario results.
 *
 * @return array<string, mixed>
 */
function playerRunRetryScenarios(): array
{
    $script = <<<'JS_WRAP'
    const p = require(process.argv[1]);
    const ORIGIN = 'https://app.videocore.test';
    const ID = '0198c7a2-0000-7000-8000-000000000001';
    const REQ = '6f1c2b8e-1d2a-4c3b-9e8f-0a1b2c3d4e5f';
    const SIG = 'ab'.repeat(32);
    const ok = { url: ORIGIN + '/embed/' + ID, origin: ORIGIN, videoId: ID, signature: { vc_exp: '1900000300', vc_sig: SIG } };
    const throttled = (retryAfter) => ({ key: 'throttled', kind: 'throttled', retryAfter });
    const transient = { key: 'unavailable', kind: 'transient' };
    const gone = { key: 'access_lost', kind: 'final' };

    async function scenario(results, opts = {}) {
      let clock = 0;
      const waits = [];
      const timers = new Map();
      let nextId = 1;
      const queue = [...results];
      const calls = [];
      const run = p.videoCorePlayerRunWithRetry((maxMs) => {
        calls.push(maxMs);
        const next = queue.shift();
        return next && next.ok ? Promise.resolve(next.ok) : Promise.reject(next);
      }, {
        budgetMs: opts.budgetMs ?? null,
        now: () => clock,
        random: () => 0,
        setTimer: (fn, ms) => { const id = nextId++; waits.push(ms); timers.set(id, fn); return id; },
        clearTimer: (id) => timers.delete(id),
      });
      let outcome = null;
      run.promise.then((v) => { outcome = { ok: v }; }, (e) => { outcome = { fail: e.key }; });
      for (let i = 0; i < 20; i++) {
        await new Promise((r) => setImmediate(r));
        const [id, fn] = [...timers.entries()][0] || [];
        if (id === undefined) { if (outcome) break; continue; }
        timers.delete(id);
        clock += waits[waits.length - 1] + (opts.attemptMs ?? 0);
        fn();
      }
      return { outcome: outcome && (outcome.ok ? 'ok' : outcome.fail), waits, attempts: calls.length, calls, timersLeft: timers.size, run };
    }

    (async () => {
      const strip = ({ run, ...rest }) => rest;
      const out = {
        retryThenSuccess: strip(await scenario([{ rej: 1 }, { ok }].map((r) => r.rej ? throttled('1') : r))),
        retryAfterHonoured: strip(await scenario([throttled('3'), { ok }])),
        retryAfterBounded: strip(await scenario([throttled('999'), { ok }])),
        retryAfterIgnored: [undefined, null, '', '0', '-2', '1.5', '1e3', 'abc', 'Wed, 21 Oct 2026 07:28:00 GMT', '1000'].map((v) => p.videoCorePlayerRetryDelayMs(v, () => 0)),
        jitter: [p.videoCorePlayerRetryDelayMs('2', () => 0), p.videoCorePlayerRetryDelayMs('2', () => 0.999), p.videoCorePlayerRetryDelayMs('10', () => 0.999)],
        capped: strip(await scenario([throttled('1'), throttled('1'), throttled('1'), { ok }])),
        budgetStops: strip(await scenario([throttled('8'), { ok }], { budgetMs: 8500 })),
        budgetAllowsShort: strip(await scenario([throttled('2'), { ok }], { budgetMs: 8500 })),
        budgetSlowAttempts: strip(await scenario([throttled('1'), throttled('1'), { ok }], { budgetMs: 8500, attemptMs: 6000 })),
        nonRetryable: strip(await scenario([gone, { ok }])),
        transientOnce: strip(await scenario([transient, { ok }])),
        transientTwice: strip(await scenario([transient, transient, { ok }])),
        transientThenThrottled: strip(await scenario([transient, throttled('1'), { ok }])),
        renewalOk: p.videoCorePlayerRenewalFromParsed(ok, { origin: ORIGIN, videoId: ID }, REQ),
        renewalWrongOrigin: p.videoCorePlayerRenewalFromParsed({ ...ok, origin: 'https://evil.example' }, { origin: ORIGIN, videoId: ID }, REQ),
        renewalWrongVideo: p.videoCorePlayerRenewalFromParsed({ ...ok, videoId: '0198c7a2-0000-7000-8000-000000000002' }, { origin: ORIGIN, videoId: ID }, REQ),
        renewalBadRequestId: p.videoCorePlayerRenewalFromParsed(ok, { origin: ORIGIN, videoId: ID }, 'x'),
        retriedUrlParsed: [
          p.videoCorePlayerParseSignedUrl('https://user:pw@app.videocore.test/embed/' + ID + '?vc_exp=1900000300&vc_sig=' + SIG),
          p.videoCorePlayerParseSignedUrl('http://app.videocore.test/embed/' + ID + '?vc_exp=1900000300&vc_sig=' + SIG),
        ],
      };
      const cancelled = await scenario([throttled('5'), { ok }]);
      out.cancelTimersLeftBefore = cancelled.timersLeft;
      const holder = {};
      let cleared = 0;
      const run = p.videoCorePlayerRunWithRetry(() => Promise.reject(throttled('5')), {
        setTimer: () => 7, clearTimer: (id) => { cleared = id; },
      });
      let cancelKey = null;
      run.promise.catch((e) => { cancelKey = e.key; });
      await new Promise((r) => setImmediate(r));
      run.cancel();
      await new Promise((r) => setImmediate(r));
      out.cancel = { cleared, cancelKey };
      console.log(JSON.stringify(out));
    })();
    JS_WRAP;

    $process = new Process(['node', '-e', $script, '--', PlayerScript::path()]);
    $process->mustRun();

    return json_decode(trim($process->getOutput()), true, flags: JSON_THROW_ON_ERROR);
}

it('retries a throttled answer and succeeds, honouring a bounded Retry-After', function (): void {
    $r = playerRunRetryScenarios();

    expect($r['retryThenSuccess'])->toMatchArray(['outcome' => 'ok', 'attempts' => 2, 'waits' => [1000]])
        ->and($r['retryAfterHonoured'])->toMatchArray(['outcome' => 'ok', 'waits' => [3000]])
        ->and($r['retryAfterBounded'])->toMatchArray(['outcome' => 'ok', 'waits' => [10000]])
        ->and($r['retryAfterIgnored'])->toBe([2000, 2000, 2000, 2000, 2000, 2000, 2000, 2000, 2000, 2000])
        ->and($r['jitter'])->toBe([2000, 2249, 10000]);
});

it('stops after three attempts in total', function (): void {
    $r = playerRunRetryScenarios();

    expect($r['capped'])->toMatchArray(['outcome' => 'throttled', 'attempts' => 3, 'waits' => [1000, 1000]]);
});

it('keeps a renewal inside its time budget', function (): void {
    $r = playerRunRetryScenarios();

    expect($r['budgetStops'])->toMatchArray(['outcome' => 'throttled', 'attempts' => 1, 'waits' => []])
        ->and($r['budgetAllowsShort'])->toMatchArray(['outcome' => 'ok', 'attempts' => 2, 'waits' => [2000]])
        ->and($r['budgetSlowAttempts']['attempts'])->toBe(2)
        ->and($r['budgetSlowAttempts']['outcome'])->toBe('throttled')
        ->and($r['budgetSlowAttempts']['calls'][0])->toBe(8500)
        ->and($r['budgetSlowAttempts']['calls'][1])->toBe(1500);
});

it('declines at once on an error that is not retryable', function (): void {
    $r = playerRunRetryScenarios();

    expect($r['nonRetryable'])->toMatchArray(['outcome' => 'access_lost', 'attempts' => 1, 'waits' => []]);
});

it('retries a network error or a 5xx exactly once', function (): void {
    $r = playerRunRetryScenarios();

    expect($r['transientOnce'])->toMatchArray(['outcome' => 'ok', 'attempts' => 2, 'waits' => [500]])
        ->and($r['transientTwice'])->toMatchArray(['outcome' => 'unavailable', 'attempts' => 2])
        ->and($r['transientThenThrottled'])->toMatchArray(['outcome' => 'ok', 'attempts' => 3]);
});

it('still applies the origin, video and shape checks to a retried answer', function (): void {
    $r = playerRunRetryScenarios();

    expect($r['renewalOk']['vc_sig'])->toBe(str_repeat('ab', 32))
        ->and($r['renewalWrongOrigin'])->toBeNull()
        ->and($r['renewalWrongVideo'])->toBeNull()
        ->and($r['renewalBadRequestId'])->toBeNull()
        ->and($r['retriedUrlParsed'])->toBe([null, null]);
});

it('clears the pending retry timer when cancelled', function (): void {
    $r = playerRunRetryScenarios();

    expect($r['cancel'])->toBe(['cleared' => 7, 'cancelKey' => 'cancelled']);
});
