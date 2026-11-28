<?php

declare(strict_types=1);

namespace Core45\VideoCore\Support;

use Core45\VideoCore\Api\Reason;
use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Data\EmbedRule;
use Core45\VideoCore\Embed\EmbedOrigin;
use Core45\VideoCore\Enums\PathMode;
use Core45\VideoCore\Exceptions\VideoCoreApiException;

/**
 * Makes sure a video has an embed rule with exactly the wanted origin and path settings (contract
 * sections 8 and 14, "Retries").
 *
 * `409 embed_rule_exists` only means the origin is present: the stored rule may have another
 * `path_mode` or `path_rule`, and rules cannot be changed in place. So when the add is refused the
 * stored rules are read, the one for the origin is compared (`path_rule` is stored exactly as sent, so
 * the comparison is exact) and, when it differs, deleted and added again.
 */
final readonly class EmbedRuleEnsurer
{
    public function __construct(private VideoCoreApi $api) {}

    public function ensure(string $videoId, string $origin, PathMode $pathMode = PathMode::Off, ?string $pathRule = null): EmbedRule
    {
        try {
            return $this->api->addEmbedRule($videoId, $origin, $pathMode, $pathRule);
        } catch (VideoCoreApiException $exception) {
            throw_unless($exception->is(Reason::EmbedRuleExists), $exception);

            $stored = $this->storedRule($videoId, $origin);

            throw_unless($stored instanceof EmbedRule, $exception);

            if ($stored->pathMode === $pathMode && $stored->pathRule === $pathRule) {
                return $stored;
            }

            $this->api->removeEmbedRule($videoId, $stored->id);

            return $this->api->addEmbedRule($videoId, $origin, $pathMode, $pathRule);
        }
    }

    private function storedRule(string $videoId, string $origin): ?EmbedRule
    {
        $wanted = EmbedOrigin::normalize($origin);

        foreach ($this->api->listEmbedRules($videoId) as $rule) {
            if ($rule->origin === $wanted) {
                return $rule;
            }
        }

        return null;
    }
}
