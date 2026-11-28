<?php

declare(strict_types=1);

namespace Core45\VideoCore\Doctor\Checks;

use Core45\VideoCore\Data\Account;
use Core45\VideoCore\Doctor\Check;
use Core45\VideoCore\Doctor\CheckOrder;
use Core45\VideoCore\Doctor\CheckResult;
use Core45\VideoCore\Doctor\DoctorContext;
use Core45\VideoCore\Enums\Ability;
use Core45\VideoCore\Enums\SignMode;
use Symfony\Component\Console\Formatter\OutputFormatter;

/**
 * GET /account lists the key's abilities (contract section 6), so they can be checked exactly.
 * embed:sign is required only when the lesson player signs on the VideoCore server.
 */
#[CheckOrder(50)]
final class KeyAbilitiesCheck implements Check
{
    /**
     * @var list<Ability>
     */
    private const array REQUIRED = [
        Ability::AccountRead,
        Ability::VideosRead,
        Ability::VideosWrite,
        Ability::UploadsCreate,
        Ability::AnalyticsRead,
    ];

    /** The fix for a missing ability: abilities of an existing key cannot be changed, so the key is replaced. */
    private const string NEW_KEY = 'A key\'s abilities cannot be changed after it is created. In VideoCore (owner panel, API keys) create a new key with every ability the shop uses (account:read, videos:read, videos:write, uploads:create, analytics:read; embed:sign when sign.mode=server; webhooks:manage for the webhook commands) plus the missing one, put it in VIDEOCORE_API_KEY, check it with php artisan videocore:doctor, then revoke the old key.';

    public function label(): string
    {
        return 'API key abilities';
    }

    public function run(DoctorContext $context): CheckResult
    {
        $account = $context->probe()->account();

        if (! $account instanceof Account) {
            return CheckResult::skip('key not accepted');
        }

        $missing = array_values(array_filter(
            self::REQUIRED,
            static fn (Ability $ability): bool => ! $account->hasAbility($ability),
        ));

        // The ability names come from the API, so they are escaped before they reach the console.
        $has = implode(', ', array_map(OutputFormatter::escape(...), $account->abilities));

        if (SignMode::fromConfig($context->config('sign.mode')) === SignMode::Server && ! $account->hasAbility(Ability::EmbedSign)) {
            return CheckResult::fail('sign.mode=server needs the embed:sign ability, which this key lacks; has '.$has.'. '.self::NEW_KEY);
        }

        if ($missing !== []) {
            return CheckResult::warn('missing '.implode(', ', array_map(static fn (Ability $a): string => $a->value, $missing)).'; has '.$has.'. '.self::NEW_KEY);
        }

        return CheckResult::ok($has);
    }
}
