<?php

declare(strict_types=1);

namespace Core45\VideoCore\Tests\Fixtures;

use Core45\VideoCore\Tests\Fixtures\Models\User;
use Core45\VideoCore\Tests\Fixtures\Models\WebinarPart;
use RuntimeException;

/**
 * A drip release service shaped like the shops' WebinarReleaseService: isUnlocked(User, WebinarPart). Parts
 * are unlocked per user id in `$unlocked`; it records every call so tests can see it got the models.
 */
final class FakeReleaseService
{
    /** @var array<int, list<int>> user id => unlocked part ids */
    public static array $unlocked = [];

    /** @var list<array{user: User, part: WebinarPart}> */
    public static array $calls = [];

    public static bool $throws = false;

    public static function reset(): void
    {
        self::$unlocked = [];
        self::$calls = [];
        self::$throws = false;
    }

    public function isUnlocked(User $user, WebinarPart $part): bool
    {
        self::$calls[] = ['user' => $user, 'part' => $part];

        if (self::$throws) {
            throw new RuntimeException('release service failed');
        }

        return in_array((int) $part->getKey(), self::$unlocked[(int) $user->getKey()] ?? [], true);
    }

    /**
     * Must never be called by the package: it writes unlock rows.
     */
    public function syncUnlocks(User $user, mixed $webinar): never
    {
        throw new RuntimeException('syncUnlocks must not be called');
    }
}
