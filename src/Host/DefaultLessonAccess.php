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
 * The default lesson access rule (`videocore.lesson_access`, read through {@see LessonAccessSettings}, so a
 * missing key means its default and only an explicit null switches a check off). Refuses unless every one
 * of these holds:
 *
 * 1. the settings and the lesson part of the content catalogue are valid
 *    ({@see LessonAccessSettings::problems()}, {@see ContentCatalogue::lessonProblems()});
 * 2. the subject resolves, and so does its whole chain (an element's part, a part's webinar);
 * 3. the subject, its part and its webinar are active (`active_columns`);
 * 4. an enrolment row links the user to the webinar and is not denied (`enrolment.denied_column`; a denied
 *    column that is configured but missing from the table refuses);
 * 5. drip release: when a release service resolves, the part (for an element: its part) is unlocked for
 *    the user, asked with the user model and the part model; when the part table has the drip column but no
 *    service resolves, parts and elements are refused.
 *
 * Any error while checking is reported and counts as a refusal.
 */
final class DefaultLessonAccess implements LessonAccess
{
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
        $settings = LessonAccessSettings::current();

        if ($settings->problems() !== [] || ContentCatalogue::lessonProblems() !== []) {
            return false;
        }

        $userId = $user->getAuthIdentifier();
        $model = $subject->model();

        if ((! is_int($userId) && ! is_string($userId)) || ! $model instanceof Model) {
            return false;
        }

        $type = $subject->type->contentType();
        $chain = $this->chain($type, $model);

        if ($chain === null) {
            return false;
        }

        foreach ($chain as $chainType => $item) {
            if (! $this->isActive($settings, $chainType, $item)) {
                return false;
            }
        }

        $webinarId = $chain[ContentType::Webinar->value]->getKey();

        if ((! is_int($webinarId) && ! is_string($webinarId)) || ! $this->isEnrolled($settings, $userId, $webinarId)) {
            return false;
        }

        if ($type === ContentType::Webinar) {
            return true;
        }

        $part = $chain[ContentType::WebinarPart->value] ?? null;

        return $part !== null && $this->isReleased($user, $part);
    }

    /**
     * The subject and its ancestors keyed by content type, ending at a webinar; null when a link is missing.
     * Walks the fixed lesson chain element -> part -> webinar.
     *
     * @return array<string, Model>|null
     */
    private function chain(ContentType $type, Model $model): ?array
    {
        $chain = [$type->value => $model];

        while ($type !== ContentType::Webinar) {
            $parentKey = ContentCatalogue::LESSON_PARENTS[$type->value] ?? null;
            $parentType = $parentKey === null ? null : ContentType::tryFrom($parentKey);
            $column = ContentCatalogue::definition($type)?->parentKey;
            $parentClass = $parentType?->modelClass();
            $parentId = $column === null ? null : $model->getAttribute($column);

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

        return $chain;
    }

    private function isActive(LessonAccessSettings $settings, string $type, Model $model): bool
    {
        $column = $settings->activeColumn($type);

        if ($column === null) {
            return true;
        }

        return in_array($model->getAttribute($column), [true, 1, '1'], true);
    }

    private function isEnrolled(LessonAccessSettings $settings, int|string $userId, int|string $webinarId): bool
    {
        $table = $settings->enrolmentTable();
        $userKey = $settings->enrolmentUserKey();
        $webinarKey = $settings->enrolmentWebinarKey();

        if ($table === null || $userKey === null || $webinarKey === null || ! Schema::hasTable($table)) {
            return false;
        }

        $query = DB::table($table)->where($userKey, $userId)->where($webinarKey, $webinarId);
        $deniedColumn = $settings->deniedColumn();

        if ($deniedColumn !== null) {
            if (! Schema::hasColumn($table, $deniedColumn)) {
                return false;
            }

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
