<?php

declare(strict_types=1);

namespace Core45\VideoCore\Permissions;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * What the package's permission install did, kept in the key/value table `videocore_install_state` (row
 * `permissions`, created by the permission migration itself, because that migration runs before every other
 * package table exists and must still read the record when it is rolled back): the name of the driver that
 * installed last, and per driver the ids of the permission rows the package created. The migration's down()
 * uses the recorded driver, not whatever the config says at rollback time, and the CoreShop 9 driver deletes
 * only the rows recorded here. Without the table (an install older than the record) nothing is recorded and
 * the reads return null.
 */
final class PermissionInstallRecord
{
    public const string TABLE = 'videocore_install_state';

    private const string KEY = 'permissions';

    public static function available(): bool
    {
        try {
            return Schema::hasTable(self::TABLE);
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * The driver that installed the permissions last, or null when nothing is recorded.
     */
    public static function driver(): ?string
    {
        $driver = self::read()['driver'] ?? null;

        return is_string($driver) && $driver !== '' ? $driver : null;
    }

    /**
     * The ids of the permission rows this driver created, or null when nothing is recorded for it.
     *
     * @return list<int>|null
     */
    public static function createdIds(string $driver): ?array
    {
        $created = self::read()['created'] ?? null;

        if (! is_array($created) || ! array_key_exists($driver, $created) || ! is_array($created[$driver])) {
            return null;
        }

        return array_values(array_map(intval(...), array_filter($created[$driver], is_numeric(...))));
    }

    public static function rememberDriver(string $driver): void
    {
        $record = self::read() ?? [];
        $record['driver'] = $driver;
        $record['created'] = is_array($record['created'] ?? null) ? $record['created'] : [];
        $record['created'][$driver] ??= [];

        self::write($record);
    }

    /**
     * Adds the ids of permission rows the driver has just created.
     *
     * @param  list<int>  $ids
     */
    public static function addCreated(string $driver, array $ids): void
    {
        $record = self::read() ?? [];
        $created = is_array($record['created'] ?? null) ? $record['created'] : [];
        $known = is_array($created[$driver] ?? null) ? $created[$driver] : [];
        $created[$driver] = array_values(array_unique([...$known, ...$ids]));
        $record['created'] = $created;

        self::write($record);
    }

    public static function forget(): void
    {
        if (self::available()) {
            DB::table(self::TABLE)->where('key', self::KEY)->delete();
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function read(): ?array
    {
        if (! self::available()) {
            return null;
        }

        $value = DB::table(self::TABLE)->where('key', self::KEY)->value('value');
        $record = is_string($value) ? json_decode($value, true) : null;

        return is_array($record) ? $record : null;
    }

    /**
     * @param  array<string, mixed>  $record
     */
    private static function write(array $record): void
    {
        if (! self::available()) {
            return;
        }

        $now = now();

        DB::table(self::TABLE)->updateOrInsert(
            ['key' => self::KEY],
            ['value' => json_encode($record, JSON_THROW_ON_ERROR), 'updated_at' => $now, 'created_at' => $now],
        );
    }
}
