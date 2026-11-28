<?php

declare(strict_types=1);

namespace Core45\VideoCore\Http\Controllers\Admin;

use Core45\VideoCore\Enums\PathMode;
use Core45\VideoCore\Videos\EmbedRules;
use Core45\VideoCore\Videos\ManagesVideoPage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The "Allowed websites" section of the Blade video page, thin wrappers around {@see EmbedRules}.
 */
final class VideoRulesController
{
    use ManagesVideoPage;

    public function store(Request $request, string $video, EmbedRules $rules): RedirectResponse
    {
        $this->authorizeManage();

        $data = $request->validateWithBag('rules', [
            'origin' => ['required', 'string', 'max:255'],
            'path_mode' => ['required', 'in:off,exact,prefix'],
            'path_rule' => ['nullable', 'string', 'max:255'],
        ]);

        $result = $rules->add($video, (string) $data['origin'], PathMode::from((string) $data['path_mode']), isset($data['path_rule']) ? (string) $data['path_rule'] : null);

        return $this->respond($result, $video, 'rules', 'rules');
    }

    public function destroy(string $video, string $rule, EmbedRules $rules): RedirectResponse
    {
        $this->authorizeManage();

        return $this->respond($rules->remove($video, $rule), $video, 'rules', 'rules');
    }

    public function addShopOrigins(string $video, EmbedRules $rules): RedirectResponse
    {
        $this->authorizeManage();

        return $this->respond($rules->addShopOrigins($video), $video, 'rules', 'rules');
    }
}
