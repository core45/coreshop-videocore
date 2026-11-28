<?php

declare(strict_types=1);

namespace Core45\VideoCore\Player;

use Core45\VideoCore\Library\ContentType;
use Illuminate\Database\Eloquent\Model;

/**
 * The three lesson content types a lesson video belongs to, and the short names the sign endpoint accepts.
 * Their models come from the content catalogue (`videocore.content`).
 */
enum LessonSubjectType: string
{
    case Webinar = 'webinar';
    case Part = 'part';
    case Element = 'element';

    public function contentType(): ContentType
    {
        return match ($this) {
            self::Webinar => ContentType::Webinar,
            self::Part => ContentType::WebinarPart,
            self::Element => ContentType::WebinarPartElement,
        };
    }

    /**
     * @return class-string<Model>|null null when the type is not configured or its model does not exist
     */
    public function modelClass(): ?string
    {
        return $this->contentType()->modelClass();
    }

    public static function fromContentType(ContentType $type): ?self
    {
        return match ($type) {
            ContentType::Webinar => self::Webinar,
            ContentType::WebinarPart => self::Part,
            ContentType::WebinarPartElement => self::Element,
            default => null,
        };
    }

    public static function fromModel(Model $model): ?self
    {
        foreach (self::cases() as $type) {
            $class = $type->modelClass();

            if ($class !== null && $model instanceof $class) {
                return $type;
            }
        }

        return null;
    }
}
