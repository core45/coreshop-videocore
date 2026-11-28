<?php

declare(strict_types=1);

namespace Core45\VideoCore\Host;

use Core45\VideoCore\Library\ContentType;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use Throwable;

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
     * The parent each lesson type must have: the lesson access rule walks exactly element -> part -> webinar.
     */
    public const array LESSON_PARENTS = [
        'webinar' => null,
        'webinar_part' => 'webinar',
        'webinar_part_element' => 'webinar_part',
    ];

    /**
     * What is wrong with the lesson part of the catalogue; an empty list when it is usable. Checked by the
     * default lesson access rule on every call (any problem refuses every lesson subject) and by
     * videocore:doctor (any problem fails). Rules, for every lesson type that is switched on:
     *
     * - the entry is well formed;
     * - its parent is exactly the one of {@see LESSON_PARENTS}, with a parent key, and that parent type is
     *   switched on too (a webinar has no parent);
     * - when its model exists, its parent's model exists too;
     * - the existing lesson model classes are distinct and none is a subclass of another, so a model is
     *   never taken for the wrong lesson type.
     *
     * A shop with all three lesson types switched off has no lessons, which is valid.
     *
     * @return list<string>
     */
    public static function lessonProblems(): array
    {
        $problems = [];
        $definitions = [];

        foreach (self::LESSON_PARENTS as $key => $parent) {
            $type = ContentType::from($key);

            try {
                $definitions[$key] = self::definition($type);
            } catch (Throwable $exception) {
                $problems[] = $exception->getMessage();
                $definitions[$key] = null;
            }
        }

        foreach (self::LESSON_PARENTS as $key => $expectedParent) {
            $definition = $definitions[$key];

            if ($definition === null) {
                continue;
            }

            if ($definition->parent !== $expectedParent) {
                $problems[] = "videocore.content.{$key}.parent must be ".($expectedParent === null ? 'null' : '"'.$expectedParent.'"').'.';

                continue;
            }

            if ($expectedParent === null) {
                continue;
            }

            if ($definition->parentKey === null) {
                $problems[] = "videocore.content.{$key}.parent_key must name the column that holds the {$expectedParent} id.";
            }

            $parentDefinition = $definitions[$expectedParent] ?? null;

            if ($parentDefinition === null) {
                $problems[] = "videocore.content.{$key} is switched on but its parent type {$expectedParent} is not.";
            } elseif ($definition->existingModelClass() !== null && $parentDefinition->existingModelClass() === null) {
                $problems[] = "the model of videocore.content.{$key} exists but the model of {$expectedParent} does not.";
            }
        }

        $classes = [];

        foreach ($definitions as $key => $definition) {
            $class = $definition?->existingModelClass();

            if ($class !== null) {
                $classes[$key] = $class;
            }
        }

        foreach ($classes as $key => $class) {
            foreach ($classes as $otherKey => $otherClass) {
                if ($key < $otherKey && (is_a($class, $otherClass, true) || is_a($otherClass, $class, true))) {
                    $problems[] = "the lesson models of videocore.content.{$key} ({$class}) and {$otherKey} ({$otherClass}) must be distinct classes, neither a subclass of the other.";
                }
            }
        }

        return $problems;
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
