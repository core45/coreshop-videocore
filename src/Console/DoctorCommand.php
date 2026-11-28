<?php

declare(strict_types=1);

namespace Core45\VideoCore\Console;

use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Doctor\Check;
use Core45\VideoCore\Doctor\CheckStatus;
use Core45\VideoCore\Doctor\DoctorContext;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * `php artisan videocore:doctor`: one line per check (OK, WARN, FAIL or SKIP), exit code 1 when any
 * check FAILs. Checks are the services tagged `videocore.doctor.checks`.
 */
#[Description('Check the VideoCore configuration and connection')]
#[Signature('videocore:doctor')]
final class DoctorCommand extends Command
{
    public const string CHECK_TAG = 'videocore.doctor.checks';

    public function handle(VideoCoreApi $api, DoctorContext $context): int
    {
        // The doctor tests the live server, so it must not be answered from the cache.
        $api->forgetCache();

        $failed = 0;
        $warned = 0;

        foreach ($this->laravel->tagged(self::CHECK_TAG) as $check) {
            if (! $check instanceof Check) {
                continue;
            }

            $result = $check->run($context);

            $this->line(sprintf('%-5s %s: %s', $result->status->value, $check->label(), $result->detail));

            match ($result->status) {
                CheckStatus::Fail => $failed++,
                CheckStatus::Warn => $warned++,
                default => null,
            };
        }

        $this->newLine();
        $this->line($failed > 0
            ? 'Doctor found '.$failed.' failing check(s) and '.$warned.' warning(s).'
            : 'Doctor found no failing checks and '.$warned.' warning(s).');

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
