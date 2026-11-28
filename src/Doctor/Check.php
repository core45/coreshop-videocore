<?php

declare(strict_types=1);

namespace Core45\VideoCore\Doctor;

/**
 * One check of `videocore:doctor`. To add a check, put a class implementing this interface in
 * `src/Doctor/Checks`: the service provider discovers it and tags it `videocore.doctor.checks`. Checks
 * run in ascending #[CheckOrder] (10 to 80 are taken by the built-in checks; no attribute means 1000,
 * after them), then by class name. A host or a test can still tag its own service in the same tag;
 * it runs after the discovered ones.
 */
interface Check
{
    /**
     * Short, English label printed before the detail.
     */
    public function label(): string;

    public function run(DoctorContext $context): CheckResult;
}
