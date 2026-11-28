<?php

declare(strict_types=1);

namespace Core45\VideoCore\Doctor\Checks;

use Core45\VideoCore\Doctor\Check;
use Core45\VideoCore\Doctor\CheckOrder;
use Core45\VideoCore\Doctor\CheckResult;
use Core45\VideoCore\Doctor\DoctorContext;
use Core45\VideoCore\Embed\EmbedOrigin;
use Core45\VideoCore\Enums\SignMode;

/**
 * The lesson player signs for the origin the application sees for the customer's request, and refuses
 * unless it is one of `videocore.origins`. Reports only whether the secret is set, never any part of it.
 */
#[CheckOrder(85)]
final class SigningOriginCheck implements Check
{
    public function label(): string
    {
        return 'Signed lesson embeds';
    }

    public function run(DoctorContext $context): CheckResult
    {
        $secret = $context->config('embed_secret');
        $mode = SignMode::fromConfig($context->config('sign.mode'));
        $hasSecret = is_string($secret) && trim($secret) !== '';

        if ($mode === SignMode::Local && ! $hasSecret) {
            return CheckResult::skip('sign.mode=local has no secret: see the embed signing secret check');
        }

        if ($mode !== SignMode::Server && ! $hasSecret) {
            return CheckResult::ok('signed lesson embeds are off: level 1 (lesson videos play from the plain embed URL; set VIDEOCORE_EMBED_SECRET, or VIDEOCORE_SIGN_MODE=server, to use level 2)');
        }

        $origins = $context->config('origins');

        if (! is_array($origins) || $origins === []) {
            return CheckResult::fail('no shop origin configured, so every lesson signature is refused (set VIDEOCORE_ORIGINS)');
        }

        $invalid = array_values(array_filter($origins, static fn (mixed $origin): bool => ! is_string($origin) || ! EmbedOrigin::isCanonical($origin)));

        if ($invalid !== []) {
            return CheckResult::fail('not canonical: '.implode(', ', array_map(static fn (mixed $origin): string => is_string($origin) ? $origin : '(value)', $invalid))
                .'; use lower-case https://host[:port] without a path or trailing slash');
        }

        return CheckResult::ok(($mode === SignMode::Server ? 'sign.mode=server (VideoCore signs): ' : '').'signs only for '.implode(', ', $origins)
            .'. The origin the application sees for a customer request must be one of them: behind a proxy, the trusted proxies must forward the real scheme and host, otherwise signing is refused and logged');
    }
}
