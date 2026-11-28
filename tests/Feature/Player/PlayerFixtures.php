<?php

declare(strict_types=1);

namespace Core45\VideoCore\Tests\Feature\Player;

use Core45\VideoCore\Tests\Feature\VideoCoreFixtures;
use Core45\VideoCore\Tests\Fixtures\Models\User;
use Core45\VideoCore\Tests\Fixtures\Models\Webinar;
use Core45\VideoCore\Tests\Fixtures\Models\WebinarPart;
use Core45\VideoCore\Tests\Fixtures\Shop;
use Core45\VideoCore\Tests\TestCase;
use Illuminate\Support\Facades\DB;

/**
 * Builds customers, webinars, parts, elements and access rows for the player tests, on top of the fixture shop.
 */
final class PlayerFixtures
{
    public const string SECRET = 'vcsk_player_test_secret_0123456789abcdef';

    public const string ORIGIN = 'https://shop.example';

    public const string VIDEO_ID = '0198c7a2-0000-7000-8000-000000000001';

    public const int NOW = 1_900_000_000;

    public static function videoUrl(string $videoId = self::VIDEO_ID, string $suffix = ''): string
    {
        return VideoCoreFixtures::URL.'/embed/'.$videoId.$suffix;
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

    public static function webinar(?string $iframe, string $locale = 'pl'): int
    {
        return Shop::webinar($iframe, locale: $locale)->id;
    }

    public static function part(int $webinarId, ?string $iframe, string $locale = 'pl'): int
    {
        return Shop::part(Webinar::query()->findOrFail($webinarId), $iframe, locale: $locale)->id;
    }

    public static function element(int $partId, ?string $iframe, string $locale = 'pl'): int
    {
        return Shop::element(WebinarPart::query()->findOrFail($partId), $iframe, locale: $locale)->id;
    }

    public static function grant(User $user, int $webinarId): void
    {
        DB::table('user_webinar')->insert(['user_id' => $user->id, 'webinar_id' => $webinarId, 'access_denied' => false]);
    }

    public static function revoke(User $user, int $webinarId): void
    {
        DB::table('user_webinar')->where('user_id', $user->id)->where('webinar_id', $webinarId)->delete();
    }

    /**
     * Signs in a customer who owns the webinar, so the lesson player shows the video to them.
     */
    public static function viewAs(TestCase $test, Webinar $webinar): User
    {
        $user = self::customer();
        Shop::enrol($user, $webinar);
        $test->actingAs($user);

        return $user;
    }

    public static function signUrl(): string
    {
        return self::ORIGIN.route('customer.videocore.sign', absolute: false);
    }
}
