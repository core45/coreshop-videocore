<?php

declare(strict_types=1);

namespace Core45\VideoCore\Doctor\Checks;

use Core45\VideoCore\Doctor\Check;
use Core45\VideoCore\Doctor\CheckOrder;
use Core45\VideoCore\Doctor\CheckResult;
use Core45\VideoCore\Doctor\DoctorContext;
use Core45\VideoCore\Permissions\CoreShop9Driver;
use Core45\VideoCore\Support\PermissionInstaller;
use Throwable;

/**
 * A CoreShop 9 shop (the `coreshop9` permission driver resolves) should run the CoreShop 9 profile of
 * docs/configuration.md. The package defaults are generic: no customer gate on the sign endpoint and no
 * staff middleware on the admin routes, so a shop upgraded from the path package that did not copy the
 * profile serves signatures to every signed-in user and lets any signed-in user reach the admin routes'
 * own permission checks. WARN when `videocore.player.gate` is null, and WARN when `staffmember` is in
 * neither `videocore.admin.middleware` nor `videocore.admin.endpoints.middleware`. SKIP for other drivers.
 */
#[CheckOrder(99)]
final readonly class CoreShop9ProfileCheck implements Check
{
    public const string STAFF_MIDDLEWARE = 'staffmember';

    public function __construct(private PermissionInstaller $installer) {}

    public function label(): string
    {
        return 'CoreShop 9 profile';
    }

    public function run(DoctorContext $context): CheckResult
    {
        try {
            $driver = $this->installer->driver();
        } catch (Throwable) {
            return CheckResult::skip('the permission driver cannot be resolved');
        }

        if (! $driver instanceof CoreShop9Driver) {
            return CheckResult::skip('the coreshop9 permission driver is not used');
        }

        $warnings = [];
        $gate = $context->config('player.gate');

        if (! is_string($gate) || $gate === '') {
            $warnings[] = 'videocore.player.gate is null, so every signed-in user may ask the sign endpoint (the profile uses customer_panel_access)';
        }

        if (! $this->hasStaffMiddleware($context->config('admin.middleware')) && ! $this->hasStaffMiddleware($context->config('admin.endpoints.middleware'))) {
            $warnings[] = self::STAFF_MIDDLEWARE.' is in neither videocore.admin.middleware nor videocore.admin.endpoints.middleware';
        }

        if ($warnings !== []) {
            return CheckResult::warn(implode('; ', $warnings).'; copy the CoreShop 9 profile from docs/configuration.md');
        }

        return CheckResult::ok('the customer gate and the staff middleware are set');
    }

    private function hasStaffMiddleware(mixed $middleware): bool
    {
        return is_array($middleware) && in_array(self::STAFF_MIDDLEWARE, $middleware, true);
    }
}
