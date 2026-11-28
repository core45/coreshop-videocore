<?php

declare(strict_types=1);

use Core45\VideoCore\Tests\Feature\VideoCoreFixtures;
use Core45\VideoCore\Tests\Fixtures\Models\User;
use Core45\VideoCore\VideoCoreServiceProvider;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;

beforeEach(function (): void {
    // The page asks VideoCore for the live status; no test in this file may reach a real server.
    Http::preventStrayRequests();
    Http::fake(['*' => Http::response(['reason' => 'api_key_invalid', 'message' => 'Invalid.', 'action' => null], 401)]);
});

/**
 * A user holding videocore_access; the ability is defined on the Gate (the test shop uses the `none` driver).
 */
function videoCoreUser(): User
{
    return VideoCoreFixtures::admin(false);
}

/**
 * A user the videocore_access ability refuses.
 */
function userWithoutVideoCoreAccess(): User
{
    Gate::define('videocore_access', static fn (?User $user = null): bool => false);
    Gate::define('videocore_manage', static fn (?User $user = null): bool => false);

    return User::query()->create(['name' => 'Customer', 'email' => 'customer-'.uniqid().'@example.test']);
}

it('boots the provider and registers the connection route', function (): void {
    expect(app()->getProviders(VideoCoreServiceProvider::class))->not->toBeEmpty()
        ->and(route('admin.videocore.connection', absolute: false))->toContain('admin/videocore/connection')
        ->and(config('videocore.permissions.access'))->toBe('videocore_access');
});

it('shows the page to a user with videocore_access', function (): void {
    $this->actingAs(videoCoreUser())
        ->get(route('admin.videocore.connection'))
        ->assertOk();
});

it('refuses a staff user without the permission with 403 like other admin pages', function (): void {
    $user = userWithoutVideoCoreAccess();

    $this->actingAs($user)->get(route('admin.videocore.connection'))->assertForbidden();
});

it('redirects a guest to the login page', function (): void {
    // The test application defines no login route for the auth middleware to redirect to.
    Route::get('login', static fn (): string => 'login')->name('login');
    $this->get(route('admin.videocore.connection'))->assertRedirect();
});

it('reports configured or missing and never renders the secrets', function (): void {
    config([
        'videocore.url' => 'https://video.example.test',
        'videocore.api_key' => 'sk_super_secret_key_value',
        'videocore.embed_secret' => 'embed_super_secret_value',
        'videocore.origins' => ['https://shop.example.test'],
    ]);

    $this->actingAs(videoCoreUser())
        ->get(route('admin.videocore.connection'))
        ->assertOk()
        ->assertSee(__('videocore::connection.configured'))
        ->assertDontSee(__('videocore::connection.missing'))
        ->assertDontSee('sk_super_secret_key_value')
        ->assertDontSee('embed_super_secret_value')
        ->assertDontSee('shop.example.test');

    config(['videocore.api_key' => null, 'videocore.embed_secret' => null]);

    $this->actingAs(videoCoreUser())
        ->get(route('admin.videocore.connection'))
        ->assertSee(__('videocore::connection.missing'));
});
