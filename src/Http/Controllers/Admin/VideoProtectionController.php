<?php

declare(strict_types=1);

namespace Core45\VideoCore\Http\Controllers\Admin;

use Core45\VideoCore\Videos\ManagesVideoPage;
use Core45\VideoCore\Videos\VideoEditor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Protection level 2 on the Blade video page, a thin wrapper around {@see VideoEditor::setProtection()}.
 */
final class VideoProtectionController
{
    use ManagesVideoPage;

    public function update(Request $request, string $video, VideoEditor $editor): RedirectResponse
    {
        $this->authorizeManage();

        $request->validateWithBag('protection', ['require_signed_embed' => ['required', 'in:0,1']]);

        return $this->respond($editor->setProtection($video, $request->boolean('require_signed_embed')), $video, 'protection', 'protection');
    }
}
