<?php

declare(strict_types=1);

use Core45\VideoCore\Uploads\UploadWidgetOrigin;

beforeEach(function (): void {
    config(['videocore.url' => 'https://app.videocore.test']);
});

it('accepts an https widget URL on the configured host under /upload-widget/', function (string $url): void {
    expect(UploadWidgetOrigin::isWidgetUrlOnConfiguredOrigin($url))->toBeTrue();
})->with([
    'with code fragment' => ['https://app.videocore.test/upload-widget/abc#code=1'],
    'upper-case host' => ['https://APP.videocore.test/upload-widget/abc'],
    'explicit default port' => ['https://app.videocore.test:443/upload-widget/abc'],
]);

it('refuses parser-mismatch and wrong-target widget URLs', function (string $url): void {
    expect(UploadWidgetOrigin::isWidgetUrlOnConfiguredOrigin($url))->toBeFalse();
})->with([
    'backslash before at-sign' => ['https://evil.example\\@app.videocore.test/upload-widget/x#code=1'],
    'userinfo' => ['https://user:pass@app.videocore.test/upload-widget/x'],
    'userinfo only user' => ['https://evil.example@app.videocore.test/upload-widget/x'],
    'backslash in path' => ['https://app.videocore.test/upload-widget\\..\\x'],
    'newline' => ["https://app.videocore.test/upload-widget/x\n"],
    'tab' => ["https://app.videocore.test/upload-widget/\tx"],
    'null byte' => ["https://app.videocore.test/upload-widget/x\0"],
    'space' => ['https://app.videocore.test/upload-widget/ x'],
    'http' => ['http://app.videocore.test/upload-widget/x'],
    'javascript scheme' => ['javascript:alert(1)'],
    'other host' => ['https://evil.example/upload-widget/x'],
    'look-alike host' => ['https://app.videocore.test.evil.example/upload-widget/x'],
    'other port' => ['https://app.videocore.test:8443/upload-widget/x'],
    'other path' => ['https://app.videocore.test/admin/x'],
    'path without trailing segment' => ['https://app.videocore.test/upload-widget'],
    'empty' => [''],
]);

it('refuses everything when the configured URL is not https', function (): void {
    config(['videocore.url' => 'http://app.videocore.test']);

    expect(UploadWidgetOrigin::isWidgetUrlOnConfiguredOrigin('https://app.videocore.test/upload-widget/x'))->toBeFalse();
});
