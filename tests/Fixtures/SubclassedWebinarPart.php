<?php

declare(strict_types=1);

namespace Core45\VideoCore\Tests\Fixtures;

use Core45\VideoCore\Tests\Fixtures\Models\WebinarPart;

/**
 * A model that is a subclass of the part model, for the catalogue rule that lesson models must not be
 * subclasses of one another.
 */
final class SubclassedWebinarPart extends WebinarPart {}
