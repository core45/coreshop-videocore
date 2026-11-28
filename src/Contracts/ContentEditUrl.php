<?php

declare(strict_types=1);

namespace Core45\VideoCore\Contracts;

use Core45\VideoCore\Library\ContentType;

/**
 * The admin edit page of a content item, shown next to a "used in" reference. Null when the shop has no
 * such page. The package binds a default for the active admin driver with bindIf(); a shop binds its own
 * implementation to override it.
 */
interface ContentEditUrl
{
    public function for(ContentType $type, int $contentId): ?string;
}
