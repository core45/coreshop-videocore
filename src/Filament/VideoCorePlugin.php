<?php

declare(strict_types=1);

namespace Core45\VideoCore\Filament;

use Composer\InstalledVersions;
use Core45\VideoCore\Filament\Pages\AnalyticsPage;
use Core45\VideoCore\Filament\Pages\ConnectionPage;
use Core45\VideoCore\Filament\Pages\UploadPage;
use Core45\VideoCore\Filament\Pages\VideoPage;
use Core45\VideoCore\Filament\Pages\VideosPage;
use Filament\Contracts\Plugin;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Filament\Panel;
use RuntimeException;
use Throwable;
use UnitEnum;

/**
 * The VideoCore admin for a Filament 5 panel. A shop adds it to its panel explicitly; nothing attaches it
 * automatically:
 *
 *     ->plugins([VideoCorePlugin::make()->navigationGroup('Content')])
 *
 * It registers the pages (library, video detail, upload, analytics, connection) and nothing else: no Blade
 * admin route, no binding. The pages call the package's shared services, which check the permissions
 * themselves. Options are read per panel through {@see self::current()}, so two panels can configure the
 * plugin differently.
 */
final class VideoCorePlugin implements Plugin
{
    public const string ID = 'videocore';

    public const int SUPPORTED_FILAMENT_MAJOR = 5;

    private string|UnitEnum|null $navigationGroup = null;

    private bool $hasNavigationGroup = false;

    private ?int $navigationSort = null;

    public static function make(): self
    {
        return app(self::class);
    }

    /**
     * The plugin registered on the current panel, or null when that panel does not use it.
     */
    public static function current(): ?self
    {
        try {
            $panel = Filament::getCurrentOrDefaultPanel();
        } catch (Throwable) {
            return null;
        }

        if (! $panel instanceof Panel || ! $panel->hasPlugin(self::ID)) {
            return null;
        }

        $plugin = $panel->getPlugin(self::ID);

        return $plugin instanceof self ? $plugin : null;
    }

    public function getId(): string
    {
        return self::ID;
    }

    /**
     * The navigation group of the pages: a label, a navigation group enum of the shop, or null for no group.
     * Without a call the group is the translated "Videos".
     */
    public function navigationGroup(string|UnitEnum|null $group): self
    {
        $this->navigationGroup = $group;
        $this->hasNavigationGroup = true;

        return $this;
    }

    public function getNavigationGroup(): string|UnitEnum|null
    {
        return $this->hasNavigationGroup ? $this->navigationGroup : (string) __('videocore::filament.navigation.group');
    }

    /**
     * The sort position of the first page; the others follow it.
     */
    public function navigationSort(?int $sort): self
    {
        $this->navigationSort = $sort;

        return $this;
    }

    public function getNavigationSort(): ?int
    {
        return $this->navigationSort;
    }

    public function register(Panel $panel): void
    {
        self::ensureSupportedFilament(self::installedFilamentVersion());

        $panel->pages(self::pages());
    }

    public function boot(Panel $panel): void {}

    /**
     * @return list<class-string<Page>>
     */
    public static function pages(): array
    {
        return [
            VideosPage::class,
            VideoPage::class,
            UploadPage::class,
            AnalyticsPage::class,
            ConnectionPage::class,
        ];
    }

    /**
     * The installed filament/filament version as Composer reports it, or null when Composer does not know it.
     */
    public static function installedFilamentVersion(): ?string
    {
        try {
            return InstalledVersions::isInstalled('filament/filament') ? InstalledVersions::getVersion('filament/filament') : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Refuses any Filament major version other than 5. A version Composer cannot name (a development branch)
     * is let through: the package's Composer conflict rule already keeps other majors out.
     *
     * @throws RuntimeException
     */
    public static function ensureSupportedFilament(?string $version): void
    {
        if ($version === null || preg_match('/^v?(\d+)\./', trim($version), $matches) !== 1) {
            return;
        }

        if ((int) $matches[1] !== self::SUPPORTED_FILAMENT_MAJOR) {
            throw new RuntimeException(sprintf(
                'VideoCore: the Filament plugin supports filament/filament %d.x only, but %s is installed. Install a %d.x release, or set VIDEOCORE_ADMIN_DRIVER to blade or none and remove the plugin from the panel.',
                self::SUPPORTED_FILAMENT_MAJOR,
                $version,
                self::SUPPORTED_FILAMENT_MAJOR,
            ));
        }
    }
}
