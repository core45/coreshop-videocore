<?php

declare(strict_types=1);

namespace Core45\VideoCore\Doctor\Checks;

use Core45\VideoCore\Doctor\Check;
use Core45\VideoCore\Doctor\CheckOrder;
use Core45\VideoCore\Doctor\CheckResult;
use Core45\VideoCore\Doctor\DoctorContext;
use Core45\VideoCore\Permissions\PermissionDriver;
use Core45\VideoCore\Support\InstalledPackages;

/**
 * Filament Shield syncs only the permissions its role form lists. Unless both package permissions are in
 * `filament-shield.custom_permissions` (and the custom permissions tab is shown), the next role save drops
 * them. SKIP without Shield; FAIL when a name is not listed; WARN when the tab is hidden.
 */
#[CheckOrder(97)]
final readonly class ShieldPermissionsCheck implements Check
{
    public function __construct(private InstalledPackages $packages) {}

    public function label(): string
    {
        return 'Filament Shield permissions';
    }

    public function run(DoctorContext $context): CheckResult
    {
        if (! $this->packages->hasFilamentShield()) {
            return CheckResult::skip('Filament Shield is not installed');
        }

        $listed = [];

        foreach ((array) config('filament-shield.custom_permissions', []) as $key => $value) {
            $listed[] = is_string($key) ? $key : (is_string($value) ? $value : '');
        }

        $missing = array_values(array_diff(PermissionDriver::PERMISSIONS, $listed));

        if ($missing !== []) {
            return CheckResult::fail('add '.implode(', ', $missing).' to filament-shield.custom_permissions, or a role save in Shield removes them');
        }

        if (config('filament-shield.shield_resource.tabs.custom_permissions') === false) {
            return CheckResult::warn('both permissions are listed, but filament-shield.shield_resource.tabs.custom_permissions is false, so they cannot be granted from the role form');
        }

        return CheckResult::ok('both permissions are listed in filament-shield.custom_permissions');
    }
}
