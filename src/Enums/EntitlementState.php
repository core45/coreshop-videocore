<?php

declare(strict_types=1);

namespace Core45\VideoCore\Enums;

/**
 * Entitlement state of the account (API contract section 6). Open set: an unknown future code maps
 * to Unknown and the raw code stays on the Account value object.
 */
enum EntitlementState: string
{
    case NoCurrentPeriod = 'no_current_period';
    case BillingInactive = 'billing_inactive';
    case PaymentPending = 'payment_pending';
    case CapacityRestored = 'capacity_restored';
    case Complimentary = 'complimentary';
    case Active = 'active';
    case Unknown = 'unknown';

    public static function fromApi(string $code): self
    {
        return self::tryFrom($code) ?? self::Unknown;
    }
}
