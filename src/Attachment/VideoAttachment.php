<?php

declare(strict_types=1);

namespace Core45\VideoCore\Attachment;

use Core45\VideoCore\Api\Reason;
use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Embed\EmbedOrigin;
use Core45\VideoCore\Embed\VideoCoreUrl;
use Core45\VideoCore\Enums\PathMode;
use Core45\VideoCore\Enums\VideoState;
use Core45\VideoCore\Exceptions\VideoCoreApiException;
use Core45\VideoCore\Exceptions\VideoCoreException;
use Core45\VideoCore\Library\CurrentAccount;
use Core45\VideoCore\Library\UsedInScanner;
use Core45\VideoCore\Models\VideoCoreVideo;
use Core45\VideoCore\Rules\AttachableVideo;
use Core45\VideoCore\Videos\ApiMessages;
use Throwable;

/**
 * The only code that decides what may be stored in a shop video field (docs/attachment.md). It reads the
 * local mirror, never the API, except {@see self::ensurePlayable()}, which adds embed rules.
 */
final readonly class VideoAttachment
{
    public function __construct(private VideoCoreApi $api, private UsedInScanner $scanner) {}

    public function normalize(?string $value, AttachmentContext $context): AttachmentResult
    {
        $input = $value ?? '';

        if (trim($input) === '') {
            return new AttachmentResult(AttachmentStatus::Cleared, '');
        }

        $baseUrl = config('videocore.url');
        $parsed = is_string($baseUrl) ? VideoCoreUrl::tryParse($input, $baseUrl) : null;

        if (! $parsed instanceof VideoCoreUrl) {
            return new AttachmentResult(AttachmentStatus::External, $input);
        }

        $videoId = $parsed->videoId();
        $accountId = CurrentAccount::lastKnown();
        $video = $accountId === null ? null : VideoCoreVideo::query()->forAccount($accountId)->where('video_id', $videoId)->first();

        $refusal = $this->refusalFor($video, $context);

        if ($refusal !== null) {
            return new AttachmentResult(AttachmentStatus::Refused, $input, $videoId, $refusal);
        }

        if ($video?->state === VideoState::Ready) {
            return new AttachmentResult(AttachmentStatus::Attached, $parsed->canonical(), $videoId);
        }

        return new AttachmentResult(AttachmentStatus::AttachedProcessing, $parsed->canonical(), $videoId, (string) __('videocore::attachment.processing'));
    }

    /**
     * Normalises a `[locale => value]` array (the shape of `iframe[<locale>]` and `video[<locale>]`). A
     * string or null is normalised (null is an empty field); any other type is refused for that locale
     * instead of being turned into an empty value, matching {@see AttachableVideo}.
     *
     * @param  array<array-key, mixed>  $values
     */
    public function normalizeLocales(array $values, AttachmentContext $context): AttachmentBatch
    {
        $results = [];

        foreach ($values as $locale => $value) {
            $results[(string) $locale] = is_string($value) || $value === null
                ? $this->normalize($value, $context)
                : new AttachmentResult(AttachmentStatus::Refused, '', null, (string) __('videocore::attachment.input.invalid_type'));
        }

        return new AttachmentBatch($results);
    }

    /**
     * Makes sure the video has an embed rule for every configured shop origin. Only missing origins get a
     * rule (path mode off); an existing rule is never changed. Never throws.
     */
    public function ensurePlayable(string $videoId): EnsureResult
    {
        $origins = [];

        foreach ((array) config('videocore.origins', []) as $origin) {
            $normalized = is_string($origin) ? EmbedOrigin::normalize($origin) : null;

            if ($normalized !== null) {
                $origins[$normalized] = true;
            }
        }

        if ($origins === []) {
            return new EnsureResult(false, [], (string) __('videocore::attachment.ensure.no_origins'));
        }

        $added = [];

        try {
            $present = [];

            foreach ($this->api->listEmbedRules($videoId) as $rule) {
                $present[$rule->origin] = true;
            }

            foreach (array_keys($origins) as $origin) {
                if (isset($present[$origin])) {
                    continue;
                }

                try {
                    $this->api->addEmbedRule($videoId, (string) $origin, PathMode::Off);
                    $added[] = (string) $origin;
                } catch (VideoCoreApiException $exception) {
                    throw_unless($exception->is(Reason::EmbedRuleExists), $exception);
                }
            }
        } catch (VideoCoreApiException $exception) {
            return new EnsureResult(false, $added, $exception->is(Reason::AbilityMissing)
                ? (string) __('videocore::attachment.ensure.ability_missing')
                : ApiMessages::forException($exception));
        } catch (VideoCoreException $exception) {
            return new EnsureResult(false, $added, ApiMessages::forException($exception));
        }

        return new EnsureResult(true, $added);
    }

    /**
     * Call after the host saved (or cleared) the fields: makes every attached video playable on the shop's
     * origins and drops the "used in" cache. Returns the outcome by video id. Never throws: any failure is
     * reported to the application's exception handler (without context) and becomes a failed outcome, so
     * the caller shows a warning and the save stands. A failing cache drop is only reported.
     *
     * @return array<string, EnsureResult>
     */
    public function afterStored(?AttachmentBatch $batch = null): array
    {
        $outcomes = [];

        foreach ($batch instanceof AttachmentBatch ? $batch->videoIds() : [] as $videoId) {
            try {
                $outcomes[$videoId] = $this->ensurePlayable($videoId);
            } catch (Throwable $exception) {
                report($exception);
                $outcomes[$videoId] = new EnsureResult(false, [], (string) __('videocore::attachment.ensure.unavailable'));
            }
        }

        try {
            $this->scanner->forget();
        } catch (Throwable $exception) {
            report($exception);
        }

        return $outcomes;
    }

    /**
     * Why this mirror row (null: not in the mirror) must not be stored in the context, or null when it may.
     */
    public function refusalFor(?VideoCoreVideo $video, AttachmentContext $context): ?string
    {
        if (! $video instanceof VideoCoreVideo) {
            return (string) __('videocore::attachment.unknown_video');
        }

        $key = match (true) {
            $video->isTombstone(), $video->state === VideoState::Deleted => 'deleted',
            $video->state === VideoState::Failed => 'failed',
            $video->state === VideoState::Archived => 'archived',
            $video->state === VideoState::Unknown => 'unknown_state',
            default => null,
        };

        if ($key !== null) {
            return (string) __('videocore::attachment.'.$key);
        }

        if ($video->require_signed_embed && ! $context->isLesson) {
            return (string) __('videocore::attachment.protected_public');
        }

        return null;
    }
}
