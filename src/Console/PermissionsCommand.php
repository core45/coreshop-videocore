<?php

declare(strict_types=1);

namespace Core45\VideoCore\Console;

use Core45\VideoCore\Support\PermissionInstaller;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * `videocore:permissions`: creates the admin permissions `videocore_access` and `videocore_manage` when they
 * are missing and grants them through the permission driver ({@see PermissionInstaller}). Safe to run any
 * number of times; it never removes a permission or a grant. Needed when the host seeds its permission
 * tables after the package migrations ran. Exit code 0.
 */
#[Description('Create the VideoCore admin permissions when missing and grant them through the configured permission driver')]
#[Signature('videocore:permissions')]
final class PermissionsCommand extends Command
{
    public function handle(PermissionInstaller $installer): int
    {
        $driver = $installer->driver();
        $result = $installer->install();

        if ($result['created'] === [] && $result['granted'] === 0) {
            $this->info(__('videocore::permissions.nothing', ['permissions' => implode(', ', PermissionInstaller::PERMISSIONS), 'grantees' => $driver->grantees()]));
        } else {
            foreach ($result['created'] as $title) {
                $this->info(__('videocore::permissions.created', ['permission' => $title]));
            }

            $this->info(__('videocore::permissions.granted', ['count' => $result['granted'], 'grantees' => $driver->grantees()]));
        }

        $problems = $driver->problems();

        if ($problems['unheld'] !== []) {
            $this->warn(__('videocore::permissions.unheld', ['permissions' => implode(', ', $problems['unheld']), 'grantees' => $driver->grantees()]));
        }

        if ($problems['missing'] !== []) {
            $this->warn(__('videocore::permissions.missing', ['permissions' => implode(', ', $problems['missing']), 'driver' => $driver->name()]));
        }

        return self::SUCCESS;
    }
}
