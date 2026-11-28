<?php

declare(strict_types=1);

use Core45\VideoCore\Api\Reason;
use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Data\SignedEmbedUrl;
use Core45\VideoCore\Exceptions\VideoCoreApiException;
use Core45\VideoCore\Exceptions\VideoCoreUnavailable;
use Core45\VideoCore\Tests\Feature\VideoCoreFixtures as Fixtures;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

beforeEach(function (): void {
    Fixtures::configure();
    Http::preventStrayRequests();
    Sleep::fake();
});

/**
 * @return array<string, mixed>
 */
function signedEmbedBody(bool $bound = false): array
{
    return ['data' => [
        'embed_url' => Fixtures::URL.'/embed/'.Fixtures::VIDEO_ID.'?autoplay=1&vc_exp=1900000300&vc_sig='.str_repeat('4f', 32).($bound ? '&vc_ip=1' : ''),
        'expires_at' => '2030-03-17T17:25:00Z',
        'origin' => 'https://shop.example',
        'address_bound' => $bound,
    ]];
}

it('posts the origin to /videos/{id}/signed-embed and maps the answer', function (): void {
    Http::fake(['*' => Http::response(signedEmbedBody(), 200)]);

    $signed = app(VideoCoreApi::class)->signEmbed(Fixtures::VIDEO_ID, 'https://shop.example');

    Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
        && $request->url() === Fixtures::URL.'/api/v1/videos/'.Fixtures::VIDEO_ID.'/signed-embed'
        && $request->hasHeader('Authorization', 'Bearer '.Fixtures::apiKey())
        && $request->data() === ['origin' => 'https://shop.example']);
    expect($signed)->toBeInstanceOf(SignedEmbedUrl::class)
        ->and($signed->origin)->toBe('https://shop.example')
        ->and($signed->addressBound)->toBeFalse()
        ->and($signed->expiresAt->toIso8601ZuluString())->toBe('2030-03-17T17:25:00Z')
        ->and($signed->embedUrl)->toContain('vc_exp=1900000300');
});

it('sends visitor_ip and lifetime_seconds only when given', function (): void {
    Http::fake(['*' => Http::response(signedEmbedBody(true), 200)]);

    $signed = app(VideoCoreApi::class)->signEmbed(Fixtures::VIDEO_ID, 'https://shop.example', '203.0.113.9', 60);

    Http::assertSent(fn (Request $request): bool => $request->data() === ['origin' => 'https://shop.example', 'visitor_ip' => '203.0.113.9', 'lifetime_seconds' => 60]);
    expect($signed->addressBound)->toBeTrue();
});

it('never shows the signed URL in a dump', function (): void {
    Http::fake(['*' => Http::response(signedEmbedBody(), 200)]);

    $signed = app(VideoCoreApi::class)->signEmbed(Fixtures::VIDEO_ID, 'https://shop.example');

    expect(print_r($signed, true))->not->toContain('vc_sig');
});

it('maps contract refusals to VideoCoreApiException with the contract reason', function (int $status, string $reason): void {
    Http::fake(['*' => Http::response(Fixtures::error($reason), $status)]);

    try {
        app(VideoCoreApi::class)->signEmbed(Fixtures::VIDEO_ID, 'https://shop.example');
        $this->fail('Expected an exception.');
    } catch (VideoCoreApiException $exception) {
        expect($exception->status)->toBe($status)->and($exception->reason)->toBe($reason);
    }
})->with([
    [403, Reason::AbilityMissing],
    [404, Reason::VideoNotFound],
    [409, Reason::EmbeddingDisabled],
    [422, Reason::OriginNotAllowed],
    [422, Reason::InvalidOrigin],
    [503, Reason::SigningUnavailable],
]);

it('raises VideoCoreUnavailable when the server cannot be reached', function (): void {
    Http::fake(fn () => throw new ConnectionException('cURL error 28: Operation timed out'));

    expect(fn () => app(VideoCoreApi::class)->signEmbed(Fixtures::VIDEO_ID, 'https://shop.example'))->toThrow(VideoCoreUnavailable::class);
});

it('reports an answer without the data envelope as unrecognised_response', function (): void {
    Http::fake(['*' => Http::response(['embed_url' => 'x'], 200)]);

    try {
        app(VideoCoreApi::class)->signEmbed(Fixtures::VIDEO_ID, 'https://shop.example');
        $this->fail('Expected an exception.');
    } catch (VideoCoreApiException $exception) {
        expect($exception->reason)->toBe(Reason::UnrecognisedResponse);
    }
});
