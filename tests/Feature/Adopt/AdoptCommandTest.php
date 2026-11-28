<?php

declare(strict_types=1);

use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Database\Factories\VideoCoreVideoFactory;
use Core45\VideoCore\Enums\PathMode;
use Core45\VideoCore\Enums\VideoState;
use Core45\VideoCore\Library\ContentType;
use Core45\VideoCore\Models\VideoCoreVideo;
use Core45\VideoCore\Testing\FakeVideoCoreApi;
use Core45\VideoCore\Tests\Feature\VideoCoreFixtures as Fixtures;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

const ADOPT_ACCOUNT = '0198c7a2-0000-7000-8000-0000000000ff';

beforeEach(function (): void {
    Fixtures::configure();
    config([
        'videocore.url' => FakeVideoCoreApi::BASE_URL,
        'videocore.library.used_in_cache_seconds' => 0,
        'videocore.extra_sources' => ['shop.promo_video' => 'Shop setting'], 'shop.promo_video' => null,
    ]);
    app()->instance(VideoCoreApi::class, new FakeVideoCoreApi);
    app()->setLocale('en');
    DB::statement('PRAGMA defer_foreign_keys = ON');
});

function adoptFake(): FakeVideoCoreApi
{
    /** @var FakeVideoCoreApi */
    return resolve(VideoCoreApi::class);
}

function adoptId(int $number): string
{
    return sprintf('0198c7a2-0000-7000-8000-%012d', $number);
}

function adoptUrl(int $number, string $suffix = ''): string
{
    return FakeVideoCoreApi::BASE_URL.'/embed/'.adoptId($number).$suffix;
}

/**
 * A mirror row (and, unless it is deleted, the same video in the fake) in the given state.
 *
 * @param  list<array<string, mixed>>  $rules
 */
function adoptVideo(int $number, VideoState $state = VideoState::Ready, bool $protected = false, array $rules = []): void
{
    /** @var VideoCoreVideoFactory $factory */
    $factory = VideoCoreVideo::factory()->inState($state);
    $factory = $state === VideoState::Deleted ? $factory->tombstone() : $factory;
    $factory->create([
        'video_id' => adoptId($number),
        'title' => 'Video '.$number,
        'require_signed_embed' => $protected,
        'embed_rules' => $rules,
    ]);

    if ($state !== VideoState::Deleted) {
        adoptFake()->seedVideo(['id' => adoptId($number), 'state' => $state, 'embed' => ['require_signed_embed' => $protected]]);
    }
}

function adoptStore(ContentType $type, int $contentId, string $locale, string $value): void
{
    $row = [
        (string) $type->foreignKey() => $contentId,
        'locale' => $locale,
        (string) $type->urlColumn() => $value,
        (string) $type->titleColumn() => 'Title '.$contentId,
    ];

    DB::table((string) $type->translationTable())->insert($row);
}

/**
 * @param  array<string, mixed>  $options
 */
function adoptRun(array $options = []): array
{
    $exit = Artisan::call('videocore:adopt', ['--no-sync' => true, ...$options]);

    return [$exit, Artisan::output()];
}

function adoptContentSnapshot(): string
{
    return json_encode([DB::table('webinar_translations')->get(), DB::table('post_translations')->get()], JSON_THROW_ON_ERROR);
}

it('changes nothing in dry run, even when fixes are asked for', function (): void {
    adoptVideo(1);
    adoptStore(ContentType::Post, 1, 'pl', '<iframe src="'.adoptUrl(1, '?autoplay=1&amp;vc_sig=abc').'"></iframe>');
    $before = adoptContentSnapshot();
    $mirrorBefore = VideoCoreVideo::query()->get()->toJson();

    [$exit, $output] = adoptRun(['--dry-run' => true, '--fix-urls' => true, '--add-rules' => true]);

    expect($exit)->toBe(0)
        ->and(adoptContentSnapshot())->toBe($before)
        ->and(VideoCoreVideo::query()->get()->toJson())->toBe($mirrorBefore)
        ->and($output)->toContain('nothing in the content or at VideoCore is changed')
        ->and($output)->not->toContain('vc_sig');

    foreach (['addEmbedRule', 'removeEmbedRule', 'updateVideo', 'deleteVideo', 'archiveVideo', 'reprocessVideo'] as $write) {
        adoptFake()->assertNotCalled($write);
    }
});

it('reports without changes when no action option is given', function (): void {
    adoptVideo(1);
    adoptStore(ContentType::Post, 1, 'pl', adoptUrl(1, '?foo=1'));
    $before = adoptContentSnapshot();

    adoptRun();

    expect(adoptContentSnapshot())->toBe($before);
    adoptFake()->assertNotCalled('addEmbedRule');
});

it('classifies every bucket and exits 1 for videos that cannot play', function (): void {
    adoptVideo(1);
    adoptVideo(2, VideoState::Processing);
    adoptVideo(3, VideoState::Failed);
    adoptVideo(4, VideoState::Archived);
    adoptVideo(5, VideoState::Deleted);

    foreach ([1, 2, 3, 4, 5, 6] as $number) {
        adoptStore(ContentType::Webinar, $number, 'pl', adoptUrl($number));
    }

    [$exit, $output] = adoptRun();

    expect($exit)->toBe(1)
        ->and($output)->toContain('ready: 1')
        ->toContain('not ready yet (uploading or processing): 1')
        ->toContain('failed: 1')
        ->toContain('archived: 1')
        ->toContain('deleted: 1')
        ->toContain('unknown to this account (another account or a mistyped id): 1')
        ->toContain(adoptId(6));
});

it('exits 0 when every used video is ready or still processing', function (): void {
    adoptVideo(1);
    adoptVideo(2, VideoState::Processing);
    adoptStore(ContentType::Webinar, 1, 'pl', adoptUrl(1));
    adoptStore(ContentType::Product, 1, 'pl', adoptUrl(2));

    [$exit, $output] = adoptRun();

    expect($exit)->toBe(0)->and($output)->toContain('Videos used by the shop content: 2');
});

it('lists videos used in lessons and on public pages', function (): void {
    adoptVideo(1);
    adoptStore(ContentType::Webinar, 1, 'pl', adoptUrl(1));
    adoptStore(ContentType::Product, 1, 'pl', adoptUrl(1));

    [$exit, $output] = adoptRun();

    expect($exit)->toBe(0)->and($output)->toContain('cannot be protected until split): 1');
});

it('flags a protected video on public content as an error', function (): void {
    adoptVideo(1, protected: true);
    adoptStore(ContentType::Post, 1, 'pl', adoptUrl(1));

    [$exit, $output] = adoptRun();

    expect($exit)->toBe(1)->and($output)->toContain('ERROR: protected videos on public pages');
});

it('accepts a protected video used only in lessons', function (): void {
    adoptVideo(1, protected: true);
    adoptStore(ContentType::Webinar, 1, 'pl', adoptUrl(1));

    expect(adoptRun()[0])->toBe(0);
});

it('lists a video unknown to this account in its own error section of the dry run', function (): void {
    adoptStore(ContentType::Post, 7, 'pl', adoptUrl(9));

    [$exit, $output] = adoptRun(['--dry-run' => true]);

    expect($exit)->toBe(1)
        ->and($output)->toContain('ERROR: videos unknown to this account')
        ->toMatch('/unknown to this account \(another account, a deleted account or a mistyped id\): 1/')
        ->toContain(adoptId(9));
});

it('lists embed links on a foreign VideoCore host as an error and never rewrites them', function (): void {
    $foreign = 'https://app.foreign.example/embed/'.adoptId(3);
    adoptStore(ContentType::Product, 4, 'pl', $foreign.'?autoplay=1&vc_sig=secret&vc_exp=9');
    adoptStore(ContentType::Webinar, 5, 'pl', 'https://www.youtube.com/embed/d5BK3s7Xm8s');

    [$exit, $output] = adoptRun(['--dry-run' => true]);

    expect($exit)->toBe(1)
        ->and($output)->toContain('ERROR: VideoCore embed links on another host than VIDEOCORE_URL: 1')
        ->toContain('app.foreign.example')
        ->toContain($foreign.'?autoplay=1')
        ->not->toContain('vc_sig')
        ->toContain('Vimeo and YouTube URLs still in use (information for a migration, not touched): 1');

    adoptRun(['--fix-urls' => true]);

    expect(DB::table('product_translations')->where('product_id', 4)->value('video'))->toBe($foreign.'?autoplay=1&vc_sig=secret&vc_exp=9');
});

it('lists links on the VideoCore host that are not a valid embed address as an error and never rewrites them', function (string $stored, string $shown): void {
    adoptStore(ContentType::Product, 6, 'pl', $stored);

    [$exit, $output] = adoptRun(['--dry-run' => true]);

    expect($exit)->toBe(1)
        ->and($output)->toContain('ERROR: links on the VideoCore host that are not a valid embed address: 1')
        ->toContain($shown)
        ->not->toContain('vc_sig')
        ->not->toContain('Nothing needs attention');

    adoptRun(['--fix-urls' => true]);

    expect(DB::table('product_translations')->where('product_id', 6)->value('video'))->toBe($stored);
})->with([
    'upper-case UUID' => [FakeVideoCoreApi::BASE_URL.'/embed/'.strtoupper(adoptId(7)).'?vc_sig=secret', FakeVideoCoreApi::BASE_URL.'/embed/'.strtoupper(adoptId(7))],
    'port' => ['https://app.videocore.test:8443/embed/'.adoptId(7).'?autoplay=1&vc_sig=secret', 'https://app.videocore.test:8443/embed/'.adoptId(7).'?autoplay=1'],
    'trailing slash' => [adoptUrl(7, '/'), adoptUrl(7, '/')],
    'path prefix' => [FakeVideoCoreApi::BASE_URL.'/v/embed/'.adoptId(7), FakeVideoCoreApi::BASE_URL.'/v/embed/'.adoptId(7)],
]);

it('re-checks values stored while the package was not configured once it is', function (): void {
    config(['videocore.url' => null]);
    $protected = 'https://app.foreign.example/embed/'.adoptId(1);
    $unknown = 'https://app.foreign.example/embed/'.adoptId(2);
    adoptStore(ContentType::Post, 1, 'pl', $protected);
    adoptStore(ContentType::Product, 2, 'pl', $unknown);

    config(['videocore.url' => 'https://app.foreign.example']);
    adoptVideo(1, protected: true);

    [$exit, $output] = adoptRun(['--dry-run' => true]);

    expect($exit)->toBe(1)
        ->and($output)->toContain('ERROR: protected videos on public pages (visitors cannot play them): 1')
        ->toContain('ERROR: videos unknown to this account (another account, a deleted account or a mistyped id): 1')
        ->toContain(adoptId(2));
});

it('lists Vimeo and YouTube URLs without touching them', function (): void {
    adoptStore(ContentType::Post, 1, 'pl', 'https://player.vimeo.com/video/123?h=abc&amp;autoplay=1');
    adoptStore(ContentType::Post, 2, 'pl', 'https://www.youtube.com/embed/abcdefghijk');
    $before = adoptContentSnapshot();

    [$exit, $output] = adoptRun(['--fix-urls' => true]);

    expect($exit)->toBe(0)
        ->and($output)->toContain('Vimeo and YouTube URLs still in use')->toContain('player.vimeo.com')->toContain('youtube.com')
        ->and(adoptContentSnapshot())->toBe($before);
});

it('rewrites only VideoCore URLs, per locale, and is idempotent', function (): void {
    adoptVideo(1);
    $vimeo = 'https://player.vimeo.com/video/123?h=abc&amp;autoplay=1';
    $stamp = now()->toDateTimeString();
    foreach ([1, 2] as $id) {
        DB::table('posts')->insert(['id' => $id, 'created_at' => $stamp, 'updated_at' => $stamp]);
    }

    adoptStore(ContentType::Post, 1, 'pl', adoptUrl(1, '?autoplay=1&amp;vc_sig=abc&amp;extra=1'));
    adoptStore(ContentType::Post, 1, 'en', $vimeo);
    adoptStore(ContentType::Post, 2, 'pl', '<iframe src="'.adoptUrl(1, '?mute=1&amp;loop=1').'" title="x"></iframe> '.$vimeo);
    Cache::put('videocore.library.used_in.v2', ['stale'], 600);

    [$exit, $output] = adoptRun(['--fix-urls' => true]);

    expect($exit)->toBe(0)
        ->and(DB::table('post_translations')->where('post_id', 1)->where('locale', 'pl')->value('video'))->toBe(adoptUrl(1, '?autoplay=1'))
        ->and(DB::table('post_translations')->where('post_id', 1)->where('locale', 'en')->value('video'))->toBe($vimeo)
        ->and(DB::table('post_translations')->where('post_id', 2)->value('video'))->toBe('<iframe src="'.adoptUrl(1, '?mute=1&loop=1').'" title="x"></iframe> '.$vimeo)
        ->and(Cache::get('videocore.library.used_in.v2'))->toBeNull()
        ->and($output)->toContain('URLs rewritten: 2');

    $after = adoptContentSnapshot();
    [, $second] = adoptRun(['--fix-urls' => true]);

    expect(adoptContentSnapshot())->toBe($after)->and($second)->toContain('VideoCore URLs not in canonical form: 0');
});

it('leaves the promo configuration value alone and says so', function (): void {
    adoptVideo(1);
    config(['shop.promo_video' => adoptUrl(1, '?autoplay=1&amp;mute=1')]);

    [, $output] = adoptRun(['--fix-urls' => true]);

    expect($output)->toContain('configuration value')
        ->and(config('shop.promo_video'))->toBe(adoptUrl(1, '?autoplay=1&amp;mute=1'));
});

it('adds only the missing origins and never touches an existing rule', function (): void {
    config(['videocore.origins' => ['https://shop.example', 'https://www.shop.example']]);
    adoptVideo(1, rules: [['id' => adoptId(900), 'origin' => 'https://shop.example', 'path_mode' => 'prefix', 'path_rule' => '/lessons', 'created_at' => '2026-11-01T00:00:00Z']]);
    adoptFake()->seedRule(adoptId(1), 'https://shop.example', PathMode::Prefix, '/lessons');
    adoptStore(ContentType::Webinar, 1, 'pl', adoptUrl(1));

    [, $output] = adoptRun(['--add-rules' => true]);

    $calls = adoptFake()->calls('addEmbedRule');

    expect($calls)->toHaveCount(1)
        ->and($calls[0]['arguments']['origin'])->toBe('https://www.shop.example')
        ->and($output)->toContain('Rules added: 1');
    adoptFake()->assertNotCalled('removeEmbedRule');
});

it('reports each refusal when adding rules and carries on', function (): void {
    $account = FakeVideoCoreApi::defaultAccountData();
    $account['api_key']['abilities'] = ['account:read', 'videos:read'];
    adoptFake()->seedAccount($account);
    adoptVideo(1);
    adoptVideo(2);
    adoptStore(ContentType::Webinar, 1, 'pl', adoptUrl(1));
    adoptStore(ContentType::Webinar, 2, 'pl', adoptUrl(2));

    [$exit, $output] = adoptRun(['--add-rules' => true]);

    expect($exit)->toBe(0)
        ->and(adoptFake()->calls('addEmbedRule'))->toHaveCount(2)
        ->and($output)->toContain('refused: 2');
});

it('writes the findings as CSV and refuses to overwrite without force', function (): void {
    adoptVideo(1);
    adoptStore(ContentType::Webinar, 1, 'pl', adoptUrl(1, '?autoplay=1&amp;vc_sig=secret'));
    $path = sys_get_temp_dir().'/adopt-'.bin2hex(random_bytes(4)).'.csv';

    [$exit] = adoptRun(['--report' => $path]);
    $csv = (string) file_get_contents($path);

    expect($exit)->toBe(0)
        ->and($csv)->toContain('section,severity,video_id')->toContain('reference')->toContain('non_canonical')->toContain(adoptId(1))
        ->and($csv)->not->toContain('secret');

    file_put_contents($path, 'keep');
    [$refused, $message] = adoptRun(['--report' => $path]);

    expect($refused)->toBe(2)->and($message)->toContain('already exists')->and(file_get_contents($path))->toBe('keep');

    [$forced] = adoptRun(['--report' => $path, '--force' => true]);

    expect($forced)->toBe(0)->and((string) file_get_contents($path))->toContain('section,severity');
    File::delete($path);
});

it('writes the findings as JSON when the name ends in .json', function (): void {
    adoptVideo(1, VideoState::Failed);
    adoptStore(ContentType::Webinar, 1, 'pl', adoptUrl(1));
    $path = sys_get_temp_dir().'/adopt-'.bin2hex(random_bytes(4)).'.json';

    [$exit] = adoptRun(['--report' => $path]);
    $json = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
    File::delete($path);

    expect($exit)->toBe(1)
        ->and($json['summary']['errors'])->toBe(1)
        ->and($json['summary']['videos']['failed'])->toBe(1)
        ->and($json['findings'][0])->toMatchArray(['section' => 'reference', 'video_id' => adoptId(1), 'audience' => 'lesson']);
});

it('cannot run when the package is not configured', function (): void {
    config(['videocore.url' => null]);

    [$exit, $output] = adoptRun();

    expect($exit)->toBe(2)->and($output)->toContain('not configured');
});

it('cannot run when VideoCore is unreachable, with or without the sync', function (): void {
    adoptFake()->failNextAsUnavailable();
    [$exit, $output] = adoptRun(['--no-sync' => false]);

    expect($exit)->toBe(2)->and($output)->toContain('sync before the scan failed');

    adoptFake()->failNextAsUnavailable();
    [$exit, $output] = adoptRun();

    expect($exit)->toBe(2)->and($output)->toContain('could not be reached');
});

it('runs an incremental sync first unless told not to', function (): void {
    adoptFake()->seedVideo(['id' => adoptId(1)]);
    adoptStore(ContentType::Webinar, 1, 'pl', adoptUrl(1));

    [$exit, $output] = adoptRun(['--no-sync' => false]);

    expect($exit)->toBe(0)
        ->and(VideoCoreVideo::query()->where('video_id', adoptId(1))->exists())->toBeTrue()
        ->and($output)->toContain('Library synchronised');
    adoptFake()->assertCalled('listVideos');
});

it('prints the same translation keys in Polish and English', function (): void {
    $english = require dirname(__DIR__, 3).'/resources/lang/en/adopt.php';
    $polish = require dirname(__DIR__, 3).'/resources/lang/pl/adopt.php';

    expect(Arr::dot($polish))->toHaveKeys(array_keys(Arr::dot($english)))
        ->and(Arr::dot($english))->toHaveKeys(array_keys(Arr::dot($polish)));

    app()->setLocale('pl');
    adoptVideo(1, VideoState::Failed);
    adoptStore(ContentType::Webinar, 1, 'pl', adoptUrl(1));

    expect(adoptRun()[1])->toContain('Filmy według stanu');
});
