<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Core45\VideoCore\Embed\EmbedSigner;
use Core45\VideoCore\Tests\Feature\Player\PlayerFixtures;
use Core45\VideoCore\Tests\TestCase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;

beforeEach(function (): void {
    Http::preventStrayRequests();
    PlayerFixtures::configure();
    $this->travelTo(CarbonImmutable::createFromTimestamp(PlayerFixtures::NOW));
});

/**
 * @param  array<string, mixed>  $body
 */
function playerSign(TestCase $test, array $body): TestResponse
{
    return $test->postJson(PlayerFixtures::signUrl(), $body);
}

function playerExpectedUrl(string $videoId = PlayerFixtures::VIDEO_ID, string $options = ''): string
{
    $signed = new EmbedSigner(PlayerFixtures::SECRET, fn (): int => PlayerFixtures::NOW)->sign($videoId, PlayerFixtures::ORIGIN);

    return PlayerFixtures::videoUrl($videoId).'?'.($options !== '' ? $options.'&' : '').'vc_exp='.$signed->expires.'&vc_sig='.$signed->signature;
}

it('answers a guest with 401 like the other customer routes', function (): void {
    $webinar = PlayerFixtures::webinar(PlayerFixtures::videoUrl());

    playerSign($this, ['type' => 'webinar', 'id' => $webinar, 'locale' => 'pl'])->assertUnauthorized();
});

it('signs the stored video for the owner of the webinar, verifiable with the same inputs', function (): void {
    $user = PlayerFixtures::customer();
    $webinar = PlayerFixtures::webinar(PlayerFixtures::videoUrl(suffix: '?autoplay=1&vc_exp=1&vc_sig=stale'));
    PlayerFixtures::grant($user, $webinar);

    $response = playerSign($this->actingAs($user), ['type' => 'webinar', 'id' => $webinar, 'locale' => 'pl'])
        ->assertOk()
        ->assertExactJson(['url' => playerExpectedUrl(options: 'autoplay=1'), 'expires' => PlayerFixtures::NOW + 300]);

    expect($response->headers->get('Cache-Control'))->toContain('no-store')->toContain('private')
        ->and($response->json('url'))->not->toContain('vc_ip');
});

it('answers a webinar the customer does not own exactly like a webinar that does not exist', function (): void {
    // Production rendering: without debug traces the two bodies must be byte for byte the same.
    config(['app.debug' => false]);
    $user = PlayerFixtures::customer();
    $someoneElse = PlayerFixtures::customer();
    $webinar = PlayerFixtures::webinar(PlayerFixtures::videoUrl());
    PlayerFixtures::grant($someoneElse, $webinar);

    $notOwned = playerSign($this->actingAs($user), ['type' => 'webinar', 'id' => $webinar, 'locale' => 'pl'])->assertNotFound();
    $missing = playerSign($this->actingAs($user), ['type' => 'webinar', 'id' => 999_999, 'locale' => 'pl'])->assertNotFound();

    expect($notOwned->getContent())->toBe($missing->getContent());
});

it('resolves a part and an element to their webinar and applies its rule', function (string $type): void {
    $owner = PlayerFixtures::customer();
    $stranger = PlayerFixtures::customer();
    $webinar = PlayerFixtures::webinar(null);
    $part = PlayerFixtures::part($webinar, PlayerFixtures::videoUrl());
    $element = PlayerFixtures::element($part, PlayerFixtures::videoUrl());
    PlayerFixtures::grant($owner, $webinar);
    $id = $type === 'part' ? $part : $element;

    playerSign($this->actingAs($owner), ['type' => $type, 'id' => $id, 'locale' => 'pl'])
        ->assertOk()->assertJsonPath('url', playerExpectedUrl());
    playerSign($this->actingAs($stranger), ['type' => $type, 'id' => $id, 'locale' => 'pl'])->assertNotFound();
})->with(['part', 'element']);

it('refuses the next call once access was revoked', function (): void {
    $user = PlayerFixtures::customer();
    $webinar = PlayerFixtures::webinar(PlayerFixtures::videoUrl());
    PlayerFixtures::grant($user, $webinar);
    $body = ['type' => 'webinar', 'id' => $webinar, 'locale' => 'pl'];

    playerSign($this->actingAs($user), $body)->assertOk();
    PlayerFixtures::revoke($user, $webinar);
    playerSign($this->actingAs($user), $body)->assertNotFound();
});

it('refuses a stored URL that is not a VideoCore embed, and an empty one, without signing', function (?string $stored, string $code): void {
    $user = PlayerFixtures::customer();
    $webinar = PlayerFixtures::webinar($stored);
    PlayerFixtures::grant($user, $webinar);

    playerSign($this->actingAs($user), ['type' => 'webinar', 'id' => $webinar, 'locale' => 'pl'])
        ->assertUnprocessable()->assertExactJson(['code' => $code]);
})->with([
    'vimeo' => ['https://player.vimeo.com/video/123?h=abc&amp;title=0', 'not_videocore'],
    'look-alike host' => ['https://app.videocore.example.evil.test/embed/'.PlayerFixtures::VIDEO_ID, 'not_videocore'],
    'empty' => ['', 'no_video'],
    'null' => [null, 'no_video'],
]);

it('refuses and logs a clear line when the request origin is not a configured origin', function (): void {
    config(['videocore.origins' => ['https://other.example']]);
    $logged = [];
    Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged): void {
        $logged[] = $event;
    });
    $user = PlayerFixtures::customer();
    $webinar = PlayerFixtures::webinar(PlayerFixtures::videoUrl());
    PlayerFixtures::grant($user, $webinar);

    playerSign($this->actingAs($user), ['type' => 'webinar', 'id' => $webinar, 'locale' => 'pl'])
        ->assertForbidden()->assertExactJson(['code' => 'origin_not_allowed']);

    expect($logged)->toHaveCount(1)
        ->and($logged[0]->level)->toBe('warning')
        ->and($logged[0]->message)->toContain('videocore:doctor')
        ->and($logged[0]->context)->toBe(['request_origin' => PlayerFixtures::ORIGIN]);
});

it('refuses clearly when no signing secret is configured in local mode', function (?string $secret): void {
    PlayerFixtures::configure($secret);
    config(['videocore.sign.mode' => 'local']);
    $user = PlayerFixtures::customer();
    $webinar = PlayerFixtures::webinar(PlayerFixtures::videoUrl());
    PlayerFixtures::grant($user, $webinar);

    playerSign($this->actingAs($user), ['type' => 'webinar', 'id' => $webinar, 'locale' => 'pl'])
        ->assertConflict()->assertExactJson(['code' => 'signing_disabled']);
})->with(['null' => [null], 'empty' => [''], 'blank' => ['   ']]);

it('binds the visitor address only when videocore.sign.bind_ip is on', function (): void {
    config(['videocore.sign.bind_ip' => true]);
    $user = PlayerFixtures::customer();
    $webinar = PlayerFixtures::webinar(PlayerFixtures::videoUrl());
    PlayerFixtures::grant($user, $webinar);

    $url = playerSign($this->actingAs($user), ['type' => 'webinar', 'id' => $webinar, 'locale' => 'pl'])->assertOk()->json('url');
    $expected = new EmbedSigner(PlayerFixtures::SECRET, fn (): int => PlayerFixtures::NOW)->sign(PlayerFixtures::VIDEO_ID, PlayerFixtures::ORIGIN, '127.0.0.1');

    expect($url)->toBe(PlayerFixtures::videoUrl().'?vc_exp='.$expected->expires.'&vc_sig='.$expected->signature.'&vc_ip=1');
});

it('throttles each customer and answers 429 JSON', function (): void {
    config(['videocore.sign.per_minute' => 2]);
    $user = PlayerFixtures::customer();
    $webinar = PlayerFixtures::webinar(PlayerFixtures::videoUrl());
    PlayerFixtures::grant($user, $webinar);
    $body = ['type' => 'webinar', 'id' => $webinar, 'locale' => 'pl'];

    playerSign($this->actingAs($user), $body)->assertOk();
    playerSign($this->actingAs($user), ['type' => 'webinar', 'id' => 999_999, 'locale' => 'pl'])->assertNotFound();
    $limited = playerSign($this->actingAs($user), $body)->assertTooManyRequests()->assertExactJson(['code' => 'throttled']);

    expect($limited->headers->get('Retry-After'))->not->toBeNull();

    playerSign($this->actingAs(PlayerFixtures::customer()), $body)->assertNotFound();
});

it('ignores a video id or URL sent by the client and signs the stored video', function (): void {
    $user = PlayerFixtures::customer();
    $webinar = PlayerFixtures::webinar(PlayerFixtures::videoUrl());
    PlayerFixtures::grant($user, $webinar);
    $other = '0198c7a2-0000-7000-8000-000000000099';

    playerSign($this->actingAs($user), [
        'type' => 'webinar', 'id' => $webinar, 'locale' => 'pl',
        'video_id' => $other, 'url' => PlayerFixtures::videoUrl($other),
    ])->assertOk()->assertJsonPath('url', playerExpectedUrl());
});

it('rejects an unknown type, a non-integer id and an unsupported locale', function (array $body, int $status): void {
    $user = PlayerFixtures::customer();
    $webinar = PlayerFixtures::webinar(PlayerFixtures::videoUrl());
    PlayerFixtures::grant($user, $webinar);

    playerSign($this->actingAs($user), [...['type' => 'webinar', 'id' => $webinar, 'locale' => 'pl'], ...$body])->assertStatus($status);
})->with([
    'type' => [['type' => 'product'], 422],
    'id' => [['id' => 'abc'], 422],
    'locale' => [['locale' => 'xx'], 404],
]);

it('never logs the signature or the secret', function (): void {
    $logged = [];
    Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged): void {
        $logged[] = $event->message.' '.json_encode($event->context);
    });
    $user = PlayerFixtures::customer();
    $webinar = PlayerFixtures::webinar(PlayerFixtures::videoUrl());
    PlayerFixtures::grant($user, $webinar);
    $body = ['type' => 'webinar', 'id' => $webinar, 'locale' => 'pl'];

    $url = playerSign($this->actingAs($user), $body)->assertOk()->json('url');
    config(['videocore.origins' => ['https://other.example']]);
    playerSign($this->actingAs($user), $body)->assertForbidden();
    parse_str((string) parse_url((string) $url, PHP_URL_QUERY), $query);

    expect($logged)->not->toBeEmpty();

    foreach ($logged as $line) {
        expect($line)->not->toContain(PlayerFixtures::SECRET)->not->toContain((string) $query['vc_sig']);
    }
});
