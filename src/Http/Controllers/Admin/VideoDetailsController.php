<?php

declare(strict_types=1);

namespace Core45\VideoCore\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Core45\VideoCore\Exceptions\VideoCoreException;
use Core45\VideoCore\Videos\ManagesVideoPage;
use Core45\VideoCore\Videos\VideoWorkspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * The "Details" and "Player options" forms. Each sends only the fields of its own section, so a page
 * that went stale never overwrites what another section (or another admin) changed since.
 */
final class VideoDetailsController extends Controller
{
    use ManagesVideoPage;

    public function updateDetails(Request $request, string $video, VideoWorkspace $workspace): RedirectResponse
    {
        $this->authorizeManage();

        $data = $request->validateWithBag('details', [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
        ]);

        $title = trim($data['title']);

        if ($title === '') {
            throw ValidationException::withMessages(['title' => __('validation.required', ['attribute' => 'title'])])->errorBag('details');
        }

        $description = trim((string) ($data['description'] ?? ''));

        try {
            $workspace->update($video, ['title' => $title, 'description' => $description === '' ? null : $description]);
        } catch (VideoCoreException $exception) {
            return $this->failedOnForm($video, 'details', 'details', $exception, ['title', 'description']);
        }

        return $this->succeeded($video, 'details', __('videocore::videos.saved.details'));
    }

    public function updatePlayer(Request $request, string $video, VideoWorkspace $workspace): RedirectResponse
    {
        $this->authorizeManage();

        $data = $request->validateWithBag('player', [
            'sizing' => ['required', 'in:responsive,fixed'],
            'width' => ['required', 'integer', 'between:160,7680'],
            'height' => ['required', 'integer', 'between:90,4320'],
        ]);

        try {
            $workspace->update($video, ['embed' => [
                'sizing' => $data['sizing'],
                'width' => (int) $data['width'],
                'height' => (int) $data['height'],
                'autoplay' => $request->boolean('autoplay'),
                'mute' => $request->boolean('mute'),
                'loop' => $request->boolean('loop'),
            ]]);
        } catch (VideoCoreException $exception) {
            return $this->failedOnForm($video, 'player', 'player', $exception, ['sizing', 'width', 'height']);
        }

        return $this->succeeded($video, 'player', __('videocore::videos.saved.player'));
    }
}
