<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Core45\VideoCore\Api\Reason;
use Core45\VideoCore\Api\VideoCoreClient;
use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Enums\EmbedSizing;
use Core45\VideoCore\Enums\EntitlementState;
use Core45\VideoCore\Enums\PathMode;
use Core45\VideoCore\Enums\VideoState;
use Core45\VideoCore\Exceptions\VideoCoreApiException;
use Core45\VideoCore\Tests\Feature\VideoCoreFixtures as Fixtures;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

beforeEach(function (): void {
    Fixtures::configure();
    Http::preventStrayRequests();
    Sleep::fake();
});

function videoCoreClient(): VideoCoreApi
{
    return app(VideoCoreApi::class);
}

/**
 * Asserts one request was sent with this method and path under /api/v1, a bearer key, JSON accept and the package user agent.
 */
function assertVideoCoreRequest(string $method, string $path, ?Closure $extra = null): void
{
    Http::assertSent(function (Request $request) use ($method, $path, $extra): bool {
        return $request->method() === $method
            && $request->url() === Fixtures::URL.'/api/v1'.$path
            && $request->hasHeader('Authorization', 'Bearer '.Fixtures::apiKey())
            && $request->hasHeader('Accept', 'application/json')
            && str_starts_with($request->header('User-Agent')[0] ?? '', 'core45-coreshop-videocore/')
            && ($extra === null || $extra($request));
    });
}

it('binds the real client by default', function (): void {
    expect(videoCoreClient())->toBeInstanceOf(VideoCoreClient::class);
});

it('requests GET /account and maps the contract example', function (): void {
    Http::fake(['*' => Http::response(Fixtures::fixture('account'), 200)]);

    $account = videoCoreClient()->account();

    assertVideoCoreRequest('GET', '/account', fn (Request $r): bool => $r->body() === '');
    expect($account->accountId)->toBe('0198c7a2-0000-7000-8000-0000000000ff')
        ->and($account->accountName)->toBe('Example Shop')
        ->and($account->apiKeyName)->toBe('Shop production')
        ->and($account->abilities)->toContain('videos:write')
        ->and($account->apiKeyExpiresAt)->toBeNull()
        ->and($account->entitlement)->toBe(EntitlementState::Active)
        ->and($account->entitlementCode)->toBe('active')
        ->and($account->uploadsAllowed)->toBeTrue()
        ->and($account->planKey)->toBe('creator')
        ->and($account->periodStartsAt)->toBeInstanceOf(CarbonImmutable::class)
        ->and($account->periodStartsAt->toIso8601ZuluString())->toBe('2026-11-01T00:00:00Z')
        ->and($account->storage->usedBytes)->toBe(44236960972)
        ->and($account->storage->limitBytes)->toBe(107374182400)
        ->and($account->storage->percentUsed)->toBe(41)
        ->and($account->storage->usedSourceBytes)->toBe(30000000000)
        ->and($account->transfer->usedBytes)->toBe(335007449088)
        ->and($account->transfer->usedSourceBytes)->toBeNull();
});

it('maps an account without a billing period to nulls', function (): void {
    Http::fake(['*' => Http::response(array_replace(Fixtures::fixture('account'), [
        'entitlement' => ['state' => 'no_current_period'],
        'plan' => null,
        'period' => null,
        'storage' => null,
        'transfer' => null,
    ]), 200)]);

    $account = videoCoreClient()->account();

    expect($account->entitlement)->toBe(EntitlementState::NoCurrentPeriod)
        ->and($account->planName)->toBeNull()
        ->and($account->periodEndsAt)->toBeNull()
        ->and($account->storage)->toBeNull()
        ->and($account->transfer)->toBeNull();
});

it('keeps an unknown future state as Unknown and keeps the raw code', function (): void {
    $video = array_replace(Fixtures::fixture('video'), ['state' => 'frozen']);
    Http::fake(['*' => Http::sequence()
        ->push(array_replace(Fixtures::fixture('account'), ['entitlement' => ['state' => 'shiny_new']]))
        ->push($video + ['brand_new_field' => 1]),
    ]);

    $account = videoCoreClient()->account();
    $mapped = videoCoreClient()->getVideo(Fixtures::VIDEO_ID);

    expect($account->entitlement)->toBe(EntitlementState::Unknown)
        ->and($account->entitlementCode)->toBe('shiny_new')
        ->and($mapped->state)->toBe(VideoState::Unknown)
        ->and($mapped->stateCode)->toBe('frozen')
        ->and($mapped->state->isPlayable())->toBeFalse();
});

it('lists videos with the contract query and splits tombstones from videos', function (): void {
    Http::fake(['*' => Http::response(Fixtures::fixture('video-list'), 200)]);

    $page = videoCoreClient()->listVideos(
        state: VideoState::Ready,
        query: 'breath',
        updatedSince: CarbonImmutable::parse('2026-11-22 12:00:00', 'Europe/Warsaw'),
        cursor: 'abc',
        limit: 25,
    );

    Http::assertSent(function (Request $request): bool {
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

        return $request->method() === 'GET'
            && str_starts_with($request->url(), Fixtures::URL.'/api/v1/videos?')
            && $query === [
                'state' => 'ready',
                'q' => 'breath',
                'updated_since' => '2026-11-22T11:00:00Z',
                'cursor' => 'abc',
                'limit' => '25',
            ];
    });
    expect($page->items)->toHaveCount(1)
        ->and($page->items[0]->embedRules)->toHaveCount(1)
        ->and($page->items[0]->embedRules[0]->origin)->toBe('https://shop.example')
        ->and($page->items[0]->title)->toBe('Lesson 1: Breath')
        ->and($page->tombstones)->toHaveCount(1)
        ->and($page->tombstones[0]->id)->toBe('0198c7a2-0000-7000-8000-000000000002')
        ->and($page->tombstones[0]->state)->toBe(VideoState::Deleted)
        ->and($page->nextCursor)->toBe('opaque-cursor-1')
        ->and($page->hasMore())->toBeTrue();
});

it('sends no query string when no filter is given', function (): void {
    Http::fake(['*' => Http::response(['data' => [], 'next_cursor' => null], 200)]);

    $page = videoCoreClient()->listVideos();

    assertVideoCoreRequest('GET', '/videos');
    expect($page->items)->toBe([])->and($page->nextCursor)->toBeNull()->and($page->hasMore())->toBeFalse();
});

it('refuses VideoState::Unknown as a list filter without sending anything', function (): void {
    Http::fake();

    expect(fn () => videoCoreClient()->listVideos(state: VideoState::Unknown))->toThrow(InvalidArgumentException::class);
    Http::assertNothingSent();
});

it('maps a full video detail including embed rules', function (): void {
    Http::fake(['*' => Http::response(Fixtures::fixture('video'), 200)]);

    $video = videoCoreClient()->getVideo(Fixtures::VIDEO_ID);

    assertVideoCoreRequest('GET', '/videos/'.Fixtures::VIDEO_ID);
    expect($video->id)->toBe(Fixtures::VIDEO_ID)
        ->and($video->description)->toBeNull()
        ->and($video->state)->toBe(VideoState::Ready)
        ->and($video->state->isPlayable())->toBeTrue()
        ->and($video->durationSeconds)->toBe(1834.24)
        ->and($video->width)->toBe(1920)
        ->and($video->sourceBytes)->toBe(2147483648)
        ->and($video->hasPoster)->toBeTrue()
        ->and($video->embed->sizing)->toBe(EmbedSizing::Responsive)
        ->and($video->embed->requireSignedEmbed)->toBeFalse()
        ->and($video->embedRules)->toHaveCount(1)
        ->and($video->embedRules[0]->origin)->toBe('https://shop.example')
        ->and($video->embedRules[0]->pathMode)->toBe(PathMode::Off)
        ->and($video->createdAt->toIso8601ZuluString())->toBe('2026-11-20T08:12:44Z')
        ->and($video->lastProcessedAt?->toIso8601ZuluString())->toBe('2026-11-20T08:31:02Z');
});

it('percent-encodes a path id so it cannot change the route', function (): void {
    Http::fake(['*' => Http::response(Fixtures::error(Reason::VideoNotFound), 404)]);

    expect(fn () => videoCoreClient()->getVideo('../account'))->toThrow(VideoCoreApiException::class);

    Http::assertSent(fn (Request $r): bool => $r->url() === Fixtures::URL.'/api/v1/videos/..%2Faccount');
});

it('PATCHes only the fields given and keeps an explicit null description', function (): void {
    Http::fake(['*' => Http::response(Fixtures::fixture('video'), 200)]);

    videoCoreClient()->updateVideo(Fixtures::VIDEO_ID, [
        'title' => 'New title',
        'description' => null,
        'embed' => ['sizing' => 'fixed', 'width' => 800, 'require_signed_embed' => true],
    ]);

    assertVideoCoreRequest('PATCH', '/videos/'.Fixtures::VIDEO_ID, function (Request $request): bool {
        return Fixtures::body($request) === [
            'title' => 'New title',
            'description' => null,
            'embed' => ['sizing' => 'fixed', 'width' => 800, 'require_signed_embed' => true],
        ] && $request->hasHeader('Content-Type', 'application/json');
    });
});

it('sends bodyless POST and DELETE for archive, reprocess and delete', function (string $method, string $suffix, int $status, string $verb): void {
    Http::fake(['*' => Http::response(Fixtures::fixture('video'), $status)]);

    $video = videoCoreClient()->{$method}(Fixtures::VIDEO_ID);

    assertVideoCoreRequest($verb, '/videos/'.Fixtures::VIDEO_ID.$suffix, fn (Request $r): bool => $r->body() === '');
    expect($video->id)->toBe(Fixtures::VIDEO_ID);
})->with([
    'archive' => ['archiveVideo', '/archive', 200, 'POST'],
    'reprocess answers 202' => ['reprocessVideo', '/reprocess', 202, 'POST'],
    'delete' => ['deleteVideo', '', 200, 'DELETE'],
]);

it('fetches the poster URL and keeps it out of dumps', function (): void {
    Http::fake(['*' => Http::response(Fixtures::fixture('poster'), 200)]);

    $poster = videoCoreClient()->posterUrl(Fixtures::VIDEO_ID);

    assertVideoCoreRequest('GET', '/videos/'.Fixtures::VIDEO_ID.'/poster');
    expect($poster->url)->toBe('https://store.videocore.example/...signed...')
        ->and($poster->validUntil->toIso8601ZuluString())->toBe('2026-11-22T14:08:09Z')
        ->and(print_r($poster, true))->not->toContain('store.videocore.example');
});

it('lists, adds and removes embed rules and reads the embed code', function (): void {
    Http::fake([
        '*/embed-rules' => Http::sequence()
            ->push(['data' => [Fixtures::fixture('embed-rule')]])
            ->push(Fixtures::fixture('embed-rule'), 201),
        '*/embed-rules/*' => Http::response('', 204),
        '*/embed' => Http::response(Fixtures::fixture('embed-code'), 200),
    ]);

    $rules = videoCoreClient()->listEmbedRules(Fixtures::VIDEO_ID);
    $added = videoCoreClient()->addEmbedRule(Fixtures::VIDEO_ID, 'https://shop.example', PathMode::Prefix, '/lessons');
    videoCoreClient()->removeEmbedRule(Fixtures::VIDEO_ID, Fixtures::RULE_ID);
    $code = videoCoreClient()->embedCode(Fixtures::VIDEO_ID);

    assertVideoCoreRequest('GET', '/videos/'.Fixtures::VIDEO_ID.'/embed-rules');
    assertVideoCoreRequest('POST', '/videos/'.Fixtures::VIDEO_ID.'/embed-rules', fn (Request $r): bool => Fixtures::body($r) === [
        'origin' => 'https://shop.example',
        'path_mode' => 'prefix',
        'path_rule' => '/lessons',
    ]);
    assertVideoCoreRequest('DELETE', '/videos/'.Fixtures::VIDEO_ID.'/embed-rules/'.Fixtures::RULE_ID);
    assertVideoCoreRequest('GET', '/videos/'.Fixtures::VIDEO_ID.'/embed');
    expect($rules)->toHaveCount(1)
        ->and($rules[0]->pathMode)->toBe(PathMode::Prefix)
        ->and($rules[0]->pathRule)->toBe('/lessons')
        ->and($added->id)->toBe(Fixtures::RULE_ID)
        ->and($code->url)->toBe('https://app.videocore.example/embed/0198c7a2-0000-7000-8000-000000000001')
        ->and($code->html)->toContain('<iframe');
});

it('omits path_rule for an off rule', function (): void {
    Http::fake(['*' => Http::response(array_replace(Fixtures::fixture('embed-rule'), ['path_mode' => 'off', 'path_rule' => null]), 201)]);

    videoCoreClient()->addEmbedRule(Fixtures::VIDEO_ID, 'https://shop.example');

    Http::assertSent(fn (Request $r): bool => Fixtures::body($r) === ['origin' => 'https://shop.example', 'path_mode' => 'off']);
});

it('creates a minimal upload ticket and redacts the widget URL in dumps', function (): void {
    Http::fake(['*' => Http::response(Fixtures::fixture('upload-ticket'), 201)]);

    $ticket = videoCoreClient()->createUploadTicket('https://admin.shop.example');

    assertVideoCoreRequest('POST', '/upload-tickets', fn (Request $r): bool => Fixtures::body($r) === ['parent_origin' => 'https://admin.shop.example']);
    expect($ticket->ticketId)->toBe('0198c7a2-0000-7000-8000-0000000000c1')
        ->and($ticket->widgetUrl)->toContain('#code=')
        ->and($ticket->expiresAt->toIso8601ZuluString())->toBe('2026-11-22T14:08:09Z')
        ->and($ticket->resumeVideoId)->toBeNull()
        ->and(print_r($ticket, true))->not->toContain('#code=');
});

it('creates a resume ticket with title and origins', function (): void {
    Http::fake(['*' => Http::response(array_replace(Fixtures::fixture('upload-ticket'), ['resume_video_id' => Fixtures::VIDEO_ID]), 201)]);

    $ticket = videoCoreClient()->createUploadTicket(
        parentOrigin: 'https://admin.shop.example',
        title: 'Lesson 2',
        origins: ['https://shop.example', 'https://www.shop.example'],
        resumeVideoId: Fixtures::VIDEO_ID,
    );

    Http::assertSent(fn (Request $r): bool => Fixtures::body($r) === [
        'parent_origin' => 'https://admin.shop.example',
        'title' => 'Lesson 2',
        'origins' => ['https://shop.example', 'https://www.shop.example'],
        'resume_video_id' => Fixtures::VIDEO_ID,
    ]);
    expect($ticket->resumeVideoId)->toBe(Fixtures::VIDEO_ID);
});

it('turns a body that does not match the contract into unrecognised_response', function (): void {
    Http::fake(['*' => Http::response(['id' => Fixtures::VIDEO_ID], 200)]);

    try {
        videoCoreClient()->getVideo(Fixtures::VIDEO_ID);
        $this->fail('expected an exception');
    } catch (VideoCoreApiException $exception) {
        expect($exception->reason)->toBe(Reason::UnrecognisedResponse);
    }
});
