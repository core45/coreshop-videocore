<?php

declare(strict_types=1);

namespace Core45\VideoCore\Doctor\Checks;

use Core45\VideoCore\Doctor\Check;
use Core45\VideoCore\Doctor\CheckOrder;
use Core45\VideoCore\Doctor\CheckResult;
use Core45\VideoCore\Doctor\DoctorContext;
use Core45\VideoCore\Support\PermissionInstaller;
use Throwable;

/**
 * The admin pages need the permissions `videocore_access` and `videocore_manage`. FAIL when one is missing
 * from the permission driver's store (a host seeder that rebuilds the permission tables after the package
 * migrations removes them) or no role holds it; with the `none` driver, when an ability is not defined on
 * the Gate. Reads only the shop database, so it runs whether or not VideoCore is configured.
 */
#[CheckOrder(95)]
final readonly class PermissionsCheck implements Check
{
    public function __construct(private PermissionInstaller $installer) {}

    public function label(): string
    {
        return 'Admin permissions';
    }

    public function run(DoctorContext $context): CheckResult
    {
        try {
            $driver = $this->installer->driver();
            $problems = $driver->problems();
        } catch (Throwable) {
            return CheckResult::fail('the permission store of videocore.permissions.driver cannot be read');
        }

        $details = [];

        if ($problems['missing'] !== []) {
            $details[] = 'missing '.implode(', ', $problems['missing']);
        }

        if ($problems['unheld'] !== []) {
            $details[] = 'held by no role: '.implode(', ', $problems['unheld']);
        }

        if ($details === []) {
            return CheckResult::ok(implode(' and ', PermissionInstaller::PERMISSIONS).' are granted ('.$driver->name().' driver)');
        }

        $fix = $driver->name() === 'none'
            ? 'define both abilities on the Gate, or set videocore.permissions.driver'
            : 'run php artisan videocore:permissions (it grants them to the '.$driver->grantees().')';

        return CheckResult::fail(implode('; ', $details).' ('.$driver->name().' driver); '.$fix);
    }
}
