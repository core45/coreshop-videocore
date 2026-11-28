<?php

declare(strict_types=1);

use Core45\VideoCore\Embed\VideoCoreUrl;

const URL_TEST_BASE = 'https://app.videocore.example';
const URL_TEST_ID = '0198c7a2-0000-7000-8000-000000000001';
const URL_TEST_OTHER_ID = '0198c7a2-0000-7000-8000-000000000002';

it('recognises embed urls of the configured host', function (string $input, string $canonical): void {
    $url = VideoCoreUrl::tryParse($input, URL_TEST_BASE);

    expect($url)->not->toBeNull()
        ->and($url->videoId())->toBe(URL_TEST_ID)
        ->and($url->canonical())->toBe($canonical);
})->with([
    'plain' => ['https://app.videocore.example/embed/'.URL_TEST_ID, 'https://app.videocore.example/embed/'.URL_TEST_ID],
    'whitespace' => ['  https://app.videocore.example/embed/'.URL_TEST_ID."\n", 'https://app.videocore.example/embed/'.URL_TEST_ID],
    'upper-case host' => ['https://APP.VideoCore.example/embed/'.URL_TEST_ID, 'https://app.videocore.example/embed/'.URL_TEST_ID],
    'html-escaped ampersand' => [
        'https://app.videocore.example/embed/'.URL_TEST_ID.'?autoplay=1&amp;mute=1',
        'https://app.videocore.example/embed/'.URL_TEST_ID.'?autoplay=1&mute=1',
    ],
    'options reordered' => [
        'https://app.videocore.example/embed/'.URL_TEST_ID.'?loop=1&mute=1&autoplay=1',
        'https://app.videocore.example/embed/'.URL_TEST_ID.'?autoplay=1&mute=1&loop=1',
    ],
    'disabled option dropped' => [
        'https://app.videocore.example/embed/'.URL_TEST_ID.'?autoplay=0&loop=1',
        'https://app.videocore.example/embed/'.URL_TEST_ID.'?loop=1',
    ],
    'signature stripped' => [
        'https://app.videocore.example/embed/'.URL_TEST_ID.'?vc_exp=1900000000&vc_sig='.str_repeat('a', 64).'&vc_ip=1&mute=1',
        'https://app.videocore.example/embed/'.URL_TEST_ID.'?mute=1',
    ],
    'unknown parameter dropped' => [
        'https://app.videocore.example/embed/'.URL_TEST_ID.'?utm=x&mute=1#top',
        'https://app.videocore.example/embed/'.URL_TEST_ID.'?mute=1',
    ],
]);

it('rejects everything else', function (?string $input): void {
    expect(VideoCoreUrl::tryParse($input, URL_TEST_BASE))->toBeNull();
})->with([
    'null' => [null],
    'empty' => [''],
    'another host' => ['https://evil.test/embed/'.URL_TEST_ID],
    'look-alike suffix' => ['https://app.videocore.example.evil.test/embed/'.URL_TEST_ID],
    'look-alike prefix' => ['https://evilapp.videocore.example/embed/'.URL_TEST_ID],
    'subdomain' => ['https://sub.app.videocore.example/embed/'.URL_TEST_ID],
    'userinfo trick' => ['https://app.videocore.example@evil.test/embed/'.URL_TEST_ID],
    'userinfo on right host' => ['https://user@app.videocore.example/embed/'.URL_TEST_ID],
    'backslash trick' => ['https://evil.test\\@app.videocore.example/embed/'.URL_TEST_ID],
    'http' => ['http://app.videocore.example/embed/'.URL_TEST_ID],
    'other port' => ['https://app.videocore.example:8443/embed/'.URL_TEST_ID],
    'protocol relative' => ['//app.videocore.example/embed/'.URL_TEST_ID],
    'upper-case uuid' => ['https://app.videocore.example/embed/'.strtoupper(URL_TEST_ID)],
    'short uuid' => ['https://app.videocore.example/embed/abc'],
    'extra segment' => ['https://app.videocore.example/embed/'.URL_TEST_ID.'/x'],
    'trailing slash' => ['https://app.videocore.example/embed/'.URL_TEST_ID.'/'],
    'prefix segment' => ['https://app.videocore.example/x/embed/'.URL_TEST_ID],
    'wrong route' => ['https://app.videocore.example/watch/'.URL_TEST_ID],
    'javascript' => ['javascript:alert(1)'],
    'data' => ['data:text/html,<script>alert(1)</script>'],
]);

it('accepts the configured non-default port only', function (): void {
    $base = 'https://app.videocore.example:8443';

    expect(VideoCoreUrl::tryParse('https://app.videocore.example:8443/embed/'.URL_TEST_ID, $base)?->videoId())->toBe(URL_TEST_ID)
        ->and(VideoCoreUrl::tryParse('https://app.videocore.example/embed/'.URL_TEST_ID, $base))->toBeNull();
});

it('accepts an explicit default port', function (): void {
    expect(VideoCoreUrl::tryParse('https://app.videocore.example:443/embed/'.URL_TEST_ID, URL_TEST_BASE)?->canonical())
        ->toBe('https://app.videocore.example/embed/'.URL_TEST_ID);
});

it('rejects everything when the base url is unusable', function (): void {
    expect(VideoCoreUrl::tryParse('https://app.videocore.example/embed/'.URL_TEST_ID, ''))->toBeNull();
});

it('appends signature parameters for immediate use', function (): void {
    $url = VideoCoreUrl::tryParse('https://app.videocore.example/embed/'.URL_TEST_ID.'?mute=1&vc_sig=old', URL_TEST_BASE);
    $signed = $url->withSignature(['vc_exp' => '1900000000', 'vc_sig' => str_repeat('b', 64), 'vc_ip' => '1']);

    expect($signed)->toBe('https://app.videocore.example/embed/'.URL_TEST_ID.'?mute=1&vc_exp=1900000000&vc_sig='.str_repeat('b', 64).'&vc_ip=1')
        ->and($url->canonical())->not->toContain('vc_');
});

it('extracts every video id from a stored blob', function (): void {
    $blob = <<<'HTML'
    <p>Intro https://app.videocore.example/embed/0198c7a2-0000-7000-8000-000000000001.</p>
    <iframe src="https://app.videocore.example/embed/0198c7a2-0000-7000-8000-000000000002?autoplay=1&amp;vc_sig=x" title="a"></iframe>
    <iframe src='https://APP.videocore.example/embed/0198c7a2-0000-7000-8000-000000000001'></iframe>
    <a href="https://evil.test/embed/0198c7a2-0000-7000-8000-000000000003">no</a>
    <a href="https://app.videocore.example.evil.test/embed/0198c7a2-0000-7000-8000-000000000004">no</a>
    HTML;

    expect(VideoCoreUrl::extractVideoIds($blob, URL_TEST_BASE))->toBe([URL_TEST_ID, URL_TEST_OTHER_ID])
        ->and(VideoCoreUrl::extractVideoIds('nothing here', URL_TEST_BASE))->toBe([])
        ->and(VideoCoreUrl::extractVideoIds(null, URL_TEST_BASE))->toBe([]);
});
