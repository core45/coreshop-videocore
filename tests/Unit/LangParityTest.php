<?php

declare(strict_types=1);

/**
 * Flattens a nested translation array into sorted dotted key paths.
 *
 * @param  array<string, mixed>  $items
 * @return list<string>
 */
function langParityKeys(array $items, string $prefix = ''): array
{
    $keys = [];

    foreach ($items as $key => $value) {
        $path = $prefix === '' ? (string) $key : $prefix.'.'.$key;

        if (is_array($value) && $value !== []) {
            $keys = [...$keys, ...langParityKeys($value, $path)];
        } else {
            $keys[] = $path;
        }
    }

    sort($keys);

    return $keys;
}

/**
 * @return list<string>
 */
function langParityFiles(string $directory): array
{
    $files = array_map('basename', glob($directory.'/*.php') ?: []);
    sort($files);

    return $files;
}

$langRoot = dirname(__DIR__, 2).'/resources/lang';

$locales = array_values(array_filter(
    array_map('basename', glob($langRoot.'/*', GLOB_ONLYDIR) ?: []),
    static fn (string $locale): bool => $locale !== 'en',
));

it('ships the base locale', function () use ($langRoot): void {
    expect(is_dir($langRoot.'/en'))->toBeTrue();
});

it('has the same files and keys as en', function (string $locale) use ($langRoot): void {
    expect(langParityFiles($langRoot.'/'.$locale))->toBe(langParityFiles($langRoot.'/en'));

    foreach (langParityFiles($langRoot.'/en') as $file) {
        $base = require $langRoot.'/en/'.$file;
        $other = require $langRoot.'/'.$locale.'/'.$file;

        expect(langParityKeys($other))->toBe(langParityKeys($base), "{$locale}/{$file}");
    }
})->with($locales);
