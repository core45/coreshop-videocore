<?php

declare(strict_types=1);

namespace Core45\VideoCore\Support;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;

/**
 * The two admin abilities (`videocore.permissions.access`, `videocore.permissions.manage`), checked through
 * the Gate for the current user. The shared admin services call these themselves, so a Blade controller, a
 * Filament page or a Livewire action can never reach them unchecked.
 */
final class AdminAbilities
{
    public static function access(): string
    {
        return (string) config('videocore.permissions.access', 'videocore_access');
    }

    public static function manage(): string
    {
        return (string) config('videocore.permissions.manage', 'videocore_manage');
    }

    /**
     * @throws AuthorizationException
     */
    public static function authorizeAccess(): void
    {
        Gate::authorize(self::access());
    }

    /**
     * @throws AuthorizationException
     */
    public static function authorizeManage(): void
    {
        Gate::authorize(self::manage());
    }
}
