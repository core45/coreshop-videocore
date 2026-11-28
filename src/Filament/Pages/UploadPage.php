<?php

declare(strict_types=1);

namespace Core45\VideoCore\Filament\Pages;

use BackedEnum;
use Core45\VideoCore\Filament\Support\UploadPageConfig;
use Filament\Support\Components\Attributes\Unexposed;
use Filament\Support\Icons\Heroicon;

/**
 * The hosted upload widget. The page renders only a container and the script; the script asks the shared
 * ticket endpoint (`videocore.api.uploads.ticket`, the parent origin taken from the browser's own request) for
 * the widget URL and frames it. That URL holds a one-time redemption code, so it never enters Livewire state or
 * server-rendered HTML; the page has no public property at all. On completion the script tells the completion
 * endpoint, then opens the video page. Needs `videocore_manage`.
 */
final class UploadPage extends VideoCorePage
{
    protected static ?string $slug = 'videocore/upload';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowUpTray;

    protected static ?int $navigationSort = 1;

    protected string $view = 'videocore::filament.pages.upload';

    public static function canAccess(): bool
    {
        return self::canManage();
    }

    public static function getNavigationLabel(): string
    {
        return (string) __('videocore::filament.navigation.upload');
    }

    public function getTitle(): string
    {
        return (string) __('videocore::uploads.modal_title');
    }

    /**
     * @return array<string, mixed>
     */
    #[Unexposed]
    public function widgetConfig(): array
    {
        return UploadPageConfig::make(VideoPage::getUrl(['video' => UploadPageConfig::PLACEHOLDER_VIDEO_ID], isAbsolute: false));
    }

    #[Unexposed]
    public function isConfigured(): bool
    {
        return trim((string) config('videocore.url')) !== '' && trim((string) config('videocore.api_key')) !== '';
    }
}
