<?php

declare(strict_types=1);

namespace Core45\VideoCore\Http\Controllers\Admin;

use Core45\VideoCore\Enums\EmbedSizing;
use Core45\VideoCore\Videos\ManagesVideoPage;
use Core45\VideoCore\Videos\VideoEditor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The "Details" and "Player options" forms of the Blade video page, thin wrappers around {@see VideoEditor}.
 */
final class VideoDetailsController
{
    use ManagesVideoPage;

    public function updateDetails(Request $request, string $video, VideoEditor $editor): RedirectResponse
    {
        $this->authorizeManage();

        $data = $request->validateWithBag('details', [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
        ]);

        return $this->respond($editor->updateDetails($video, (string) $data['title'], isset($data['description']) ? (string) $data['description'] : null), $video, 'details', 'details');
    }

    public function updatePlayer(Request $request, string $video, VideoEditor $editor): RedirectResponse
    {
        $this->authorizeManage();

        $data = $request->validateWithBag('player', [
            'sizing' => ['required', 'in:responsive,fixed'],
            'width' => ['required', 'integer', 'between:160,7680'],
            'height' => ['required', 'integer', 'between:90,4320'],
        ]);

        return $this->respond($editor->updatePlayerOptions(
            $video,
            EmbedSizing::from((string) $data['sizing']),
            (int) $data['width'],
            (int) $data['height'],
            $request->boolean('autoplay'),
            $request->boolean('mute'),
            $request->boolean('loop'),
        ), $video, 'player', 'player');
    }
}
