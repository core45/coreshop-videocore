<?php

declare(strict_types=1);

namespace Core45\VideoCore\Host;

use Core45\VideoCore\Library\ContentType;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Reads the content catalogue `videocore.content`: one entry per content type that stores a video URL in a
 * translation table. The defaults (config/videocore.php) describe the shared CoreShop schema; a shop
 * overrides an entry, or sets it to null to switch the type off. Read on every call, so a config change
 * (or a test) takes effect at once.
 */
final class ContentCatalogue
{
    /**
     * The definition of a stored type, or null when the shop switched it off. The `promo` type (values read
     * from `videocore.extra_sources`) never has one.
     */
    public static function definition(ContentType $type): ?ContentDefinition
    {
        if ($type === ContentType::Promo) {
            return null;
        }

        $entry = config('videocore.content.'.$type->value);

        if ($entry === null || $entry === false) {
            return null;
        }

        if (! is_array($entry)) {
            throw new InvalidArgumentException("videocore.content.{$type->value} must be an array or null.");
        }

        $string = static function (string $key, bool $required = true) use ($entry, $type): ?string {
            $value = $entry[$key] ?? null;

            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }

            if ($required) {
                throw new InvalidArgumentException("videocore.content.{$type->value}.{$key} must be a non-empty string.");
            }

            return null;
        };

        $context = $string('context');

        if (! in_array($context, ['lesson', 'public'], true)) {
            throw new InvalidArgumentException("videocore.content.{$type->value}.context must be \"lesson\" or \"public\".");
        }

        $model = $string('model', false);

        return new ContentDefinition(
            type: $type->value,
            modelClass: $model !== null && is_subclass_of($model, Model::class) ? $model : null,
            translationTable: (string) $string('translation_table'),
            foreignKey: (string) $string('foreign_key'),
            urlColumn: (string) $string('url_column'),
            titleColumn: (string) $string('title_column'),
            isLesson: $context === 'lesson',
            parent: $string('parent', false),
            parentKey: $string('parent_key', false),
            localeColumn: $string('locale_column', false) ?? 'locale',
        );
    }

    /**
     * The definition of a type that must be configured.
     */
    public static function require(ContentType $type): ContentDefinition
    {
        return self::definition($type) ?? throw new InvalidArgumentException("The content type \"{$type->value}\" is not configured in videocore.content.");
    }

    /**
     * The stored type whose model the given model is, if any.
     */
    public static function typeOfModel(Model $model): ?ContentType
    {
        foreach (ContentType::stored() as $type) {
            $class = self::definition($type)?->existingModelClass();

            if ($class !== null && $model instanceof $class) {
                return $type;
            }
        }

        return null;
    }

    /**
     * Every configured model class that exists in this shop.
     *
     * @return list<class-string<Model>>
     */
    public static function modelClasses(): array
    {
        $classes = [];

        foreach (ContentType::stored() as $type) {
            $class = self::definition($type)?->existingModelClass();

            if ($class !== null) {
                $classes[] = $class;
            }
        }

        return array_values(array_unique($classes));
    }
}
