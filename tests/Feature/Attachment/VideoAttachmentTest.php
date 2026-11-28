<?php

declare(strict_types=1);

use Core45\VideoCore\Attachment\AttachmentContext;
use Core45\VideoCore\Attachment\AttachmentStatus;
use Core45\VideoCore\Attachment\VideoAttachment;
use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Enums\PathMode;
use Core45\VideoCore\Enums\VideoState;
use Core45\VideoCore\Library\ContentType;
use Core45\VideoCore\Library\CurrentAccount;
use Core45\VideoCore\Library\UsedInScanner;
use Core45\VideoCore\Models\VideoCoreVideo;
use Core45\VideoCore\Rules\AttachableVideo;
use Core45\VideoCore\Testing\FakeVideoCoreApi;
use Core45\VideoCore\Tests\Feature\VideoCoreFixtures;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;

const ATTACH_ACCOUNT = '0198c7a2-0000-7000-8000-0000000000ff';

beforeEach(function (): void {
    Http::preventStrayRequests();
    config([
        'videocore.url' => VideoCoreFixtures::URL,
        'videocore.origins' => ['https://shop.example', 'https://www.shop.example'],
    ]);
    CurrentAccount::remember(ATTACH_ACCOUNT);
    $this->fake = new FakeVideoCoreApi;
    app()->instance(VideoCoreApi::class, $this->fake);
    $this->attachment = resolve(VideoAttachment::class);
});

function attachId(int $number): string
{
    return sprintf('0198c7a2-0000-7000-8000-%012d', $number);
}

function attachUrl(int $number, string $suffix = ''): string
{
    return VideoCoreFixtures::URL.'/embed/'.attachId($number).$suffix;
}

/**
 * @param  array<string, mixed>  $attributes
 */
function attachVideo(int $number, array $attributes = [], VideoState|string $state = VideoState::Ready): VideoCoreVideo
{
    return VideoCoreVideo::factory()->inState($state)->create(array_replace(['video_id' => attachId($number), 'account_id' => ATTACH_ACCOUNT], $attributes));
}

it('allows an empty value and clears the field', function (?string $value): void {
    $result = $this->attachment->normalize($value, AttachmentContext::public());

    expect($result->status)->toBe(AttachmentStatus::Cleared)->and($result->value)->toBe('');
})->with([null, '', '   ']);

it('stores a ready video in canonical form without any vc_ parameter', function (string $suffix): void {
    attachVideo(1);

    $result = $this->attachment->normalize(attachUrl(1, $suffix), AttachmentContext::lesson());

    expect($result->status)->toBe(AttachmentStatus::Attached)
        ->and($result->value)->toBe(attachUrl(1, '?autoplay=1'))
        ->and($result->value)->not->toContain('vc_')
        ->and($result->videoId)->toBe(attachId(1));
})->with([
    'plain options' => ['?autoplay=1'],
    'encoded ampersand and signature' => ['?autoplay=1&amp;vc_exp=1&amp;vc_sig=abc&amp;vc_ip=1.2.3.4'],
    'signature only plus option' => ['?vc_sig=zzz&autoplay=1'],
]);

it('returns another host look-alike and external urls unchanged and marked not VideoCore', function (string $url): void {
    $result = $this->attachment->normalize($url, AttachmentContext::public());

    expect($result->status)->toBe(AttachmentStatus::External)->and($result->value)->toBe($url)->and($result->isVideoCore())->toBeFalse();
})->with([
    'youtube' => 'https://www.youtube.com/embed/abc',
    'vimeo' => 'https://player.vimeo.com/video/123?h=abc&amp;autoplay=1',
    'look-alike host' => 'https://app.videocore.example.evil.test/embed/0198c7a2-0000-7000-8000-000000000001',
    'look-alike subdomain' => 'https://evil.app.videocore.example/embed/0198c7a2-0000-7000-8000-000000000001',
]);

it('treats a video of another account as unknown', function (): void {
    attachVideo(1, ['account_id' => '0198c7a2-0000-7000-8000-0000000000aa']);

    $result = $this->attachment->normalize(attachUrl(1), AttachmentContext::lesson());

    expect($result->isRefused())->toBeTrue()->and($result->message)->toBe(__('videocore::attachment.unknown_video'));
});

it('refuses an unknown video and suggests a sync', function (): void {
    $result = $this->attachment->normalize(attachUrl(9), AttachmentContext::lesson());

    expect($result->isRefused())->toBeTrue()->and($result->message)->toContain('sync');
});

it('decides by state', function (VideoState $state, string $status, ?string $key): void {
    attachVideo(1, [], $state);

    $result = $this->attachment->normalize(attachUrl(1), AttachmentContext::lesson());

    expect($result->status->value)->toBe($status)
        ->and($result->message)->toBe($key === null ? null : __('videocore::attachment.'.$key));
})->with([
    'ready' => [VideoState::Ready, 'attached', null],
    'processing' => [VideoState::Processing, 'attached_processing', 'processing'],
    'queued' => [VideoState::Queued, 'attached_processing', 'processing'],
    'uploading' => [VideoState::Uploading, 'attached_processing', 'processing'],
    'failed' => [VideoState::Failed, 'refused', 'failed'],
    'archived' => [VideoState::Archived, 'refused', 'archived'],
    'deleted' => [VideoState::Deleted, 'refused', 'deleted'],
    'unknown' => [VideoState::Unknown, 'refused', 'unknown_state'],
]);

it('refuses a tombstone as deleted', function (): void {
    VideoCoreVideo::factory()->tombstone()->create(['video_id' => attachId(1), 'account_id' => ATTACH_ACCOUNT]);

    expect($this->attachment->normalize(attachUrl(1), AttachmentContext::lesson())->message)->toBe(__('videocore::attachment.deleted'));
});

it('refuses a protected video in a public context only', function (ContentType $type, bool $allowed): void {
    attachVideo(1, ['require_signed_embed' => true]);

    $result = $this->attachment->normalize(attachUrl(1), AttachmentContext::forType($type, 5));

    expect($result->isAllowed())->toBe($allowed);

    if (! $allowed) {
        expect($result->message)->toBe(__('videocore::attachment.protected_public'))->and($result->value)->toBe(attachUrl(1));
    }
})->with([
    'webinar' => [ContentType::Webinar, true],
    'part' => [ContentType::WebinarPart, true],
    'element' => [ContentType::WebinarPartElement, true],
    'product' => [ContentType::Product, false],
    'post' => [ContentType::Post, false],
    'promo' => [ContentType::Promo, false],
]);

it('allows an unprotected video in a public context', function (): void {
    attachVideo(1);

    expect($this->attachment->normalize(attachUrl(1), AttachmentContext::public(ContentType::Product))->status)->toBe(AttachmentStatus::Attached);
});

it('never calls the API to normalize', function (): void {
    attachVideo(1);
    $this->attachment->normalize(attachUrl(1), AttachmentContext::lesson());

    $this->fake->assertNothingCalled();
});

it('adds only the missing origins and leaves a narrower rule alone', function (): void {
    $this->fake->seedVideo(['id' => attachId(1)]);
    $this->fake->seedRule(attachId(1), 'https://shop.example', PathMode::Prefix, '/lessons');

    $result = $this->attachment->ensurePlayable(attachId(1));

    expect($result->ok)->toBeTrue()->and($result->added)->toBe(['https://www.shop.example']);
    $this->fake->assertCalled('addEmbedRule', 1);
    $this->fake->assertNotCalled('removeEmbedRule');
    $stored = collect($this->fake->listEmbedRules(attachId(1)))->firstWhere('origin', 'https://shop.example');
    expect($stored->pathMode)->toBe(PathMode::Prefix)->and($stored->pathRule)->toBe('/lessons');
});

it('adds nothing when every origin already has a rule', function (): void {
    $this->fake->seedVideo(['id' => attachId(1)]);
    $this->fake->seedRule(attachId(1), 'https://shop.example');
    $this->fake->seedRule(attachId(1), 'https://www.shop.example');

    $result = $this->attachment->ensurePlayable(attachId(1));

    expect($result->ok)->toBeTrue()->and($result->added)->toBe([]);
    $this->fake->assertNotCalled('addEmbedRule');
});

it('reports a missing videos:write ability without throwing', function (): void {
    $this->fake->seedVideo(['id' => attachId(1)]);
    $account = FakeVideoCoreApi::defaultAccountData();
    $this->fake->seedAccount(['api_key' => [...$account['api_key'], 'abilities' => ['account:read', 'videos:read']]]);

    $result = $this->attachment->ensurePlayable(attachId(1));

    expect($result->ok)->toBeFalse()->and($result->message)->toBe(__('videocore::attachment.ensure.ability_missing'));
});

it('reports an unreachable API without throwing', function (): void {
    $this->fake->seedVideo(['id' => attachId(1)]);
    $this->fake->failNextAsUnavailable();

    $result = $this->attachment->ensurePlayable(attachId(1));

    expect($result->ok)->toBeFalse()->and($result->message)->toBe(__('videocore::videos.errors.unavailable'));
});

it('reports a missing origin configuration', function (): void {
    config(['videocore.origins' => []]);

    expect($this->attachment->ensurePlayable(attachId(1))->message)->toBe(__('videocore::attachment.ensure.no_origins'));
});

it('validates array shaped fields with one error per locale', function (): void {
    attachVideo(1, ['require_signed_embed' => true]);
    attachVideo(2);

    $validator = Validator::make(
        ['video' => ['pl' => attachUrl(1), 'en' => attachUrl(2), 'de' => 'https://www.youtube.com/embed/abc', 'fr' => '']],
        ['video.*' => ['nullable', new AttachableVideo(AttachmentContext::public(ContentType::Product))]],
    );

    expect($validator->fails())->toBeTrue()
        ->and(array_keys($validator->errors()->toArray()))->toBe(['video.pl'])
        ->and($validator->errors()->first('video.pl'))->toBe(__('videocore::attachment.protected_public'));
});

it('normalizes a whole locale array to canonical values', function (): void {
    attachVideo(1);
    attachVideo(2, ['require_signed_embed' => true]);

    $batch = $this->attachment->normalizeLocales([
        'pl' => attachUrl(1, '?vc_sig=x&amp;mute=1'),
        'en' => 'https://vimeo.com/1',
        'de' => attachUrl(2),
        'fr' => null,
    ], AttachmentContext::public());

    expect($batch->values())->toBe(['pl' => attachUrl(1, '?mute=1'), 'en' => 'https://vimeo.com/1', 'de' => attachUrl(2), 'fr' => ''])
        ->and($batch->hasErrors())->toBeTrue()
        ->and(array_keys($batch->errors()))->toBe(['de'])
        ->and($batch->videoIds())->toBe([attachId(1)]);
});

it('forgets the used-in cache after a save and ensures every attached video', function (): void {
    config(['videocore.library.used_in_cache_seconds' => 60]);
    $this->fake->seedVideo(['id' => attachId(1)]);
    attachVideo(1);
    Cache::put('videocore.library.used_in.v2', ['stale'], 60);
    $batch = $this->attachment->normalizeLocales(['pl' => attachUrl(1), 'en' => attachUrl(1)], AttachmentContext::lesson());

    $outcomes = $this->attachment->afterStored($batch);

    expect(Cache::has('videocore.library.used_in.v2'))->toBeFalse()
        ->and(array_keys($outcomes))->toBe([attachId(1)])
        ->and($outcomes[attachId(1)]->ok)->toBeTrue();
    expect(resolve(UsedInScanner::class))->toBeInstanceOf(UsedInScanner::class);
});

it('never lets a failure escape afterStored and reports it without context', function (Throwable $failure): void {
    $reported = [];
    app()->instance(ExceptionHandler::class, new class($reported) implements ExceptionHandler
    {
        /** @param  list<Throwable>  $sink */
        public function __construct(public array &$sink) {}

        public function report(Throwable $e): void
        {
            $this->sink[] = $e;
        }

        public function shouldReport(Throwable $e): bool
        {
            return true;
        }

        public function render($request, Throwable $e): never
        {
            throw $e;
        }

        public function renderForConsole($output, Throwable $e): void {}
    });
    attachVideo(1);
    $this->app->instance(VideoCoreApi::class, Mockery::mock(VideoCoreApi::class, function ($mock) use ($failure): void {
        $mock->shouldReceive('listEmbedRules')->andThrow($failure);
    }));
    $batch = $this->attachment->normalizeLocales(['pl' => attachUrl(1)], AttachmentContext::lesson());

    $outcomes = resolve(VideoAttachment::class)->afterStored($batch);

    expect($outcomes[attachId(1)]->ok)->toBeFalse()
        ->and($outcomes[attachId(1)]->message)->toBe((string) __('videocore::attachment.ensure.unavailable'))
        ->and($reported)->toHaveCount(1)
        ->and($reported[0])->toBe($failure);
})->with([
    'invalid argument from a client guard' => fn () => new InvalidArgumentException('bad id'),
    'database error' => fn () => new QueryException('sqlite', 'select 1', [], new RuntimeException('db down')),
    'type error from the ensurer' => fn () => new TypeError('wrong type'),
    'unexpected runtime error' => fn () => new RuntimeException('boom'),
]);

it('still returns the other outcomes when the used-in cache cannot be dropped', function (): void {
    $this->fake->seedVideo(['id' => attachId(1)]);
    attachVideo(1);
    $batch = $this->attachment->normalizeLocales(['pl' => attachUrl(1)], AttachmentContext::lesson());
    Cache::partialMock()->shouldReceive('forget')->andThrow(new RuntimeException('cache down'));

    $outcomes = $this->attachment->afterStored($batch);

    expect($outcomes[attachId(1)]->ok)->toBeTrue();
});

it('refuses a non-string, non-null locale value instead of clearing it', function (mixed $value): void {
    $batch = $this->attachment->normalizeLocales(['pl' => $value], AttachmentContext::public());

    expect($batch->errors())->toBe(['pl' => (string) __('videocore::attachment.input.invalid_type')]);

    $validator = Validator::make(
        ['video' => ['pl' => $value]],
        ['video.*' => ['nullable', new AttachableVideo(AttachmentContext::public(ContentType::Product))]],
    );

    expect($validator->errors()->keys())->toBe(['video.pl']);
})->with([
    'array' => [['x']],
    'integer' => [5],
    'boolean' => [true],
    'false' => [false],
]);

it('treats null as an empty field and leaves a missing locale out', function (): void {
    $batch = $this->attachment->normalizeLocales(['pl' => null], AttachmentContext::public());

    expect($batch->hasErrors())->toBeFalse()
        ->and($batch->values())->toBe(['pl' => ''])
        ->and(array_keys($batch->results))->toBe(['pl']);

    $validator = Validator::make(['video' => ['pl' => null]], ['video.*' => ['nullable', new AttachableVideo(AttachmentContext::public(ContentType::Product))]]);

    expect($validator->passes())->toBeTrue();
});
