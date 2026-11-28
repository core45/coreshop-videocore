<?php

declare(strict_types=1);

namespace Core45\VideoCore\Contracts;

use Illuminate\Database\Eloquent\Model;

/**
 * A listener for host Eloquent models. Put a class implementing this interface in `src/Listeners`:
 * the service provider discovers it and calls handle() whenever one of the models returned by
 * models() is saved or deleted. models() is static so that the provider can read it in boot() without
 * building the listener (and its dependencies); the listener is resolved from the container only when an event fires. Models that do not exist in the host (another shop) are skipped, so a
 * listener may name classes of any shop.
 */
interface ModelListener
{
    /**
     * @return list<class-string>
     */
    public static function models(): array;

    public function handle(Model $model): void;
}
