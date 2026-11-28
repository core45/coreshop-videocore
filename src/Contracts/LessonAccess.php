<?php

declare(strict_types=1);

namespace Core45\VideoCore\Contracts;

use Core45\VideoCore\Host\DefaultLessonAccess;
use Core45\VideoCore\Player\LessonSubject;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Whether a customer may watch a lesson subject. Asked by the sign endpoint on every request and by the
 * lesson player before it renders anything. The default is {@see DefaultLessonAccess};
 * a shop binds its own implementation to change the rule. Must refuse (return false) whenever in doubt.
 */
interface LessonAccess
{
    public function allows(Authenticatable $user, LessonSubject $subject): bool;
}
