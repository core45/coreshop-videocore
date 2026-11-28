<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Embed\EmbedSigning;
use Core45\VideoCore\Enums\SignMode;
use Core45\VideoCore\Testing\FakeVideoCoreApi;

it('reads the configured mode and treats anything unknown as auto', function (mixed $value, SignMode $expected): void {
    expect(SignMode::fromConfig($value))->toBe($expected);
})->with([
    ['auto', SignMode::Auto],
    ['local', SignMode::Local],
    ['server', SignMode::Server],
    [' SERVER ', SignMode::Server],
    ['remote', SignMode::Auto],
    ['', SignMode::Auto],
    [null, SignMode::Auto],
    [true, SignMode::Auto],
]);

it('defaults to auto in the shipped config', function (): void {
    expect(config('videocore.sign.mode'))->toBe('auto');
});

it('resolves the way a signature is made and whether the player offers level 2', function (string $mode, ?string $secret, ?SignMode $effective, bool $offered): void {
    config(['videocore.sign.mode' => $mode, 'videocore.embed_secret' => $secret]);
    $signing = new EmbedSigning(new FakeVideoCoreApi);

    expect($signing->effectiveMode())->toBe($effective)->and($signing->isOffered())->toBe($offered);
})->with([
    'auto with secret' => ['auto', 'vcsk_x', SignMode::Local, true],
    'auto without secret' => ['auto', null, SignMode::Server, false],
    'auto blank secret' => ['auto', '  ', SignMode::Server, false],
    'local with secret' => ['local', 'vcsk_x', SignMode::Local, true],
    'local without secret' => ['local', null, null, false],
    'server with secret' => ['server', 'vcsk_x', SignMode::Server, true],
    'server without secret' => ['server', null, SignMode::Server, true],
    'unknown without secret' => ['nonsense', null, SignMode::Server, false],
    'unknown with secret' => ['nonsense', 'vcsk_x', SignMode::Local, true],
]);

it('returns the same SignedEmbed shape from both signers', function (): void {
    CarbonImmutable::setTestNow('2026-11-22T14:00:00Z');
    $fake = new FakeVideoCoreApi;
    $account = FakeVideoCoreApi::defaultAccountData();
    $fake->seedAccount(['api_key' => [...$account['api_key'], 'abilities' => ['embed:sign']]]);
    $fake->seedVideo(['id' => '0198c7a2-0000-7000-8000-000000000001']);
    $fake->seedRule('0198c7a2-0000-7000-8000-000000000001', 'https://shop.example');
    app()->instance(VideoCoreApi::class, $fake);

    config(['videocore.sign.mode' => 'local', 'videocore.embed_secret' => 'vcsk_x']);
    $local = resolve(EmbedSigning::class)->sign('0198c7a2-0000-7000-8000-000000000001', 'https://shop.example', '203.0.113.9');
    config(['videocore.sign.mode' => 'server']);
    $server = resolve(EmbedSigning::class)->sign('0198c7a2-0000-7000-8000-000000000001', 'https://shop.example', '203.0.113.9');

    expect($local->expires)->toBe($server->expires)
        ->and($local->boundToAddress)->toBeTrue()->and($server->boundToAddress)->toBeTrue()
        ->and(array_keys($local->toQuery()))->toBe(array_keys($server->toQuery()))
        ->and($server->signature)->toMatch('/^[0-9a-f]{64}$/');

    CarbonImmutable::setTestNow();
});
