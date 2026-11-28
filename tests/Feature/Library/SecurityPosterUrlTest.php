<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Data\PosterUrl;
use Core45\VideoCore\Models\VideoCoreVideo;
use Core45\VideoCore\Testing\FakeVideoCoreApi;
use Core45\VideoCore\Tests\Feature\Library\LibraryRoutes;
use Core45\VideoCore\Tests\Feature\VideoCoreFixtures;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    LibraryRoutes::register();
    config(['app.key' => 'base64:'.base64_encode(str_repeat('k', 32))]);
    Http::preventStrayRequests();
    Cache::flush();
    $this->account = FakeVideoCoreApi::defaultAccountData()['account']['id'];
    $this->videoId = '0198c7a2-0000-7000-8000-000000000501';
    VideoCoreVideo::factory()->forAccount($this->account)->create(['video_id' => $this->videoId, 'has_poster' => true]);
});

/**
 * Binds an API whose poster answer is the given URL.
 */
function posterSecurityServe(string $url): void
{
    $fake = new FakeVideoCoreApi;
    $api = Mockery::mock(VideoCoreApi::class);
    $api->shouldReceive('account')->andReturn($fake->account());
    $api->shouldReceive('posterUrl')->andReturn(new PosterUrl($url, CarbonImmutable::now()->addMinutes(5)));
    app()->instance(VideoCoreApi::class, $api);
}

function posterSecurityGet(mixed $test): mixed
{
    return $test->actingAs(VideoCoreFixtures::admin(false))->get(route('videocore.api.poster', $test->videoId));
}

it('redirects to an https poster URL', function (): void {
    posterSecurityServe('https://store.example.test/p.jpg?sig=1');

    posterSecurityGet($this)->assertRedirect('https://store.example.test/p.jpg?sig=1');
});

it('answers the placeholder, not a redirect, for a poster URL that is not safe', function (string $url): void {
    posterSecurityServe($url);

    $response = posterSecurityGet($this);

    $response->assertOk()->assertHeader('Content-Type', 'image/svg+xml');
    expect($response->headers->get('Location'))->toBeNull();
})->with([
    'plain http' => 'http://store.example.test/p.jpg',
    'javascript scheme' => 'javascript:alert(1)',
    'protocol relative' => '//evil.test/p.jpg',
    'no host' => 'https:///p.jpg',
    'credentials' => 'https://user:pass@store.example.test/p.jpg',
    'ftp' => 'ftp://store.example.test/p.jpg',
]);

it('accepts any https host while poster_hosts is empty and only the listed hosts once it is set', function (): void {
    posterSecurityServe('https://cdn.other.test/p.jpg');
    config(['videocore.library.poster_hosts' => []]);
    posterSecurityGet($this)->assertRedirect('https://cdn.other.test/p.jpg');

    config(['videocore.library.poster_hosts' => ['store.example.test', '.objects.test']]);
    posterSecurityGet($this)->assertOk()->assertHeader('Content-Type', 'image/svg+xml');

    posterSecurityServe('https://STORE.example.test/p.jpg');
    posterSecurityGet($this)->assertRedirect('https://STORE.example.test/p.jpg');

    posterSecurityServe('https://bucket.objects.test/p.jpg');
    posterSecurityGet($this)->assertRedirect('https://bucket.objects.test/p.jpg');

    posterSecurityServe('https://evilobjects.test/p.jpg');
    posterSecurityGet($this)->assertOk()->assertHeader('Content-Type', 'image/svg+xml');
});

it('never caches the poster redirect', function (): void {
    posterSecurityServe('https://store.example.test/p.jpg');

    expect(posterSecurityGet($this)->headers->get('Cache-Control'))->toContain('no-store');
});

it('refuses a poster URL that a browser would read differently than PHP, with or without poster_hosts', function (array $hosts, string $url): void {
    config(['videocore.library.poster_hosts' => $hosts]);
    posterSecurityServe($url);

    $response = posterSecurityGet($this);

    $response->assertOk()->assertHeader('Content-Type', 'image/svg+xml');
    expect($response->headers->get('Location'))->toBeNull();
})->with([
    'allowlist' => [['.objects.test']],
    'no allowlist' => [[]],
])->with([
    'backslash' => 'https://evil.example\\.objects.test/p.jpg',
    'backslash in the path' => 'https://bucket.objects.test\\@evil.example/p.jpg',
    'tab' => "https://bucket.objects.test\t/p.jpg",
    'newline' => "https://bucket.objects.test\n/p.jpg",
    'space' => 'https://bucket.objects.test /p.jpg',
    'nul' => "https://bucket.objects.test\x00/p.jpg",
    'del' => "https://bucket.objects.test\x7f/p.jpg",
    'userinfo' => 'https://bucket.objects.test@evil.example/p.jpg',
    'empty userinfo' => 'https://@bucket.objects.test/p.jpg',
    'percent-encoded host' => 'https://evil.example%5C.objects.test/p.jpg',
    'not a DNS name' => 'https://evil_example.objects.test/p.jpg',
]);

it('compares the parsed host, so a query or fragment that looks like an allowed suffix does not pass', function (string $url): void {
    config(['videocore.library.poster_hosts' => ['.objects.test']]);
    posterSecurityServe($url);

    posterSecurityGet($this)->assertOk()->assertHeader('Content-Type', 'image/svg+xml');
})->with([
    'fragment' => 'https://evil.example#.objects.test',
    'query' => 'https://evil.example?.objects.test',
    'path' => 'https://evil.example/.objects.test',
    'port' => 'https://evil.example:443.objects.test/p.jpg',
]);

it('still redirects to an allowed host with a port and a trailing dot', function (): void {
    config(['videocore.library.poster_hosts' => ['.objects.test']]);
    posterSecurityServe('https://bucket.objects.test.:8443/p.jpg?X-Amz-Signature=abc');

    posterSecurityGet($this)->assertRedirect('https://bucket.objects.test.:8443/p.jpg?X-Amz-Signature=abc');
});
