<?php

declare(strict_types=1);

namespace Core45\VideoCore\Tests\Feature\Analytics;

use Closure;
use Core45\VideoCore\Exceptions\VideoCoreApiException;
use Core45\VideoCore\Tests\Fixtures\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;

/**
 * Helpers shared by the analytics API layer tests.
 */
final class AnalyticsApiFixtures
{
    public const string VIDEO_ID = '0198c7a2-0000-7000-8000-000000000001';

    public const string BASE = 'https://app.videocore.example/api/v1/analytics';

    /**
     * @return array<string, mixed>
     */
    public static function fixture(string $name): array
    {
        /** @var array<string, mixed> */
        return json_decode((string) file_get_contents(__DIR__.'/fixtures/'.$name.'.json'), true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * Fakes every request with one answer.
     *
     * @param  array<string, mixed>  $body
     */
    public static function answer(array $body, int $status = 200): void
    {
        Http::fake(['*' => Http::response($body, $status)]);
    }

    /**
     * @return array<string, string>
     */
    public static function lastQuery(): array
    {
        $recorded = Http::recorded();
        /** @var Request $request */
        $request = $recorded->last()[0];
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

        /** @var array<string, string> */
        return $query;
    }

    public static function lastPath(): string
    {
        /** @var Request $request */
        $request = Http::recorded()->last()[0];

        return (string) parse_url($request->url(), PHP_URL_PATH);
    }

    /**
     * A user the admin gate refuses (both abilities return false).
     */
    public static function deniedUser(): User
    {
        Gate::define('videocore_access', static fn (): bool => false);
        Gate::define('videocore_manage', static fn (): bool => false);

        return User::query()->create(['name' => 'Denied', 'email' => 'denied-'.uniqid().'@example.test']);
    }

    public static function requestCount(): int
    {
        return Http::recorded()->count();
    }

    /**
     * The API error the call raised.
     */
    public static function caught(Closure $call): VideoCoreApiException
    {
        try {
            $call();
        } catch (VideoCoreApiException $exception) {
            return $exception;
        }

        throw new \RuntimeException('Expected a VideoCoreApiException.');
    }
}
