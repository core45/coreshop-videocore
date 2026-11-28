<?php

declare(strict_types=1);

namespace Core45\VideoCore\Doctor;

/**
 * Result class of one doctor check. Skip is used when a prerequisite check already failed, so the
 * root cause is reported once; a skipped check never fails the run.
 */
enum CheckStatus: string
{
    case Ok = 'OK';
    case Warn = 'WARN';
    case Fail = 'FAIL';
    case Skip = 'SKIP';
}
