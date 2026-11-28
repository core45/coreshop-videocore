<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Core45\VideoCore\Api\Reason;
use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Enums\EntitlementState;
use Core45\VideoCore\Enums\PathMode;
use Core45\VideoCore\Enums\VideoState;
use Core45\VideoCore\Exceptions\VideoCoreApiException;
use Core45\VideoCore\Exceptions\VideoCoreNotConfigured;
use Core45\VideoCore\Exceptions\VideoCoreUnavailable;
use Core45\VideoCore\Testing\FakeVideoCoreApi;
use PHPUnit\Framework\AssertionFailedError;

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

/**
 * @return string the reason of the API error the call raised
 */
function fakeReason(Closure $call): string
{
    try {
        $call();
    } catch (VideoCoreApiException $exception) {
        return $exception->reason;
    }

    throw new RuntimeException('Expected a VideoCoreApiException.');
}

it('can be bound in place of the client', function (): void {
    $fake = new FakeVideoCoreApi;
    app()->instance(VideoCoreApi::class, $fake);

    expect(app(VideoCoreApi::class))->toBe($fake)
        ->and(app(VideoCoreApi::class)->account()->accountName)->toBe('Example Shop');
});

it('seeds an account with overrides', function (): void {
    $fake = (new FakeVideoCoreApi)->seedAccount([
        'entitlement' => ['state' => 'no_current_period'],
        'plan' => null,
        'period' => null,
        'storage' => null,
        'transfer' => null,
    ]);

    expect($fake->account()->entitlement)->toBe(EntitlementState::NoCurrentPeriod)
        ->and($fake->account()->storage)->toBeNull();
});

it('records calls and asserts on them', function (): void {
    $fake = new FakeVideoCoreApi;
    $video = $fake->seedVideo();

    $fake->account();
    $fake->getVideo($video->id);
    $fake->getVideo($video->id);

    $fake->assertCalled('account', 1);
    $fake->assertCalled('getVideo', 2);
    $fake->assertNotCalled('deleteVideo');
    expect($fake->calls('getVideo')[0]['arguments'])->toBe(['videoId' => $video->id])
        ->and(fn () => $fake->assertCalled('deleteVideo'))->toThrow(AssertionFailedError::class)
        ->and(fn () => $fake->assertNothingCalled())->toThrow(AssertionFailedError::class);
});

it('fails the next call with a queued failure, once, in order', function (): void {
    $fake = new FakeVideoCoreApi;
    $fake->failNextWithReason(Reason::ApiKeyRevoked)
        ->failNextAsUnavailable()
        ->failNextAsNotConfigured();

    expect(fakeReason(fn () => $fake->account()))->toBe(Reason::ApiKeyRevoked)
        ->and(fn () => $fake->account())->toThrow(VideoCoreUnavailable::class)
        ->and(fn () => $fake->account())->toThrow(VideoCoreNotConfigured::class)
        ->and($fake->account()->accountName)->toBe('Example Shop');
});

it('gives a queued reason the status of contract section 13 unless one is given', function (): void {
    $fake = new FakeVideoCoreApi;
    $fake->failNextWithReason(Reason::RateLimited, retryAfterSeconds: 7)->failNextWithReason('future_reason', status: 418);

    try {
        $fake->account();
    } catch (VideoCoreApiException $exception) {
        expect($exception->status)->toBe(429)->and($exception->retryAfterSeconds)->toBe(7)->and($exception->isRateLimited())->toBeTrue();
    }

    try {
        $fake->account();
    } catch (VideoCoreApiException $exception) {
        expect($exception->status)->toBe(418);
    }
});

it('refuses a call when the key lacks the ability', function (): void {
    $fake = (new FakeVideoCoreApi)->seedAccount(['api_key' => [
        'id' => '0198c7a2-0000-7000-8000-0000000000ee',
        'name' => 'Read only',
        'abilities' => ['account:read', 'videos:read'],
        'expires_at' => null,
    ]]);
    $video = $fake->seedVideo();

    expect(fakeReason(fn () => $fake->archiveVideo($video->id)))->toBe(Reason::AbilityMissing)
        ->and(fakeReason(fn () => $fake->createUploadTicket('https://admin.shop.example')))->toBe(Reason::AbilityMissing)
        ->and($fake->getVideo($video->id)->id)->toBe($video->id);
});

it('answers 404 video_not_found for an unknown or non-canonical id on every video call', function (string $method): void {
    $fake = new FakeVideoCoreApi;
    $unknown = '0198c7a2-0000-7000-8000-00000000dead';
    $upper = strtoupper($fake->seedVideo()->id);

    foreach ([$unknown, $upper, 'not-a-uuid'] as $id) {
        expect(fakeReason(fn () => match ($method) {
            'getVideo', 'deleteVideo', 'archiveVideo', 'reprocessVideo', 'posterUrl', 'listEmbedRules', 'embedCode' => $fake->{$method}($id),
            'updateVideo' => $fake->updateVideo($id, ['title' => 'x']),
            'addEmbedRule' => $fake->addEmbedRule($id, 'https://shop.example'),
            'removeEmbedRule' => $fake->removeEmbedRule($id, $unknown),
        }))->toBe(Reason::VideoNotFound);
    }
})->with(['getVideo', 'updateVideo', 'deleteVideo', 'archiveVideo', 'reprocessVideo', 'posterUrl', 'listEmbedRules', 'addEmbedRule', 'removeEmbedRule', 'embedCode']);

it('archives once and answers already_archived the second time', function (): void {
    $fake = new FakeVideoCoreApi;
    $video = $fake->seedVideo();

    expect($fake->archiveVideo($video->id)->state)->toBe(VideoState::Archived)
        ->and(fakeReason(fn () => $fake->archiveVideo($video->id)))->toBe(Reason::AlreadyArchived);
});

it('deletes once, keeps the row and answers already_deleted for every later write', function (): void {
    $fake = new FakeVideoCoreApi;
    $video = $fake->seedVideo();

    $deleted = $fake->deleteVideo($video->id);

    expect($deleted->state)->toBe(VideoState::Deleted)
        ->and($deleted->hasPoster)->toBeFalse()
        ->and($fake->getVideo($video->id)->state)->toBe(VideoState::Deleted)
        ->and(fakeReason(fn () => $fake->deleteVideo($video->id)))->toBe(Reason::AlreadyDeleted)
        ->and(fakeReason(fn () => $fake->archiveVideo($video->id)))->toBe(Reason::AlreadyDeleted)
        ->and(fakeReason(fn () => $fake->updateVideo($video->id, ['title' => 'x'])))->toBe(Reason::AlreadyDeleted)
        ->and(fakeReason(fn () => $fake->addEmbedRule($video->id, 'https://shop.example')))->toBe(Reason::AlreadyDeleted)
        ->and(fakeReason(fn () => $fake->embedCode($video->id)))->toBe(Reason::AlreadyDeleted)
        ->and(fakeReason(fn () => $fake->posterUrl($video->id)))->toBe(Reason::PosterNotAvailable)
        ->and($fake->listEmbedRules($video->id))->toBe([]);
});

it('lists a deleted video as a tombstone only with updated_since and no state or q', function (): void {
    CarbonImmutable::setTestNow('2026-11-22T10:00:00Z');
    $fake = new FakeVideoCoreApi;
    $kept = $fake->seedVideo(['title' => 'Kept']);
    $gone = $fake->seedVideo(['title' => 'Gone']);
    CarbonImmutable::setTestNow('2026-11-22T10:05:00Z');
    $fake->deleteVideo($gone->id);

    $plain = $fake->listVideos();
    $incremental = $fake->listVideos(updatedSince: CarbonImmutable::parse('2026-11-22T10:00:00Z'));
    $afterDelete = $fake->listVideos(updatedSince: CarbonImmutable::parse('2026-11-22T10:05:00Z'));
    $filtered = $fake->listVideos(state: VideoState::Ready, updatedSince: CarbonImmutable::parse('2026-11-22T10:00:00Z'));
    $searched = $fake->listVideos(query: 'gone', updatedSince: CarbonImmutable::parse('2026-11-22T10:00:00Z'));

    expect(array_map(fn ($v): string => $v->id, $plain->items))->toBe([$kept->id])
        ->and($plain->tombstones)->toBe([])
        ->and($incremental->items)->toHaveCount(1)
        ->and($incremental->tombstones)->toHaveCount(1)
        ->and($incremental->tombstones[0]->id)->toBe($gone->id)
        ->and($afterDelete->items)->toBe([])
        ->and($afterDelete->tombstones)->toHaveCount(1)
        ->and($filtered->tombstones)->toBe([])
        ->and($searched->tombstones)->toBe([]);
});

it('orders by updated_at then id, includes updated_since inclusively and returns embed rules in list items', function (): void {
    $fake = new FakeVideoCoreApi;
    $fake->seedVideo(['id' => 'bbbbbbbb-0000-4000-8000-000000000002', 'updated_at' => '2026-11-22T10:00:00Z']);
    $fake->seedVideo(['id' => 'aaaaaaaa-0000-4000-8000-000000000001', 'updated_at' => '2026-11-22T10:00:00Z']);
    $fake->seedVideo(['id' => 'cccccccc-0000-4000-8000-000000000003', 'updated_at' => '2026-11-22T09:00:00Z']);

    $page = $fake->listVideos();
    $since = $fake->listVideos(updatedSince: CarbonImmutable::parse('2026-11-22T10:00:00Z'));

    expect(array_map(fn ($v): string => substr($v->id, 0, 1), $page->items))->toBe(['c', 'a', 'b'])
        ->and($page->items[0]->embedRules)->toBe([])
        ->and(array_map(fn ($v): string => substr($v->id, 0, 1), $since->items))->toBe(['a', 'b']);
});

it('pages with an opaque cursor and refuses a cursor made with other filters', function (): void {
    $fake = new FakeVideoCoreApi;

    foreach (range(1, 5) as $i) {
        $fake->seedVideo(['title' => 'Video '.$i, 'updated_at' => '2026-11-22T10:0'.$i.':00Z']);
    }

    $first = $fake->listVideos(limit: 2);
    $second = $fake->listVideos(cursor: $first->nextCursor, limit: 2);
    $third = $fake->listVideos(cursor: $second->nextCursor, limit: 2);

    expect(array_map(fn ($v): string => $v->title ?? '', [...$first->items, ...$second->items, ...$third->items]))
        ->toBe(['Video 1', 'Video 2', 'Video 3', 'Video 4', 'Video 5'])
        ->and($third->nextCursor)->toBeNull()
        ->and(fakeReason(fn () => $fake->listVideos(state: VideoState::Failed, cursor: $first->nextCursor)))->toBe(Reason::InvalidCursor)
        ->and(fakeReason(fn () => $fake->listVideos(cursor: 'garbage')))->toBe(Reason::InvalidCursor);
});

it('refuses bad list filters with validation_failed', function (): void {
    $fake = new FakeVideoCoreApi;

    expect(fakeReason(fn () => $fake->listVideos(state: VideoState::Deleted)))->toBe(Reason::ValidationFailed)
        ->and(fakeReason(fn () => $fake->listVideos(query: '')))->toBe(Reason::ValidationFailed)
        ->and(fakeReason(fn () => $fake->listVideos(query: str_repeat('a', 101))))->toBe(Reason::ValidationFailed)
        ->and(fakeReason(fn () => $fake->listVideos(limit: 0)))->toBe(Reason::ValidationFailed)
        ->and(fakeReason(fn () => $fake->listVideos(limit: 101)))->toBe(Reason::ValidationFailed);
});

it('filters by state and by a case-insensitive title substring', function (): void {
    $fake = new FakeVideoCoreApi;
    $fake->seedVideo(['title' => 'Breath work', 'state' => VideoState::Ready]);
    $fake->seedVideo(['title' => 'Breathing', 'state' => 'failed']);
    $fake->seedVideo(['title' => 'Yoga']);

    expect($fake->listVideos(query: 'BREATH')->items)->toHaveCount(2)
        ->and($fake->listVideos(state: VideoState::Failed)->items)->toHaveCount(1);
});

it('updates all or nothing', function (): void {
    CarbonImmutable::setTestNow('2026-11-22T10:00:00Z');
    $fake = new FakeVideoCoreApi;
    $video = $fake->seedVideo(['title' => 'Old']);
    CarbonImmutable::setTestNow('2026-11-22T11:00:00Z');

    $updated = $fake->updateVideo($video->id, [
        'title' => '  New  ',
        'description' => '',
        'embed' => ['sizing' => 'fixed', 'width' => 800, 'autoplay' => true],
    ]);

    expect($updated->title)->toBe('New')
        ->and($updated->description)->toBeNull()
        ->and($updated->embed->width)->toBe(800)
        ->and($updated->embed->autoplay)->toBeTrue()
        ->and($updated->embed->height)->toBe(360)
        ->and($updated->updatedAt->toIso8601ZuluString())->toBe('2026-11-22T11:00:00Z');

    try {
        $fake->updateVideo($video->id, ['title' => 'Should not stick', 'embed' => ['width' => 10]]);
        $this->fail('expected validation_failed');
    } catch (VideoCoreApiException $exception) {
        expect($exception->reason)->toBe(Reason::ValidationFailed)
            ->and($exception->status)->toBe(422)
            ->and(array_keys($exception->errors))->toBe(['embed.width']);
    }

    expect($fake->video($video->id)->title)->toBe('New');
});

it('refuses unknown fields, embed.enabled, null title and an empty body on update', function (array $fields, string $field): void {
    $fake = new FakeVideoCoreApi;
    $video = $fake->seedVideo();

    try {
        $fake->updateVideo($video->id, $fields);
        $this->fail('expected validation_failed');
    } catch (VideoCoreApiException $exception) {
        expect($exception->reason)->toBe(Reason::ValidationFailed)->and($exception->errors)->toHaveKey($field);
    }
})->with([
    'unknown field' => [['state' => 'ready'], 'state'],
    'embed.enabled is read-only' => [['embed' => ['enabled' => false]], 'embed.enabled'],
    'null title' => [['title' => null], 'title'],
    'blank title' => [['title' => '   '], 'title'],
    'height too small' => [['embed' => ['height' => 10]], 'embed.height'],
    'bad sizing' => [['embed' => ['sizing' => 'huge']], 'embed.sizing'],
]);

it('reprocesses only a failed video with a source', function (): void {
    $fake = new FakeVideoCoreApi;
    $ready = $fake->seedVideo();
    $failed = $fake->seedVideo(['state' => 'failed', 'failure_reason' => 'Corrupt file']);
    $noSource = $fake->seedVideo(['state' => 'failed', 'source_bytes' => null]);

    $queued = $fake->reprocessVideo($failed->id);

    expect($queued->state)->toBe(VideoState::Queued)
        ->and($queued->failureReason)->toBeNull()
        ->and(fakeReason(fn () => $fake->reprocessVideo($failed->id)))->toBe(Reason::VideoNotFailed)
        ->and(fakeReason(fn () => $fake->reprocessVideo($ready->id)))->toBe(Reason::VideoNotFailed)
        ->and(fakeReason(fn () => $fake->reprocessVideo($noSource->id)))->toBe(Reason::NoSource);
});

it('answers poster_not_available for a video without a poster', function (): void {
    $fake = new FakeVideoCoreApi;
    $with = $fake->seedVideo();
    $without = $fake->seedVideo(['has_poster' => false]);

    expect($fake->posterUrl($with->id)->url)->toStartWith('https://')
        ->and(fakeReason(fn () => $fake->posterUrl($without->id)))->toBe(Reason::PosterNotAvailable);
});

it('normalises origins and rejects duplicates, bad origins and rules of other videos', function (): void {
    $fake = new FakeVideoCoreApi;
    $video = $fake->seedVideo();
    $other = $fake->seedVideo();

    $rule = $fake->addEmbedRule($video->id, 'HTTPS://Shop.Example:443/');
    $fake->addEmbedRule($video->id, 'https://a.example:8443', PathMode::Prefix, '/lessons');

    expect($rule->origin)->toBe('https://shop.example')
        ->and($rule->pathMode)->toBe(PathMode::Off)
        ->and(array_map(fn ($r): string => $r->origin, $fake->listEmbedRules($video->id)))->toBe(['https://a.example:8443', 'https://shop.example'])
        ->and(fakeReason(fn () => $fake->addEmbedRule($video->id, 'https://SHOP.example')))->toBe(Reason::EmbedRuleExists)
        ->and(fakeReason(fn () => $fake->addEmbedRule($video->id, 'http://shop.example')))->toBe(Reason::InvalidOrigin)
        ->and(fakeReason(fn () => $fake->addEmbedRule($video->id, 'https://shop.example/path')))->toBe(Reason::InvalidOrigin)
        ->and(fakeReason(fn () => $fake->addEmbedRule($video->id, 'https://*.shop.example')))->toBe(Reason::InvalidOrigin)
        ->and(fakeReason(fn () => $fake->addEmbedRule($video->id, 'https://user@shop.example')))->toBe(Reason::InvalidOrigin)
        ->and(fakeReason(fn () => $fake->addEmbedRule($video->id, 'https://b.example', PathMode::Exact)))->toBe(Reason::ValidationFailed)
        ->and(fakeReason(fn () => $fake->addEmbedRule($video->id, 'https://b.example', PathMode::Off, '/x')))->toBe(Reason::ValidationFailed)
        ->and(fakeReason(fn () => $fake->removeEmbedRule($other->id, $rule->id)))->toBe(Reason::EmbedRuleNotFound);
});

it('moves updated_at on every rule change and answers embed_rule_not_found on a repeated remove', function (): void {
    CarbonImmutable::setTestNow('2026-11-22T10:00:00Z');
    $fake = new FakeVideoCoreApi;
    $video = $fake->seedVideo();

    CarbonImmutable::setTestNow('2026-11-22T10:01:00Z');
    $rule = $fake->addEmbedRule($video->id, 'https://shop.example');
    expect($fake->video($video->id)->updatedAt->toIso8601ZuluString())->toBe('2026-11-22T10:01:00Z');

    CarbonImmutable::setTestNow('2026-11-22T10:02:00Z');
    $fake->removeEmbedRule($video->id, $rule->id);
    expect($fake->video($video->id)->updatedAt->toIso8601ZuluString())->toBe('2026-11-22T10:02:00Z')
        ->and(fakeReason(fn () => $fake->removeEmbedRule($video->id, $rule->id)))->toBe(Reason::EmbedRuleNotFound);
});

it('builds the embed code url with the options in the contract order', function (): void {
    $fake = new FakeVideoCoreApi;
    $video = $fake->seedVideo(['title' => 'A "quoted" title', 'embed' => ['autoplay' => true, 'loop' => true]]);

    $code = $fake->embedCode($video->id);

    expect($code->url)->toBe(FakeVideoCoreApi::BASE_URL.'/embed/'.$video->id.'?autoplay=1&loop=1')
        ->and($code->html)->toContain('<iframe')->and($code->html)->not->toContain('"quoted"');
});

it('creates upload tickets and enforces the ticket rules', function (): void {
    $fake = new FakeVideoCoreApi;
    $uploading = $fake->seedVideo(['state' => 'uploading', 'source_bytes' => null]);
    $ready = $fake->seedVideo();

    $ticket = $fake->createUploadTicket('https://admin.shop.example', 'Lesson', ['https://shop.example']);
    $resume = $fake->createUploadTicket('https://admin.shop.example', resumeVideoId: $uploading->id);

    expect($ticket->widgetUrl)->toContain('/upload-widget/'.$ticket->ticketId.'#code=')
        ->and($ticket->resumeVideoId)->toBeNull()
        ->and($resume->resumeVideoId)->toBe($uploading->id)
        ->and(fakeReason(fn () => $fake->createUploadTicket('https://admin.shop.example', resumeVideoId: $ready->id)))->toBe(Reason::UploadNotResumable)
        ->and(fakeReason(fn () => $fake->createUploadTicket('https://admin.shop.example', resumeVideoId: '0198c7a2-0000-7000-8000-00000000dead')))->toBe(Reason::VideoNotFound)
        ->and(fakeReason(fn () => $fake->createUploadTicket('http://admin.shop.example')))->toBe(Reason::InvalidOrigin)
        ->and(fakeReason(fn () => $fake->createUploadTicket('https://admin.shop.example', origins: array_fill(0, 11, 'https://shop.example'))))->toBe(Reason::ValidationFailed);

    foreach (range(1, 8) as $ignored) {
        $fake->createUploadTicket('https://admin.shop.example');
    }

    expect(fakeReason(fn () => $fake->createUploadTicket('https://admin.shop.example')))->toBe(Reason::TooManyOpenTickets);

    $fake->releaseTickets();
    expect($fake->createUploadTicket('https://admin.shop.example')->ticketId)->not->toBe('');
});

it('refuses upload tickets for a billing-inactive account and origins without videos:write', function (): void {
    $inactive = (new FakeVideoCoreApi)->seedAccount(['entitlement' => ['state' => 'billing_inactive'], 'uploads_allowed' => false]);
    $noWrite = (new FakeVideoCoreApi)->seedAccount(['api_key' => [
        'id' => '0198c7a2-0000-7000-8000-0000000000ee',
        'name' => 'Uploader',
        'abilities' => ['account:read', 'uploads:create'],
        'expires_at' => null,
    ]]);

    expect(fakeReason(fn () => $inactive->createUploadTicket('https://admin.shop.example')))->toBe(Reason::BillingInactive)
        ->and(fakeReason(fn () => $noWrite->createUploadTicket('https://admin.shop.example', origins: ['https://shop.example'])))->toBe(Reason::AbilityMissing)
        ->and($noWrite->createUploadTicket('https://admin.shop.example')->ticketId)->not->toBe('');
});

it('does not record or consume a queued failure on forgetCache', function (): void {
    $fake = (new FakeVideoCoreApi)->failNextAsUnavailable();

    $fake->forgetCache();

    expect($fake->calls('forgetCache'))->toHaveCount(1)
        ->and(fn () => $fake->account())->toThrow(VideoCoreUnavailable::class);
});
