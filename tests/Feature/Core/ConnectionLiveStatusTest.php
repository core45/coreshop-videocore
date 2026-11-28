<?php

declare(strict_types=1);

use Core45\VideoCore\Api\Reason;
use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Exceptions\VideoCoreApiException;
use Core45\VideoCore\Support\ByteFormatter;
use Core45\VideoCore\Testing\FakeVideoCoreApi;
use Core45\VideoCore\Tests\Feature\VideoCoreFixtures as Fixtures;
use Core45\VideoCore\Tests\Fixtures\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;

beforeEach(function (): void {
    Http::preventStrayRequests();
    Cache::flush();
    Fixtures::configure();
});

/**
 * An admin holding videocore_access, and videocore_manage unless `$manage` is false.
 */
function liveStatusUser(bool $manage = true): User
{
    return Fixtures::admin($manage);
}

function bindFakeVideoCore(): FakeVideoCoreApi
{
    $fake = (new FakeVideoCoreApi)->seedAccount(['account' => ['id' => '0198c7a2-0000-7000-8000-0000000000ff', 'name' => 'Acme Video Co']]);
    app()->instance(VideoCoreApi::class, $fake);

    return $fake;
}

function liveMessage(string $key, array $replace = []): string
{
    return __('videocore::connection.live.messages.'.$key, $replace);
}

it('shows the account, plan, entitlement, quota cards, period and a panel link when connected', function (): void {
    bindFakeVideoCore();

    $this->actingAs(liveStatusUser())
        ->get(route('admin.videocore.connection'))
        ->assertOk()
        ->assertSee(liveMessage('connected'))
        ->assertSee('Acme Video Co')
        ->assertSee('Shop production')
        ->assertSee('Creator')
        ->assertSee(__('videocore::common.entitlement.active'))
        ->assertSee('41,20 GB')
        ->assertSee('100,00 GB')
        ->assertSee('41 %')
        ->assertSee('312,00 GB')
        ->assertSee('1,00 TB')
        ->assertSee('30 %')
        ->assertSee('01.11.2026')
        ->assertSee('01.12.2026')
        ->assertSee('progress-bar', false)
        ->assertSee('width: 41%', false)
        ->assertSee('alert-success', false)
        ->assertSee('href="'.Fixtures::URL.'"', false)
        ->assertDontSee(Fixtures::apiKey());
});

it('colours the progress bar by how full the card is', function (int $percent, string $class): void {
    bindFakeVideoCore()->seedAccount(['storage' => [
        'used_bytes' => $percent,
        'limit_bytes' => 100,
        'purchased_bytes' => 0,
        'remaining_bytes' => 100 - $percent,
        'percent_used' => $percent,
        'used_source_bytes' => $percent,
        'used_generated_bytes' => 0,
    ]]);

    $this->actingAs(liveStatusUser())
        ->get(route('admin.videocore.connection'))
        ->assertSee('progress-bar '.$class, false)
        ->assertSee('width: '.$percent.'%', false);
})->with([[10, 'bg-success'], [75, 'bg-warning'], [90, 'bg-danger']]);

it('shows a billing-inactive account with a warning and its details', function (): void {
    bindFakeVideoCore()->seedAccount(['entitlement' => ['state' => 'billing_inactive'], 'uploads_allowed' => false]);

    $this->actingAs(liveStatusUser())
        ->get(route('admin.videocore.connection'))
        ->assertOk()
        ->assertSee(liveMessage('billing_inactive'))
        ->assertSee('alert-warning', false)
        ->assertSee('Acme Video Co')
        ->assertSee(__('videocore::common.entitlement.billing_inactive'))
        ->assertSee(__('videocore::connection.live.uploads_blocked'));
});

it('says there are no figures for an account without a billing period', function (): void {
    bindFakeVideoCore()->seedAccount([
        'entitlement' => ['state' => 'no_current_period'],
        'plan' => null,
        'period' => null,
        'storage' => null,
        'transfer' => null,
    ]);

    $this->actingAs(liveStatusUser())
        ->get(route('admin.videocore.connection'))
        ->assertOk()
        ->assertSee(__('videocore::common.quota.no_figures'))
        ->assertSee(__('videocore::connection.live.no_plan'))
        ->assertDontSee('role="progressbar"', false);
});

it('shows an unknown future entitlement state with its code instead of failing', function (): void {
    bindFakeVideoCore()->seedAccount(['entitlement' => ['state' => 'shiny_new']]);

    $this->actingAs(liveStatusUser())
        ->get(route('admin.videocore.connection'))
        ->assertOk()
        ->assertSee(__('videocore::common.entitlement.unknown', ['code' => 'shiny_new']));
});

it('shows a clear translated message and never a stack trace for every failure', function (Closure $fail, Closure $message, string $alert): void {
    $fake = bindFakeVideoCore();
    $fail($fake);

    $this->actingAs(liveStatusUser())
        ->get(route('admin.videocore.connection'))
        ->assertOk()
        ->assertSee($message())
        ->assertSee($alert, false)
        ->assertDontSee('Acme Video Co')
        ->assertDontSee('Stack trace')
        ->assertDontSee('VideoCoreApiException')
        ->assertDontSee(Fixtures::apiKey());
})->with([
    'not configured' => [fn (FakeVideoCoreApi $f) => $f->failNextAsNotConfigured(), fn () => liveMessage('not_configured'), 'alert-danger'],
    'key missing' => [fn (FakeVideoCoreApi $f) => $f->failNextWithReason(Reason::ApiKeyMissing), fn () => liveMessage('key_invalid'), 'alert-danger'],
    'key invalid' => [fn (FakeVideoCoreApi $f) => $f->failNextWithReason(Reason::ApiKeyInvalid), fn () => liveMessage('key_invalid'), 'alert-danger'],
    'key revoked' => [fn (FakeVideoCoreApi $f) => $f->failNextWithReason(Reason::ApiKeyRevoked), fn () => liveMessage('key_revoked'), 'alert-danger'],
    'key expired' => [fn (FakeVideoCoreApi $f) => $f->failNextWithReason(Reason::ApiKeyExpired), fn () => liveMessage('key_expired'), 'alert-danger'],
    'unknown 401 reason' => [fn (FakeVideoCoreApi $f) => $f->failNextWithReason('from_the_future', status: 401), fn () => liveMessage('key_invalid'), 'alert-danger'],
    'account suspended' => [fn (FakeVideoCoreApi $f) => $f->failNextWithReason(Reason::AccountSuspended), fn () => liveMessage('account_suspended'), 'alert-danger'],
    'key owner suspended' => [fn (FakeVideoCoreApi $f) => $f->failNextWithReason(Reason::ApiKeyOwnerSuspended), fn () => liveMessage('key_owner_problem'), 'alert-danger'],
    'key owner not member' => [fn (FakeVideoCoreApi $f) => $f->failNextWithReason(Reason::ApiKeyOwnerNotMember), fn () => liveMessage('key_owner_problem'), 'alert-danger'],
    'ability missing' => [fn (FakeVideoCoreApi $f) => $f->failNextWithReason(Reason::AbilityMissing), fn () => liveMessage('ability_missing'), 'alert-danger'],
    'rate limited' => [fn (FakeVideoCoreApi $f) => $f->failNextWithReason(Reason::RateLimited, retryAfterSeconds: 42), fn () => liveMessage('rate_limited'), 'alert-warning'],
    'maintenance' => [fn (FakeVideoCoreApi $f) => $f->failNextWithReason(Reason::Maintenance), fn () => liveMessage('maintenance'), 'alert-warning'],
    'usage unavailable' => [fn (FakeVideoCoreApi $f) => $f->failNextWithReason(Reason::AccountUsageUnavailable), fn () => liveMessage('usage_unavailable'), 'alert-warning'],
    'unreachable' => [fn (FakeVideoCoreApi $f) => $f->failNextAsUnavailable(), fn () => liveMessage('unreachable'), 'alert-warning'],
    'server error' => [fn (FakeVideoCoreApi $f) => $f->failNextWithReason(Reason::ServerError), fn () => liveMessage('unexpected_error'), 'alert-danger'],
]);

it('tells the admin when to retry after a rate limit', function (): void {
    bindFakeVideoCore()->failNextWithReason(Reason::RateLimited, retryAfterSeconds: 42);

    $this->actingAs(liveStatusUser())
        ->get(route('admin.videocore.connection'))
        ->assertOk()
        ->assertSee(__('videocore::connection.live.retry_after', ['seconds' => 42]));
});

it('shows the request id of an unexpected error', function (): void {
    bindFakeVideoCore()->failNextWith(new VideoCoreApiException(500, Reason::ServerError, 'Boom', requestId: 'req-9f3'));

    $this->actingAs(liveStatusUser())
        ->get(route('admin.videocore.connection'))
        ->assertOk()
        ->assertSee(__('videocore::connection.live.request_id', ['id' => 'req-9f3']))
        ->assertSee(__('videocore::connection.live.http_error', ['status' => 500, 'reason' => Reason::ServerError]));
});

it('links an error action only when it points at the configured VideoCore host', function (): void {
    $fake = bindFakeVideoCore();
    $fake->failNextWith(new VideoCoreApiException(403, Reason::AccountSuspended, 'x', actionLabel: 'Contact billing', actionUrl: Fixtures::URL.'/billing'));

    $this->actingAs(liveStatusUser())
        ->get(route('admin.videocore.connection'))
        ->assertSee('href="'.Fixtures::URL.'/billing"', false)
        ->assertSee('Contact billing');

    $fake->failNextWith(new VideoCoreApiException(403, Reason::AccountSuspended, 'x', actionLabel: 'Phish', actionUrl: 'https://evil.example/billing'));

    $this->actingAs(liveStatusUser())
        ->get(route('admin.videocore.connection'))
        ->assertDontSee('evil.example')
        ->assertDontSee('Phish');
});

it('offers "Check again" to a user with videocore_manage', function (): void {
    bindFakeVideoCore();

    $this->actingAs(liveStatusUser())
        ->get(route('admin.videocore.connection'))
        ->assertSee(__('videocore::connection.live.check_again'))
        ->assertSee('action="'.route('admin.videocore.connection.check').'"', false);
});

it('hides "Check again" from a user without videocore_manage', function (): void {
    bindFakeVideoCore();

    $this->actingAs(liveStatusUser(false))
        ->get(route('admin.videocore.connection'))
        ->assertDontSee(__('videocore::connection.live.check_again'));
});

it('re-runs the check bypassing the cache when "Check again" is posted', function (): void {
    Http::fake(['*' => Http::response(Fixtures::fixture('account'), 200)]);
    $user = liveStatusUser();
    $count = fn (): int => Http::recorded(fn (Request $r): bool => str_ends_with($r->url(), '/api/v1/account'))->count();

    $this->actingAs($user)->get(route('admin.videocore.connection'))->assertOk();
    $this->actingAs($user)->get(route('admin.videocore.connection'))->assertOk();
    expect($count())->toBe(1);

    $this->actingAs($user)->post(route('admin.videocore.connection.check'))->assertRedirect(route('admin.videocore.connection'));
    $this->actingAs($user)->get(route('admin.videocore.connection'))->assertOk()->assertSee('Shop production');

    expect($count())->toBe(2);
});

it('refuses "Check again" without videocore_manage', function (): void {
    $fake = bindFakeVideoCore();

    $this->actingAs(liveStatusUser(false))
        ->post(route('admin.videocore.connection.check'))
        ->assertForbidden();

    expect($fake->calls('forgetCache'))->toBe([]);
});

it('redirects a guest posting "Check again" to the login page', function (): void {
    // The test application defines no login route for the auth middleware to redirect to.
    Route::get('login', static fn (): string => 'login')->name('login');
    $this->post(route('admin.videocore.connection.check'))->assertRedirect();
});

it('shows "not configured" without any request when the package has no URL or key', function (): void {
    config(['videocore.url' => null, 'videocore.api_key' => null]);
    Http::fake();

    $this->actingAs(liveStatusUser())
        ->get(route('admin.videocore.connection'))
        ->assertOk()
        ->assertSee(liveMessage('not_configured'));

    Http::assertNothingSent();
});

it('shows the unreachable message when the real client cannot connect', function (): void {
    Http::fake(fn () => throw new ConnectionException('cURL error 6: '.Fixtures::apiKey()));

    $this->actingAs(liveStatusUser())
        ->get(route('admin.videocore.connection'))
        ->assertOk()
        ->assertSee(liveMessage('unreachable'))
        ->assertDontSee(Fixtures::apiKey())
        ->assertDontSee('cURL');
});

it('formats bytes the European way', function (int $bytes, string $text): void {
    expect(ByteFormatter::format($bytes))->toBe($text);
})->with([
    [0, '0 B'],
    [512, '512 B'],
    [2048, '2,00 KB'],
    [1536 * 1024, '1,50 MB'],
    [107374182400, '100,00 GB'],
    [1099511627776, '1,00 TB'],
    [1500 * 1099511627776, '1 500,00 TB'],
]);
