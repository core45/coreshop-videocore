<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Core45\VideoCore\Api\Reason;
use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Data\SignedEmbedUrl;
use Core45\VideoCore\Embed\EmbedSigner;
use Core45\VideoCore\Player\PlayerView;
use Core45\VideoCore\Testing\FakeVideoCoreApi;
use Core45\VideoCore\Tests\Feature\Signing\SigningFixtures;
use Core45\VideoCore\Tests\TestCase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;

beforeEach(function (): void {
    config(['app.key' => 'base64:'.base64_encode(str_repeat('k', 32))]);
    Http::preventStrayRequests();
    SigningFixtures::configure(null);
    $this->travelTo(CarbonImmutable::createFromTimestamp(SigningFixtures::NOW));
});

/**
 * A fake VideoCore account whose key may sign, with the lesson video and the shop origin as an embed rule.
 */
function signingFake(bool $keyMaySign = true, bool $originIsRule = true): FakeVideoCoreApi
{
    $fake = new FakeVideoCoreApi;
    $account = FakeVideoCoreApi::defaultAccountData();
    $abilities = $keyMaySign ? [...$account['api_key']['abilities'], 'embed:sign'] : $account['api_key']['abilities'];
    $fake->seedAccount(['api_key' => [...$account['api_key'], 'abilities' => $abilities]]);
    $fake->seedVideo(['id' => SigningFixtures::VIDEO_ID, 'embed' => ['autoplay' => true]]);

    if ($originIsRule) {
        $fake->seedRule(SigningFixtures::VIDEO_ID, SigningFixtures::ORIGIN);
    }

    app()->instance(VideoCoreApi::class, $fake);

    return $fake;
}

/**
 * Asks the sign endpoint as a customer who owns the lesson; returns the response and the lesson's id.
 */
function signAsOwner(TestCase $test, ?string $stored = null): TestResponse
{
    $user = SigningFixtures::customer();
    $webinar = SigningFixtures::webinar($stored ?? SigningFixtures::videoUrl());
    SigningFixtures::grant($user, $webinar);

    return $test->actingAs($user)->postJson(SigningFixtures::signUrl(), ['type' => 'webinar', 'id' => $webinar->id, 'locale' => 'pl']);
}

it('signs locally in local mode and never calls the API', function (): void {
    config(['videocore.embed_secret' => SigningFixtures::SECRET, 'videocore.sign.mode' => 'local']);
    $fake = signingFake();

    $signed = new EmbedSigner(SigningFixtures::SECRET, fn (): int => SigningFixtures::NOW)->sign(SigningFixtures::VIDEO_ID, SigningFixtures::ORIGIN);

    signAsOwner($this)->assertOk()->assertExactJson([
        'url' => SigningFixtures::videoUrl().'?vc_exp='.$signed->expires.'&vc_sig='.$signed->signature,
        'expires' => SigningFixtures::NOW + 300,
    ]);
    $fake->assertNothingCalled();
});

it('asks VideoCore in server mode even when a local secret exists, sending the video id and the request origin', function (): void {
    config(['videocore.embed_secret' => SigningFixtures::SECRET, 'videocore.sign.mode' => 'server']);
    $fake = signingFake();

    $response = signAsOwner($this)->assertOk();

    $fake->assertCalled('signEmbed', 1);
    expect($fake->calls('signEmbed')[0]['arguments'])->toBe([
        'videoId' => SigningFixtures::VIDEO_ID,
        'origin' => SigningFixtures::ORIGIN,
        'visitorIp' => null,
        'lifetimeSeconds' => null,
    ])
        ->and($response->json('expires'))->toBe(SigningFixtures::NOW + 300)
        ->and($response->json('url'))->toMatch('#^'.preg_quote(SigningFixtures::videoUrl(), '#').'\?vc_exp='.(SigningFixtures::NOW + 300).'&vc_sig=[0-9a-f]{64}$#')
        ->and($response->headers->get('Cache-Control'))->toContain('no-store');
});

it('sends the viewer address to the server only when sign.bind_ip is on', function (bool $bind, ?string $expectedIp): void {
    config(['videocore.sign.mode' => 'server', 'videocore.sign.bind_ip' => $bind]);
    $fake = signingFake();

    $response = signAsOwner($this)->assertOk();

    expect($fake->calls('signEmbed')[0]['arguments']['visitorIp'])->toBe($expectedIp)
        ->and(str_contains((string) $response->json('url'), '&vc_ip=1'))->toBe($bind);
})->with(['bound' => [true, '127.0.0.1'], 'not bound' => [false, null]]);

it('signs locally in auto and in an unknown mode when a secret is set', function (string $mode): void {
    config(['videocore.embed_secret' => SigningFixtures::SECRET, 'videocore.sign.mode' => $mode]);
    $fake = signingFake();

    signAsOwner($this)->assertOk();

    $fake->assertNothingCalled();
})->with(['auto' => ['auto'], 'unknown' => ['sometimes']]);

it('refuses auto and an unknown mode without a secret as signing_disabled, without any API call, because the page does not offer signing', function (string $mode): void {
    config(['videocore.embed_secret' => null, 'videocore.sign.mode' => $mode]);
    $fake = signingFake();

    signAsOwner($this)->assertConflict()->assertExactJson(['code' => 'signing_disabled']);

    $fake->assertNothingCalled();
})->with(['auto' => ['auto'], 'unknown' => ['sometimes']]);

it('refuses local mode without a secret as signing_disabled and does not ask the server', function (): void {
    config(['videocore.sign.mode' => 'local']);
    $fake = signingFake();

    signAsOwner($this)->assertConflict()->assertExactJson(['code' => 'signing_disabled']);
    $fake->assertNothingCalled();
});

it('never calls the API for a customer without access', function (): void {
    config(['videocore.sign.mode' => 'server']);
    $fake = signingFake();
    $webinar = SigningFixtures::webinar(SigningFixtures::videoUrl());

    $this->actingAs(SigningFixtures::customer())
        ->postJson(SigningFixtures::signUrl(), ['type' => 'webinar', 'id' => $webinar->id, 'locale' => 'pl'])
        ->assertNotFound();

    $fake->assertNothingCalled();
});

it('never calls the API for a stored value that is not a VideoCore embed, nor for a request origin that is not configured', function (): void {
    config(['videocore.sign.mode' => 'server']);
    $fake = signingFake();

    signAsOwner($this, 'https://player.vimeo.com/video/123')->assertUnprocessable();

    config(['videocore.origins' => ['https://other.example']]);
    signAsOwner($this)->assertForbidden()->assertExactJson(['code' => 'origin_not_allowed']);

    $fake->assertNothingCalled();
});

it('renders the click-to-play placeholder only when signing is offered, otherwise the plain iframe', function (string $mode, ?string $secret, string $expectedMode): void {
    config(['videocore.sign.mode' => $mode, 'videocore.embed_secret' => $secret]);
    $webinar = SigningFixtures::webinar(SigningFixtures::videoUrl());
    $this->actingAs(SigningFixtures::customer());
    SigningFixtures::grant(auth()->user(), $webinar);

    expect(PlayerView::make('lesson', null, $webinar, 'pl')->mode)->toBe($expectedMode);
})->with([
    'auto without secret' => ['auto', null, 'plain'],
    'auto with secret' => ['auto', SigningFixtures::SECRET, 'placeholder'],
    'local without secret' => ['local', null, 'plain'],
    'server without secret' => ['server', null, 'placeholder'],
]);

it('maps each server failure to its status, code and translated message, with no fallback to local signing', function (Closure $arrange, int $status, string $code, string $messageKey): void {
    config(['videocore.embed_secret' => SigningFixtures::SECRET, 'videocore.sign.mode' => 'server']);
    $fake = signingFake();
    $arrange($fake);

    $response = signAsOwner($this)->assertStatus($status);

    expect($response->json())->toBe(['code' => $code, 'message' => __('videocore::player.'.$messageKey)])
        ->and($response->json('message'))->not->toBe('videocore::player.'.$messageKey)
        ->and($response->getContent())->not->toContain('vc_sig')->not->toContain(SigningFixtures::SECRET)->not->toContain('vcak_')
        ->and($response->headers->get('Cache-Control'))->toContain('no-store');
    $fake->assertCalled('signEmbed', 1);
})->with([
    'unreachable' => [fn (FakeVideoCoreApi $f) => $f->failNextAsUnavailable(), 503, 'unavailable', 'sign_unavailable'],
    'not configured' => [fn (FakeVideoCoreApi $f) => $f->failNextAsNotConfigured(), 503, 'unavailable', 'sign_unavailable'],
    'secret missing' => [fn (FakeVideoCoreApi $f) => $f->failNextWithReason(Reason::SigningSecretMissing), 409, 'signing_disabled', 'sign_secret'],
    'origin not allowed' => [fn (FakeVideoCoreApi $f) => $f->failNextWithReason(Reason::OriginNotAllowed), 403, 'origin_not_allowed', 'sign_origin'],
    'key lacks the ability' => [fn (FakeVideoCoreApi $f) => $f->failNextWithReason(Reason::AbilityMissing), 503, 'signing_key_forbidden', 'sign_key'],
    'signing unavailable' => [fn (FakeVideoCoreApi $f) => $f->failNextWithReason(Reason::SigningUnavailable), 503, 'unavailable', 'sign_unavailable'],
    'embedding disabled' => [fn (FakeVideoCoreApi $f) => $f->failNextWithReason(Reason::EmbeddingDisabled), 503, 'unavailable', 'sign_unavailable'],
    'server error' => [fn (FakeVideoCoreApi $f) => $f->failNextWithReason(Reason::ServerError), 503, 'unavailable', 'sign_unavailable'],
]);

it('answers a rate limited server with 429, the throttled code and Retry-After', function (): void {
    config(['videocore.sign.mode' => 'server']);
    $fake = signingFake();
    $fake->failNextWithReason(Reason::RateLimited, retryAfterSeconds: 7);

    $response = signAsOwner($this)->assertStatus(429);

    expect($response->json())->toBe(['code' => 'throttled', 'message' => __('videocore::player.throttled')])
        ->and($response->headers->get('Retry-After'))->toBe('7');
});

it('reports a key without embed:sign and an origin that is not a rule of the video through the real checks of the fake', function (bool $keyMaySign, bool $originIsRule, int $status, string $code): void {
    config(['videocore.sign.mode' => 'server']);
    signingFake($keyMaySign, $originIsRule);

    signAsOwner($this)->assertStatus($status)->assertJsonPath('code', $code);
})->with([
    'no ability' => [false, true, 503, 'signing_key_forbidden'],
    'origin not a rule' => [true, false, 403, 'origin_not_allowed'],
]);

it('logs only the reason and status of a server failure, never a signature, a URL or the key', function (): void {
    config(['videocore.embed_secret' => SigningFixtures::SECRET, 'videocore.sign.mode' => 'server']);
    $fake = signingFake();
    $fake->failNextWithReason(Reason::SigningUnavailable, 'secret vcsk_leak vc_sig=abc');
    $logged = [];
    Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged): void {
        $logged[] = $event;
    });

    signAsOwner($this)->assertStatus(503);

    $warnings = array_values(array_filter($logged, fn (MessageLogged $event): bool => $event->level === 'warning'));

    expect($warnings)->toHaveCount(1)
        ->and($warnings[0]->context)->toBe(['reason' => Reason::SigningUnavailable, 'status' => 503])
        ->and($warnings[0]->message)->not->toContain('vcsk_leak')->not->toContain('vc_sig');
});

it('treats a server answer that is not address-bound as a failure when the shop asked for binding', function (): void {
    config(['videocore.sign.mode' => 'server', 'videocore.sign.bind_ip' => true]);
    $mock = Mockery::mock(VideoCoreApi::class);
    $mock->shouldReceive('signEmbed')->once()->andReturn(new SignedEmbedUrl(
        SigningFixtures::videoUrl().'?vc_exp='.(SigningFixtures::NOW + 300).'&vc_sig='.str_repeat('a', 64),
        CarbonImmutable::createFromTimestampUTC(SigningFixtures::NOW + 300),
        SigningFixtures::ORIGIN,
        false,
    ));
    app()->instance(VideoCoreApi::class, $mock);

    signAsOwner($this)->assertStatus(503)->assertJsonPath('code', 'unavailable');
});

it('caps server signing shop-wide across customers and answers throttled with Retry-After before calling the API', function (): void {
    config(['videocore.sign.mode' => 'server', 'videocore.sign.server_per_minute' => 2]);
    $fake = signingFake();

    signAsOwner($this)->assertOk();
    signAsOwner($this)->assertOk();
    $refused = signAsOwner($this)->assertStatus(429)->assertExactJson(['code' => 'throttled']);

    expect((int) $refused->headers->get('Retry-After'))->toBeGreaterThanOrEqual(1)->toBeLessThanOrEqual(60)
        ->and($refused->headers->get('Cache-Control'))->toContain('no-store');
    $fake->assertCalled('signEmbed', 2);
});

it('applies no shop-wide cap to local signing, which makes no API call', function (): void {
    config(['videocore.embed_secret' => SigningFixtures::SECRET, 'videocore.sign.mode' => 'auto', 'videocore.sign.server_per_minute' => 1]);
    $fake = signingFake();

    signAsOwner($this)->assertOk();
    signAsOwner($this)->assertOk();
    signAsOwner($this)->assertOk();

    $fake->assertNothingCalled();
});

it('never spends the shop-wide budget on a customer without access', function (): void {
    config(['videocore.sign.mode' => 'server', 'videocore.sign.server_per_minute' => 1]);
    $fake = signingFake();
    $webinar = SigningFixtures::webinar(SigningFixtures::videoUrl());
    $outsider = SigningFixtures::customer();

    foreach (range(1, 3) as $attempt) {
        $this->actingAs($outsider)
            ->postJson(SigningFixtures::signUrl(), ['type' => 'webinar', 'id' => $webinar->id, 'locale' => 'pl'])
            ->assertNotFound();
    }

    signAsOwner($this)->assertOk();
    $fake->assertCalled('signEmbed', 1);
});
