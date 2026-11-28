<?php

declare(strict_types=1);

namespace Core45\VideoCore\Videos;

use Core45\VideoCore\Enums\EmbedSizing;
use Core45\VideoCore\Exceptions\VideoCoreException;
use Core45\VideoCore\Support\AdminAbilities;
use Core45\VideoCore\Support\Uuid;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * The video's own settings, shared by every admin driver: title and description, player options and
 * protection level 2. Each call checks `videocore_manage` and writes through the API ({@see VideoWorkspace}),
 * so a video of another account is the API's "not found" and the mirror only ever holds what the server
 * answered. Each section sends only its own fields, so a stale page never overwrites another section.
 */
final readonly class VideoEditor
{
    private const int NAMED_CONTENT_LIMIT = 10;

    public function __construct(private VideoWorkspace $workspace, private UsedInReferences $usedIn) {}

    /**
     * @throws AuthorizationException
     */
    public function updateDetails(string $videoId, string $title, ?string $description): ActionResult
    {
        AdminAbilities::authorizeManage();

        if (! Uuid::isCanonical($videoId)) {
            return ActionResult::refused((string) __('videocore::videos.errors.video_not_found'));
        }

        $title = trim($title);

        if ($title === '') {
            return ActionResult::invalid(['title' => [(string) __('validation.required', ['attribute' => 'title'])]]);
        }

        $description = trim((string) $description);

        try {
            $this->workspace->update($videoId, ['title' => $title, 'description' => $description === '' ? null : $description]);
        } catch (VideoCoreException $exception) {
            return ActionResult::fromFormFailure($exception, ['title', 'description']);
        }

        return ActionResult::succeeded((string) __('videocore::videos.saved.details'));
    }

    /**
     * @throws AuthorizationException
     */
    public function updatePlayerOptions(string $videoId, EmbedSizing $sizing, int $width, int $height, bool $autoplay, bool $mute, bool $loop): ActionResult
    {
        AdminAbilities::authorizeManage();

        if (! Uuid::isCanonical($videoId)) {
            return ActionResult::refused((string) __('videocore::videos.errors.video_not_found'));
        }

        try {
            $this->workspace->update($videoId, ['embed' => [
                'sizing' => $sizing->value,
                'width' => $width,
                'height' => $height,
                'autoplay' => $autoplay,
                'mute' => $mute,
                'loop' => $loop,
            ]]);
        } catch (VideoCoreException $exception) {
            return ActionResult::fromFormFailure($exception, ['sizing', 'width', 'height']);
        }

        return ActionResult::succeeded((string) __('videocore::videos.saved.player'));
    }

    /**
     * Protection level 2 (`embed.require_signed_embed`). Switching it on is refused while the shop holds no
     * signing secret and while the video is used on public content (its embeds there carry no signature
     * and would stop playing). Switching it off always works.
     *
     * @throws AuthorizationException
     */
    public function setProtection(string $videoId, bool $requireSignedEmbed): ActionResult
    {
        AdminAbilities::authorizeManage();

        if (! Uuid::isCanonical($videoId)) {
            return ActionResult::refused((string) __('videocore::videos.errors.video_not_found'));
        }

        if ($requireSignedEmbed) {
            $secret = config('videocore.embed_secret');

            if (! is_string($secret) || trim($secret) === '') {
                return ActionResult::refused((string) __('videocore::videos.errors.signing_secret_missing'));
            }

            $public = $this->usedIn->publicFor($videoId);

            if ($public !== []) {
                $names = implode(', ', array_map(
                    static fn (UsedInReference $reference): string => $reference->label,
                    array_slice($public, 0, self::NAMED_CONTENT_LIMIT),
                ));

                return ActionResult::refused((string) __('videocore::videos.protection.refused_public', ['content' => $names]));
            }
        }

        try {
            $this->workspace->update($videoId, ['embed' => ['require_signed_embed' => $requireSignedEmbed]]);
        } catch (VideoCoreException $exception) {
            return ActionResult::failed($exception);
        }

        return ActionResult::succeeded($requireSignedEmbed
            ? (string) __('videocore::videos.saved.protection_on')
            : (string) __('videocore::videos.saved.protection_off'));
    }
}
