<?php

declare(strict_types=1);

namespace Core45\VideoCore\Permissions;

use Illuminate\Support\Facades\Gate;

/**
 * Installs nothing: the shop defines the two abilities itself (`Gate::define('videocore_access', ...)`).
 * An ability nobody defined is denied by the Gate, so the admin stays closed until the shop opts in.
 * "Missing" here means "not defined on the Gate".
 */
final class NullDriver implements PermissionDriver
{
    public function name(): string
    {
        return 'none';
    }

    public function install(): array
    {
        return ['created' => [], 'granted' => 0];
    }

    public function uninstall(): void {}

    public function problems(): array
    {
        return [
            'missing' => array_values(array_filter(self::PERMISSIONS, static fn (string $ability): bool => ! Gate::has($ability))),
            'unheld' => [],
        ];
    }

    public function grantees(): string
    {
        return 'nobody (the shop defines the abilities on the Gate)';
    }
}
