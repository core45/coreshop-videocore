<?php

declare(strict_types=1);

namespace Core45\VideoCore\Videos;

use Core45\VideoCore\Api\Reason;
use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Data\EmbedRule;
use Core45\VideoCore\Embed\EmbedOrigin;
use Core45\VideoCore\Enums\PathMode;
use Core45\VideoCore\Exceptions\VideoCoreApiException;
use Core45\VideoCore\Exceptions\VideoCoreException;
use Core45\VideoCore\Support\AdminAbilities;
use Core45\VideoCore\Support\EmbedRuleEnsurer;
use Core45\VideoCore\Support\Uuid;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * The "Allowed websites" of a video, shared by every admin driver: add a rule, remove a rule, allow all of
 * the shop's own websites. Each call checks `videocore_manage`; rules are written through the API under the
 * shop's key (another account's video is the API's "not found"), then the mirror is refreshed.
 */
final readonly class EmbedRules
{
    public function __construct(private VideoCoreApi $api, private EmbedRuleEnsurer $ensurer, private VideoWorkspace $workspace) {}

    /**
     * @throws AuthorizationException
     */
    public function add(string $videoId, string $origin, PathMode $mode, ?string $path): ActionResult
    {
        AdminAbilities::authorizeManage();

        if (! Uuid::isCanonical($videoId)) {
            return ActionResult::refused((string) __('videocore::videos.errors.video_not_found'));
        }

        $origin = trim($origin);

        if (preg_match('#^https://[^\s/]+/?$#i', $origin) !== 1) {
            return ActionResult::invalid(['origin' => [(string) __('videocore::videos.rules.origin_hint')]]);
        }

        $path = trim((string) $path);

        if ($mode !== PathMode::Off && ! str_starts_with($path, '/')) {
            return ActionResult::invalid(['path_rule' => [(string) __('videocore::videos.rules.path_hint')]]);
        }

        try {
            $rule = $this->ensurer->ensure($videoId, $origin, $mode, $mode === PathMode::Off ? null : $path);
        } catch (VideoCoreApiException $exception) {
            if ($exception->is(Reason::InvalidOrigin)) {
                return ActionResult::rejectedInput(['origin' => [(string) __('videocore::videos.errors.invalid_origin')]]);
            }

            return ActionResult::fromFormFailure($exception, ['origin', 'path_rule']);
        } catch (VideoCoreException $exception) {
            return ActionResult::failed($exception);
        }

        $this->workspace->refresh($videoId);

        return ActionResult::succeeded((string) __('videocore::videos.saved.rule', ['origin' => $rule->origin]));
    }

    /**
     * A retry after a lost answer ("not found") means the rule is already gone, which counts as success.
     *
     * @throws AuthorizationException
     */
    public function remove(string $videoId, string $ruleId): ActionResult
    {
        AdminAbilities::authorizeManage();

        if (! Uuid::isCanonical($videoId)) {
            return ActionResult::refused((string) __('videocore::videos.errors.video_not_found'));
        }

        try {
            $this->api->removeEmbedRule($videoId, $ruleId);
        } catch (VideoCoreApiException $exception) {
            if (! $exception->is(Reason::EmbedRuleNotFound)) {
                return ActionResult::failed($exception);
            }
        } catch (VideoCoreException $exception) {
            return ActionResult::failed($exception);
        }

        $this->workspace->refresh($videoId);

        return ActionResult::succeeded((string) __('videocore::videos.saved.rule_removed'));
    }

    /**
     * Allows every configured shop origin that has no rule yet. A rule that exists is left as it is, so a
     * narrower path restriction the owner set is never widened.
     *
     * @throws AuthorizationException
     */
    public function addShopOrigins(string $videoId): ActionResult
    {
        AdminAbilities::authorizeManage();

        if (! Uuid::isCanonical($videoId)) {
            return ActionResult::refused((string) __('videocore::videos.errors.video_not_found'));
        }

        $wanted = [];

        foreach ((array) config('videocore.origins', []) as $origin) {
            $canonical = is_string($origin) ? EmbedOrigin::normalize($origin) : null;

            if ($canonical !== null) {
                $wanted[$canonical] = $canonical;
            }
        }

        if ($wanted === []) {
            return ActionResult::refused((string) __('videocore::videos.rules.no_shop_origins'));
        }

        $added = 0;

        try {
            $existing = array_map(static fn (EmbedRule $rule): string => $rule->origin, $this->api->listEmbedRules($videoId));

            foreach ($wanted as $origin) {
                if (! in_array($origin, $existing, true)) {
                    $this->ensurer->ensure($videoId, $origin);
                    $added++;
                }
            }
        } catch (VideoCoreException $exception) {
            $this->workspace->refresh($videoId);

            return ActionResult::failed($exception);
        }

        $this->workspace->refresh($videoId);

        return ActionResult::succeeded($added === 0
            ? (string) __('videocore::videos.saved.shop_origins_already')
            : (string) __('videocore::videos.saved.shop_origins', ['count' => $added]));
    }
}
