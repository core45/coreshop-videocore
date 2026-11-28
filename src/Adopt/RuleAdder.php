<?php

declare(strict_types=1);

namespace Core45\VideoCore\Adopt;

use Core45\VideoCore\Api\Reason;
use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Exceptions\VideoCoreApiException;
use Core45\VideoCore\Exceptions\VideoCoreNotConfigured;
use Core45\VideoCore\Exceptions\VideoCoreUnavailable;

/**
 * Adds the missing origins as embed rules with no path limit. Never replaces or widens an existing rule: a
 * `409 embed_rule_exists` (the mirror was stale) counts as "already there". A refusal is recorded and the
 * run goes on; an unreachable server ends it.
 */
final readonly class RuleAdder
{
    public function __construct(private VideoCoreApi $api) {}

    /**
     * @param  list<MissingRules>  $missing
     * @return array{added: list<array{video: string, origin: string}>, present: int, refused: list<array{video: string, origin: string, reason: string}>}
     */
    public function add(array $missing): array
    {
        $result = ['added' => [], 'present' => 0, 'refused' => []];

        foreach ($missing as $video) {
            foreach ($video->origins as $origin) {
                try {
                    $this->api->addEmbedRule($video->videoId, $origin);
                    $result['added'][] = ['video' => $video->videoId, 'origin' => $origin];
                } catch (VideoCoreUnavailable|VideoCoreNotConfigured $exception) {
                    $result['refused'][] = ['video' => $video->videoId, 'origin' => $origin, 'reason' => $exception->getMessage()];

                    return $result;
                } catch (VideoCoreApiException $exception) {
                    if ($exception->is(Reason::EmbedRuleExists)) {
                        $result['present']++;
                    } else {
                        $result['refused'][] = ['video' => $video->videoId, 'origin' => $origin, 'reason' => $exception->getMessage()];
                    }
                }
            }
        }

        return $result;
    }
}
