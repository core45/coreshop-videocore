<?php

declare(strict_types=1);

namespace Core45\VideoCore\Http\Controllers\Admin;

use Core45\VideoCore\Library\PosterPlaceholder;
use Core45\VideoCore\Library\PosterRedirect;
use Illuminate\Http\Response as HttpResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Answers a poster request ({@see PosterRedirect}) with a 302 to a fresh presigned URL, or with an inline
 * placeholder image. The redirect itself is `no-store`.
 */
final class PosterController
{
    public function show(string $video, PosterRedirect $posters): HttpResponse
    {
        $url = $posters->resolve($video, auth()->id());

        abort_if($url === PosterRedirect::NOT_FOUND, Response::HTTP_NOT_FOUND);

        if ($url === PosterRedirect::PLACEHOLDER) {
            return PosterPlaceholder::response();
        }

        return new HttpResponse('', Response::HTTP_FOUND, [
            'Location' => $url,
            'Cache-Control' => 'no-store, private',
        ]);
    }
}
