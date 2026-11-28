<?php

declare(strict_types=1);

namespace Core45\VideoCore\Data;

use Carbon\CarbonImmutable;
use Core45\VideoCore\Enums\Ability;
use Core45\VideoCore\Enums\EntitlementState;

/**
 * The answer of `GET /account` (contract section 6).
 *
 * `periodStartsAt`, `periodEndsAt`, `storage` and `transfer` are null together, and `plan` is null
 * too, when the entitlement is no_current_period. `plan` is also null whenever the current period has
 * no plan attached (for example a complimentary period), so a period without a plan is normal. `entitlementCode` keeps the server's raw state string:
 * `entitlement` is EntitlementState::Unknown for a code this client does not know. `abilities` are the
 * raw ability strings of the calling key; use hasAbility() to test one.
 */
final readonly class Account
{
    /**
     * @param  list<string>  $abilities
     */
    public function __construct(
        public string $accountId,
        public string $accountName,
        public string $apiKeyId,
        public string $apiKeyName,
        public array $abilities,
        public ?CarbonImmutable $apiKeyExpiresAt,
        public EntitlementState $entitlement,
        public string $entitlementCode,
        public bool $uploadsAllowed,
        public ?string $planKey,
        public ?string $planName,
        public ?CarbonImmutable $periodStartsAt,
        public ?CarbonImmutable $periodEndsAt,
        public ?QuotaCard $storage,
        public ?QuotaCard $transfer,
    ) {}

    /**
     * @param  array<array-key, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $stateCode = (string) $data['entitlement']['state'];
        $plan = $data['plan'] ?? null;
        $period = $data['period'] ?? null;
        $storage = $data['storage'] ?? null;
        $transfer = $data['transfer'] ?? null;

        return new self(
            accountId: (string) $data['account']['id'],
            accountName: (string) $data['account']['name'],
            apiKeyId: (string) $data['api_key']['id'],
            apiKeyName: (string) $data['api_key']['name'],
            abilities: array_values(array_map(strval(...), $data['api_key']['abilities'])),
            apiKeyExpiresAt: Parse::nullableTimestamp($data['api_key']['expires_at'] ?? null),
            entitlement: EntitlementState::fromApi($stateCode),
            entitlementCode: $stateCode,
            uploadsAllowed: (bool) $data['uploads_allowed'],
            planKey: $plan === null ? null : (string) $plan['key'],
            planName: $plan === null ? null : (string) $plan['name'],
            periodStartsAt: $period === null ? null : Parse::timestamp($period['starts_at']),
            periodEndsAt: $period === null ? null : Parse::timestamp($period['ends_at']),
            storage: $storage === null ? null : QuotaCard::fromArray($storage),
            transfer: $transfer === null ? null : QuotaCard::fromArray($transfer),
        );
    }

    public function hasAbility(Ability $ability): bool
    {
        return in_array($ability->value, $this->abilities, true);
    }
}
