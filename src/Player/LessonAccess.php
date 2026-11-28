<?php

declare(strict_types=1);

namespace Core45\VideoCore\Player;

use App\Models\Webinar;
use App\Models\WebinarPart;
use App\Models\WebinarPartElement;

/**
 * The host's customer access rule, repeated exactly (`Customer\WebinarController::show`): a customer may
 * watch a webinar, and every part and element of it, when a `user_webinar` row links them. Nothing else is
 * checked (not `access_denied`, not `active`, not the order's paid state), because the host checks nothing
 * else. Elements resolve to their part and parts to their webinar, read from the columns.
 */
final class LessonAccess
{
    /**
     * The subject, when it exists and the user may watch it; null for a missing subject and a forbidden one alike.
     */
    public static function accessibleSubject(LessonSubjectType $type, int $id, int|string $userId): Webinar|WebinarPart|WebinarPartElement|null
    {
        $subject = $type->modelClass()::query()->find($id);

        if ($subject === null) {
            return null;
        }

        $webinarId = self::webinarIdOf($subject);

        if ($webinarId === null) {
            return null;
        }

        $allowed = Webinar::query()
            ->whereHas('users', static function ($query) use ($userId): void {
                $query->where('user_id', $userId);
            })
            ->whereKey($webinarId)
            ->exists();

        return $allowed ? $subject : null;
    }

    public static function webinarIdOf(Webinar|WebinarPart|WebinarPartElement $subject): ?int
    {
        $webinarId = match (true) {
            $subject instanceof Webinar => $subject->getKey(),
            $subject instanceof WebinarPart => $subject->getAttribute('webinar_id'),
            $subject instanceof WebinarPartElement => WebinarPart::query()->whereKey($subject->getAttribute('webinar_part_id'))->value('webinar_id'),
        };

        return is_numeric($webinarId) ? (int) $webinarId : null;
    }
}
