<?php

declare(strict_types=1);

namespace Core45\VideoCore\Tests\Feature;

use Core45\VideoCore\Tests\Fixtures\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Shared helpers of the VideoCore client tests.
 */
final class VideoCoreFixtures
{
    public const string URL = 'https://app.videocore.example';

    public const string VIDEO_ID = '0198c7a2-0000-7000-8000-000000000001';

    public const string RULE_ID = '0198c7a2-0000-7000-8000-0000000000a1';

    /**
     * A well-formed key (contract section 2) that exists only in tests.
     */
    public static function apiKey(string $suffix = 'a'): string
    {
        return 'vcak_0198c7a2-0000-7000-8000-0000000000ee_'.str_repeat($suffix, 64);
    }

    /**
     * Points the package at the example server with a test key.
     */
    public static function configure(string $keySuffix = 'a'): void
    {
        config([
            'videocore.url' => self::URL,
            'videocore.api_key' => self::apiKey($keySuffix),
            'videocore.embed_secret' => null,
            'videocore.origins' => ['https://shop.example'],
            'videocore.cache.account_seconds' => 60,
        ]);
    }

    /**
     * Defines both admin abilities on the Gate (the test shop uses the `none` permission driver), allowed for
     * every user, or only `videocore_access` when `$manage` is false.
     */
    public static function grantAdminPermissions(bool $manage = true): void
    {
        Gate::define('videocore_access', static fn (?User $user = null): bool => true);
        Gate::define('videocore_manage', static fn (?User $user = null): bool => $manage);
    }

    /**
     * An admin user holding both abilities (or only access).
     */
    public static function admin(bool $manage = true): User
    {
        self::grantAdminPermissions($manage);

        return User::query()->create(['name' => 'Admin', 'email' => 'admin-'.uniqid().'@example.test']);
    }

    /**
     * @return array<string, mixed>
     */
    public static function fixture(string $name): array
    {
        /** @var array<string, mixed> */
        return json_decode((string) file_get_contents(__DIR__.'/../Fixtures/api/'.$name.'.json'), true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * An API error body as section 3 of the contract defines it.
     *
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    public static function error(string $reason, string $message = 'Refused.', array $extra = []): array
    {
        return array_replace(['reason' => $reason, 'message' => $message, 'action' => null], $extra);
    }

    /**
     * @return array<string, mixed>
     */
    public static function body(Request $request): array
    {
        /** @var array<string, mixed> */
        return json_decode($request->body(), true, 512, JSON_THROW_ON_ERROR);
    }
}
