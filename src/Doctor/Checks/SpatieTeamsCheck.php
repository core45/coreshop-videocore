<?php

declare(strict_types=1);

namespace Core45\VideoCore\Doctor\Checks;

use Core45\VideoCore\Doctor\Check;
use Core45\VideoCore\Doctor\CheckOrder;
use Core45\VideoCore\Doctor\CheckResult;
use Core45\VideoCore\Doctor\DoctorContext;
use Core45\VideoCore\Permissions\SpatieDriver;
use Core45\VideoCore\Support\PermissionInstaller;
use Throwable;

/**
 * spatie/laravel-permission with teams (`permission.teams` true): the spatie driver grants the admin
 * permissions only to global roles (team column null). WARN when a role of
 * `videocore.permissions.spatie.roles` exists only inside teams, so it got nothing. SKIP without the spatie
 * driver or without teams.
 */
#[CheckOrder(98)]
final readonly class SpatieTeamsCheck implements Check
{
    public function __construct(private PermissionInstaller $installer) {}

    public function label(): string
    {
        return 'Spatie teams';
    }

    public function run(DoctorContext $context): CheckResult
    {
        try {
            $driver = $this->installer->driver();

            if (! $driver instanceof SpatieDriver) {
                return CheckResult::skip('the spatie permission driver is not used');
            }

            if (! SpatieDriver::usesTeams()) {
                return CheckResult::skip('spatie teams are off');
            }

            $teamOnly = $driver->teamOnlyRoleNames();
        } catch (Throwable) {
            return CheckResult::fail('the spatie role table cannot be read');
        }

        if ($teamOnly !== []) {
            return CheckResult::warn('teams are on and these roles of videocore.permissions.spatie.roles exist only inside teams, so they were not granted the admin permissions: '.implode(', ', $teamOnly).'; grant them per team yourself, or list global roles');
        }

        return CheckResult::ok('teams are on; the admin permissions are granted only to global roles');
    }
}
