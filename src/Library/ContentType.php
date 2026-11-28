<?php

declare(strict_types=1);

namespace Core45\VideoCore\Library;

use Core45\VideoCore\Host\ContentCatalogue;
use Illuminate\Database\Eloquent\Model;

/**
 * The places where a shop stores a VideoCore URL. The five stored types are described by the content
 * catalogue (`videocore.content`, {@see ContentCatalogue}); `promo` stands for every value read from
 * configuration (`videocore.extra_sources`). Lesson types are shown only to customers who own the webinar;
 * the others are public.
 */
enum ContentType: string
{
    case Webinar = 'webinar';
    case WebinarPart = 'webinar_part';
    case WebinarPartElement = 'webinar_part_element';
    case Post = 'post';
    case Product = 'product';
    case Promo = 'promo';

    /**
     * The configured types that live in a translation table, in scan order. A type the shop set to null
     * in `videocore.content` is left out.
     *
     * @return list<self>
     */
    public static function stored(): array
    {
        return array_values(array_filter(
            [self::Webinar, self::WebinarPart, self::WebinarPartElement, self::Post, self::Product],
            static fn (self $type): bool => config('videocore.content.'.$type->value) !== null && config('videocore.content.'.$type->value) !== false,
        ));
    }

    public function translationTable(): ?string
    {
        return ContentCatalogue::definition($this)?->translationTable;
    }

    public function foreignKey(): ?string
    {
        return ContentCatalogue::definition($this)?->foreignKey;
    }

    public function urlColumn(): ?string
    {
        return ContentCatalogue::definition($this)?->urlColumn;
    }

    public function titleColumn(): ?string
    {
        return ContentCatalogue::definition($this)?->titleColumn;
    }

    /**
     * @return class-string<Model>|null
     */
    public function modelClass(): ?string
    {
        return ContentCatalogue::definition($this)?->existingModelClass();
    }

    public function isLessonContext(): bool
    {
        return ContentCatalogue::definition($this)->isLesson ?? false;
    }
}
