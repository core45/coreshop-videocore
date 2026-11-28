<?php

declare(strict_types=1);

namespace Core45\VideoCore\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Core45\VideoCore\Exceptions\VideoCoreException;
use Core45\VideoCore\Videos\ManagesVideoPage;
use Core45\VideoCore\Videos\UsedInReference;
use Core45\VideoCore\Videos\UsedInReferences;
use Core45\VideoCore\Videos\VideoWorkspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Protection level 2: `embed.require_signed_embed`. Switching it on is refused while the video is used
 * on public content (its embeds there carry no signature and would stop playing), and while the
 * account has no signing secret (the API's `signing_secret_missing`). Switching it off always works.
 */
final class VideoProtectionController extends Controller
{
    use ManagesVideoPage;

    private const int NAMED_CONTENT_LIMIT = 10;

    public function update(Request $request, string $video, VideoWorkspace $workspace, UsedInReferences $usedIn): RedirectResponse
    {
        $this->authorizeManage();

        $request->validateWithBag('protection', ['require_signed_embed' => ['required', 'in:0,1']]);

        $enable = $request->boolean('require_signed_embed');

        if ($enable) {
            $secret = config('videocore.embed_secret');

            if (! is_string($secret) || trim($secret) === '') {
                return $this->refused($video, 'protection', __('videocore::videos.errors.signing_secret_missing'));
            }

            $public = $usedIn->publicFor($video);

            if ($public !== []) {
                $names = implode(', ', array_map(
                    static fn (UsedInReference $reference): string => $reference->label,
                    array_slice($public, 0, self::NAMED_CONTENT_LIMIT),
                ));

                return $this->refused($video, 'protection', __('videocore::videos.protection.refused_public', ['content' => $names]));
            }
        }

        try {
            $workspace->update($video, ['embed' => ['require_signed_embed' => $enable]]);
        } catch (VideoCoreException $exception) {
            return $this->failed($video, 'protection', $exception);
        }

        return $this->succeeded($video, 'protection', $enable
            ? __('videocore::videos.saved.protection_on')
            : __('videocore::videos.saved.protection_off'));
    }
}
