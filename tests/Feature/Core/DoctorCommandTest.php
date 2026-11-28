<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Core45\VideoCore\Api\Reason;
use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Doctor\Check;
use Core45\VideoCore\Doctor\CheckResult;
use Core45\VideoCore\Doctor\DoctorContext;
use Core45\VideoCore\Sync\SyncStateStore;
use Core45\VideoCore\Tests\Feature\VideoCoreFixtures as Fixtures;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    Fixtures::configure();
    config(['videocore.origins' => ['https://shop.example'], 'videocore.embed_secret' => null]);
    CarbonImmutable::setTestNow('2026-11-22T14:00:00Z');
    Http::preventStrayRequests();
    app(SyncStateStore::class)->update(['last_success_at' => CarbonImmutable::now()->subMinutes(2)]);
    Fixtures::grantAdminPermissions();
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

/**
 * Fakes GET /account with the contract example and a Date header this many seconds after "now".
 *
 * @param  array<string, mixed>  $overrides
 */
function fakeDoctorServer(int $skewSeconds = 0, array $overrides = []): void
{
    Http::fake(['*' => Http::response(
        array_replace(Fixtures::fixture('account'), $overrides),
        200,
        ['Date' => CarbonImmutable::now()->addSeconds($skewSeconds)->utc()->format('D, d M Y H:i:s').' GMT'],
    )]);
}

/**
 * @return array{0: int, 1: string} exit code and output
 */
function runDoctor(): array
{
    $code = Artisan::call('videocore:doctor');

    return [$code, Artisan::output()];
}

it('reports OK for a healthy setup and exits 0', function (): void {
    fakeDoctorServer();

    [$code, $output] = runDoctor();

    expect($code)->toBe(0)
        ->and($output)->toContain('OK    Configuration: URL and API key are set')
        ->and($output)->toContain('OK    URL uses https')
        ->and($output)->toContain('OK    Server reachable: answered HTTP 200')
        ->and($output)->toContain('OK    API key accepted: key "Shop production" of account "Example Shop"')
        ->and($output)->toContain('OK    API key abilities: account:read, videos:read, videos:write, uploads:create, analytics:read')
        ->and($output)->toContain('OK    Clock difference: 0 seconds')
        ->and($output)->toContain('OK    Shop origins: https://shop.example')
        ->and($output)->toContain('OK    Embed signing secret: not set: level 1 only')
        ->and($output)->not->toContain('WARN')
        ->and($output)->not->toContain('FAIL')
        ->and($output)->not->toContain(Fixtures::apiKey());
});

it('reports a set embed secret without printing it', function (): void {
    config(['videocore.embed_secret' => 'vcsk_top_secret_value']);
    fakeDoctorServer();

    [$code, $output] = runDoctor();

    expect($code)->toBe(0)
        ->and($output)->toContain('OK    Embed signing secret: set')
        ->and($output)->not->toContain('vcsk_top_secret_value');
});

it('warns above 30 seconds of clock skew and still exits 0', function (int $skew): void {
    fakeDoctorServer($skew);

    [$code, $output] = runDoctor();

    expect($code)->toBe(0)->and($output)->toContain('WARN  Clock difference: '.abs($skew).' seconds');
})->with([31, -31, 120]);

it('fails above 120 seconds of clock skew and exits non-zero', function (int $skew): void {
    fakeDoctorServer($skew);

    [$code, $output] = runDoctor();

    expect($code)->toBe(1)->and($output)->toContain('FAIL  Clock difference: '.abs($skew).' seconds');
})->with([121, -300]);

it('does not warn at exactly 30 seconds', function (): void {
    fakeDoctorServer(30);

    [$code, $output] = runDoctor();

    expect($code)->toBe(0)->and($output)->toContain('OK    Clock difference: 30 seconds');
});

it('warns when the answer has no Date header', function (): void {
    Http::fake(['*' => Http::response(Fixtures::fixture('account'), 200)]);

    [$code, $output] = runDoctor();

    // Guzzle's fake adds no Date header, so the clock cannot be compared.
    expect($code)->toBe(0)->and($output)->toContain('WARN  Clock difference: the answer has no Date header');
});

it('fails and skips the dependent checks when the server is unreachable', function (): void {
    Http::fake(fn () => throw new ConnectionException('cURL error 7: Failed to connect to '.Fixtures::apiKey()));

    [$code, $output] = runDoctor();

    expect($code)->toBe(1)
        ->and($output)->toContain('FAIL  Server reachable: VideoCore could not be reached')
        ->and($output)->toContain('SKIP  API key accepted')
        ->and($output)->toContain('SKIP  API key abilities')
        ->and($output)->toContain('SKIP  Clock difference')
        ->and($output)->not->toContain(Fixtures::apiKey());
});

it('fails without any request when nothing is configured', function (): void {
    config(['videocore.url' => null, 'videocore.api_key' => null]);
    Http::fake();

    [$code, $output] = runDoctor();

    expect($code)->toBe(1)
        ->and($output)->toContain('FAIL  Configuration: missing VIDEOCORE_URL and VIDEOCORE_API_KEY')
        ->and($output)->toContain('SKIP  URL uses https')
        ->and($output)->toContain('SKIP  Server reachable');
    Http::assertNothingSent();
});

it('names only the missing setting', function (): void {
    config(['videocore.api_key' => null]);
    Http::fake();

    [, $output] = runDoctor();

    expect($output)->toContain('FAIL  Configuration: missing VIDEOCORE_API_KEY');
    Http::assertNothingSent();
});

it('fails on a rejected key and reports the reason and request id', function (string $reason): void {
    Http::fake(['*' => Http::response(Fixtures::error($reason), 401, ['X-Request-Id' => 'req-77'])]);

    [$code, $output] = runDoctor();

    expect($code)->toBe(1)
        ->and($output)->toContain('OK    Server reachable: answered HTTP 401')
        ->and($output)->toContain('FAIL  API key accepted: '.$reason.' (HTTP 401), request id req-77')
        ->and($output)->toContain('SKIP  API key abilities');
})->with([Reason::ApiKeyInvalid, Reason::ApiKeyRevoked, Reason::ApiKeyExpired]);

it('treats a rate limit or maintenance answer as inconclusive, not as a rejected key', function (int $status, string $reason): void {
    Http::fake(['*' => Http::response(Fixtures::error($reason), $status, ['Retry-After' => '60'])]);

    [$code, $output] = runDoctor();

    expect($code)->toBe(0)->and($output)->toContain('WARN  API key accepted: could not tell: '.$reason);
})->with([[429, Reason::RateLimited], [503, Reason::Maintenance]]);

it('fails on a suspended account', function (): void {
    Http::fake(['*' => Http::response(Fixtures::error(Reason::AccountSuspended), 403)]);

    [$code, $output] = runDoctor();

    expect($code)->toBe(1)->and($output)->toContain('FAIL  API key accepted: account_suspended (HTTP 403)');
});

it('warns about a key without every ability the shop needs', function (): void {
    fakeDoctorServer(0, ['api_key' => [
        'id' => '0198c7a2-0000-7000-8000-0000000000ee',
        'name' => 'Read only',
        'abilities' => ['account:read', 'videos:read'],
        'expires_at' => null,
    ]]);

    [$code, $output] = runDoctor();

    expect($code)->toBe(0)->and($output)->toContain('WARN  API key abilities: missing videos:write, uploads:create, analytics:read; has account:read, videos:read');
});

it('fails on an http URL', function (): void {
    config(['videocore.url' => 'http://app.videocore.example']);
    fakeDoctorServer();

    [$code, $output] = runDoctor();

    expect($code)->toBe(1)->and($output)->toContain('FAIL  URL uses https');
});

it('fails on origins that are not well-formed https origins', function (array $origins, string $problem): void {
    config(['videocore.origins' => $origins]);
    fakeDoctorServer();

    [$code, $output] = runDoctor();

    expect($code)->toBe(1)->and($output)->toContain('FAIL  Shop origins: ')->and($output)->toContain($problem);
})->with([
    'http' => [['http://shop.example'], 'is not https'],
    'path' => [['https://shop.example/shop'], 'no path'],
    'default port' => [['https://shop.example:443'], '443'],
    'uppercase' => [['https://Shop.Example'], 'lowercase'],
    'not a url' => [['shop.example'], 'not an absolute URL'],
    'none' => [[], 'no origin configured'],
]);

it('accepts an origin with a non-default port', function (): void {
    config(['videocore.origins' => ['https://shop.example:8443', 'https://www.shop.example']]);
    fakeDoctorServer();

    [$code, $output] = runDoctor();

    expect($code)->toBe(0)->and($output)->toContain('OK    Shop origins: https://shop.example:8443, https://www.shop.example');
});

it('is not answered from the account cache', function (): void {
    fakeDoctorServer();
    app(VideoCoreApi::class)->account();

    runDoctor();
    runDoctor();

    expect(Http::recorded()->count())->toBe(3);
});

it('runs checks that a later task tags in the same container tag', function (): void {
    app()->bind('videocore.test.check', fn (): Check => new class implements Check
    {
        public function label(): string
        {
            return 'Extra check';
        }

        public function run(DoctorContext $context): CheckResult
        {
            return CheckResult::fail('added later');
        }
    });
    app()->tag(['videocore.test.check'], 'videocore.doctor.checks');
    fakeDoctorServer();

    [$code, $output] = runDoctor();

    expect($code)->toBe(1)->and($output)->toContain('FAIL  Extra check: added later');
});

it('prints ability names from the API literally instead of as console tags', function (): void {
    fakeDoctorServer(0, ['api_key' => [
        'id' => '0198c7a2-0000-7000-8000-0000000000ee',
        'name' => 'Odd',
        'abilities' => ['account:read', '<error>forged</error>'],
        'expires_at' => null,
    ]]);

    [, $output] = runDoctor();

    expect($output)->toContain('has account:read, <error>forged</error>');
});

it('prints the reason and request id of a refused key literally', function (): void {
    Http::fake(['*' => Http::response(Fixtures::error('<info>odd</info>'), 401, ['X-Request-Id' => '<comment>req</comment>'])]);

    [, $output] = runDoctor();

    expect($output)->toContain('FAIL  API key accepted: <info>odd</info> (HTTP 401), request id <comment>req</comment>');
});

it('prints the stored last sync error literally', function (): void {
    fakeDoctorServer();
    app(SyncStateStore::class)->update(['last_success_at' => null, 'last_error' => '<error>boom</error>']);

    [, $output] = runDoctor();

    expect($output)->toContain('last error: <error>boom</error>');
});
