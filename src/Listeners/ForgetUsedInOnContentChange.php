<?php

declare(strict_types=1);

namespace Core45\VideoCore\Listeners;

use Core45\VideoCore\Contracts\ModelListener;
use Core45\VideoCore\Host\ContentCatalogue;
use Core45\VideoCore\Library\UsedInScanner;
use Illuminate\Database\Eloquent\Model;

/**
 * The "used in" scan reads the translation tables of the content catalogue. Astrotomic saves the
 * translations when the parent model is saved, so listening to the catalogue's models is enough: a saved or
 * deleted page drops the cached scan and the library shows the change at once.
 */
final readonly class ForgetUsedInOnContentChange implements ModelListener
{
    public function __construct(private UsedInScanner $scanner) {}

    /**
     * @return list<class-string>
     */
    public static function models(): array
    {
        return ContentCatalogue::modelClasses();
    }

    public function handle(Model $model): void
    {
        $this->scanner->forget();
    }
}
