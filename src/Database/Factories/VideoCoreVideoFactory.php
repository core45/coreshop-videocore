<?php

declare(strict_types=1);

namespace Core45\VideoCore\Database\Factories;

use Carbon\CarbonImmutable;
use Core45\VideoCore\Enums\VideoState;
use Core45\VideoCore\Models\VideoCoreVideo;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Factory of the mirror row, for host tests: `VideoCoreVideo::factory()->create()`,
 * `->forAccount($id)`, `->inState(VideoState::Failed)`, `->tombstone()`. It lives under `src/` so
 * the package's PSR-4 mapping autoloads it (docs/architecture.md, "Testing").
 *
 * @extends Factory<VideoCoreVideo>
 */
final class VideoCoreVideoFactory extends Factory
{
    protected $model = VideoCoreVideo::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $updatedAt = CarbonImmutable::now()->utc()->startOfSecond();

        return [
            'account_id' => '0198c7a2-0000-7000-8000-0000000000ff',
            'video_id' => (string) Str::uuid(),
            'title' => fake()->sentence(3),
            'state' => VideoState::Ready->value,
            'duration_seconds' => 120.5,
            'source_bytes' => 1048576,
            'width' => 1920,
            'height' => 1080,
            'has_poster' => true,
            'require_signed_embed' => false,
            'embed_enabled' => true,
            'failure_reason' => null,
            'embed_rules' => [],
            'remote_updated_at' => $updatedAt,
            'deleted_at_remote' => null,
            'synced_at' => $updatedAt,
        ];
    }

    public function forAccount(string $accountId): self
    {
        return $this->state(['account_id' => $accountId]);
    }

    /**
     * Any state code, including one this client does not know.
     */
    public function inState(VideoState|string $state): self
    {
        $code = $state instanceof VideoState ? $state->value : $state;

        return $this->state(['state' => $code]);
    }

    /**
     * A video deleted in VideoCore: state deleted, no poster, no source, `deleted_at_remote` set.
     */
    public function tombstone(): self
    {
        return $this->state(fn (): array => [
            'state' => VideoState::Deleted->value,
            'has_poster' => false,
            'source_bytes' => null,
            'deleted_at_remote' => CarbonImmutable::now()->utc()->startOfSecond(),
        ]);
    }

    /**
     * A video that has not been published yet: no duration, dimensions or source size.
     */
    public function unpublished(): self
    {
        return $this->state([
            'state' => VideoState::Uploading->value,
            'duration_seconds' => null,
            'source_bytes' => null,
            'width' => null,
            'height' => null,
            'has_poster' => false,
        ]);
    }
}
