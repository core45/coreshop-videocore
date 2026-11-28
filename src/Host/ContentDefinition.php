<?php

declare(strict_types=1);

namespace Core45\VideoCore\Host;

use Illuminate\Database\Eloquent\Model;

/**
 * One entry of the content catalogue (`videocore.content.<type>`): where a content type stores its
 * translated video URL and how it hangs together with its parent.
 */
final readonly class ContentDefinition
{
    /**
     * @param  class-string<Model>|null  $modelClass  null when the shop has no model for this type (scanning still works)
     * @param  string|null  $parent  the catalogue key of the parent type (`webinar_part` for an element)
     * @param  string|null  $parentKey  the column on this model that holds the parent's id
     */
    public function __construct(
        public string $type,
        public ?string $modelClass,
        public string $translationTable,
        public string $foreignKey,
        public string $urlColumn,
        public string $titleColumn,
        public bool $isLesson,
        public ?string $parent = null,
        public ?string $parentKey = null,
        public string $localeColumn = 'locale',
    ) {}

    /**
     * The model class, when it is configured and exists in this shop.
     *
     * @return class-string<Model>|null
     */
    public function existingModelClass(): ?string
    {
        $class = $this->modelClass;

        return $class !== null && class_exists($class) && is_subclass_of($class, Model::class) ? $class : null;
    }
}
