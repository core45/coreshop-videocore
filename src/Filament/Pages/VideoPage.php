<?php

declare(strict_types=1);

namespace Core45\VideoCore\Filament\Pages;

use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Data\EmbedCode;
use Core45\VideoCore\Data\EmbedOptions;
use Core45\VideoCore\Data\EmbedRule;
use Core45\VideoCore\Embed\EmbedOrigin;
use Core45\VideoCore\Enums\EmbedSizing;
use Core45\VideoCore\Enums\PathMode;
use Core45\VideoCore\Exceptions\VideoCoreException;
use Core45\VideoCore\Models\VideoCoreVideo;
use Core45\VideoCore\Support\AdminAbilities;
use Core45\VideoCore\Support\Uuid;
use Core45\VideoCore\Videos\ActionResult;
use Core45\VideoCore\Videos\EmbedRules;
use Core45\VideoCore\Videos\LoadedVideo;
use Core45\VideoCore\Videos\UsedInReference;
use Core45\VideoCore\Videos\UsedInReferences;
use Core45\VideoCore\Videos\VideoEditor;
use Core45\VideoCore\Videos\VideoLifecycle;
use Core45\VideoCore\Videos\VideoSnapshot;
use Core45\VideoCore\Videos\VideoWorkspace;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Pages\PageConfiguration;
use Filament\Panel;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Components\Attributes\Unexposed;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Route;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;

/**
 * One video: header, embed code, "used in", and the editors (details, player options, allowed websites,
 * protection, archive, reprocess, delete). The page holds only the video id (locked). The video is read live
 * from the API under the shop's key on every request (the mirror is the fallback when the API is down), and
 * every change re-checks `videocore_manage`, finds the video again in the current account's mirror and goes
 * through the shared services ({@see VideoEditor}, {@see EmbedRules}, {@see VideoLifecycle}).
 */
final class VideoPage extends VideoCorePage
{
    /** Seconds between two refreshes of a video that is still being processed. */
    public const int POLL_SECONDS = 5;

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'videocore::filament.pages.video';

    #[Locked]
    public string $video = '';

    public static function getRoutePath(Panel $panel): string
    {
        return '/videocore/videos/{video}';
    }

    public static function getRelativeRouteName(Panel $panel): string
    {
        return 'videocore.videos.show';
    }

    /**
     * The page route, with the id constrained to a canonical UUID.
     */
    public static function routes(Panel $panel, ?PageConfiguration $configuration = null): void
    {
        Route::get(self::getRoutePath($panel), self::class)
            ->middleware(self::getRouteMiddleware($panel))
            ->withoutMiddleware(self::getWithoutRouteMiddleware($panel))
            ->where('video', Uuid::PATTERN)
            ->name(self::getRelativeRouteName($panel));
    }

    public function mount(string $video): void
    {
        abort_unless(self::canAccess(), 403);
        abort_unless(Uuid::isCanonical($video), 404);

        $this->video = $video;

        $loaded = $this->loaded();

        abort_if($loaded->notFound, 404);

        if (! $loaded->snapshot instanceof VideoSnapshot) {
            Notification::make()->danger()->title((string) $loaded->notice)->send();
            $this->redirect(VideosPage::getUrl());
        }
    }

    public function getTitle(): string
    {
        return $this->snapshot()?->displayTitle() ?? (string) __('videocore::videos.untitled');
    }

    /**
     * @return array<string, string>
     */
    public function getBreadcrumbs(): array
    {
        return [
            VideosPage::getUrl() => (string) __('videocore::library.title'),
            '#' => (string) $this->getTitle(),
        ];
    }

    #[Computed]
    public function loaded(): LoadedVideo
    {
        return resolve(VideoWorkspace::class)->load($this->video);
    }

    #[Unexposed]
    public function snapshot(): ?VideoSnapshot
    {
        return $this->loaded()->snapshot;
    }

    #[Computed]
    public function embedCode(): ?EmbedCode
    {
        if ($this->snapshot()?->isEditable() !== true) {
            return null;
        }

        try {
            return resolve(VideoCoreApi::class)->embedCode($this->video);
        } catch (VideoCoreException) {
            return null;
        }
    }

    /**
     * @return list<UsedInReference>
     */
    #[Computed]
    public function references(): array
    {
        return resolve(UsedInReferences::class)->for($this->video);
    }

    #[Unexposed]
    public function posterUrl(): ?string
    {
        $snapshot = $this->snapshot();

        return $snapshot instanceof VideoSnapshot && $snapshot->hasPoster && ! $snapshot->isDeleted() && Route::has('videocore.api.poster')
            ? route('videocore.api.poster', ['video' => $snapshot->id])
            : null;
    }

    #[Unexposed]
    public function isEditable(): bool
    {
        return $this->snapshot()?->isEditable() === true && self::canManage();
    }

    #[Unexposed]
    public function shouldPoll(): bool
    {
        $snapshot = $this->snapshot();

        return $snapshot instanceof VideoSnapshot && $snapshot->isTransitional() && ! $snapshot->offline;
    }

    /**
     * None of the shop's websites has a rule: the video will not play on the shop.
     */
    #[Unexposed]
    public function shopNotAllowed(): bool
    {
        $shop = self::shopOrigins();
        $rules = array_map(static fn (EmbedRule $rule): string => $rule->origin, $this->snapshot()->rules ?? []);

        return $shop !== [] && array_intersect($shop, $rules) === [];
    }

    /**
     * @return array<Action|ActionGroup>
     */
    protected function getHeaderActions(): array
    {
        return [
            $this->editDetailsAction(),
            $this->playerOptionsAction(),
            $this->protectionAction(),
            ActionGroup::make([
                $this->reprocessAction(),
                $this->archiveAction(),
                $this->deleteAction(),
            ])->label((string) __('videocore::videos.danger.heading'))
                ->icon(Heroicon::OutlinedExclamationTriangle)
                ->color('danger')
                ->button()
                ->visible(fn (): bool => $this->isEditable()),
        ];
    }

    public function editDetailsAction(): Action
    {
        return Action::make('editDetails')
            ->label((string) __('videocore::videos.details.heading'))
            ->icon(Heroicon::OutlinedPencilSquare)
            ->visible(fn (): bool => $this->isEditable())
            ->fillForm(fn (): array => [
                'title' => $this->snapshot()?->title,
                'description' => $this->snapshot()?->description,
            ])
            ->schema([
                TextInput::make('title')->label((string) __('videocore::videos.details.title'))->required()->maxLength(255),
                Textarea::make('description')->label((string) __('videocore::videos.details.description'))->maxLength(5000)->rows(5),
            ])
            ->action(function (array $data, Action $action): void {
                $this->authorizeChange($action);
                $this->finish(resolve(VideoEditor::class)->updateDetails($this->video, (string) ($data['title'] ?? ''), isset($data['description']) ? (string) $data['description'] : null), $action);
            });
    }

    public function playerOptionsAction(): Action
    {
        return Action::make('playerOptions')
            ->label((string) __('videocore::videos.player.heading'))
            ->icon(Heroicon::OutlinedAdjustmentsHorizontal)
            ->color('gray')
            ->visible(fn (): bool => $this->isEditable())
            ->fillForm(fn (): array => $this->playerOptionsState())
            ->schema([
                ToggleButtons::make('sizing')
                    ->label((string) __('videocore::videos.player.sizing'))
                    ->options([
                        EmbedSizing::Responsive->value => (string) __('videocore::videos.player.responsive'),
                        EmbedSizing::Fixed->value => (string) __('videocore::videos.player.fixed'),
                    ])
                    ->required()
                    ->inline(),
                TextInput::make('width')->label((string) __('videocore::videos.player.width'))->integer()->required()->minValue(160)->maxValue(7680),
                TextInput::make('height')->label((string) __('videocore::videos.player.height'))->integer()->required()->minValue(90)->maxValue(4320)
                    ->helperText((string) __('videocore::videos.player.size_hint')),
                Toggle::make('autoplay')->label((string) __('videocore::videos.player.autoplay')),
                Toggle::make('mute')->label((string) __('videocore::videos.player.mute')),
                Toggle::make('loop')->label((string) __('videocore::videos.player.loop')),
            ])
            ->action(function (array $data, Action $action): void {
                $this->authorizeChange($action);
                $this->finish(resolve(VideoEditor::class)->updatePlayerOptions(
                    $this->video,
                    EmbedSizing::tryFrom((string) ($data['sizing'] ?? '')) === EmbedSizing::Fixed ? EmbedSizing::Fixed : EmbedSizing::Responsive,
                    (int) ($data['width'] ?? 0),
                    (int) ($data['height'] ?? 0),
                    (bool) ($data['autoplay'] ?? false),
                    (bool) ($data['mute'] ?? false),
                    (bool) ($data['loop'] ?? false),
                ), $action);
            });
    }

    public function protectionAction(): Action
    {
        return Action::make('protection')
            ->label((string) __('videocore::videos.protection.heading'))
            ->icon(Heroicon::OutlinedLockClosed)
            ->color('gray')
            ->visible(fn (): bool => $this->isEditable())
            ->modalDescription((string) __('videocore::videos.protection.intro'))
            ->fillForm(fn (): array => ['require_signed_embed' => $this->snapshot()->requireSignedEmbed ?? false])
            ->schema([
                Toggle::make('require_signed_embed')
                    ->label((string) __('videocore::videos.protection.switch'))
                    ->helperText((string) __('videocore::videos.protection.explain')),
            ])
            ->action(function (array $data, Action $action): void {
                $this->authorizeChange($action);
                $this->finish(resolve(VideoEditor::class)->setProtection($this->video, (bool) ($data['require_signed_embed'] ?? false)), $action);
            });
    }

    public function addRuleAction(): Action
    {
        return Action::make('addRule')
            ->label((string) __('videocore::videos.rules.add'))
            ->icon(Heroicon::OutlinedPlus)
            ->visible(fn (): bool => $this->isEditable())
            ->modalHeading((string) __('videocore::videos.rules.add_heading'))
            ->modalDescription((string) __('videocore::videos.rules.replace_hint'))
            ->fillForm(['path_mode' => PathMode::Off->value])
            ->schema([
                TextInput::make('origin')
                    ->label((string) __('videocore::videos.rules.origin'))
                    ->placeholder((string) __('videocore::videos.rules.origin_placeholder'))
                    ->helperText((string) __('videocore::videos.rules.origin_hint'))
                    ->required()
                    ->maxLength(255)
                    ->regex('#^https://[^\s/]+/?$#i'),
                Select::make('path_mode')
                    ->label((string) __('videocore::videos.rules.path_mode'))
                    ->options([
                        PathMode::Off->value => (string) __('videocore::videos.rules.mode.off'),
                        PathMode::Exact->value => (string) __('videocore::videos.rules.mode.exact'),
                        PathMode::Prefix->value => (string) __('videocore::videos.rules.mode.prefix'),
                    ])
                    ->required()
                    ->live(),
                TextInput::make('path_rule')
                    ->label((string) __('videocore::videos.rules.path_rule'))
                    ->helperText((string) __('videocore::videos.rules.path_note'))
                    ->maxLength(255)
                    ->startsWith(['/'])
                    ->required(fn (Get $get): bool => $get('path_mode') !== PathMode::Off->value)
                    ->visible(fn (Get $get): bool => $get('path_mode') !== PathMode::Off->value),
            ])
            ->action(function (array $data, Action $action): void {
                $this->authorizeChange($action);
                $mode = PathMode::tryFrom((string) ($data['path_mode'] ?? '')) ?? PathMode::Off;
                $this->finish(resolve(EmbedRules::class)->add($this->video, (string) ($data['origin'] ?? ''), $mode === PathMode::Unknown ? PathMode::Off : $mode, isset($data['path_rule']) ? (string) $data['path_rule'] : null), $action);
            });
    }

    /**
     * Removes one rule; the rule id comes in the action's arguments and must belong to this video.
     */
    public function removeRuleAction(): Action
    {
        return Action::make('removeRule')
            ->label((string) __('videocore::videos.rules.remove'))
            ->icon(Heroicon::OutlinedTrash)
            ->color('danger')
            ->link()
            ->requiresConfirmation()
            ->modalDescription(fn (array $arguments): string => (string) __('videocore::videos.rules.remove_confirm', ['origin' => $this->ruleOrigin((string) ($arguments['rule'] ?? ''))]))
            ->visible(fn (): bool => $this->isEditable())
            ->action(function (array $arguments, Action $action): void {
                $this->authorizeChange($action);
                $ruleId = (string) ($arguments['rule'] ?? '');

                if (! Uuid::isCanonical($ruleId)) {
                    $this->refuse((string) __('videocore::videos.errors.embed_rule_not_found'), $action);

                    return;
                }

                $this->finish(resolve(EmbedRules::class)->remove($this->video, $ruleId), $action);
            });
    }

    public function allowShopOriginsAction(): Action
    {
        return Action::make('allowShopOrigins')
            ->label((string) __('videocore::videos.rules.add_shop'))
            ->icon(Heroicon::OutlinedBuildingStorefront)
            ->color('gray')
            ->tooltip((string) __('videocore::videos.rules.add_shop_hint'))
            ->visible(fn (): bool => $this->isEditable())
            ->action(function (Action $action): void {
                $this->authorizeChange($action);
                $this->finish(resolve(EmbedRules::class)->addShopOrigins($this->video), $action);
            });
    }

    public function reprocessAction(): Action
    {
        return Action::make('reprocess')
            ->label((string) __('videocore::videos.danger.reprocess'))
            ->icon(Heroicon::OutlinedArrowPath)
            ->requiresConfirmation()
            ->modalDescription((string) __('videocore::videos.danger.reprocess_help'))
            ->visible(fn (): bool => $this->isEditable() && $this->snapshot()?->isFailed() === true)
            ->action(function (Action $action): void {
                $this->authorizeChange($action);
                $this->finish(resolve(VideoLifecycle::class)->reprocess($this->video), $action);
            });
    }

    public function archiveAction(): Action
    {
        return Action::make('archive')
            ->label((string) __('videocore::videos.danger.archive'))
            ->icon(Heroicon::OutlinedArchiveBox)
            ->color('warning')
            ->requiresConfirmation()
            ->modalHeading((string) __('videocore::videos.danger.archive_confirm_title'))
            ->modalDescription((string) __('videocore::videos.danger.archive_confirm'))
            ->visible(fn (): bool => $this->isEditable())
            ->action(function (Action $action): void {
                $this->authorizeChange($action);
                $this->finish(resolve(VideoLifecycle::class)->archive($this->video), $action);
            });
    }

    public function deleteAction(): Action
    {
        return Action::make('delete')
            ->label((string) __('videocore::videos.danger.delete'))
            ->icon(Heroicon::OutlinedTrash)
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading((string) __('videocore::videos.danger.delete_confirm_title'))
            ->modalDescription(fn (): string => $this->deleteWarning())
            ->visible(fn (): bool => $this->isEditable())
            ->action(function (Action $action): void {
                $this->authorizeChange($action);

                if ($this->finish(resolve(VideoLifecycle::class)->delete($this->video), $action)) {
                    $this->redirect(VideosPage::getUrl());
                }
            });
    }

    /**
     * Every change: the manage permission, then the video must be in the current account's mirror. Hidden
     * actions can still be called by name, so this runs inside each action, not only in visible().
     */
    private function authorizeChange(Action $action): void
    {
        AdminAbilities::authorizeManage();

        if (! self::ownVideo($this->video) instanceof VideoCoreVideo) {
            $this->refuse((string) __('videocore::videos.errors.video_not_found'), $action);
        }
    }

    private function finish(ActionResult $result, Action $action): bool
    {
        $succeeded = $this->notifyResult($result, $action);

        unset($this->loaded, $this->embedCode, $this->references);

        return $succeeded;
    }

    /**
     * @return array{sizing: string, width: int, height: int, autoplay: bool, mute: bool, loop: bool}
     */
    private function playerOptionsState(): array
    {
        $embed = $this->snapshot()?->embed;

        if (! $embed instanceof EmbedOptions) {
            return ['sizing' => EmbedSizing::Responsive->value, 'width' => 640, 'height' => 360, 'autoplay' => false, 'mute' => false, 'loop' => false];
        }

        return [
            'sizing' => $embed->sizing === EmbedSizing::Fixed ? EmbedSizing::Fixed->value : EmbedSizing::Responsive->value,
            'width' => $embed->width,
            'height' => $embed->height,
            'autoplay' => $embed->autoplay,
            'mute' => $embed->mute,
            'loop' => $embed->loop,
        ];
    }

    private function ruleOrigin(string $ruleId): string
    {
        foreach ($this->snapshot()->rules ?? [] as $rule) {
            if ($rule->id === $ruleId) {
                return $rule->origin;
            }
        }

        return '';
    }

    private function deleteWarning(): string
    {
        $names = array_values(array_unique(array_map(static fn (UsedInReference $reference): string => $reference->label, $this->references())));
        $warning = (string) __('videocore::videos.danger.delete_confirm');

        return $names === [] ? $warning : $warning.' '.__('videocore::videos.danger.delete_used_in', ['content' => implode(', ', $names)]);
    }

    /**
     * @return list<string>
     */
    private static function shopOrigins(): array
    {
        $origins = [];

        foreach ((array) config('videocore.origins', []) as $origin) {
            $canonical = is_string($origin) ? EmbedOrigin::normalize($origin) : null;

            if ($canonical !== null) {
                $origins[$canonical] = $canonical;
            }
        }

        return array_values($origins);
    }
}
