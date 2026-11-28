<?php

declare(strict_types=1);

namespace Core45\VideoCore\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Core45\VideoCore\Api\Reason;
use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Data\EmbedRule;
use Core45\VideoCore\Embed\EmbedOrigin;
use Core45\VideoCore\Enums\PathMode;
use Core45\VideoCore\Exceptions\VideoCoreApiException;
use Core45\VideoCore\Exceptions\VideoCoreException;
use Core45\VideoCore\Support\EmbedRuleEnsurer;
use Core45\VideoCore\Videos\ApiMessages;
use Core45\VideoCore\Videos\ManagesVideoPage;
use Core45\VideoCore\Videos\VideoWorkspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * The "Allowed websites" section: add a rule, remove a rule, allow all of the shop's own websites.
 */
final class VideoRulesController extends Controller
{
    use ManagesVideoPage;

    public function store(Request $request, string $video, EmbedRuleEnsurer $ensurer, VideoWorkspace $workspace): RedirectResponse
    {
        $this->authorizeManage();

        $data = $request->validateWithBag('rules', [
            'origin' => ['required', 'string', 'max:255'],
            'path_mode' => ['required', 'in:off,exact,prefix'],
            'path_rule' => ['nullable', 'string', 'max:255'],
        ]);

        $origin = trim($data['origin']);

        if (preg_match('#^https://[^\s/]+/?$#i', $origin) !== 1) {
            throw ValidationException::withMessages(['origin' => __('videocore::videos.rules.origin_hint')])->errorBag('rules');
        }

        $mode = PathMode::from($data['path_mode']);
        $path = trim((string) ($data['path_rule'] ?? ''));

        if ($mode !== PathMode::Off && ! str_starts_with($path, '/')) {
            throw ValidationException::withMessages(['path_rule' => __('videocore::videos.rules.path_hint')])->errorBag('rules');
        }

        try {
            $rule = $ensurer->ensure($video, $origin, $mode, $mode === PathMode::Off ? null : $path);
        } catch (VideoCoreApiException $exception) {
            if ($exception->is(Reason::InvalidOrigin)) {
                return redirect()->to($this->pageUrl($video, 'rules'))
                    ->withErrors(['origin' => __('videocore::videos.errors.invalid_origin')], 'rules')
                    ->withInput();
            }

            return $this->failedOnForm($video, 'rules', 'rules', $exception, ['origin', 'path_rule']);
        } catch (VideoCoreException $exception) {
            return $this->failed($video, 'rules', $exception);
        }

        $workspace->refresh($video);

        return $this->succeeded($video, 'rules', __('videocore::videos.saved.rule', ['origin' => $rule->origin]));
    }

    public function destroy(string $video, string $rule, VideoCoreApi $api, VideoWorkspace $workspace): RedirectResponse
    {
        $this->authorizeManage();

        try {
            $api->removeEmbedRule($video, $rule);
        } catch (VideoCoreApiException $exception) {
            // A retry after a lost answer ("not found") means the rule is already gone.
            if (! $exception->is(Reason::EmbedRuleNotFound)) {
                return $this->failed($video, 'rules', $exception);
            }
        } catch (VideoCoreException $exception) {
            return $this->failed($video, 'rules', $exception);
        }

        $workspace->refresh($video);

        return $this->succeeded($video, 'rules', __('videocore::videos.saved.rule_removed'));
    }

    /**
     * Allows every configured shop origin that has no rule yet. A rule that exists is left as it is, so
     * a narrower path restriction the owner set is never widened by this button.
     */
    public function addShopOrigins(string $video, VideoCoreApi $api, EmbedRuleEnsurer $ensurer, VideoWorkspace $workspace): RedirectResponse
    {
        $this->authorizeManage();

        $wanted = [];

        foreach ((array) config('videocore.origins', []) as $origin) {
            $canonical = is_string($origin) ? EmbedOrigin::normalize($origin) : null;

            if ($canonical !== null) {
                $wanted[$canonical] = $canonical;
            }
        }

        if ($wanted === []) {
            return $this->refused($video, 'rules', __('videocore::videos.rules.no_shop_origins'));
        }

        $added = 0;

        try {
            $existing = array_map(static fn (EmbedRule $rule): string => $rule->origin, $api->listEmbedRules($video));

            foreach ($wanted as $origin) {
                if (! in_array($origin, $existing, true)) {
                    $ensurer->ensure($video, $origin);
                    $added++;
                }
            }
        } catch (VideoCoreException $exception) {
            $workspace->refresh($video);

            return redirect()->to($this->pageUrl($video, 'rules'))->with('videocore_error', ApiMessages::forException($exception));
        }

        $workspace->refresh($video);

        return $this->succeeded($video, 'rules', $added === 0
            ? __('videocore::videos.saved.shop_origins_already')
            : __('videocore::videos.saved.shop_origins', ['count' => $added]));
    }
}
