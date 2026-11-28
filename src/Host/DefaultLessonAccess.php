<?php

declare(strict_types=1);

namespace Core45\VideoCore\Host;

use Core45\VideoCore\Contracts\LessonAccess;
use Core45\VideoCore\Library\ContentType;
use Core45\VideoCore\Player\LessonSubject;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * The default lesson access rule (`videocore.lesson_access`). Refuses unless every one of these holds:
 *
 * 1. the subject resolves, and so does its whole chain (an element's part, a part's webinar);
 * 2. the subject, its part and its webinar are active (`active_columns`; null disables a check);
 * 3. an enrolment row links the user to the webinar and is not denied (`enrolment.denied_column`, checked
 *    only when that column exists);
 * 4. drip release: when a release service resolves, the part (for an element: its part) is unlocked for
 *    the user, asked with the user model and the part model; when the part table has the drip column but no
 *    service resolves, parts and elements are refused.
 *
 * Any error while checking is reported and counts as a refusal.
 */
final class DefaultLessonAccess implements LessonAccess
{
    private const int MAX_DEPTH = 3;

    public function __construct(private readonly ReleaseServiceResolver $releases) {}

    public function allows(Authenticatable $user, LessonSubject $subject): bool
    {
        try {
            return $this->check($user, $subject);
        } catch (Throwable $exception) {
            report($exception);

            return false;
        }
    }

    private function check(Authenticatable $user, LessonSubject $subject): bool
    {
        $userId = $user->getAuthIdentifier();
        $model = $subject->model();

        if ((! is_int($userId) && ! is_string($userId)) || ! $model instanceof Model) {
            return false;
        }

        $chain = $this->chain($subject->type->contentType(), $model);

        if ($chain === null) {
            return false;
        }

        foreach ($chain as $type => $item) {
            if (! $this->isActive($type, $item)) {
                return false;
            }
        }

        $webinarId = $chain[ContentType::Webinar->value]->getKey();

        if ((! is_int($webinarId) && ! is_string($webinarId)) || ! $this->isEnrolled($userId, $webinarId)) {
            return false;
        }

        $part = $chain[ContentType::WebinarPart->value] ?? null;

        return $part === null || $this->isReleased($user, $part);
    }

    /**
     * The subject and its ancestors keyed by content type, ending at a webinar; null when a link is missing.
     *
     * @return array<string, Model>|null
     */
    private function chain(ContentType $type, Model $model): ?array
    {
        $chain = [$type->value => $model];

        for ($depth = 0; $depth < self::MAX_DEPTH; $depth++) {
            if ($type === ContentType::Webinar) {
                return $chain;
            }

            $definition = ContentCatalogue::definition($type);
            $parentType = $definition?->parent === null ? null : ContentType::tryFrom($definition->parent);
            $parentClass = $parentType?->modelClass();
            $parentId = $definition?->parentKey === null ? null : $model->getAttribute($definition->parentKey);

            if ($parentType === null || $parentClass === null || ! is_numeric($parentId)) {
                return null;
            }

            $parent = $parentClass::query()->find((int) $parentId);

            if (! $parent instanceof Model) {
                return null;
            }

            $chain[$parentType->value] = $parent;
            $type = $parentType;
            $model = $parent;
        }

        return $type === ContentType::Webinar ? $chain : null;
    }

    private function isActive(string $type, Model $model): bool
    {
        $column = config('videocore.lesson_access.active_columns.'.$type);

        if ($column === null) {
            return true;
        }

        return in_array($model->getAttribute((string) $column), [true, 1, '1'], true);
    }

    private function isEnrolled(int|string $userId, int|string $webinarId): bool
    {
        $table = (string) config('videocore.lesson_access.enrolment.table', 'user_webinar');

        if ($table === '' || ! Schema::hasTable($table)) {
            return false;
        }

        $query = DB::table($table)
            ->where((string) config('videocore.lesson_access.enrolment.user_key', 'user_id'), $userId)
            ->where((string) config('videocore.lesson_access.enrolment.webinar_key', 'webinar_id'), $webinarId);

        $deniedColumn = config('videocore.lesson_access.enrolment.denied_column');

        if (is_string($deniedColumn) && $deniedColumn !== '' && Schema::hasColumn($table, $deniedColumn)) {
            $query->where($deniedColumn, false);
        }

        return $query->exists();
    }

    private function isReleased(Authenticatable $user, Model $part): bool
    {
        $service = $this->releases->resolve();

        if ($service === null) {
            return ! $this->releases->dripColumnExists();
        }

        $isUnlocked = [$service, 'isUnlocked'];

        return is_callable($isUnlocked) && $isUnlocked($user, $part) === true;
    }
}
