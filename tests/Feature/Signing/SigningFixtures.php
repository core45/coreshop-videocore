<?php

declare(strict_types=1);

namespace Core45\VideoCore\Tests\Feature\Signing;

use Core45\VideoCore\Tests\Feature\VideoCoreFixtures;
use Core45\VideoCore\Tests\Fixtures\Models\User;
use Core45\VideoCore\Tests\Fixtures\Models\Webinar;
use Core45\VideoCore\Tests\Fixtures\Shop;

/**
 * Builds customers, lessons and enrolments for the signing endpoint tests.
 */
final class SigningFixtures
{
    public const string SECRET = 'vcsk_player_test_secret_0123456789abcdef';

    public const string ORIGIN = 'https://shop.example';

    public const string VIDEO_ID = '0198c7a2-0000-7000-8000-000000000001';

    public const int NOW = 1_900_000_000;

    public static function videoUrl(string $videoId = self::VIDEO_ID): string
    {
        return VideoCoreFixtures::URL.'/embed/'.$videoId;
    }

    public static function configure(?string $secret = self::SECRET): void
    {
        config([
            'videocore.url' => VideoCoreFixtures::URL,
            'videocore.api_key' => VideoCoreFixtures::apiKey(),
            'videocore.embed_secret' => $secret,
            'videocore.origins' => [self::ORIGIN],
        ]);
    }

    public static function customer(): User
    {
        return Shop::customer();
    }

    public static function webinar(?string $iframe): Webinar
    {
        return Shop::webinar($iframe);
    }

    public static function grant(User $user, Webinar $webinar): void
    {
        Shop::enrol($user, $webinar);
    }

    public static function signUrl(): string
    {
        return self::ORIGIN.route('customer.videocore.sign', absolute: false);
    }
}
