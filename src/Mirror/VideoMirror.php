<?php

declare(strict_types=1);

namespace Core45\VideoCore\Mirror;

use Carbon\CarbonImmutable;
use Core45\VideoCore\Data\EmbedRule;
use Core45\VideoCore\Data\Tombstone;
use Core45\VideoCore\Data\Video;
use Core45\VideoCore\Enums\VideoState;
use Core45\VideoCore\Models\VideoCoreVideo;
use Illuminate\Database\Eloquent\Builder;

/**
 * Writes and reads the local mirror of one VideoCore account's videos.
 *
 * An instance is bound to one account (`VideoMirror::forAccount($accountId)`), and every query
 * carries that account's id, so two accounts in the same table never mix.
 *
 * Rules (contract section 14, "Sync algorithm"):
 *
 * - An item or tombstone is applied only when its `updated_at` is not older than the stored row's
 *   `remote_updated_at`. Equal applies: rows seen twice (overlap, a row that changed while paging)
 *   are harmless.
 * - Deleted is terminal (sections 5 and 7: "cannot be undone"). A tombstoned row ignores a later
 *   item that is not itself in state `deleted`, even with a newer timestamp; it still accepts a newer
 *   item or tombstone that is `deleted` (rule changes touch `updated_at`).
 * - A tombstone keeps the row: the state becomes `deleted`, `deleted_at_remote` is set. A tombstone
 *   for a video the mirror has never seen creates a minimal row (null title), so a link a page holds
 *   to that id still resolves to "deleted" instead of "unknown".
 * - Values stay numeric (float seconds, integer bytes). Nothing here can hold a poster or signed URL.
 */
final readonly class VideoMirror
{
    /** Clock skew allowed between VideoCore and the shop before a timestamp counts as bogus. */
    public const int MAX_FUTURE_SECONDS = 300;

    public function __construct(private string $accountId) {}

    public static function forAccount(string $accountId): self
    {
        return new self($accountId);
    }

    public function accountId(): string
    {
        return $this->accountId;
    }

    public function applyItem(Video $video): ApplyOutcome
    {
        $row = $this->find($video->id);
        $now = CarbonImmutable::now();

        if (! $row instanceof VideoCoreVideo) {
            $this->query()->create($this->attributesOf($video, $now));

            return ApplyOutcome::Created;
        }

        if (self::clampFuture($video->updatedAt)->lt($row->remote_updated_at)) {
            return ApplyOutcome::Ignored;
        }

        if ($row->isTombstone() && $video->state !== VideoState::Deleted) {
            return ApplyOutcome::Ignored;
        }

        $row->forceFill($this->attributesOf($video, $now))->save();

        return ApplyOutcome::Updated;
    }

    public function applyTombstone(Tombstone $tombstone): ApplyOutcome
    {
        $row = $this->find($tombstone->id);
        $now = CarbonImmutable::now();
        $updatedAt = self::clampFuture($tombstone->updatedAt);

        if (! $row instanceof VideoCoreVideo) {
            $this->query()->create([
                'account_id' => $this->accountId,
                'video_id' => $tombstone->id,
                'title' => null,
                'state' => VideoState::Deleted->value,
                'has_poster' => false,
                'embed_rules' => [],
                'remote_updated_at' => $updatedAt,
                'deleted_at_remote' => $updatedAt,
                'synced_at' => $now,
            ]);

            return ApplyOutcome::Created;
        }

        if ($updatedAt->lt($row->remote_updated_at)) {
            return ApplyOutcome::Ignored;
        }

        $row->forceFill([
            'state' => VideoState::Deleted->value,
            'has_poster' => false,
            'source_bytes' => null,
            'remote_updated_at' => $updatedAt,
            'deleted_at_remote' => $updatedAt,
            'synced_at' => $now,
        ])->save();

        return ApplyOutcome::Updated;
    }

    public function find(string $videoId): ?VideoCoreVideo
    {
        return $this->query()->where('video_id', $videoId)->first();
    }

    /**
     * The rows of the given video ids, keyed by video id. Ids the mirror does not hold are absent.
     *
     * @param  list<string>  $videoIds
     * @return array<string, VideoCoreVideo>
     */
    public function findMany(array $videoIds): array
    {
        return $this->query()->whereIn('video_id', $videoIds)->get()->keyBy('video_id')->all();
    }

    /**
     * The account's rows, for listings and joins. Tombstones are included; filter with
     * `whereNull('deleted_at_remote')`.
     *
     * @return Builder<VideoCoreVideo>
     */
    public function query(): Builder
    {
        return VideoCoreVideo::query()->forAccount($this->accountId);
    }

    /**
     * Drops one row, for a video that left the account (a confirmed `404 video_not_found`, contract
     * section 14 step 3). Returns the number of rows removed.
     */
    public function forget(string $videoId): int
    {
        return $this->query()->where('video_id', $videoId)->delete();
    }

    /**
     * Drops every row of this account (a credential change, contract section 6: "a client that mirrors
     * data must clear its mirror when this id changes"). Returns the number of rows removed.
     */
    public function clearAccount(): int
    {
        return $this->query()->delete();
    }

    /**
     * Drops the rows of every account except `$currentAccountId`. Call it when GET /account reports
     * another account id than the mirror holds. Returns the number of rows removed.
     */
    public static function purgeOtherAccounts(string $currentAccountId): int
    {
        return VideoCoreVideo::query()->where('account_id', '!=', $currentAccountId)->delete();
    }

    /**
     * @return array<string, mixed>
     */
    private function attributesOf(Video $video, CarbonImmutable $now): array
    {
        $deleted = $video->state === VideoState::Deleted;

        return [
            'account_id' => $this->accountId,
            'video_id' => $video->id,
            'title' => $video->title,
            'state' => $video->stateCode,
            'duration_seconds' => $video->durationSeconds,
            'source_bytes' => $video->sourceBytes,
            'width' => $video->width,
            'height' => $video->height,
            'has_poster' => $video->hasPoster,
            'require_signed_embed' => $video->embed->requireSignedEmbed,
            'embed_enabled' => $video->embed->enabled,
            'failure_reason' => $video->failureReason,
            'embed_rules' => array_map(static fn (EmbedRule $rule): array => $rule->toArray(), $video->embedRules),
            'remote_updated_at' => self::clampFuture($video->updatedAt),
            'deleted_at_remote' => $deleted ? self::clampFuture($video->updatedAt) : null,
            'synced_at' => $now,
        ];
    }

    /**
     * A server timestamp more than `MAX_FUTURE_SECONDS` ahead of now is not believable (clock skew
     * is a few seconds): it is replaced by now, so one bad `updated_at` can never freeze a row or
     * push the sync watermark into the future.
     */
    public static function clampFuture(CarbonImmutable $timestamp): CarbonImmutable
    {
        $now = CarbonImmutable::now();

        return $timestamp->gt($now->addSeconds(self::MAX_FUTURE_SECONDS)) ? $now : $timestamp;
    }
}
