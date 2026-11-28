<?php

declare(strict_types=1);

use Core45\VideoCore\Support\ConnectionLinks;
use Core45\VideoCore\Tests\Feature\VideoCoreFixtures as Fixtures;

beforeEach(function (): void {
    Fixtures::configure();
});

it('returns an https link on the configured VideoCore host, parsed', function (): void {
    expect(ConnectionLinks::sameSiteUrl(Fixtures::URL.'/billing?tab=plan'))->toBe(Fixtures::URL.'/billing?tab=plan')
        ->and(ConnectionLinks::sameSiteUrl('https://APP.videocore.example./billing'))->not->toBeNull();
});

it('refuses a link that a browser would read as another host or that is not https', function (string $candidate): void {
    expect(ConnectionLinks::sameSiteUrl($candidate))->toBeNull();
})->with([
    'backslash before the host' => ['https://evil.example\\@app.videocore.example/x'],
    'userinfo' => ['https://evil.example@app.videocore.example/x'],
    'plain http' => ['http://app.videocore.example/billing'],
    'another host' => ['https://evil.example/billing'],
    'host suffix' => ['https://app.videocore.example.evil.example/billing'],
    'control character' => ["https://app.videocore.example/x\ny"],
    'javascript scheme' => ['javascript://app.videocore.example/%0aalert(1)'],
]);

it('refuses every link when the panel URL is not configured', function (): void {
    config(['videocore.url' => null]);

    expect(ConnectionLinks::sameSiteUrl(Fixtures::URL.'/billing'))->toBeNull();
});
