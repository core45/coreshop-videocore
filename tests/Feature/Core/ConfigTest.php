<?php

declare(strict_types=1);

/**
 * Evaluates the package config file under the given environment.
 *
 * @param  array<string, string|null>  $env
 * @return array<string, mixed>
 */
function videoCoreConfig(array $env): array
{
    $previous = [];

    foreach ($env as $key => $value) {
        $previous[$key] = $_ENV[$key] ?? null;
        setVideoCoreEnv($key, $value);
    }

    try {
        return require dirname(__DIR__, 3).'/config/videocore.php';
    } finally {
        foreach ($previous as $key => $value) {
            setVideoCoreEnv($key, $value);
        }
    }
}

function setVideoCoreEnv(string $key, ?string $value): void
{
    if ($value === null) {
        putenv($key);
        unset($_ENV[$key], $_SERVER[$key]);

        return;
    }

    putenv("{$key}={$value}");
    $_ENV[$key] = $value;
    $_SERVER[$key] = $value;
}

it('has safe defaults with nothing configured', function (): void {
    $config = videoCoreConfig([
        'APP_URL' => 'https://Shop.Example.test/some/path',
        'VIDEOCORE_ORIGINS' => null,
        'VIDEOCORE_URL' => null,
        'VIDEOCORE_API_KEY' => null,
        'VIDEOCORE_EMBED_SECRET' => null,
    ]);

    expect($config['url'])->toBeNull()
        ->and($config['api_key'])->toBeNull()
        ->and($config['embed_secret'])->toBeNull()
        ->and($config['origins'])->toBe(['https://shop.example.test'])
        ->and($config['timeout'])->toBeInt()
        ->and($config['connect_timeout'])->toBeInt()
        ->and($config['permissions']['access'])->toBe('videocore_access')
        ->and($config['permissions']['manage'])->toBe('videocore_manage')
        ->and($config['permissions']['driver'])->toBe('auto');
});

it('parses a comma separated origin list and drops junk entries', function (): void {
    $config = videoCoreConfig([
        'APP_URL' => 'https://shop.example.test',
        'VIDEOCORE_ORIGINS' => ' https://a.example.test/x , https://www.b.example.test:8443,not a url,, ',
    ]);

    expect($config['origins'])->toBe(['https://a.example.test', 'https://www.b.example.test:8443']);
});

it('merges the package config into the application', function (): void {
    expect(config('videocore.sync.interval_minutes'))->toBeInt()
        ->and(config('videocore.cache.account_seconds'))->toBeInt();
});

it('defines every key the areas read, with the defaults the code falls back to', function (): void {
    $config = videoCoreConfig(['APP_URL' => 'https://shop.example.test']);

    expect($config['sync'])->toBe([
        'interval_minutes' => 5,
        'overlap_seconds' => 300,
        'full_at' => '03:17',
        'full_confirm_limit' => 200,
        'poll_limit' => 50,
        'max_pages' => 1000,
        'web_budget_seconds' => 20,
        'max_seconds' => 1500,
    ])
        ->and($config['library'])->toBe(['used_in_cache_seconds' => 60, 'poster_per_minute' => 120, 'poster_hosts' => []])
        ->and($config['uploads'])->toBe(['completed_per_minute' => 20])
        ->and($config['cache'])->toBe(['account_seconds' => 60, 'analytics_seconds' => 300])
        ->and($config['sign'])->toBe(['mode' => 'auto', 'bind_ip' => false, 'per_minute' => 60, 'server_per_minute' => 100]);
});

it('ships the webhook receiver switched off with the defaults the code falls back to', function (): void {
    $config = videoCoreConfig([
        'VIDEOCORE_WEBHOOKS_ENABLED' => null,
        'VIDEOCORE_WEBHOOK_SECRET' => null,
        'VIDEOCORE_WEBHOOK_PREVIOUS_SECRET' => null,
        'VIDEOCORE_WEBHOOKS_PATH' => null,
    ]);

    expect($config['webhooks'])->toBe([
        'enabled' => false,
        'secret' => null,
        'previous_secret' => null,
        'path' => 'videocore/webhook',
        'tolerance_seconds' => 300,
        'max_body_bytes' => 262144,
        'per_minute' => 600,
        'api_timeout' => 5,
    ]);
});

it('reads the webhook settings from the environment', function (): void {
    $config = videoCoreConfig([
        'VIDEOCORE_WEBHOOKS_ENABLED' => 'true',
        'VIDEOCORE_WEBHOOK_SECRET' => 'vcwh_new',
        'VIDEOCORE_WEBHOOK_PREVIOUS_SECRET' => 'vcwh_old',
        'VIDEOCORE_WEBHOOKS_PATH' => 'hooks/vc',
    ]);

    expect($config['webhooks']['enabled'])->toBeTrue()
        ->and($config['webhooks']['secret'])->toBe('vcwh_new')
        ->and($config['webhooks']['previous_secret'])->toBe('vcwh_old')
        ->and($config['webhooks']['path'])->toBe('hooks/vc');
});
