<?php

declare(strict_types=1);

namespace Core45\VideoCore\Models\Casts;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * A timestamp column that always holds UTC wall-clock time with whole seconds, whatever the
 * application time zone is. Eloquent's own datetime cast reads a stored value in the application
 * time zone, which would shift every API timestamp by the zone's offset and break the "older than
 * the stored one" comparison of the sync.
 *
 * @implements CastsAttributes<CarbonImmutable, CarbonInterface|string>
 */
final class UtcTimestamp implements CastsAttributes
{
    private const string FORMAT = 'Y-m-d H:i:s';

    public function get(Model $model, string $key, mixed $value, array $attributes): ?CarbonImmutable
    {
        return $value === null ? null : CarbonImmutable::createFromFormat(self::FORMAT, (string) $value, 'UTC');
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }

        return CarbonImmutable::parse($value)->utc()->format(self::FORMAT);
    }
}
