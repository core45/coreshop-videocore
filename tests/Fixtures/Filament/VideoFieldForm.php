<?php

declare(strict_types=1);

namespace Core45\VideoCore\Tests\Fixtures\Filament;

use Core45\VideoCore\Filament\Forms\VideoCoreField;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Livewire\Component;

/**
 * A shop form with two translated video fields named the Astrotomic way (`pl.iframe`, `en.iframe`), and an
 * inline action form like the shops' "edit part" modal, which saves `$data[$locale]['iframe']` by hand.
 */
final class VideoFieldForm extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    /** @var array<string, mixed> */
    public array $saved = [];

    /** @var array<string, mixed> */
    public array $savedFromAction = [];

    public bool $lesson = true;

    /**
     * @param  array<string, mixed>  $initial
     */
    public function mount(array $initial = [], bool $lesson = true): void
    {
        $this->lesson = $lesson;
        $this->form->fill($initial);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                VideoCoreField::make('pl.iframe')->lesson($this->lesson),
                VideoCoreField::make('en.iframe')->lesson($this->lesson),
            ])
            ->statePath('data');
    }

    public function save(): void
    {
        $this->saved = $this->form->getState();
    }

    public function editPartAction(): Action
    {
        return Action::make('editPart')
            ->fillForm(['pl' => ['iframe' => null], 'en' => ['iframe' => null]])
            ->schema([
                VideoCoreField::make('pl.iframe')->lesson(),
                VideoCoreField::make('en.iframe')->lesson(),
            ])
            ->action(function (array $data): void {
                $this->savedFromAction = [
                    'pl' => $data['pl']['iframe'] ?? null,
                    'en' => $data['en']['iframe'] ?? null,
                ];
            });
    }

    public function render(): string
    {
        return <<<'BLADE'
            <div>
                {{ $this->form }}
                {{ $this->editPartAction }}
                <x-filament-actions::modals />
            </div>
            BLADE;
    }
}
