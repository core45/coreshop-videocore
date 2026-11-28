<?php

declare(strict_types=1);

namespace Core45\VideoCore\Host;

/**
 * Video URLs that live in configuration instead of content (`videocore.extra_sources`): a list of config
 * keys, or a map of config key to label. A label is passed through the translator, so it may be a
 * translation key; without one the generic "shop setting" label is used.
 */
final class ExtraSources
{
    /**
     * @return list<array{key: string, label: string, value: string}>
     */
    public static function values(): array
    {
        $sources = [];

        foreach ((array) config('videocore.extra_sources', []) as $key => $label) {
            [$configKey, $configLabel] = is_int($key) ? [$label, null] : [$key, $label];

            if (! is_string($configKey) || trim($configKey) === '') {
                continue;
            }

            $value = config($configKey);

            if (! is_string($value) || trim($value) === '') {
                continue;
            }

            $sources[] = [
                'key' => $configKey,
                'label' => is_string($configLabel) && $configLabel !== '' ? (string) __($configLabel) : (string) __('videocore::library.used_in.types.promo'),
                'value' => $value,
            ];
        }

        return $sources;
    }
}
