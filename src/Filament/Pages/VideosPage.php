<?php

declare(strict_types=1);

namespace Core45\VideoCore\Filament\Pages;

use BackedEnum;
use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Data\Account;
use Core45\VideoCore\Enums\VideoState;
use Core45\VideoCore\Filament\Support\StateColor;
use Core45\VideoCore\Library\BrokenReference;
use Core45\VideoCore\Library\CurrentAccount;
use Core45\VideoCore\Library\PosterPlaceholder;
use Core45\VideoCore\Library\UsedInReference;
use Core45\VideoCore\Library\UsedInScanner;
use Core45\VideoCore\Library\VideoDuration;
use Core45\VideoCore\Models\VideoCoreVideo;
use Core45\VideoCore\Support\AdminAbilities;
use Core45\VideoCore\Support\ByteFormatter;
use Core45\VideoCore\Support\ConnectionState;
use Core45\VideoCore\Support\ConnectionStatus;
use Core45\VideoCore\Sync\RunSyncJob;
use Core45\VideoCore\Sync\SyncMode;
use Core45\VideoCore\Sync\SyncOutcome;
use Core45\VideoCore\Sync\VideoSynchronizer;
use Core45\VideoCore\Videos\VideoLifecycle;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;
use Livewire\Attributes\Computed;

/**
 * The video library: a Filament table on the local mirror of the current account (never an unscoped query),
 * with the quota cards, the broken references and "Sync now". Rows link to the video page; archive, delete and
 * reprocess go through {@see VideoLifecycle}, after the row is found again under the current account.
 */
final class VideosPage extends VideoCorePage implements HasTable
{
    use InteractsWithTable;

    protected static ?string $slug = 'videocore';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFilm;

    protected static ?int $navigationSort = 0;

    protected string $view = 'videocore::filament.pages.videos';

    /** @var array<string, list<UsedInReference>>|null */
    private ?array $usedIn = null;

    public static function getNavigationLabel(): string
    {
        return (string) __('videocore::common.menu.library');
    }

    public function getTitle(): string
    {
        return (string) __('videocore::library.title');
    }

    public function mount(VideoCoreApi $api): void
    {
        CurrentAccount::fromApi($api);
    }

    #[Computed]
    public function connection(): ConnectionStatus
    {
        $status = ConnectionStatus::check(resolve(VideoCoreApi::class));

        if ($status->account instanceof Account) {
            CurrentAccount::remember($status->account->accountId);
        }

        return $status;
    }

    /**
     * @return list<BrokenReference>
     */
    #[Computed]
    public function brokenReferences(): array
    {
        $accountId = CurrentAccount::lastKnown();

        if ($accountId === null || $this->connection()->state === ConnectionState::NotConfigured) {
            return [];
        }

        return resolve(UsedInScanner::class)->brokenReferences($accountId);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => self::mirror()->query())
            ->defaultSort(fn (Builder $query): Builder => $query->orderByDesc('remote_updated_at')->orderByDesc('id'))
            ->columns([
                ImageColumn::make('poster')
                    ->label((string) __('videocore::library.columns.poster'))
                    ->state(fn (VideoCoreVideo $record): string => $record->has_poster && ! $record->isTombstone()
                        ? route('videocore.api.poster', ['video' => $record->video_id])
                        : PosterPlaceholder::dataUri())
                    ->imageHeight(40),
                TextColumn::make('title')
                    ->label((string) __('videocore::library.columns.title'))
                    ->placeholder((string) __('videocore::library.untitled'))
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->whereRaw("title like ? escape '!'", ['%'.preg_replace('/[!%_]/', '!$0', $search).'%']))
                    ->sortable()
                    ->wrap(),
                TextColumn::make('state')
                    ->label((string) __('videocore::library.columns.state'))
                    ->state(fn (VideoCoreVideo $record): string => ($record->isTombstone() ? VideoState::Deleted : $record->state)->value)
                    ->formatStateUsing(fn (string $state): string => (string) __('videocore::common.video_states.'.$state))
                    ->badge()
                    ->color(fn (string $state): string => StateColor::for(VideoState::fromApi($state)))
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderBy('state', $direction)),
                TextColumn::make('duration_seconds')
                    ->label((string) __('videocore::library.columns.length'))
                    ->formatStateUsing(fn (mixed $state): string => VideoDuration::format(is_numeric($state) ? (float) $state : null))
                    ->placeholder('–')
                    ->sortable(),
                TextColumn::make('source_bytes')
                    ->label((string) __('videocore::library.columns.size'))
                    ->formatStateUsing(fn (mixed $state): string => is_numeric($state) ? ByteFormatter::format((int) $state) : '–')
                    ->placeholder('–')
                    ->sortable(),
                TextColumn::make('protection')
                    ->label((string) __('videocore::library.columns.protection'))
                    ->state(fn (VideoCoreVideo $record): string => $record->require_signed_embed ? 'protected' : 'public')
                    ->formatStateUsing(fn (string $state): string => (string) __('videocore::library.protection.'.$state))
                    ->badge()
                    ->color(fn (string $state): string => $state === 'protected' ? 'warning' : 'gray')
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderBy('require_signed_embed', $direction)),
                TextColumn::make('used_in')
                    ->label((string) __('videocore::library.columns.used_in'))
                    ->state(fn (VideoCoreVideo $record): HtmlString => $this->usedInCell($record))
                    ->html(),
                TextColumn::make('remote_updated_at')
                    ->label((string) __('videocore::library.columns.updated'))
                    ->dateTime('d.m.Y H:i', (string) config('app.timezone'))
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('state')
                    ->label((string) __('videocore::library.columns.state'))
                    ->placeholder((string) __('videocore::library.filters.all_states'))
                    ->options(self::stateOptions())
                    ->query(fn (Builder $query, array $data): Builder => is_string($data['value'] ?? null) && array_key_exists($data['value'], self::stateOptions())
                        ? $query->where('state', $data['value'])
                        : $query),
                Filter::make('unused')
                    ->label((string) __('videocore::library.filters.unused'))
                    ->toggle()
                    ->query(fn (Builder $query): Builder => $query->whereNotIn('video_id', array_map(strval(...), array_keys($this->usedInMap())))),
                TernaryFilter::make('deleted')
                    ->label((string) __('videocore::library.filters.deleted'))
                    ->placeholder((string) __('videocore::filament.library.deleted_hidden'))
                    ->trueLabel((string) __('videocore::filament.library.deleted_included'))
                    ->falseLabel((string) __('videocore::filament.library.deleted_only'))
                    ->queries(
                        true: fn (Builder $query): Builder => $query,
                        false: fn (Builder $query): Builder => $query->whereNotNull('deleted_at_remote'),
                        blank: fn (Builder $query): Builder => $query->whereNull('deleted_at_remote'),
                    ),
            ])
            ->recordUrl(fn (VideoCoreVideo $record): string => VideoPage::getUrl(['video' => $record->video_id]))
            ->recordActions([
                Action::make('reprocess')
                    ->label((string) __('videocore::videos.danger.reprocess'))
                    ->icon(Heroicon::OutlinedArrowPath)
                    ->requiresConfirmation()
                    ->visible(fn (VideoCoreVideo $record): bool => self::canManage() && ! $record->isTombstone() && $record->state === VideoState::Failed)
                    ->action(fn (VideoCoreVideo $record, Action $action) => $this->changeVideo('reprocess', $record->video_id, $action)),
                Action::make('archive')
                    ->label((string) __('videocore::videos.danger.archive'))
                    ->icon(Heroicon::OutlinedArchiveBox)
                    ->color('warning')
                    ->requiresConfirmation()
                    ->modalHeading((string) __('videocore::videos.danger.archive_confirm_title'))
                    ->modalDescription((string) __('videocore::videos.danger.archive_confirm'))
                    ->visible(fn (VideoCoreVideo $record): bool => self::canManage() && ! $record->isTombstone() && ! in_array($record->state, [VideoState::Archived, VideoState::Deleted], true))
                    ->action(fn (VideoCoreVideo $record, Action $action) => $this->changeVideo('archive', $record->video_id, $action)),
                Action::make('delete')
                    ->label((string) __('videocore::videos.danger.delete'))
                    ->icon(Heroicon::OutlinedTrash)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading((string) __('videocore::videos.danger.delete_confirm_title'))
                    ->modalDescription(fn (VideoCoreVideo $record): string => self::deleteWarning($this->usedInMap()[$record->video_id] ?? []))
                    ->visible(fn (VideoCoreVideo $record): bool => self::canManage() && ! $record->isTombstone() && $record->state !== VideoState::Deleted)
                    ->action(fn (VideoCoreVideo $record, Action $action) => $this->changeVideo('delete', $record->video_id, $action)),
            ]);
    }

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('upload')
                ->label((string) __('videocore::uploads.button'))
                ->icon(Heroicon::OutlinedArrowUpTray)
                ->visible(fn (): bool => UploadPage::canAccess())
                ->url(fn (): string => UploadPage::getUrl()),
            Action::make('sync')
                ->label((string) __('videocore::library.sync_now'))
                ->icon(Heroicon::OutlinedArrowPath)
                ->color('gray')
                ->visible(fn (): bool => self::canManage())
                ->action(fn () => $this->syncNow()),
        ];
    }

    /**
     * "Sync now": on the queue when the shop has a real one, otherwise right here within the web budget (the
     * rest resumes next time), as the Blade admin does.
     */
    private function syncNow(): void
    {
        AdminAbilities::authorizeManage();

        if (! in_array(config('queue.default'), ['sync', 'null', null], true)) {
            dispatch(new RunSyncJob);
            Notification::make()->info()->title((string) __('videocore::sync.flash.queued'))->send();

            return;
        }

        $result = resolve(VideoSynchronizer::class)->run(SyncMode::Incremental, max(1, (int) config('videocore.sync.web_budget_seconds', 20)));

        $notification = match ($result->outcome) {
            SyncOutcome::Completed => Notification::make()->success()->title((string) __('videocore::sync.flash.completed')),
            SyncOutcome::Skipped => Notification::make()->info()->title((string) __('videocore::sync.flash.skipped')),
            SyncOutcome::Partial => Notification::make()->warning()->title((string) __('videocore::sync.flash.partial')),
            SyncOutcome::Failed => Notification::make()->danger()->title((string) __('videocore::sync.failure.'.$result->failureKey())),
        };

        $notification->send();
        $this->resetTable();
    }

    /**
     * @param  'reprocess'|'archive'|'delete'  $change
     */
    private function changeVideo(string $change, string $videoId, Action $action): void
    {
        AdminAbilities::authorizeManage();

        if (! self::ownVideo($videoId) instanceof VideoCoreVideo) {
            $this->refuse((string) __('videocore::videos.errors.video_not_found'), $action);

            return;
        }

        $lifecycle = resolve(VideoLifecycle::class);

        $result = match ($change) {
            'reprocess' => $lifecycle->reprocess($videoId),
            'archive' => $lifecycle->archive($videoId),
            'delete' => $lifecycle->delete($videoId),
        };

        $this->notifyResult($result, $action);
    }

    /**
     * @return array<string, list<UsedInReference>>
     */
    private function usedInMap(): array
    {
        return $this->usedIn ??= resolve(UsedInScanner::class)->map();
    }

    private function usedInCell(VideoCoreVideo $record): HtmlString
    {
        $items = [];

        foreach ($this->usedInMap()[$record->video_id] ?? [] as $reference) {
            $items[$reference->itemKey()] ??= $reference;
        }

        if ($items === []) {
            return new HtmlString(e((string) __('videocore::library.used_in.none')));
        }

        $lines = array_map(static fn (UsedInReference $reference): string => $reference->editUrl !== null
            ? '<a href="'.e($reference->editUrl).'" class="fi-link">'.e($reference->title).'</a>'
            : e($reference->title), array_values($items));

        return new HtmlString(implode('<br>', $lines));
    }

    /**
     * @param  list<UsedInReference>  $references
     */
    private static function deleteWarning(array $references): string
    {
        $warning = (string) __('videocore::videos.danger.delete_confirm');
        $names = [];

        foreach ($references as $reference) {
            $names[$reference->itemKey()] = $reference->title;
        }

        return $names === [] ? $warning : $warning.' '.__('videocore::videos.danger.delete_used_in', ['content' => implode(', ', $names)]);
    }

    /**
     * @return array<string, string>
     */
    private static function stateOptions(): array
    {
        $options = [];

        foreach (VideoState::cases() as $state) {
            if ($state !== VideoState::Unknown && $state !== VideoState::Deleted) {
                $options[$state->value] = (string) __('videocore::common.video_states.'.$state->value);
            }
        }

        return $options;
    }
}
