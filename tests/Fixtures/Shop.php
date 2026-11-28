<?php

declare(strict_types=1);

namespace Core45\VideoCore\Tests\Fixtures;

use Core45\VideoCore\Tests\Fixtures\Models\User;
use Core45\VideoCore\Tests\Fixtures\Models\Webinar;
use Core45\VideoCore\Tests\Fixtures\Models\WebinarPart;
use Core45\VideoCore\Tests\Fixtures\Models\WebinarPartElement;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Builds fixture shop content: customers, webinars, parts, elements and enrolments.
 */
final class Shop
{
    public const string VIDEOCORE_URL = 'https://app.videocore.example';

    public const string VIDEO_ID = '0198c7a2-0000-7000-8000-000000000001';

    public static function videoUrl(string $videoId = self::VIDEO_ID): string
    {
        return self::VIDEOCORE_URL.'/embed/'.$videoId;
    }

    public static function customer(string $name = 'Customer'): User
    {
        static $sequence = 0;
        $sequence++;

        return User::query()->create(['name' => $name, 'email' => 'customer'.$sequence.'-'.uniqid().'@example.test']);
    }

    public static function webinar(?string $iframe = null, bool $active = true, string $locale = 'pl'): Webinar
    {
        $webinar = Webinar::query()->create(['active' => $active]);
        $webinar->translateOrNew($locale)->fill(['name' => 'Webinar '.$webinar->id, 'iframe' => $iframe]);
        $webinar->save();

        return $webinar->fresh() ?? $webinar;
    }

    public static function part(Webinar $webinar, ?string $iframe = null, bool $active = true, string $locale = 'pl'): WebinarPart
    {
        $part = WebinarPart::query()->create(['webinar_id' => $webinar->id, 'active' => $active]);
        $part->translateOrNew($locale)->fill(['name' => 'Part '.$part->id, 'iframe' => $iframe]);
        $part->save();

        return $part->fresh() ?? $part;
    }

    public static function element(WebinarPart $part, ?string $iframe = null, bool $active = true, string $locale = 'pl'): WebinarPartElement
    {
        $element = WebinarPartElement::query()->create(['webinar_part_id' => $part->id, 'active' => $active]);
        $element->translateOrNew($locale)->fill(['name' => 'Element '.$element->id, 'iframe' => $iframe]);
        $element->save();

        return $element->fresh() ?? $element;
    }

    public static function enrol(User $user, Webinar $webinar, bool $accessDenied = false): void
    {
        DB::table('user_webinar')->insert(['user_id' => $user->id, 'webinar_id' => $webinar->id, 'access_denied' => $accessDenied]);
    }

    /**
     * The drip variant of the schema: `webinar_parts.webinar_release_step_id`.
     */
    public static function addDripColumn(): void
    {
        Schema::table('webinar_parts', function (Blueprint $table): void {
            $table->unsignedBigInteger('webinar_release_step_id')->nullable();
        });
    }
}
