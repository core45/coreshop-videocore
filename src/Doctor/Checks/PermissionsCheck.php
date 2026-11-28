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
 * The admin Videos menu needs the permissions `videocore_access` and `videocore_manage`, held by at least
 * one role. FAIL when one is missing (a host seeder that rebuilds the permission tables after the package
 * migrations removes them) or no role holds it. Reads only the shop database, so it runs whether or not
 * VideoCore is configured.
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
            $problems = $this->installer->problems();
        } catch (Throwable) {
            return CheckResult::fail('the permission tables cannot be read');
        }

        $details = [];

        if ($problems['missing'] !== []) {
            $details[] = 'missing '.implode(', ', $problems['missing']);
        }

        if ($problems['unheld'] !== []) {
            $details[] = 'held by no role: '.implode(', ', $problems['unheld']);
        }

        if ($details === []) {
            return CheckResult::ok(implode(' and ', PermissionInstaller::PERMISSIONS).' are granted');
        }

        return CheckResult::fail(implode('; ', $details).'; run php artisan videocore:permissions (it grants them to the roles holding '.PermissionInstaller::REFERENCE_PERMISSION.')');
    }
}
