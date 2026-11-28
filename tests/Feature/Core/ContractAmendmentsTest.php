<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Core45\VideoCore\Api\Reason;
use Core45\VideoCore\Api\VideoCoreClient;
use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Enums\PathMode;
use Core45\VideoCore\Exceptions\VideoCoreApiException;
use Core45\VideoCore\Support\EmbedRuleEnsurer;
use Core45\VideoCore\Support\VideoPager;
use Core45\VideoCore\Testing\FakeVideoCoreApi;
use Core45\VideoCore\Tests\Feature\VideoCoreFixtures as Fixtures;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    Fixtures::configure();
    Http::preventStrayRequests();
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

/**
 * @return string the reason of the API error the call raised
 */
function amendedReason(Closure $call): string
{
    try {
        $call();
    } catch (VideoCoreApiException $exception) {
        return $exception->reason;
    }

    throw new RuntimeException('Expected a VideoCoreApiException.');
}

it('returns embed rules in list items, ordered by origin', function (): void {
    $fake = new FakeVideoCoreApi;
    $video = $fake->seedVideo();
    $fake->seedRule($video->id, 'https://zeta.example');
    $fake->seedRule($video->id, 'https://alpha.example');

    $item = $fake->listVideos()->items[0];

    expect(array_map(fn ($rule): string => $rule->origin, $item->embedRules))->toBe(['https://alpha.example', 'https://zeta.example']);
});

it('shows failure_reason only in state failed and clears it when a video leaves failed', function (): void {
    $fake = new FakeVideoCoreApi;
    $failed = $fake->seedVideo(['state' => 'failed', 'failure_reason' => 'Source refused']);
    $archived = $fake->seedVideo(['state' => 'archived', 'failure_reason' => 'stale reason']);

    expect($fake->getVideo($failed->id)->failureReason)->toBe('Source refused')
        ->and($fake->getVideo($archived->id)->failureReason)->toBeNull()
        ->and($fake->reprocessVideo($failed->id)->failureReason)->toBeNull();
});

it('keeps duration, width and height after delete but drops the source size', function (): void {
    $fake = new FakeVideoCoreApi;
    $video = $fake->seedVideo(['duration_seconds' => 90.25]);

    $deleted = $fake->deleteVideo($video->id);

    expect($deleted->sourceBytes)->toBeNull()
        ->and($deleted->durationSeconds)->toBe(90.25)
        ->and($deleted->width)->toBe(1920)
        ->and($deleted->hasPoster)->toBeFalse();
});

it('seeds a video that is still uploading without duration, dimensions and source size', function (): void {
    $video = (new FakeVideoCoreApi)->seedVideo(['state' => 'uploading']);

    expect($video->durationSeconds)->toBeNull()
        ->and($video->width)->toBeNull()
        ->and($video->height)->toBeNull()
        ->and($video->sourceBytes)->toBeNull();
});

it('refuses to switch signed embeds on without a signing secret, but always lets them off', function (): void {
    $fake = new FakeVideoCoreApi;
    $video = $fake->seedVideo();

    expect(amendedReason(fn () => $fake->updateVideo($video->id, ['embed' => ['require_signed_embed' => true]])))->toBe(Reason::SigningSecretMissing)
        ->and($fake->getVideo($video->id)->embed->requireSignedEmbed)->toBeFalse();

    $fake->withSigningSecret();
    expect($fake->updateVideo($video->id, ['embed' => ['require_signed_embed' => true]])->embed->requireSignedEmbed)->toBeTrue();

    $fake->withSigningSecret(false);
    expect($fake->updateVideo($video->id, ['embed' => ['require_signed_embed' => false]])->embed->requireSignedEmbed)->toBeFalse();
});

it('refuses an empty embed object and writes to a deleted video', function (): void {
    $fake = new FakeVideoCoreApi;
    $video = $fake->seedVideo();
    $gone = $fake->seedVideo();
    $fake->seedRule($gone->id, 'https://shop.example');
    $ruleId = $fake->video($gone->id)->embedRules[0]->id;
    $fake->deleteVideo($gone->id);

    expect(fn () => $fake->updateVideo($video->id, ['embed' => []]))->toThrow(InvalidArgumentException::class)
        ->and(amendedReason(fn () => $fake->updateVideo($gone->id, ['title' => 'x'])))->toBe(Reason::AlreadyDeleted)
        ->and(amendedReason(fn () => $fake->addEmbedRule($gone->id, 'https://other.example')))->toBe(Reason::AlreadyDeleted)
        ->and(amendedReason(fn () => $fake->removeEmbedRule($gone->id, $ruleId)))->toBe(Reason::AlreadyDeleted);
});

it('presigns a new poster URL on every call with an exact 300 second expiry', function (): void {
    CarbonImmutable::setTestNow('2026-11-22T10:00:00Z');
    $fake = new FakeVideoCoreApi;
    $video = $fake->seedVideo();

    $first = $fake->posterUrl($video->id);
    $second = $fake->posterUrl($video->id);

    expect($first->url)->not->toBe($second->url)
        ->and($first->validUntil->toIso8601ZuluString())->toBe('2026-11-22T10:05:00Z');
});

it('refuses upload tickets without a current period before it looks at billing', function (): void {
    $fake = (new FakeVideoCoreApi)->seedAccount([
        'entitlement' => ['state' => 'no_current_period'],
        'uploads_allowed' => false,
        'plan' => null,
        'period' => null,
        'storage' => null,
        'transfer' => null,
    ]);

    expect(amendedReason(fn () => $fake->createUploadTicket('https://admin.shop.example')))->toBe(Reason::NoCurrentBillingPeriod);
});

it('rejects a video body without embed_rules instead of mirroring an empty rule list', function (): void {
    $video = Fixtures::fixture('video');
    unset($video['embed_rules']);
    Http::fake(['*' => Http::response($video, 200)]);

    expect(amendedReason(fn () => app(VideoCoreApi::class)->getVideo(Fixtures::VIDEO_ID)))->toBe(Reason::UnrecognisedResponse);
});

it('reads a video that has not been published yet with its null fields', function (): void {
    $body = array_replace(Fixtures::fixture('video'), [
        'state' => 'uploading',
        'duration_seconds' => null,
        'width' => null,
        'height' => null,
        'source_bytes' => null,
        'embed_rules' => [],
    ]);
    Http::fake(['*' => Http::response($body, 200)]);

    $video = app(VideoCoreApi::class)->getVideo(Fixtures::VIDEO_ID);

    expect($video->durationSeconds)->toBeNull()
        ->and($video->width)->toBeNull()
        ->and($video->sourceBytes)->toBeNull()
        ->and($video->embedRules)->toBe([]);
});

it('keeps duration a float and source bytes an integer', function (): void {
    Http::fake(['*' => Http::response(Fixtures::fixture('video'), 200)]);

    $video = app(VideoCoreApi::class)->getVideo(Fixtures::VIDEO_ID);

    expect($video->durationSeconds)->toBe(1834.24)
        ->and($video->sourceBytes)->toBe(2147483648);
});

it('does not send an empty PATCH or an empty embed object', function (): void {
    Http::fake();
    $client = app(VideoCoreApi::class);

    expect(fn () => $client->updateVideo(Fixtures::VIDEO_ID, []))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $client->updateVideo(Fixtures::VIDEO_ID, ['embed' => []]))->toThrow(InvalidArgumentException::class);

    Http::assertNothingSent();
});

it('maps 409 signing_secret_missing to its reason', function (): void {
    Http::fake(['*' => Http::response(Fixtures::error(Reason::SigningSecretMissing), 409)]);

    try {
        app(VideoCoreApi::class)->updateVideo(Fixtures::VIDEO_ID, ['embed' => ['require_signed_embed' => true]]);
        $caught = null;
    } catch (VideoCoreApiException $exception) {
        $caught = $exception;
    }

    expect($caught?->reason)->toBe(Reason::SigningSecretMissing)
        ->and($caught?->status)->toBe(409);
});

it('sends updated_since in the Z form with whole seconds, whatever offset the caller used', function (): void {
    Http::fake(['*' => Http::response(['data' => [], 'next_cursor' => null], 200)]);

    app(VideoCoreApi::class)->listVideos(updatedSince: CarbonImmutable::parse('2026-11-22T12:00:00.987+02:00'));

    Http::assertSent(function (Request $request): bool {
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

        return $query === ['updated_since' => '2026-11-22T10:00:00Z'];
    });
});

it('resends the same filters with every cursor and stops at a null cursor', function (): void {
    $row = Fixtures::fixture('video');
    Http::fake(['*' => Http::sequence()
        ->push(['data' => [$row], 'next_cursor' => 'cursor-1'], 200)
        ->push(['data' => [$row], 'next_cursor' => 'cursor-2'], 200)
        ->push(['data' => [], 'next_cursor' => null], 200),
    ]);

    $pages = iterator_to_array((new VideoPager(app(VideoCoreApi::class)))->pages(
        query: 'breath',
        updatedSince: CarbonImmutable::parse('2026-11-22T10:00:00Z'),
        limit: 1,
    ));

    expect($pages)->toHaveCount(3);

    $queries = [];
    Http::assertSent(function (Request $request) use (&$queries): bool {
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
        $queries[] = $query;

        return true;
    });

    expect($queries)->toBe([
        ['q' => 'breath', 'updated_since' => '2026-11-22T10:00:00Z', 'limit' => '1'],
        ['q' => 'breath', 'updated_since' => '2026-11-22T10:00:00Z', 'cursor' => 'cursor-1', 'limit' => '1'],
        ['q' => 'breath', 'updated_since' => '2026-11-22T10:00:00Z', 'cursor' => 'cursor-2', 'limit' => '1'],
    ]);
});

it('walks every fake page with the pager and sees each video once', function (): void {
    $fake = new FakeVideoCoreApi;

    foreach (range(1, 5) as $ignored) {
        $fake->seedVideo();
    }

    $seen = [];

    foreach ((new VideoPager($fake))->pages(limit: 2) as $page) {
        foreach ($page->items as $item) {
            $seen[] = $item->id;
        }
    }

    expect($seen)->toHaveCount(5)->and(array_unique($seen))->toHaveCount(5);
});

it('treats embed_rule_exists as success only when the path settings match', function (): void {
    $fake = new FakeVideoCoreApi;
    $video = $fake->seedVideo();
    $ensurer = new EmbedRuleEnsurer($fake);

    $first = $ensurer->ensure($video->id, 'https://shop.example', PathMode::Prefix, '/lessons');
    $same = $ensurer->ensure($video->id, 'https://SHOP.example/', PathMode::Prefix, '/lessons');
    $changed = $ensurer->ensure($video->id, 'https://shop.example', PathMode::Exact, '/lessons/1');

    $rules = $fake->listEmbedRules($video->id);

    expect($same->id)->toBe($first->id)
        ->and($changed->id)->not->toBe($first->id)
        ->and($rules)->toHaveCount(1)
        ->and($rules[0]->pathMode)->toBe(PathMode::Exact)
        ->and($rules[0]->pathRule)->toBe('/lessons/1');
});

it('passes other add-rule errors through the ensurer', function (): void {
    $fake = new FakeVideoCoreApi;
    $video = $fake->seedVideo();

    expect(amendedReason(fn () => (new EmbedRuleEnsurer($fake))->ensure($video->id, 'http://shop.example')))->toBe(Reason::InvalidOrigin);
});

it('has the real client behind the interface binding', function (): void {
    expect(app(VideoCoreApi::class))->toBeInstanceOf(VideoCoreClient::class);
});
