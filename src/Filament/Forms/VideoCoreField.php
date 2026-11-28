<?php

declare(strict_types=1);

namespace Core45\VideoCore\Filament\Forms;

use Closure;
use Core45\VideoCore\Attachment\AttachmentContext;
use Core45\VideoCore\Attachment\AttachmentStatus;
use Core45\VideoCore\Attachment\EnsureResult;
use Core45\VideoCore\Attachment\VideoAttachment;
use Core45\VideoCore\Enums\VideoState;
use Core45\VideoCore\Picker\PickerSearch;
use Core45\VideoCore\Rules\AttachableVideo;
use Core45\VideoCore\Support\AdminAbilities;
use Core45\VideoCore\Support\Uuid;
use Filament\Actions\Action;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;

/**
 * A video URL field for a shop form: a text input with a "Choose from library" suffix action. The action's modal
 * searches the account's mirror ({@see PickerSearch}, poster thumbnails through the poster redirect route) or
 * takes a pasted URL; choosing sets the field's own state, whatever its state path (an Astrotomic name such as
 * `pl.iframe`, a field inside an action's form), so the host form saves it as usual.
 *
 * The saved value is one URL string: a VideoCore URL in canonical form, any other URL unchanged, null when
 * empty. Validation runs on the server: a valid URL, and {@see VideoAttachment}'s rules for the context
 * (`->lesson()` for webinars, parts and elements; `->public()`, the default, for posts, products and other
 * public pages, where a protected video is refused). The picker's own fields live in the action's modal and are
 * never saved with the host form.
 *
 * After saving, the host still calls VideoAttachment::afterStored() (docs/filament.md).
 */
final class VideoCoreField extends TextInput
{
    public const string PICKER_ACTION = 'videocorePicker';

    private bool|Closure $isLessonContext = false;

    /** @var array<string, array{rows: array<string, array<string, mixed>>, last_page: int}> picker searches of this request */
    private array $searches = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->url();
        $this->maxLength(1000);
        $this->rule(static fn (VideoCoreField $component): AttachableVideo => new AttachableVideo($component->getAttachmentContext()));
        $this->dehydrateStateUsing(static fn (mixed $state, VideoCoreField $component): ?string => $component->canonicalState($state));
        $this->suffixAction(static fn (VideoCoreField $component): Action => $component->pickerAction());
        $this->hint(static fn (mixed $state, VideoCoreField $component): ?Htmlable => $component->attachedVideoSummary($state));
    }

    /**
     * Lesson content (webinar, part, element): protected videos may be stored.
     */
    public function lesson(bool|Closure $condition = true): static
    {
        $this->isLessonContext = $condition;

        return $this;
    }

    /**
     * Public content (post, product, promo page): a protected video is refused. The default.
     */
    public function public(): static
    {
        return $this->lesson(false);
    }

    public function getAttachmentContext(): AttachmentContext
    {
        return $this->evaluate($this->isLessonContext) === true ? AttachmentContext::lesson() : AttachmentContext::public();
    }

    /**
     * What the host form saves: canonical for a VideoCore URL, unchanged for any other URL, null when empty or
     * refused. Validation shows the refusal before the form is saved; should a host skip validation, a refused
     * value is still never saved (fail closed).
     */
    public function canonicalState(mixed $state): ?string
    {
        if (! is_string($state)) {
            return null;
        }

        $result = resolve(VideoAttachment::class)->normalize($state, $this->getAttachmentContext());

        return match ($result->status) {
            AttachmentStatus::Cleared => null,
            AttachmentStatus::Refused => null,
            default => $result->value,
        };
    }

    /**
     * Call after the host saved a form with VideoCore fields: makes every attached video playable on the shop's
     * origins and drops the "used in" cache ({@see VideoAttachment::afterStored()}). Reads `$data[$locale][$field]`
     * for every locale in `translatable.locales`, or `$data[$field]` for an untranslated field. Never throws;
     * a failed outcome carries a message to show as a warning (the content is already saved).
     *
     * @param  array<array-key, mixed>  $data
     * @return array<string, EnsureResult> by video id
     */
    public static function afterStored(array $data, string $field, AttachmentContext $context): array
    {
        $values = [];

        foreach ((array) config('translatable.locales', []) as $key => $value) {
            $locale = is_string($key) ? $key : $value;

            if (is_string($locale) && is_array($data[$locale] ?? null) && array_key_exists($field, $data[$locale])) {
                $values[$locale] = $data[$locale][$field];
            }
        }

        if ($values === [] && array_key_exists($field, $data)) {
            $values[$field] = $data[$field];
        }

        $attachment = resolve(VideoAttachment::class);

        return $attachment->afterStored($attachment->normalizeLocales($values, $context));
    }

    public function pickerAction(): Action
    {
        return Action::make(self::PICKER_ACTION)
            ->label((string) __('videocore::picker.choose'))
            ->icon(Heroicon::OutlinedFilm)
            ->iconButton()
            ->tooltip((string) __('videocore::picker.choose'))
            ->visible(static fn (): bool => Gate::allows(AdminAbilities::access()))
            ->modalHeading((string) __('videocore::picker.modal_title'))
            ->modalSubmitActionLabel((string) __('videocore::picker.select'))
            ->schema(fn (): array => $this->pickerSchema())
            ->fillForm(['mode' => 'library'])
            ->action(function (array $data, VideoCoreField $component): void {
                AdminAbilities::authorizeAccess();
                $component->state($this->chosenUrl($data));
            });
    }

    /**
     * The title and state of the attached VideoCore video, or a warning when the library does not know it.
     */
    public function attachedVideoSummary(mixed $state): ?Htmlable
    {
        if (! is_string($state) || trim($state) === '' || Gate::denies(AdminAbilities::access())) {
            return null;
        }

        $result = resolve(VideoAttachment::class)->normalize($state, $this->getAttachmentContext());

        if ($result->videoId === null) {
            return null;
        }

        $row = resolve(PickerSearch::class)->find($this->getAttachmentContext(), $result->videoId);

        if ($row === null) {
            return new HtmlString(e((string) __('videocore::picker.unknown_video')));
        }

        if ($row['state'] === VideoState::Deleted->value) {
            return new HtmlString(e((string) __('videocore::picker.deleted_video')));
        }

        return new HtmlString(e($row['title'].' · '.$row['state_label'].' · '.$row['protection_label']));
    }

    /**
     * @return array<int, Component|Field>
     */
    private function pickerSchema(): array
    {
        $isLibrary = static fn (Get $get): bool => $get('mode') !== 'url';

        return [
            ToggleButtons::make('mode')
                ->hiddenLabel()
                ->options([
                    'library' => (string) __('videocore::picker.tab_library'),
                    'url' => (string) __('videocore::picker.tab_url'),
                ])
                ->inline()
                ->live(),
            TextInput::make('search')
                ->label((string) __('videocore::picker.search'))
                ->live(debounce: 400)
                ->visible($isLibrary),
            Select::make('state')
                ->label((string) __('videocore::library.columns.state'))
                ->placeholder((string) __('videocore::picker.all_states'))
                ->options(self::stateOptions())
                ->live()
                ->visible($isLibrary),
            Select::make('page')
                ->label((string) __('videocore::filament.picker.page'))
                ->options(fn (Get $get): array => $this->pageOptions($get))
                ->selectablePlaceholder(false)
                ->default(1)
                ->live()
                ->visible(fn (Get $get): bool => $isLibrary($get) && count($this->pageOptions($get)) > 1),
            Radio::make('video')
                ->label((string) __('videocore::filament.picker.video'))
                ->options(fn (Get $get): array => $this->videoOptions($get))
                ->descriptions(fn (Get $get): array => $this->videoDescriptions($get))
                ->disableOptionWhen(fn (string $value, Get $get): bool => ! ($this->rows($get)[$value]['selectable'] ?? false))
                ->required($isLibrary)
                ->visible($isLibrary),
            TextInput::make('url')
                ->label((string) __('videocore::picker.url_label'))
                ->url()
                ->maxLength(1000)
                ->rule(fn (): AttachableVideo => new AttachableVideo($this->getAttachmentContext()))
                ->required(static fn (Get $get): bool => $get('mode') === 'url')
                ->visible(static fn (Get $get): bool => $get('mode') === 'url'),
        ];
    }

    /**
     * The URL to put into the field: the pasted one, or the chosen video's canonical embed URL. The chosen video
     * is looked up again in the account's mirror, so an id of another account or an unselectable video is refused.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    private function chosenUrl(array $data): string
    {
        if (($data['mode'] ?? 'library') === 'url') {
            return trim((string) ($data['url'] ?? ''));
        }

        $videoId = (string) ($data['video'] ?? '');
        $row = Uuid::isCanonical($videoId) ? resolve(PickerSearch::class)->find($this->getAttachmentContext(), $videoId) : null;

        if ($row === null || $row['selectable'] !== true || ! is_string($row['embed_url'])) {
            throw ValidationException::withMessages(['video' => is_string($row['reason'] ?? null) ? $row['reason'] : (string) __('videocore::attachment.unknown_video')]);
        }

        return $row['embed_url'];
    }

    /**
     * One page of the picker search, keyed by video id. Read through PickerSearch::respond(), which checks
     * `videocore_access` and reads only the current account's mirror.
     *
     * @return array{rows: array<string, array<string, mixed>>, last_page: int}
     */
    private function search(Get $get): array
    {
        $term = is_string($get('search')) ? $get('search') : null;
        $state = is_string($get('state')) ? $get('state') : null;
        $page = is_numeric($get('page')) ? max(1, (int) $get('page')) : 1;
        $key = json_encode([$term, $state, $page]) ?: '';

        if (isset($this->searches[$key])) {
            return $this->searches[$key];
        }

        $answer = resolve(PickerSearch::class)->respond($this->getAttachmentContext(), '', $term, $state, $page);
        $rows = [];

        foreach ($answer['data'] as $row) {
            $rows[(string) $row['id']] = $row;
        }

        return $this->searches[$key] = ['rows' => $rows, 'last_page' => $answer['last_page']];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function rows(Get $get): array
    {
        return $this->search($get)['rows'];
    }

    /**
     * @return array<int, int>
     */
    private function pageOptions(Get $get): array
    {
        $last = $this->search($get)['last_page'];

        return array_combine(range(1, max(1, $last)), range(1, max(1, $last)));
    }

    /**
     * @return array<string, Htmlable>
     */
    private function videoOptions(Get $get): array
    {
        $options = [];

        foreach ($this->rows($get) as $id => $row) {
            $poster = is_string($row['poster_url'] ?? null)
                ? '<img src="'.e($row['poster_url']).'" alt="" loading="lazy" style="width: 4rem; height: 2.25rem; object-fit: cover; border-radius: 0.25rem; display: inline-block; vertical-align: middle; margin-inline-end: 0.5rem;">'
                : '';
            $options[$id] = new HtmlString($poster.e((string) $row['title']));
        }

        return $options;
    }

    /**
     * @return array<string, string>
     */
    private function videoDescriptions(Get $get): array
    {
        $descriptions = [];

        foreach ($this->rows($get) as $id => $row) {
            $parts = [(string) $row['state_label'], (string) $row['duration'], (string) $row['protection_label']];

            if (is_string($row['reason'] ?? null)) {
                $parts[] = $row['reason'];
            }

            $descriptions[$id] = implode(' · ', array_filter($parts, static fn (string $part): bool => $part !== ''));
        }

        return $descriptions;
    }

    /**
     * @return array<string, string>
     */
    private static function stateOptions(): array
    {
        $options = [];

        foreach (VideoState::cases() as $state) {
            if (! in_array($state, [VideoState::Unknown, VideoState::Deleted], true)) {
                $options[$state->value] = (string) __('videocore::common.video_states.'.$state->value);
            }
        }

        return $options;
    }
}
