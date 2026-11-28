<?php

declare(strict_types=1);

namespace Core45\VideoCore\Host;

use Core45\VideoCore\Contracts\ContentEditUrl;
use Core45\VideoCore\Library\ContentType;
use Core45\VideoCore\Support\InstalledPackages;

/**
 * Edit links of a Filament admin. A placeholder for now: it yields no link (always so when Filament is not
 * installed). The Filament plugin replaces it with links resolved through the shop's resource classes.
 */
final readonly class FilamentContentEditUrl implements ContentEditUrl
{
    public function __construct(private InstalledPackages $packages) {}

    public function for(ContentType $type, int $contentId): ?string
    {
        if (! $this->packages->has(InstalledPackages::FILAMENT)) {
            return null;
        }

        return null;
    }
}
