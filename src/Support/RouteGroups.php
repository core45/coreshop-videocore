<?php

declare(strict_types=1);

namespace Core45\VideoCore\Support;

use Closure;
use Illuminate\Support\Facades\Route;

/**
 * Registers one of the package's route groups (Blade admin pages, admin endpoints, customer player) with the
 * configured prefix, name prefix and middleware. When `videocore.localization` is on and
 * mcamara/laravel-localization is installed, the group is wrapped the way a localized host wraps its own
 * groups: `web` first (the locale middleware needs the session), then the locale prefix and middleware,
 * then the rest of the configured middleware in their configured order.
 */
final class RouteGroups
{
    /** @var list<string> */
    public const array LOCALE_MIDDLEWARE = ['localeSessionRedirect', 'localizationRedirect', 'localeViewPath', 'localize'];

    /**
     * @param  list<string>|string|null  $middleware
     */
    public static function register(array|string|null $middleware, string $prefix, string $name, Closure $routes): void
    {
        $middleware = array_values(array_filter((array) $middleware, static fn (mixed $entry): bool => is_string($entry) && $entry !== ''));
        $prefix = trim($prefix, '/');

        if (! self::isLocalized()) {
            Route::group(['prefix' => $prefix, 'as' => $name, 'middleware' => $middleware], $routes);

            return;
        }

        $outer = in_array('web', $middleware, true) ? ['web'] : [];
        $inner = array_values(array_filter($middleware, static fn (string $entry): bool => $entry !== 'web'));
        $locale = app('laravellocalization');
        $localePrefix = is_object($locale) && method_exists($locale, 'setLocale') ? $locale->setLocale() : null;

        Route::middleware($outer)->group(static function () use ($localePrefix, $prefix, $name, $inner, $routes): void {
            Route::group([
                'prefix' => is_string($localePrefix) ? $localePrefix : '',
                'middleware' => self::LOCALE_MIDDLEWARE,
            ], static function () use ($prefix, $name, $inner, $routes): void {
                Route::group(['prefix' => $prefix, 'as' => $name, 'middleware' => $inner], $routes);
            });
        });
    }

    /**
     * Loads every `*.php` file of a directory, in name order, inside the current group. Files are
     * `require`d on every boot (never `require_once`), so the routes work without route caching.
     */
    public static function requireAll(string $directory): void
    {
        $files = glob(rtrim($directory, '/').'/*.php') ?: [];
        sort($files);

        foreach ($files as $file) {
            require $file;
        }
    }

    public static function isLocalized(): bool
    {
        return filter_var(config('videocore.localization', false), FILTER_VALIDATE_BOOL)
            && resolve(InstalledPackages::class)->hasLocalization();
    }
}
