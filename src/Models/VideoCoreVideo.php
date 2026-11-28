<?php

declare(strict_types=1);

namespace Core45\VideoCore\Models;

use Carbon\CarbonImmutable;
use Core45\VideoCore\Data\EmbedRule;
use Core45\VideoCore\Database\Factories\VideoCoreVideoFactory;
use Core45\VideoCore\Enums\VideoState;
use Core45\VideoCore\Models\Casts\UtcTimestamp;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * One row of the local mirror of a VideoCore video (table `videocore_videos`). Write it only through
 * Core45\VideoCore\Mirror\VideoMirror, which applies the contract's sync rules.
 *
 * `account_id` is the VideoCore account id, `video_id` the VideoCore video id (both uuid strings);
 * the row's own `id` is the shop's. `state` reads as a VideoState (Unknown for a code this client
 * does not know) and `state_code` is the raw string. A row with `deleted_at_remote` set is a
 * tombstone: the video is deleted in VideoCore, the row stays so "used in" can warn. Bytes and
 * dimensions are integers, `duration_seconds` a float. There is no poster URL: fetch one on demand
 * with VideoCoreApi::posterUrl() and never store it.
 *
 * @property int $id
 * @property string $account_id
 * @property string $video_id
 * @property string|null $title
 * @property VideoState $state
 * @property-read string $state_code
 * @property float|null $duration_seconds
 * @property int|null $source_bytes
 * @property int|null $width
 * @property int|null $height
 * @property bool $has_poster
 * @property bool $require_signed_embed
 * @property bool $embed_enabled
 * @property string|null $failure_reason
 * @property list<array{id: string, origin: string, path_mode: string, path_rule: string|null, created_at: string}> $embed_rules
 * @property CarbonImmutable $remote_updated_at
 * @property CarbonImmutable|null $deleted_at_remote
 * @property CarbonImmutable $synced_at
 */
#[Fillable([
    'account_id',
    'video_id',
    'title',
    'state',
    'duration_seconds',
    'source_bytes',
    'width',
    'height',
    'has_poster',
    'require_signed_embed',
    'embed_enabled',
    'failure_reason',
    'embed_rules',
    'remote_updated_at',
    'deleted_at_remote',
    'synced_at',
])]
#[Table(name: 'videocore_videos')]
final class VideoCoreVideo extends Model
{
    /** @use HasFactory<VideoCoreVideoFactory> */
    use HasFactory;

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'duration_seconds' => 'float',
            'source_bytes' => 'integer',
            'width' => 'integer',
            'height' => 'integer',
            'has_poster' => 'boolean',
            'require_signed_embed' => 'boolean',
            'embed_enabled' => 'boolean',
            'embed_rules' => 'array',
            'remote_updated_at' => UtcTimestamp::class,
            'deleted_at_remote' => UtcTimestamp::class,
            'synced_at' => UtcTimestamp::class,
        ];
    }

    /**
     * Every query on the mirror starts here: rows of two accounts never mix.
     *
     * @param  Builder<VideoCoreVideo>  $query
     */
    #[Scope]
    protected function forAccount(Builder $query, string $accountId): void
    {
        $query->where('account_id', $accountId);
    }

    /**
     * The state as an enum (Unknown for a code this client does not know). An accessor, not a cast: an
     * object cast would be written back on save() as `unknown` and overwrite the raw code the column
     * keeps. Assign a VideoState or the server's raw string.
     *
     * @return Attribute<VideoState, VideoState|string>
     */
    protected function state(): Attribute
    {
        return Attribute::make(
            get: static fn (mixed $value): VideoState => VideoState::fromApi((string) $value),
            set: static fn (VideoState|string $value): string => $value instanceof VideoState ? $value->value : $value,
        )->withoutObjectCaching();
    }

    /**
     * The raw state code as the server sent it, also for a state this client does not know.
     *
     * @return Attribute<string, never>
     */
    protected function stateCode(): Attribute
    {
        return Attribute::get(fn (mixed $value, array $attributes): string => (string) $attributes['state']);
    }

    public function isTombstone(): bool
    {
        return $this->deleted_at_remote instanceof CarbonImmutable;
    }

    /**
     * @return list<EmbedRule>
     */
    public function rules(): array
    {
        return array_map(EmbedRule::fromArray(...), $this->embed_rules);
    }

    protected static function newFactory(): VideoCoreVideoFactory
    {
        return VideoCoreVideoFactory::new();
    }
}
