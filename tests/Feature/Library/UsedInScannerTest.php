<?php

declare(strict_types=1);

use Core45\VideoCore\Database\Factories\VideoCoreVideoFactory;
use Core45\VideoCore\Library\BrokenReference;
use Core45\VideoCore\Library\ContentType;
use Core45\VideoCore\Library\UsedInScanner;
use Core45\VideoCore\Models\VideoCoreVideo;
use Core45\VideoCore\Tests\Feature\Library\LibraryRoutes;
use Core45\VideoCore\Tests\Feature\VideoCoreFixtures;
use Illuminate\Support\Facades\DB;

const SCANNER_ACCOUNT = '0198c7a2-0000-7000-8000-0000000000ff';

beforeEach(function (): void {
    LibraryRoutes::register();
    config([
        'videocore.url' => VideoCoreFixtures::URL,
        'videocore.library.used_in_cache_seconds' => 0,
        'videocore.extra_sources' => [],
    ]);

    // Only the translation rows matter here, so the parent rows are not created (foreign keys are deferred, and the test transaction never commits).
    DB::statement('PRAGMA defer_foreign_keys = ON');
});

function scannerVideoUrl(string $videoId, string $suffix = ''): string
{
    return VideoCoreFixtures::URL.'/embed/'.$videoId.$suffix;
}

function scannerVideoId(int $number): string
{
    return sprintf('0198c7a2-0000-7000-8000-%012d', $number);
}

/**
 * Writes one translation row of the given content type holding $value in its URL column.
 */
function scannerStore(ContentType $type, int $contentId, string $locale, string $value, string $title = 'Some title'): void
{
    $row = [
        (string) $type->foreignKey() => $contentId,
        'locale' => $locale,
        (string) $type->urlColumn() => $value,
        (string) $type->titleColumn() => $title,
    ];

    DB::table((string) $type->translationTable())->insert($row);
}

it('finds a video in each of the five columns with the content type, locale and title', function (ContentType $type): void {
    scannerStore($type, 7, 'pl', '<iframe src="'.scannerVideoUrl(scannerVideoId(1)).'"></iframe>', 'My content');

    $references = app(UsedInScanner::class)->referencesFor(scannerVideoId(1));

    expect($references)->toHaveCount(1)
        ->and($references[0]->type)->toBe($type)
        ->and($references[0]->contentId)->toBe(7)
        ->and($references[0]->locale)->toBe('pl')
        ->and($references[0]->title)->toBe('My content')
        ->and($references[0]->isLessonContext())->toBe($type->isLessonContext());
})->with([
    'webinar' => [ContentType::Webinar],
    'part' => [ContentType::WebinarPart],
    'element' => [ContentType::WebinarPartElement],
    'post' => [ContentType::Post],
    'product' => [ContentType::Product],
]);

it('reads every locale and copes with encoded ampersands and query strings', function (): void {
    scannerStore(ContentType::Product, 3, 'pl', scannerVideoUrl(scannerVideoId(2), '?autoplay=1&amp;mute=1'));
    scannerStore(ContentType::Product, 3, 'en', scannerVideoUrl(scannerVideoId(2), '?loop=1&vc_sig=abc'));

    $references = app(UsedInScanner::class)->referencesFor(scannerVideoId(2));

    expect(array_map(fn ($reference): ?string => $reference->locale, $references))->toBe(['pl', 'en'])
        ->and($references[0]->itemKey())->toBe($references[1]->itemKey());
});

it('ignores foreign hosts and text without an embed URL', function (): void {
    scannerStore(ContentType::Post, 1, 'pl', 'https://player.vimeo.com/embed/'.scannerVideoId(3));
    scannerStore(ContentType::Post, 2, 'pl', 'https://example.org/embed/'.scannerVideoId(3));

    expect(app(UsedInScanner::class)->map())->toBe([]);
});

it('reads the promo config value as public content', function (): void {
    config([
        'shop.promo_video_url' => scannerVideoUrl(scannerVideoId(4), '?mute=1'),
        'videocore.extra_sources' => ['shop.promo_video_url'],
    ]);

    $references = app(UsedInScanner::class)->referencesFor(scannerVideoId(4));

    expect($references)->toHaveCount(1)
        ->and($references[0]->type)->toBe(ContentType::Promo)
        ->and($references[0]->contentId)->toBeNull()
        ->and($references[0]->isPublicContext())->toBeTrue()
        ->and($references[0]->editUrl)->toBeNull();
});

it('classifies webinar content as lesson context and the rest as public', function (): void {
    scannerStore(ContentType::Webinar, 1, 'pl', scannerVideoUrl(scannerVideoId(5)));
    scannerStore(ContentType::Product, 1, 'pl', scannerVideoUrl(scannerVideoId(5)));

    $references = app(UsedInScanner::class)->referencesFor(scannerVideoId(5));

    expect(collect($references)->where('type', ContentType::Webinar)->first()->isLessonContext())->toBeTrue()
        ->and(collect($references)->where('type', ContentType::Product)->first()->isPublicContext())->toBeTrue();
});

it('links to the host admin edit page when that route exists', function (): void {
    scannerStore(ContentType::Webinar, 12, 'pl', scannerVideoUrl(scannerVideoId(6)));

    $reference = app(UsedInScanner::class)->referencesFor(scannerVideoId(6))[0];

    expect($reference->editUrl)->toBe(route('admin.webinars.edit', 12));
});

it('uses a bounded number of queries however many videos exist', function (): void {
    $countQueries = function (): int {
        $queries = 0;
        DB::listen(function () use (&$queries): void {
            $queries++;
        });
        app(UsedInScanner::class)->map();

        return $queries;
    };

    scannerStore(ContentType::Webinar, 1, 'pl', scannerVideoUrl(scannerVideoId(10)));
    $few = $countQueries();

    foreach (range(11, 60) as $number) {
        scannerStore(ContentType::Post, $number, 'pl', scannerVideoUrl(scannerVideoId($number)));
    }

    expect($few)->toBe(5)
        ->and($countQueries())->toBe(5)
        ->and(app(UsedInScanner::class)->map())->toHaveCount(51);
});

it('caches the scan briefly and forget() clears it', function (): void {
    config(['videocore.library.used_in_cache_seconds' => 60]);
    $scanner = app(UsedInScanner::class);
    $scanner->forget();

    scannerStore(ContentType::Post, 1, 'pl', scannerVideoUrl(scannerVideoId(20)));
    expect($scanner->map())->toHaveCount(1);

    scannerStore(ContentType::Post, 2, 'pl', scannerVideoUrl(scannerVideoId(21)));
    expect($scanner->map())->toHaveCount(1);

    $scanner->forget();
    expect($scanner->map())->toHaveCount(2);
});

it('reports broken references: missing, deleted, failed and archived videos, but not ready ones', function (): void {
    foreach ([
        30 => VideoCoreVideo::factory()->forAccount(SCANNER_ACCOUNT)->inState('ready'),
        31 => VideoCoreVideo::factory()->forAccount(SCANNER_ACCOUNT)->inState('failed'),
        32 => VideoCoreVideo::factory()->forAccount(SCANNER_ACCOUNT)->inState('archived'),
        33 => VideoCoreVideo::factory()->forAccount(SCANNER_ACCOUNT)->tombstone(),
    ] as $number => $factory) {
        /** @var VideoCoreVideoFactory $factory */
        $factory->create(['video_id' => scannerVideoId($number)]);
        scannerStore(ContentType::Product, $number, 'pl', scannerVideoUrl(scannerVideoId($number)));
    }

    scannerStore(ContentType::Product, 34, 'pl', scannerVideoUrl(scannerVideoId(34)));
    VideoCoreVideo::factory()->forAccount('0198c7a2-0000-7000-8000-0000000000aa')->create(['video_id' => scannerVideoId(35)]);
    scannerStore(ContentType::Post, 35, 'pl', scannerVideoUrl(scannerVideoId(35)));

    $broken = collect(app(UsedInScanner::class)->brokenReferences(SCANNER_ACCOUNT))->keyBy('videoId');

    expect($broken->keys()->sort()->values()->all())->toBe([scannerVideoId(31), scannerVideoId(32), scannerVideoId(33), scannerVideoId(34), scannerVideoId(35)])
        ->and($broken[scannerVideoId(31)]->status)->toBe('failed')
        ->and($broken[scannerVideoId(32)]->status)->toBe('archived')
        ->and($broken[scannerVideoId(33)]->status)->toBe('deleted')
        ->and($broken[scannerVideoId(34)]->status)->toBe(BrokenReference::MISSING)
        ->and($broken[scannerVideoId(35)]->isMissing())->toBeTrue()
        ->and($broken[scannerVideoId(31)]->references[0]->title)->toBe('Some title');
});

it('answers the video page seam with label, url and public flag', function (): void {
    scannerStore(ContentType::Webinar, 5, 'pl', scannerVideoUrl(scannerVideoId(50)), 'Course');
    scannerStore(ContentType::Product, 6, 'pl', scannerVideoUrl(scannerVideoId(50)), 'Shop item');

    expect(app(UsedInScanner::class)->forVideo(scannerVideoId(50)))->toBe([
        ['label' => 'Course', 'url' => route('admin.webinars.edit', 5), 'isPublic' => false],
        ['label' => 'Shop item', 'url' => route('admin.products.edit', 6), 'isPublic' => true],
    ]);
});

it('finds nothing when VideoCore is not configured', function (): void {
    config(['videocore.url' => null]);
    scannerStore(ContentType::Post, 1, 'pl', scannerVideoUrl(scannerVideoId(40)));

    expect(app(UsedInScanner::class)->map())->toBe([]);
});
