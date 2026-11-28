<?php

declare(strict_types=1);

namespace Core45\VideoCore\Host;

use Core45\VideoCore\Library\ContentType;
use Illuminate\Contracts\Container\Container;
use Illuminate\Database\Eloquent\Model;
use Throwable;

/**
 * Finds the shop's drip release service (`videocore.lesson_access.release_service`, read through
 * {@see LessonAccessSettings}, so a missing key means `auto`): `auto` takes the first class of
 * `release_service_candidates` that exists and has an `isUnlocked` method, a class name names it, an
 * explicit null switches the service off. Also tells whether the shop's part table has the drip column, because a shop with
 * that column and no resolvable service must refuse every part (fail closed).
 */
final readonly class ReleaseServiceResolver
{
    public function __construct(private Container $container) {}

    /**
     * The release service, built by the container, or null.
     */
    public function resolve(): ?object
    {
        $class = $this->serviceClass();

        if ($class === null) {
            return null;
        }

        try {
            $service = $this->container->make($class);
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }

        return is_object($service) && is_callable([$service, 'isUnlocked']) ? $service : null;
    }

    /**
     * The class that would be used, or null.
     *
     * @return class-string|null
     */
    public function serviceClass(): ?string
    {
        $configured = LessonAccessSettings::current()->releaseService();

        if ($configured === 'auto') {
            foreach (LessonAccessSettings::current()->releaseServiceCandidates() as $candidate) {
                if ($this->isUsable($candidate)) {
                    return $candidate;
                }
            }

            return null;
        }

        return $configured !== null && $this->isUsable($configured) ? $configured : null;
    }

    /**
     * The configured class name when it is explicit but cannot be used (a typo, a missing class).
     */
    public function unusableConfiguredClass(): ?string
    {
        $configured = LessonAccessSettings::current()->releaseService();

        return $configured !== null && $configured !== 'auto' && ! $this->isUsable($configured) ? $configured : null;
    }

    /**
     * Whether the part table has `videocore.lesson_access.release_column` (default `webinar_release_step_id`).
     * False when the column setting is explicitly null, the part type is switched off or its model does not
     * exist.
     */
    public function dripColumnExists(): bool
    {
        return $this->partTableHasColumn(LessonAccessSettings::current()->releaseColumn());
    }

    /**
     * Whether the part table has the given column; false for null or when there is no part model.
     */
    public function partTableHasColumn(?string $column): bool
    {
        $class = ContentType::WebinarPart->modelClass();

        if ($column === null || $class === null) {
            return false;
        }

        /** @var Model $part */
        $part = new $class;

        return $part->getConnection()->getSchemaBuilder()->hasColumn($part->getTable(), $column);
    }

    /**
     * Drip is in use (the column exists) but no service can answer: parts and elements are refused.
     */
    public function failsClosed(): bool
    {
        return $this->dripColumnExists() && $this->resolve() === null;
    }

    private function isUsable(string $class): bool
    {
        return class_exists($class) && method_exists($class, 'isUnlocked');
    }
}
