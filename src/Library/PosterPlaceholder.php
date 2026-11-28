<?php

declare(strict_types=1);

namespace Core45\VideoCore\Library;

use Illuminate\Http\Response;

/**
 * The grey "no image" tile shown instead of a poster, so the table never has a broken image.
 */
final class PosterPlaceholder
{
    private const string SVG = '<svg xmlns="http://www.w3.org/2000/svg" width="160" height="90" viewBox="0 0 160 90">'
        .'<rect width="160" height="90" fill="#e4e7ea"/><path d="M66 30l32 15-32 15z" fill="#9aa3ab"/></svg>';

    public static function svg(): string
    {
        return self::SVG;
    }

    public static function dataUri(): string
    {
        return 'data:image/svg+xml;base64,'.base64_encode(self::SVG);
    }

    /**
     * A 200 response with the tile, cacheable briefly by the browser only.
     */
    public static function response(): Response
    {
        return new Response(self::SVG, 200, [
            'Content-Type' => 'image/svg+xml',
            'Cache-Control' => 'private, max-age=60',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
