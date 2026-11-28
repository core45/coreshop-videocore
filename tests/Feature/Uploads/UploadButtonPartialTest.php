<?php

declare(strict_types=1);

use Core45\VideoCore\Tests\Feature\VideoCoreFixtures;
use Core45\VideoCore\Uploads\UploadScript;

function uploadsRenderButton(bool $manage): string
{
    test()->actingAs(VideoCoreFixtures::admin($manage));

    return view('videocore::admin.uploads.button')->render();
}

it('renders the button, modal and script for a manage user', function (): void {
    config(['videocore.url' => 'https://app.videocore.test', 'videocore.api_key' => 'k']);

    $html = uploadsRenderButton(true);

    expect($html)->toContain('data-target="#videocore-upload-modal"')
        ->toContain(__('videocore::uploads.button'))
        ->toContain('id="videocore-upload-modal"')
        ->toContain('videoCoreUploadAcceptMessage')
        ->toContain(route('videocore.api.uploads.ticket', absolute: false))
        ->toContain(route('videocore.api.uploads.completed', absolute: false))
        ->not->toContain('<iframe')
        ->not->toMatch('~https?://[^\s"\']*upload-widget/~');
});

it('renders nothing for a user without videocore_manage', function (): void {
    config(['videocore.url' => 'https://app.videocore.test', 'videocore.api_key' => 'k']);

    expect(trim(uploadsRenderButton(false)))->toBe('');
});

it('renders a disabled button with a hint when VideoCore is not configured', function (): void {
    config(['videocore.url' => null, 'videocore.api_key' => null]);

    $html = uploadsRenderButton(true);

    expect($html)->toContain('disabled')
        ->toContain(e(__('videocore::uploads.not_configured_hint')))
        ->not->toContain('videocore-upload-modal')
        ->not->toContain('<script');
});

it('ships the same script file the filter test runs', function (): void {
    config(['videocore.url' => 'https://app.videocore.test', 'videocore.api_key' => 'k']);

    expect(uploadsRenderButton(true))->toContain(UploadScript::source())
        ->and(UploadScript::path())->toEndWith('upload-modal.cjs');
});

it('has the same reason keys in English and Polish', function (): void {
    $en = require dirname(__DIR__, 3).'/resources/lang/en/uploads.php';
    $pl = require dirname(__DIR__, 3).'/resources/lang/pl/uploads.php';

    expect(array_keys($pl['reasons']))->toEqualCanonicalizing(array_keys($en['reasons']));
});

it('hands the modal a message for a widget page that never answers and for a limiter that is down', function (): void {
    config(['videocore.url' => 'https://app.videocore.test', 'videocore.api_key' => 'k']);

    $html = uploadsRenderButton(true);
    preg_match('/data-config="([^"]*)"/', $html, $matches);
    $config = json_decode(html_entity_decode($matches[1]), true, flags: JSON_THROW_ON_ERROR);

    expect($config['reasons'])->toHaveKeys(['widget_not_ready', 'rate_limiter_unavailable'])
        ->and($config['reasons']['widget_not_ready'])->toBe(__('videocore::uploads.reasons.widget_not_ready'))
        ->and($html)->toContain('widget_not_ready');
});
