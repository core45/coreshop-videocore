<?php

declare(strict_types=1);

namespace Core45\VideoCore\Host;

use Core45\VideoCore\Contracts\ContentEditUrl;
use Core45\VideoCore\Library\ContentType;
use Core45\VideoCore\Support\InstalledPackages;
use Illuminate\Database\Eloquent\Model;
use Throwable;

/**
 * Edit links of a Filament admin, resolved through the shop's resource classes
 * (`videocore.admin.filament.resources`, class names as strings, so the package never imports a shop class):
 *
 * - webinar: the webinar resource's `edit` page;
 * - webinar part: the webinar's `parts` page (parts are edited in a modal there);
 * - webinar part element: the `parts.elements` page of the element's part;
 * - post, product: the resource's `edit` page.
 *
 * The parent ids come from the content catalogue's `parent_key` columns. Anything missing (Filament, the
 * resource class, the page, the parent row, a current panel) yields no link instead of an error.
 */
final class FilamentContentEditUrl implements ContentEditUrl
{
    /** @var array<string, int|null> parent ids already read, by "type:id" */
    private array $parents = [];

    public function __construct(private readonly InstalledPackages $packages) {}

    public function for(ContentType $type, int $contentId): ?string
    {
        if (! $this->packages->has(InstalledPackages::FILAMENT)) {
            return null;
        }

        try {
            return match ($type) {
                ContentType::Webinar => $this->url('webinar', 'edit', ['record' => $contentId]),
                ContentType::WebinarPart => $this->partUrl($contentId),
                ContentType::WebinarPartElement => $this->elementUrl($contentId),
                ContentType::Post => $this->url('post', 'edit', ['record' => $contentId]),
                ContentType::Product => $this->url('product', 'edit', ['record' => $contentId]),
                ContentType::Promo => null,
            };
        } catch (Throwable) {
            return null;
        }
    }

    private function partUrl(int $partId): ?string
    {
        $webinarId = $this->parentId(ContentType::WebinarPart, $partId);

        return $webinarId === null ? null : $this->url('webinar', 'parts', ['record' => $webinarId]);
    }

    private function elementUrl(int $elementId): ?string
    {
        $partId = $this->parentId(ContentType::WebinarPartElement, $elementId);
        $webinarId = $partId === null ? null : $this->parentId(ContentType::WebinarPart, $partId);

        return $webinarId === null ? null : $this->url('webinar', 'parts.elements', ['record' => $webinarId, 'part' => $partId]);
    }

    /**
     * The id in the catalogue's `parent_key` column of one content row, or null when the type, its model or the
     * row is missing.
     */
    private function parentId(ContentType $type, int $contentId): ?int
    {
        $cacheKey = $type->value.':'.$contentId;

        if (array_key_exists($cacheKey, $this->parents)) {
            return $this->parents[$cacheKey];
        }

        $definition = ContentCatalogue::definition($type);
        $model = $definition?->existingModelClass();
        $parentKey = $definition?->parentKey;
        $parentId = null;

        if ($model !== null && $parentKey !== null) {
            /** @var Model $instance */
            $instance = new $model;
            $value = $instance->newQuery()->whereKey($contentId)->value($parentKey);
            $parentId = is_numeric($value) ? (int) $value : null;
        }

        return $this->parents[$cacheKey] = $parentId;
    }

    /**
     * @param  array<string, int>  $parameters
     */
    private function url(string $resourceKey, string $page, array $parameters): ?string
    {
        $resource = config('videocore.admin.filament.resources.'.$resourceKey);

        if (! is_string($resource) || $resource === '' || ! class_exists($resource) || ! method_exists($resource, 'getUrl') || ! method_exists($resource, 'hasPage')) {
            return null;
        }

        if (! $resource::hasPage($page)) {
            return null;
        }

        $url = $resource::getUrl($page, $parameters);

        return is_string($url) ? $url : null;
    }
}
