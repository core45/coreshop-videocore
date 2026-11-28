<?php

declare(strict_types=1);

namespace Core45\VideoCore\Player;

use Astrotomic\Translatable\Contracts\Translatable as TranslatableContract;
use Core45\VideoCore\Embed\VideoCoreUrl;
use Core45\VideoCore\Host\ContentCatalogue;
use Core45\VideoCore\Support\InstalledPackages;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Reads the stored video of a lesson subject. The component and the sign endpoint both use it, so the page
 * and the endpoint always agree on which video a subject shows.
 */
final class LessonVideo
{
    /**
     * The translated URL value of the subject (the catalogue's url_column) for the locale. A translatable
     * model is read with the same fallback the host's `$webinar->iframe` uses; any other model is read from
     * its translation table for exactly that locale.
     */
    public static function storedValue(Model $subject, string $locale): ?string
    {
        $type = LessonSubjectType::fromModel($subject);
        $definition = $type === null ? null : ContentCatalogue::definition($type->contentType());

        if ($definition === null) {
            return null;
        }

        $value = $subject instanceof TranslatableContract
            ? $subject->translate($locale, true)?->getAttribute($definition->urlColumn)
            : DB::table($definition->translationTable)
                ->where($definition->foreignKey, $subject->getKey())
                ->where($definition->localeColumn, $locale)
                ->value($definition->urlColumn);

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    /**
     * The value as an embed URL of the configured VideoCore host, or null for anything else.
     */
    public static function parse(?string $value): ?VideoCoreUrl
    {
        $baseUrl = config('videocore.url');

        if ($value === null || ! is_string($baseUrl) || $baseUrl === '') {
            return null;
        }

        return VideoCoreUrl::tryParse($value, $baseUrl);
    }

    /**
     * Whether the locale is one the shop is configured for: mcamara/laravel-localization's supported
     * languages (when installed), `translatable.locales`, and otherwise the application locale.
     */
    public static function isSupportedLocale(string $locale): bool
    {
        $locales = [];

        if (resolve(InstalledPackages::class)->hasLocalization()) {
            $localization = app('laravellocalization');

            if (is_object($localization) && method_exists($localization, 'getSupportedLanguagesKeys')) {
                $locales = array_values(array_filter((array) $localization->getSupportedLanguagesKeys(), is_string(...)));
            }
        }

        foreach ((array) config('translatable.locales', []) as $key => $value) {
            $locales[] = is_string($value) ? $value : (string) $key;
        }

        if ($locales === []) {
            $locales = array_filter([config('app.locale'), config('app.fallback_locale')], is_string(...));
        }

        return in_array($locale, $locales, true);
    }

    /**
     * Whether the shop holds the account's signing secret (protection level 2 is possible).
     */
    public static function signingSecret(): ?string
    {
        $secret = config('videocore.embed_secret');

        return is_string($secret) && trim($secret) !== '' ? $secret : null;
    }
}
