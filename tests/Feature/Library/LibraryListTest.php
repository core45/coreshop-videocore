<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Library\CurrentAccount;
use Core45\VideoCore\Library\UsedInScanner;
use Core45\VideoCore\Models\VideoCoreVideo;
use Core45\VideoCore\Testing\FakeVideoCoreApi;
use Core45\VideoCore\Tests\Feature\Library\LibraryRoutes;
use Core45\VideoCore\Tests\Feature\VideoCoreFixtures;
use Core45\VideoCore\Tests\Fixtures\Shop;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

const LIBRARY_ACCOUNT = '0198c7a2-0000-7000-8000-0000000000ff';

beforeEach(function (): void {
    config(['app.key' => 'base64:'.base64_encode(str_repeat('k', 32))]);
    LibraryRoutes::register();
    Http::preventStrayRequests();

    config([
        'videocore.url' => VideoCoreFixtures::URL,
        'videocore.library.used_in_cache_seconds' => 0,
        'videocore.extra_sources' => [],
    ]);
    DB::statement('PRAGMA defer_foreign_keys = ON');

    $this->fake = new FakeVideoCoreApi;
    app()->instance(VideoCoreApi::class, $this->fake);
    CurrentAccount::remember(LIBRARY_ACCOUNT);
});

function libraryUser(array $permissions = ['videocore_access']): mixed
{
    if (! in_array('videocore_access', $permissions, true)) {
        return Shop::customer();
    }

    return VideoCoreFixtures::admin(in_array('videocore_manage', $permissions, true));
}

function libraryVideoId(int $number): string
{
    return sprintf('0198c7a2-0000-7000-8000-%012d', $number);
}

/**
 * @param  array<string, mixed>  $query
 * @return array<string, mixed>
 */
function libraryTableParams(array $query = []): array
{
    $names = ['poster', 'title', 'state', 'duration_seconds', 'source_bytes', 'require_signed_embed', 'used_in', 'remote_updated_at'];
    $columns = [];

    foreach ($names as $index => $name) {
        $columns[] = [
            'data' => ['poster', 'title', 'state', 'duration', 'size', 'protection', 'used_in', 'updated'][$index],
            'name' => $name,
            'searchable' => $name === 'title' ? 'true' : 'false',
            'orderable' => in_array($name, ['poster', 'used_in'], true) ? 'false' : 'true',
        ];
    }

    return array_replace(['draw' => 1, 'start' => 0, 'length' => 25, 'columns' => $columns], $query);
}

/**
 * @param  array<string, mixed>  $query
 */
function libraryRows(mixed $test, array $query = []): array
{
    $json = $test->actingAs(libraryUser())->getJson(route('admin.videocore.library.data', libraryTableParams($query)))->assertOk()->json();

    return $json;
}

function libraryTitles(array $json): array
{
    return array_map(fn (array $row): string => trim(strip_tags($row['title'])), $json['data']);
}

function libraryUsePost(int $postId, string $videoId, string $title = 'Blog post'): void
{
    DB::table('post_translations')->insert([
        'post_id' => $postId, 'locale' => 'pl', 'video' => VideoCoreFixtures::URL.'/embed/'.$videoId,
        'title' => $title,
    ]);
}

it('shows the page to a user with videocore_access, the quota cards and the table shell', function (): void {
    $this->actingAs(libraryUser())
        ->get(route('admin.videocore.library.index'))
        ->assertOk()
        ->assertSee(__('videocore::library.title'))
        ->assertSee(__('videocore::common.quota.labels.storage'))
        ->assertSee(json_encode(route('admin.videocore.library.data')), false);
});

it('refuses users without videocore_access, on the page and on the table data', function (): void {
    $user = libraryUser(['post_access']);

    $this->actingAs($user)->get(route('admin.videocore.library.index'))->assertForbidden();
    $this->actingAs($user)->getJson(route('admin.videocore.library.data'))->assertForbidden();
});

it('shows a notice that links to the Connection page when the package is not configured', function (): void {
    $this->fake->failNextAsNotConfigured();

    $this->actingAs(libraryUser())
        ->get(route('admin.videocore.library.index'))
        ->assertOk()
        ->assertSee(__('videocore::library.not_configured'))
        ->assertSee(route('admin.videocore.connection'), false)
        ->assertDontSee(json_encode(route('admin.videocore.library.data')), false);
});

it('still renders the table and a clear notice when the API is unreachable', function (): void {
    $this->fake->failNextAsUnavailable();

    $this->actingAs(libraryUser())
        ->get(route('admin.videocore.library.index'))
        ->assertOk()
        ->assertSee(__('videocore::connection.live.messages.unreachable'))
        ->assertSee(__('videocore::library.showing_mirror'))
        ->assertSee(json_encode(route('admin.videocore.library.data')), false);
});

it('lists mirror rows without any API call', function (): void {
    VideoCoreVideo::factory()->forAccount(LIBRARY_ACCOUNT)->count(3)->create();
    $this->fake->assertNothingCalled();

    $json = libraryRows($this);

    expect($json['recordsTotal'])->toBe(3)
        ->and($json['data'])->toHaveCount(3);
    $this->fake->assertNothingCalled();
});

it('returns the agreed columns with formatted values', function (): void {
    VideoCoreVideo::factory()->forAccount(LIBRARY_ACCOUNT)->create([
        'video_id' => libraryVideoId(1), 'title' => 'Opening <b>lesson</b>', 'duration_seconds' => 3725.0,
        'source_bytes' => 1073741824, 'require_signed_embed' => true, 'has_poster' => true,
    ]);

    $row = libraryRows($this)['data'][0];

    expect(array_keys($row))->toBe(['poster', 'title', 'state', 'duration', 'size', 'protection', 'used_in', 'updated'])
        ->and($row['poster'])->toContain('loading="lazy"')->toContain(route('videocore.api.poster', libraryVideoId(1)))
        ->and($row['title'])->toContain('Opening &lt;b&gt;lesson&lt;/b&gt;')->not->toContain('<b>')
        ->and($row['state'])->toContain(__('videocore::common.video_states.ready'))->toContain('badge-success')
        ->and($row['duration'])->toBe('1:02:05')
        ->and($row['size'])->toBe('1,00 GB')
        ->and($row['protection'])->toBe(__('videocore::library.protection.protected'));
});

it('uses an inline placeholder instead of the poster route when a video has no poster', function (): void {
    VideoCoreVideo::factory()->forAccount(LIBRARY_ACCOUNT)->create(['video_id' => libraryVideoId(2), 'has_poster' => false]);

    $row = libraryRows($this)['data'][0];

    expect($row['poster'])->toContain('data:image/svg+xml;base64,')->not->toContain('/poster');
});

it('searches by title', function (): void {
    VideoCoreVideo::factory()->forAccount(LIBRARY_ACCOUNT)->create(['title' => 'Yoga basics']);
    VideoCoreVideo::factory()->forAccount(LIBRARY_ACCOUNT)->create(['title' => 'Breathing']);
    VideoCoreVideo::factory()->forAccount(LIBRARY_ACCOUNT)->create(['title' => '100% focus']);

    expect(libraryTitles(libraryRows($this, ['search' => ['value' => 'yoga']])))->toBe(['Yoga basics'])
        ->and(libraryTitles(libraryRows($this, ['search' => ['value' => '100%']])))->toBe(['100% focus']);
});

it('filters by state', function (string $state, string $title): void {
    foreach (['ready', 'failed', 'processing', 'archived'] as $code) {
        VideoCoreVideo::factory()->forAccount(LIBRARY_ACCOUNT)->inState($code)->create(['title' => 'is '.$code]);
    }

    expect(libraryTitles(libraryRows($this, ['state' => $state])))->toBe([$title]);
})->with([
    ['ready', 'is ready'],
    ['failed', 'is failed'],
    ['processing', 'is processing'],
    ['archived', 'is archived'],
]);

it('filters videos that are not used anywhere', function (): void {
    VideoCoreVideo::factory()->forAccount(LIBRARY_ACCOUNT)->create(['video_id' => libraryVideoId(3), 'title' => 'Used']);
    VideoCoreVideo::factory()->forAccount(LIBRARY_ACCOUNT)->create(['video_id' => libraryVideoId(4), 'title' => 'Orphan']);
    libraryUsePost(1, libraryVideoId(3), 'Blog post');

    expect(libraryTitles(libraryRows($this, ['unused' => 1])))->toBe(['Orphan']);
});

it('shows the used-in count and the first item with a link to the host edit page', function (): void {
    VideoCoreVideo::factory()->forAccount(LIBRARY_ACCOUNT)->create(['video_id' => libraryVideoId(5)]);
    libraryUsePost(9, libraryVideoId(5), 'Blog post nine');
    libraryUsePost(10, libraryVideoId(5), 'Blog post ten');

    $cell = libraryRows($this)['data'][0]['used_in'];

    expect($cell)->toContain('Blog post nine')->toContain(route('admin.posts.edit', 9))->toContain('<strong>2</strong>');
});

it('hides tombstones by default, shows them with the filter and flags the ones content still uses', function (): void {
    VideoCoreVideo::factory()->forAccount(LIBRARY_ACCOUNT)->create(['title' => 'Alive']);
    VideoCoreVideo::factory()->forAccount(LIBRARY_ACCOUNT)->tombstone()->create(['video_id' => libraryVideoId(6), 'title' => 'Gone and used']);
    VideoCoreVideo::factory()->forAccount(LIBRARY_ACCOUNT)->tombstone()->create(['video_id' => libraryVideoId(7), 'title' => 'Gone']);
    libraryUsePost(1, libraryVideoId(6));

    $hidden = libraryRows($this);
    $shown = libraryRows($this, ['deleted' => 1]);
    $flagged = collect($shown['data'])->first(fn (array $row): bool => str_contains($row['title'], 'Gone and used'));
    $plain = collect($shown['data'])->first(fn (array $row): bool => str_contains($row['title'], 'Gone') && ! str_contains($row['title'], 'used'));

    expect(libraryTitles($hidden))->toBe(['Alive'])
        ->and($shown['recordsFiltered'])->toBe(3)
        ->and($flagged['title'])->toContain(__('videocore::library.deleted_still_used'))
        ->and($plain['title'])->not->toContain(__('videocore::library.deleted_still_used'))
        ->and(libraryTitles(libraryRows($this, ['state' => 'deleted'])))->toHaveCount(2);
});

it('sorts by a column and defaults to newest first', function (): void {
    $now = CarbonImmutable::now()->utc();
    VideoCoreVideo::factory()->forAccount(LIBRARY_ACCOUNT)->create(['title' => 'Old', 'remote_updated_at' => $now->subDays(3), 'source_bytes' => 300]);
    VideoCoreVideo::factory()->forAccount(LIBRARY_ACCOUNT)->create(['title' => 'New', 'remote_updated_at' => $now, 'source_bytes' => 100]);
    VideoCoreVideo::factory()->forAccount(LIBRARY_ACCOUNT)->create(['title' => 'Mid', 'remote_updated_at' => $now->subDay(), 'source_bytes' => 200]);

    expect(libraryTitles(libraryRows($this)))->toBe(['New', 'Mid', 'Old'])
        ->and(libraryTitles(libraryRows($this, ['order' => [['column' => 4, 'dir' => 'desc']]])))->toBe(['Old', 'Mid', 'New'])
        ->and(libraryTitles(libraryRows($this, ['order' => [['column' => 1, 'dir' => 'asc']]])))->toBe(['Mid', 'New', 'Old']);
});

it('paginates and caps the page size at 100', function (): void {
    VideoCoreVideo::factory()->forAccount(LIBRARY_ACCOUNT)->count(120)->create();

    $first = libraryRows($this, ['length' => 10]);
    $second = libraryRows($this, ['length' => 10, 'start' => 10]);
    $everything = libraryRows($this, ['length' => -1]);

    expect($first['data'])->toHaveCount(10)
        ->and($first['recordsFiltered'])->toBe(120)
        ->and($second['data'])->toHaveCount(10)
        ->and($everything['data'])->toHaveCount(100);
});

it('never shows another account videos', function (): void {
    VideoCoreVideo::factory()->forAccount(LIBRARY_ACCOUNT)->create(['title' => 'Mine']);
    VideoCoreVideo::factory()->forAccount('0198c7a2-0000-7000-8000-0000000000aa')->create(['title' => 'Theirs', 'synced_at' => CarbonImmutable::now()->utc()->subDay()]);

    expect(libraryTitles(libraryRows($this)))->toBe(['Mine']);
});

it('warns about content that points at a video that cannot play', function (): void {
    VideoCoreVideo::factory()->forAccount(LIBRARY_ACCOUNT)->inState('failed')->create(['video_id' => libraryVideoId(8)]);
    libraryUsePost(3, libraryVideoId(8), 'Broken post');
    libraryUsePost(4, libraryVideoId(9), 'Orphan post');

    $this->actingAs(libraryUser())
        ->get(route('admin.videocore.library.index'))
        ->assertOk()
        ->assertSee(__('videocore::library.broken.title'))
        ->assertSee('Broken post')
        ->assertSee('Orphan post')
        ->assertSee(route('admin.posts.edit', 3), false);
});

it('renders the used-in partial for one video', function (): void {
    libraryUsePost(1, libraryVideoId(10), 'Blog post');
    DB::table('webinar_translations')->insert(['webinar_id' => 2, 'locale' => 'pl', 'iframe' => '<iframe src="'.VideoCoreFixtures::URL.'/embed/'.libraryVideoId(10).'"></iframe>', 'name' => 'Course']);

    $html = view('videocore::admin.library.used-in', ['videoId' => libraryVideoId(10)])->render();

    expect($html)->toContain('Blog post')->toContain('Course')
        ->toContain(__('videocore::library.used_in.lesson'))->toContain(__('videocore::library.used_in.public'))
        ->toContain(route('admin.webinars.edit', 2));

    expect(view('videocore::admin.library.used-in', ['videoId' => libraryVideoId(11)])->render())
        ->toContain(__('videocore::library.used_in.empty'));
});

it('shows the Sync now form posting to the sync route to a user with videocore_manage', function (): void {
    $html = $this->actingAs(libraryUser(['videocore_access', 'videocore_manage']))
        ->get(route('admin.videocore.library.index'))
        ->assertOk()
        ->assertSee(__('videocore::library.sync_now'))
        ->getContent();

    expect($html)->toContain('action="'.route('admin.videocore.sync.run').'"');
});

it('hides the Sync now form from a user with only videocore_access', function (): void {
    $this->actingAs(libraryUser(['videocore_access']))
        ->get(route('admin.videocore.library.index'))
        ->assertOk()
        ->assertDontSee(__('videocore::library.sync_now'))
        ->assertDontSee(route('admin.videocore.sync.run'));
});

it('has every library string in both languages', function (): void {
    $flatten = function (array $values, string $prefix = '') use (&$flatten): array {
        $keys = [];

        foreach ($values as $key => $value) {
            is_array($value) ? $keys = [...$keys, ...$flatten($value, $prefix.$key.'.')] : $keys[] = $prefix.$key;
        }

        return $keys;
    };
    $english = require __DIR__.'/../../../resources/lang/en/library.php';

    expect($english)->not->toBeEmpty();

    foreach (['de', 'es', 'fr', 'it', 'pl'] as $locale) {
        expect($flatten(require __DIR__.'/../../../resources/lang/'.$locale.'/library.php'))->toBe($flatten($english));
    }

    foreach (['en', 'pl'] as $locale) {
        app()->setLocale($locale);
        expect(__('videocore::library.columns.title'))->not->toBe('videocore::library.columns.title');
    }
});

it('keeps the scanner cache short by default', function (): void {
    config(['videocore.library.used_in_cache_seconds' => 60]);
    $scanner = app(UsedInScanner::class);
    $scanner->forget();
    libraryUsePost(1, libraryVideoId(12));
    $scanner->map();
    libraryUsePost(2, libraryVideoId(13));

    expect($scanner->map())->toHaveCount(1);
    $scanner->forget();
});
