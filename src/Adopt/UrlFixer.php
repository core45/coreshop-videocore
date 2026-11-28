<?php

declare(strict_types=1);

namespace Core45\VideoCore\Adopt;

use App\Models\Post;
use App\Models\Product;
use App\Models\Webinar;
use App\Models\WebinarPart;
use App\Models\WebinarPartElement;
use Astrotomic\Translatable\Contracts\Translatable as TranslatableContract;
use Core45\VideoCore\Embed\VideoCoreUrl;
use Core45\VideoCore\Library\ContentType;
use Illuminate\Database\Eloquent\Model;
use LogicException;
use RuntimeException;
use Throwable;

/**
 * Rewrites non-canonical VideoCore URLs, one content row (item and locale) at a time, through the models so
 * model events fire. Only VideoCore URLs of the configured host change; the rest of the text stays as is.
 */
final class UrlFixer
{
    /**
     * @param  list<StoredUrl>  $nonCanonical
     * @return array{fixed: list<StoredUrl>, skipped: list<StoredUrl>, failed: list<array{url: StoredUrl, error: string}>}
     */
    public function fix(array $nonCanonical, string $baseUrl): array
    {
        $result = ['fixed' => [], 'skipped' => [], 'failed' => []];
        $groups = [];

        foreach ($nonCanonical as $url) {
            if ($url->type === ContentType::Promo || $url->contentId === null || $url->locale === null) {
                $result['skipped'][] = $url;

                continue;
            }

            $groups[$url->rowKey()][] = $url;
        }

        foreach ($groups as $urls) {
            $first = $urls[0];

            try {
                $changed = $this->rewriteRow($first, $baseUrl);
            } catch (Throwable $exception) {
                foreach ($urls as $url) {
                    $result['failed'][] = ['url' => $url, 'error' => $exception->getMessage()];
                }

                continue;
            }

            array_push($result[$changed ? 'fixed' : 'skipped'], ...$urls);
        }

        return $result;
    }

    private function rewriteRow(StoredUrl $url, string $baseUrl): bool
    {
        $class = $this->modelClass($url->type);
        $column = (string) $url->type->urlColumn();

        $model = $class::query()->find($url->contentId);
        $translation = $model instanceof TranslatableContract ? $model->getTranslation((string) $url->locale, false) : null;

        throw_if(! $model instanceof Model || $translation === null, RuntimeException::class, 'content row not found');

        $old = (string) $translation->{$column};
        $new = UrlCanonicalizer::rewrite($old, $baseUrl);

        if ($new === $old) {
            return false;
        }

        throw_if(VideoCoreUrl::extractVideoIds($new, $baseUrl) !== VideoCoreUrl::extractVideoIds($old, $baseUrl), RuntimeException::class, 'rewrite would change the video ids');

        $translation->{$column} = $new;
        $model->save();

        return true;
    }

    /**
     * @return class-string<Model>
     */
    private function modelClass(ContentType $type): string
    {
        return match ($type) {
            ContentType::Webinar => Webinar::class,
            ContentType::WebinarPart => WebinarPart::class,
            ContentType::WebinarPartElement => WebinarPartElement::class,
            ContentType::Post => Post::class,
            ContentType::Product => Product::class,
            ContentType::Promo => throw new LogicException('The promo value is configuration, not a model.'),
        };
    }
}
