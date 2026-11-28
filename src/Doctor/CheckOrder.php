<?php

declare(strict_types=1);

namespace Core45\VideoCore\Doctor;

use Attribute;

/**
 * Position of a discovered doctor check: ascending, then by class name. A check without it runs
 * after the ones that have it (order 1000).
 */
#[Attribute(Attribute::TARGET_CLASS)]
final readonly class CheckOrder
{
    public const int DEFAULT = 1000;

    public function __construct(public int $order) {}
}
