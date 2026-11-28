<?php

declare(strict_types=1);

namespace Core45\VideoCore\Player;

use App\Models\Webinar;
use App\Models\WebinarPart;
use App\Models\WebinarPartElement;
use Illuminate\Database\Eloquent\Model;

/**
 * The three host models a lesson video belongs to, and the short names the sign endpoint accepts.
 */
enum LessonSubjectType: string
{
    case Webinar = 'webinar';
    case Part = 'part';
    case Element = 'element';

    /**
     * @return class-string<Webinar|WebinarPart|WebinarPartElement>
     */
    public function modelClass(): string
    {
        return match ($this) {
            self::Webinar => Webinar::class,
            self::Part => WebinarPart::class,
            self::Element => WebinarPartElement::class,
        };
    }

    public static function fromModel(Model $model): ?self
    {
        return match (true) {
            $model instanceof Webinar => self::Webinar,
            $model instanceof WebinarPart => self::Part,
            $model instanceof WebinarPartElement => self::Element,
            default => null,
        };
    }
}
