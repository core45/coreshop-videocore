<?php

declare(strict_types=1);

namespace Core45\VideoCore\Doctor\Checks;

use Core45\VideoCore\Data\Account;
use Core45\VideoCore\Doctor\Check;
use Core45\VideoCore\Doctor\CheckOrder;
use Core45\VideoCore\Doctor\CheckResult;
use Core45\VideoCore\Doctor\DoctorContext;
use Core45\VideoCore\Exceptions\VideoCoreApiException;
use Symfony\Component\Console\Formatter\OutputFormatter;

#[CheckOrder(40)]
final class KeyAcceptedCheck implements Check
{
    public function label(): string
    {
        return 'API key accepted';
    }

    public function run(DoctorContext $context): CheckResult
    {
        $probe = $context->probe();

        if (! $probe->reachedServer()) {
            return CheckResult::skip('server not reachable');
        }

        if ($probe->apiError instanceof VideoCoreApiException) {
            $error = $probe->apiError;
            $text = OutputFormatter::escape($error->reason).' (HTTP '.$error->status.')'.($error->requestId !== null ? ', request id '.OutputFormatter::escape($error->requestId) : '');

            // 429 and 503 say nothing about the key: report them as inconclusive, not as a rejection.
            return in_array($error->status, [429, 503], true)
                ? CheckResult::warn('could not tell: '.$text)
                : CheckResult::fail($text);
        }

        $account = $probe->account();

        return $account instanceof Account
            ? CheckResult::ok('key "'.OutputFormatter::escape($account->apiKeyName).'" of account "'.OutputFormatter::escape($account->accountName).'"')
            : CheckResult::fail('the answer is not a valid GET /account body');
    }
}
