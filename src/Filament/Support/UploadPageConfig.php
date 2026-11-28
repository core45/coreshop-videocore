<?php

declare(strict_types=1);

namespace Core45\VideoCore\Filament\Support;

/**
 * The `data-config` of the Filament upload page script: the two shared endpoints, the video page URL template
 * and the translated texts. Never the widget URL: the script fetches that itself.
 */
final class UploadPageConfig
{
    /** Stands for the uploaded video's id in the video page URL template; the script replaces it. */
    public const string PLACEHOLDER_VIDEO_ID = '00000000-0000-0000-0000-000000000000';

    /**
     * @return array<string, mixed>
     */
    public static function make(string $videoUrlTemplate): array
    {
        return [
            'ticketUrl' => route('videocore.api.uploads.ticket', absolute: false),
            'completedUrl' => route('videocore.api.uploads.completed', absolute: false),
            'videoUrlTemplate' => $videoUrlTemplate,
            'videoUrlPlaceholder' => self::PLACEHOLDER_VIDEO_ID,
            'reasons' => trans('videocore::uploads.reasons'),
            'text' => [
                'iframeTitle' => __('videocore::uploads.iframe_title'),
                'loading' => __('videocore::uploads.loading'),
                'ready' => __('videocore::uploads.status.ready'),
                'started' => __('videocore::uploads.status.started'),
                'confirming' => __('videocore::uploads.status.confirming'),
                'done' => __('videocore::uploads.status.done'),
                'aborted' => __('videocore::uploads.status.aborted'),
                'error' => __('videocore::uploads.status.error'),
                'confirmFailed' => __('videocore::uploads.status.confirm_failed'),
                'confirmLeave' => __('videocore::uploads.confirm_leave'),
            ],
        ];
    }

    /**
     * The upload page script: the Blade modal's file first (its pure helpers), then the Filament controller.
     */
    public static function script(): string
    {
        $views = dirname(__DIR__, 3).'/resources/views';

        return (string) file_get_contents($views.'/admin/uploads/upload-modal.cjs')."\n".(string) file_get_contents($views.'/filament/upload.cjs');
    }
}
