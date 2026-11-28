<?php

declare(strict_types=1);

use Core45\VideoCore\Adopt\ReportFile;
use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Library\ContentType;
use Core45\VideoCore\Models\VideoCoreVideo;
use Core45\VideoCore\Testing\FakeVideoCoreApi;
use Core45\VideoCore\Tests\Feature\VideoCoreFixtures as Fixtures;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

beforeEach(function (): void {
    Fixtures::configure();
    config(['videocore.url' => FakeVideoCoreApi::BASE_URL, 'videocore.library.used_in_cache_seconds' => 0, 'videocore.extra_sources' => ['shop.promo_video' => 'Shop setting'], 'shop.promo_video' => null]);
    app()->instance(VideoCoreApi::class, new FakeVideoCoreApi);
    app()->setLocale('en');
    DB::statement('PRAGMA defer_foreign_keys = ON');
});

/**
 * Stores a post whose title is the given text and which embeds a VideoCore video.
 */
function adoptSecurityPost(string $title): void
{
    $videoId = '0198c7a2-0000-7000-8000-000000000001';
    VideoCoreVideo::factory()->create(['video_id' => $videoId, 'title' => 'Video']);
    resolve(VideoCoreApi::class)->seedVideo(['id' => $videoId]);

    DB::table((string) ContentType::Post->translationTable())->insert([
        (string) ContentType::Post->foreignKey() => 1,
        'locale' => 'pl',
        (string) ContentType::Post->urlColumn() => FakeVideoCoreApi::BASE_URL.'/embed/'.$videoId,
        (string) ContentType::Post->titleColumn() => $title,
    ]);
}

/**
 * Runs the private cell guard.
 */
function adoptSecuritySafeCell(string $value): string
{
    return (string) (new ReflectionMethod(ReportFile::class, 'safeCell'))->invoke(null, $value);
}

it('prefixes every dangerous leading character of a report cell', function (string $value): void {
    expect(adoptSecuritySafeCell($value))->toBe("'".$value);
})->with([
    'equals' => '=1+1',
    'plus' => '+1+1',
    'minus' => '-1+1',
    'at' => '@SUM(A1)',
    'tab' => "\t=1+1",
    'carriage return' => "\r=1+1",
    'fullwidth equals' => '＝1+1',
    'fullwidth plus' => '＋1+1',
    'fullwidth minus' => '－1+1',
    'fullwidth at' => '＠SUM(A1)',
    'space then equals' => ' =1+1',
    'space tab then at' => " \t@SUM(A1)",
    'newline then plus' => "\n+1",
]);

it('treats a cell that is not valid UTF-8 as dangerous and prefixes it', function (string $value): void {
    expect(adoptSecuritySafeCell($value))->toBe("'".$value);
})->with([
    'formula with an invalid byte' => "=1+1\xff",
    'invalid byte first' => "\xff=1+1",
    'harmless text with an invalid byte' => "Title \xc3",
]);

it('leaves harmless cells unchanged', function (string $value): void {
    expect(adoptSecuritySafeCell($value))->toBe($value);
})->with(['', 'Plain title', 'Lesson = one', '1+1', 'a-b']);

it('writes a formula title to the CSV report with the guard prefix', function (): void {
    adoptSecurityPost('=1+1');
    $path = sys_get_temp_dir().'/videocore-adopt-security-'.bin2hex(random_bytes(4)).'.csv';

    Artisan::call('videocore:adopt', ['--no-sync' => true, '--report' => $path]);
    $csv = (string) file_get_contents($path);
    File::delete($path);

    expect($csv)->toContain(",'=1+1,");
});

it('leaves a harmless title alone in the CSV report', function (): void {
    adoptSecurityPost('Plain title');
    $path = sys_get_temp_dir().'/videocore-adopt-security-'.bin2hex(random_bytes(4)).'.csv';

    Artisan::call('videocore:adopt', ['--no-sync' => true, '--report' => $path]);
    $csv = (string) file_get_contents($path);
    File::delete($path);

    expect($csv)->toContain('Plain title')->not->toContain("'Plain title");
});

it('prints a title with a console tag literally instead of interpreting it', function (): void {
    adoptSecurityPost('<href=https://evil.test>click</>');

    Artisan::call('videocore:adopt', ['--no-sync' => true]);
    $output = Artisan::output();

    expect($output)->toContain('<href=https://evil.test>click');
});
