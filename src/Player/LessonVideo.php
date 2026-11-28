<?php

declare(strict_types=1);

namespace Core45\VideoCore\Player;

use App\Models\Webinar;
use App\Models\WebinarPart;
use App\Models\WebinarPartElement;
use Core45\VideoCore\Embed\VideoCoreUrl;
use Mcamara\LaravelLocalization\Facades\LaravelLocalization;

/**
 * Reads the stored video of a lesson subject. The component and the sign endpoint both use it, so the page
 * and the endpoint always agree on which video a subject shows.
 */
final class LessonVideo
{
    /**
     * The translated `iframe` value for the locale, with the same fallback the host's `$webinar->iframe` uses.
     */
    public static function storedValue(Webinar|WebinarPart|WebinarPartElement $subject, string $locale): ?string
    {
        $value = $subject->translate($locale, true)?->getAttribute('iframe');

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
     * Whether the locale is one the shop is configured for (laravellocalization or translatable).
     */
    public static function isSupportedLocale(string $locale): bool
    {
        $locales = LaravelLocalization::getSupportedLanguagesKeys();

        foreach ((array) config('translatable.locales', []) as $key => $value) {
            $locales[] = is_string($value) ? $value : $key;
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
