<?php

declare(strict_types=1);

namespace Core45\VideoCore\Doctor\Checks;

use Core45\VideoCore\Doctor\Check;
use Core45\VideoCore\Doctor\CheckOrder;
use Core45\VideoCore\Doctor\CheckResult;
use Core45\VideoCore\Doctor\DoctorContext;
use Core45\VideoCore\Host\LessonAccessSettings;
use Core45\VideoCore\Host\ReleaseServiceResolver;
use Throwable;

/**
 * Drip release and the lesson access rule. FAIL when the part table has the drip column
 * (`videocore.lesson_access.release_column`) but no release service resolves: the lesson player then refuses
 * every part and element (fail closed). WARN when a configured service class cannot be used.
 */
#[CheckOrder(96)]
final readonly class DripReleaseCheck implements Check
{
    public function __construct(private ReleaseServiceResolver $releases) {}

    public function label(): string
    {
        return 'Drip release';
    }

    public function run(DoctorContext $context): CheckResult
    {
        try {
            $hasColumn = $this->releases->dripColumnExists();
            $service = $this->releases->serviceClass();
        } catch (Throwable) {
            return CheckResult::fail('the part table cannot be read');
        }

        $unusable = $this->releases->unusableConfiguredClass();

        if ($hasColumn && $service === null) {
            return CheckResult::fail('the part table has the drip column '.LessonAccessSettings::current()->releaseColumn().' but no release service resolves, so every lesson part and element is refused; set videocore.lesson_access.release_service'.($unusable !== null ? ' ('.$unusable.' cannot be used)' : ''));
        }

        if ($unusable !== null) {
            return CheckResult::warn($unusable.' (videocore.lesson_access.release_service) does not exist or has no isUnlocked method');
        }

        if ($service !== null) {
            return CheckResult::ok('parts are checked with '.$service);
        }

        return CheckResult::ok('no drip release in this shop');
    }
}
