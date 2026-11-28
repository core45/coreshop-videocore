<?php

declare(strict_types=1);

namespace Core45\VideoCore\Tests\Feature\Webhooks;

use ArrayObject;
use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Testing\FakeVideoCoreApi;
use Core45\VideoCore\Tests\Feature\VideoCoreFixtures;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;

/**
 * Shared set-up of the webhook command tests: the shop is served at https://shop.example, the fake API
 * holds the webhooks:manage ability, and every log line is captured.
 */
final class WebhookCommandFixtures
{
    public const string RECEIVER_URL = 'https://shop.example/videocore/webhook';

    public static function fake(bool $withAbility = true): FakeVideoCoreApi
    {
        VideoCoreFixtures::configure();
        config(['app.url' => 'https://shop.example', 'videocore.url' => FakeVideoCoreApi::BASE_URL]);

        $fake = new FakeVideoCoreApi;
        $fake->grantWebhookManagement($withAbility);
        app()->instance(VideoCoreApi::class, $fake);

        return $fake;
    }

    /**
     * Every log message and its context as one string per record.
     *
     * @return ArrayObject<int, string>
     */
    public static function captureLog(): ArrayObject
    {
        /** @var ArrayObject<int, string> $records */
        $records = new ArrayObject;

        Event::listen(MessageLogged::class, static function (MessageLogged $event) use ($records): void {
            $records[] = $event->message.' '.json_encode($event->context);
        });

        return $records;
    }

    /**
     * Runs a command and returns its exit code and everything it printed.
     *
     * @param  array<string, mixed>  $options
     * @return array{int, string}
     */
    public static function run(string $command, array $options = []): array
    {
        $code = Artisan::call($command, $options);

        return [$code, Artisan::output()];
    }
}
