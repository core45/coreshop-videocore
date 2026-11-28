<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Core45\VideoCore\Api\Reason;
use Core45\VideoCore\Exceptions\VideoCoreApiException;
use Core45\VideoCore\Exceptions\VideoCoreUnavailable;
use Core45\VideoCore\Testing\FakeVideoCoreApi;

const SIGN_FAKE_VIDEO = '0198c7a2-0000-7000-8000-000000000001';

function signCapableFake(string $state = 'ready', bool $embedEnabled = true, bool $rule = true): FakeVideoCoreApi
{
    $account = FakeVideoCoreApi::defaultAccountData();
    $fake = new FakeVideoCoreApi;
    $fake->seedAccount(['api_key' => [...$account['api_key'], 'abilities' => [...$account['api_key']['abilities'], 'embed:sign']]]);
    $fake->seedVideo(['id' => SIGN_FAKE_VIDEO, 'state' => $state, 'embed' => ['enabled' => $embedEnabled, 'mute' => true]]);

    if ($rule) {
        $fake->seedRule(SIGN_FAKE_VIDEO, 'https://shop.example');
    }

    return $fake;
}

function expectSignRefusal(Closure $call, string $reason, ?int $status = null): void
{
    try {
        $call();
        test()->fail('Expected '.$reason.'.');
    } catch (VideoCoreApiException $exception) {
        expect($exception->reason)->toBe($reason);

        if ($status !== null) {
            expect($exception->status)->toBe($status);
        }
    }
}

it('signs for an allowed origin, normalises it and carries the stored player options', function (): void {
    CarbonImmutable::setTestNow('2026-11-22T14:00:00Z');
    $fake = signCapableFake();

    $signed = $fake->signEmbed(SIGN_FAKE_VIDEO, 'https://SHOP.example/');

    expect($signed->origin)->toBe('https://shop.example')
        ->and($signed->addressBound)->toBeFalse()
        ->and($signed->embedUrl)->toStartWith(FakeVideoCoreApi::BASE_URL.'/embed/'.SIGN_FAKE_VIDEO.'?mute=1&vc_exp='.(CarbonImmutable::now()->getTimestamp() + 300).'&vc_sig=')
        ->and($signed->expiresAt->getTimestamp())->toBe(CarbonImmutable::now()->getTimestamp() + 300);

    CarbonImmutable::setTestNow();
});

it('binds the signature to a canonical visitor address and honours the lifetime', function (): void {
    $signed = signCapableFake()->signEmbed(SIGN_FAKE_VIDEO, 'https://shop.example', '::ffff:203.0.113.9', 60);

    expect($signed->addressBound)->toBeTrue()
        ->and($signed->embedUrl)->toEndWith('&vc_ip=1')
        ->and($signed->expiresAt->getTimestamp() - CarbonImmutable::now()->getTimestamp())->toBeBetween(59, 61);
});

it('creates the account signing secret on first use, so require_signed_embed is then accepted', function (): void {
    $fake = signCapableFake();

    expectSignRefusal(fn () => $fake->updateVideo(SIGN_FAKE_VIDEO, ['embed' => ['require_signed_embed' => true]]), Reason::SigningSecretMissing);

    $fake->signEmbed(SIGN_FAKE_VIDEO, 'https://shop.example');

    expect($fake->updateVideo(SIGN_FAKE_VIDEO, ['embed' => ['require_signed_embed' => true]])->embed->requireSignedEmbed)->toBeTrue();
});

it('refuses in the contract order and with the contract reasons', function (): void {
    $withoutAbility = new FakeVideoCoreApi;
    $withoutAbility->seedVideo(['id' => SIGN_FAKE_VIDEO]);
    expectSignRefusal(fn () => $withoutAbility->signEmbed(SIGN_FAKE_VIDEO, 'https://shop.example'), Reason::AbilityMissing, 403);

    $fake = signCapableFake();
    expectSignRefusal(fn () => $fake->signEmbed('0198c7a2-0000-7000-8000-0000000000aa', 'https://shop.example'), Reason::VideoNotFound, 404);
    expectSignRefusal(fn () => $fake->signEmbed('NOT-A-UUID', 'https://shop.example'), Reason::VideoNotFound, 404);
    expectSignRefusal(fn () => signCapableFake('deleted')->signEmbed(SIGN_FAKE_VIDEO, 'https://shop.example'), Reason::AlreadyDeleted, 409);
    expectSignRefusal(fn () => signCapableFake(embedEnabled: false)->signEmbed(SIGN_FAKE_VIDEO, 'https://shop.example'), Reason::EmbeddingDisabled, 409);
    expectSignRefusal(fn () => $fake->signEmbed(SIGN_FAKE_VIDEO, 'http://shop.example'), Reason::InvalidOrigin, 422);
    expectSignRefusal(fn () => $fake->signEmbed(SIGN_FAKE_VIDEO, 'https://shop.example/path'), Reason::InvalidOrigin, 422);
    expectSignRefusal(fn () => $fake->signEmbed(SIGN_FAKE_VIDEO, 'https://other.example'), Reason::OriginNotAllowed, 422);
    expectSignRefusal(fn () => signCapableFake(rule: false)->signEmbed(SIGN_FAKE_VIDEO, 'https://shop.example'), Reason::OriginNotAllowed, 422);
});

it('checks the body before the embedding switch and the origin rules', function (): void {
    $fake = signCapableFake(embedEnabled: false);

    foreach ([
        ['', null, null, 'origin'],
        [str_repeat('a', 256), null, null, 'origin'],
        ['https://shop.example', 'not-an-ip', null, 'visitor_ip'],
        ['https://shop.example', 'fe80::1%eth0', null, 'visitor_ip'],
        ['https://shop.example', null, 0, 'lifetime_seconds'],
        ['https://shop.example', null, 301, 'lifetime_seconds'],
    ] as [$origin, $ip, $lifetime, $field]) {
        try {
            $fake->signEmbed(SIGN_FAKE_VIDEO, $origin, $ip, $lifetime);
            test()->fail('Expected validation_failed for '.$field);
        } catch (VideoCoreApiException $exception) {
            expect($exception->reason)->toBe(Reason::ValidationFailed)->and(array_keys($exception->errors))->toBe([$field]);
        }
    }
});

it('records the call and lets a queued failure come first', function (): void {
    $fake = signCapableFake();
    $fake->failNextAsUnavailable();

    expect(fn () => $fake->signEmbed(SIGN_FAKE_VIDEO, 'https://shop.example', '203.0.113.9'))->toThrow(VideoCoreUnavailable::class);

    $fake->assertCalled('signEmbed', 1);
    expect($fake->calls('signEmbed')[0]['arguments']['visitorIp'])->toBe('203.0.113.9');
});
