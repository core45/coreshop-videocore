<?php

declare(strict_types=1);

namespace Core45\VideoCore\Doctor\Checks;

use Core45\VideoCore\Admin\AdminDriver;
use Core45\VideoCore\Doctor\Check;
use Core45\VideoCore\Doctor\CheckOrder;
use Core45\VideoCore\Doctor\CheckResult;
use Core45\VideoCore\Doctor\DoctorContext;
use Core45\VideoCore\Support\InstalledPackages;

/**
 * Which admin driver is active. WARN when `auto` found neither a Filament panel nor yajra DataTables and so
 * serves no admin pages.
 */
#[CheckOrder(94)]
final readonly class AdminDriverCheck implements Check
{
    public function __construct(private InstalledPackages $packages, private AdminDriver $driver) {}

    public function label(): string
    {
        return 'Admin driver';
    }

    public function run(DoctorContext $context): CheckResult
    {
        if (AdminDriver::autoFellBack($this->packages, $this->driver)) {
            return CheckResult::warn('videocore.admin.driver is auto, but there is no Filament panel and yajra/laravel-datatables-oracle is not installed, so no admin pages are served; install yajra/laravel-datatables-oracle for the Blade pages or register a Filament panel');
        }

        return CheckResult::ok($this->driver->value);
    }
}
