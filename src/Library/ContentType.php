<?php

declare(strict_types=1);

namespace Core45\VideoCore\Library;

/**
 * The places where the host stores a VideoCore URL (docs/host-integration-map.md, "Video URL columns"),
 * plus the promo config value. Webinars, parts and elements are lesson content (shown only to customers
 * who own the webinar); products, posts and the promo page are public.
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
     * The types that live in a translation table, in scan order.
     *
     * @return list<self>
     */
    public static function stored(): array
    {
        return [self::Webinar, self::WebinarPart, self::WebinarPartElement, self::Post, self::Product];
    }

    public function translationTable(): ?string
    {
        return match ($this) {
            self::Webinar => 'webinar_translations',
            self::WebinarPart => 'webinar_part_translations',
            self::WebinarPartElement => 'webinar_part_element_translations',
            self::Post => 'post_translations',
            self::Product => 'product_translations',
            self::Promo => null,
        };
    }

    public function foreignKey(): ?string
    {
        return match ($this) {
            self::Webinar => 'webinar_id',
            self::WebinarPart => 'webinar_part_id',
            self::WebinarPartElement => 'webinar_part_element_id',
            self::Post => 'post_id',
            self::Product => 'product_id',
            self::Promo => null,
        };
    }

    public function urlColumn(): ?string
    {
        return match ($this) {
            self::Webinar, self::WebinarPart, self::WebinarPartElement => 'iframe',
            self::Post, self::Product => 'video',
            self::Promo => null,
        };
    }

    public function titleColumn(): ?string
    {
        return match ($this) {
            self::Webinar, self::WebinarPart, self::WebinarPartElement, self::Product => 'name',
            self::Post => 'title',
            self::Promo => null,
        };
    }

    public function editRouteName(): ?string
    {
        return match ($this) {
            self::Webinar => 'admin.webinars.edit',
            self::WebinarPart => 'admin.webinar-parts.edit',
            self::WebinarPartElement => 'admin.webinar-part-elements.edit',
            self::Post => 'admin.posts.edit',
            self::Product => 'admin.products.edit',
            self::Promo => null,
        };
    }

    public function isLessonContext(): bool
    {
        return in_array($this, [self::Webinar, self::WebinarPart, self::WebinarPartElement], true);
    }
}
