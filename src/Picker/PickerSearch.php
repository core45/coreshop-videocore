<?php

declare(strict_types=1);

namespace Core45\VideoCore\Picker;

use Core45\VideoCore\Attachment\AttachmentContext;
use Core45\VideoCore\Attachment\VideoAttachment;
use Core45\VideoCore\Embed\EmbedOrigin;
use Core45\VideoCore\Embed\VideoCoreUrl;
use Core45\VideoCore\Enums\VideoState;
use Core45\VideoCore\Library\CurrentAccount;
use Core45\VideoCore\Library\VideoDuration;
use Core45\VideoCore\Models\VideoCoreVideo;
use Illuminate\Support\Facades\Route;

/**
 * Reads the mirror for the picker (never the API). Rows carry no poster URL: a thumbnail goes through the
 * library's poster route, and no signed URL exists anywhere in them.
 */
final readonly class PickerSearch
{
    public const int PER_PAGE = 10;

    public function __construct(private VideoAttachment $attachment) {}

    /**
     * @return array{data: list<array<string, mixed>>, page: int, last_page: int, total: int}
     */
    public function search(AttachmentContext $context, ?string $term, ?string $state, int $page): array
    {
        $query = VideoCoreVideo::query()->forAccount(CurrentAccount::lastKnown() ?? '')->whereNull('deleted_at_remote');

        $stateFilter = VideoState::tryFrom((string) $state);

        if ($stateFilter instanceof VideoState && $stateFilter !== VideoState::Unknown && $stateFilter !== VideoState::Deleted) {
            $query->where('state', $stateFilter->value);
        }

        $term = trim((string) $term);

        if ($term !== '') {
            $query->whereRaw("title like ? escape '!'", ['%'.preg_replace('/[!%_]/', '!$0', $term).'%']);
        }

        $paginator = $query->orderByDesc('remote_updated_at')->orderByDesc('id')->paginate(self::PER_PAGE, page: max(1, $page));

        return [
            'data' => array_values(array_map(fn (VideoCoreVideo $video): array => $this->row($video, $context), $paginator->items())),
            'page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'total' => $paginator->total(),
        ];
    }

    /**
     * One video by id, deleted ones included, or null when the mirror does not know it.
     *
     * @return array<string, mixed>|null
     */
    public function find(AttachmentContext $context, string $videoId): ?array
    {
        $video = VideoCoreVideo::query()->forAccount(CurrentAccount::lastKnown() ?? '')->where('video_id', $videoId)->first();

        return $video instanceof VideoCoreVideo ? $this->row($video, $context) : null;
    }

    /**
     * @return array<string, mixed>
     */
    public function row(VideoCoreVideo $video, AttachmentContext $context): array
    {
        $reason = $this->attachment->refusalFor($video, $context);
        $baseUrl = config('videocore.url');
        $origin = is_string($baseUrl) ? EmbedOrigin::normalize($baseUrl) : null;
        $embed = $origin === null ? null : VideoCoreUrl::tryParse($origin.'/embed/'.$video->video_id, $origin)?->canonical();
        $state = $video->isTombstone() ? VideoState::Deleted : $video->state;

        return [
            'id' => $video->video_id,
            'title' => $video->title ?? (string) __('videocore::library.untitled'),
            'state' => $state->value,
            'state_label' => (string) __('videocore::common.video_states.'.$state->value),
            'duration' => VideoDuration::format($video->duration_seconds),
            'protected' => $video->require_signed_embed,
            'protection_label' => (string) __($video->require_signed_embed ? 'videocore::library.protection.protected' : 'videocore::library.protection.public'),
            'selectable' => $reason === null && $embed !== null,
            'reason' => $reason,
            'embed_url' => $embed,
            'poster_url' => $video->has_poster && ! $video->isTombstone() && Route::has('admin.videocore.library.poster')
                ? route('admin.videocore.library.poster', $video->video_id, false)
                : null,
            'detail_url' => Route::has('admin.videocore.library.show') ? route('admin.videocore.library.show', $video->video_id, false) : null,
        ];
    }
}
