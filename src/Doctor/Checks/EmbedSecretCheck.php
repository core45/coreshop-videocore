<?php

declare(strict_types=1);

namespace Core45\VideoCore\Doctor\Checks;

use Core45\VideoCore\Doctor\Check;
use Core45\VideoCore\Doctor\CheckOrder;
use Core45\VideoCore\Doctor\CheckResult;
use Core45\VideoCore\Doctor\DoctorContext;
use Core45\VideoCore\Enums\SignMode;

/**
 * Reports only whether the secret is set, never any part of it. Whether a missing secret matters depends
 * on `sign.mode`: `server` needs none, `local` needs it for level 2.
 */
#[CheckOrder(80)]
final class EmbedSecretCheck implements Check
{
    public function label(): string
    {
        return 'Embed signing secret';
    }

    public function run(DoctorContext $context): CheckResult
    {
        $secret = $context->config('embed_secret');
        $isSet = is_string($secret) && trim($secret) !== '';

        return match (SignMode::fromConfig($context->config('sign.mode'))) {
            SignMode::Server => CheckResult::ok($isSet
                ? 'set, but sign.mode=server signs on the VideoCore server and does not use it'
                : 'not needed: sign.mode=server signs on the VideoCore server'),
            SignMode::Local => $isSet
                ? CheckResult::ok('set: protection levels 1 and 2 are available')
                : CheckResult::fail('not set, but sign.mode=local signs with it (set VIDEOCORE_EMBED_SECRET for level 2, or unset VIDEOCORE_SIGN_MODE: level 1 needs no secret)'),
            SignMode::Auto => $isSet
                ? CheckResult::ok('set: protection levels 1 and 2 are available')
                : CheckResult::ok('not set: level 1 only (embed rules, no signed embeds; set VIDEOCORE_SIGN_MODE=server to let VideoCore sign)'),
        };
    }
}
