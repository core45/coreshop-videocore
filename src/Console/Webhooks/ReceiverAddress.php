<?php

declare(strict_types=1);

namespace Core45\VideoCore\Console\Webhooks;

use Illuminate\Support\Facades\Route;

/**
 * The absolute address VideoCore must deliver to: the shop's public URL (`app.url`) followed by the path of
 * the receiver route the package registered (`routes/webhooks.php`). It is never typed by hand, so it
 * follows `videocore.webhooks.path`.
 */
final class ReceiverAddress
{
    public const string ROUTE_NAME = 'videocore.webhooks.receive';

    /**
     * @throws WebhookCommandRefused when the receiver route is unknown or the shop has no public URL
     */
    public static function url(): string
    {
        throw_unless(Route::has(self::ROUTE_NAME), WebhookCommandRefused::class, 'The receiver route ('.self::ROUTE_NAME.') is not registered, so its address is unknown. Check that the package routes are loaded.');

        $base = rtrim(trim((string) config('app.url')), '/');

        throw_if($base === '', WebhookCommandRefused::class, 'The shop has no public URL: set APP_URL in .env to the https address of the shop.');

        return $base.'/'.ltrim(route(self::ROUTE_NAME, [], false), '/');
    }

    /**
     * The address, refused unless it is https (VideoCore delivers to https only). The `local` and
     * `testing` environments may use another scheme; VideoCore itself still refuses it.
     *
     * @throws WebhookCommandRefused
     */
    public static function secureUrl(): string
    {
        $url = self::url();

        throw_if(! str_starts_with(strtolower($url), 'https://') && ! app()->environment(['local', 'testing']), WebhookCommandRefused::class, 'The receiver address '.$url.' is not https, and VideoCore delivers to https only. Set APP_URL in .env to the https address of the shop.');

        return $url;
    }
}
