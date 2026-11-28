<?php

declare(strict_types=1);

namespace Core45\VideoCore\Filament\Pages;

use BackedEnum;
use Core45\VideoCore\Console\DoctorCommand;
use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Data\Account;
use Core45\VideoCore\Doctor\Check;
use Core45\VideoCore\Doctor\DoctorContext;
use Core45\VideoCore\Support\AdminAbilities;
use Core45\VideoCore\Support\ConnectionLinks;
use Core45\VideoCore\Support\ConnectionStatus;
use Filament\Actions\Action;
use Filament\Support\Components\Attributes\Unexposed;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;

/**
 * The connection: which settings are set (never their values), the live account check (cached by the client;
 * "Check again" bypasses the cache), the account and plan, a link to the VideoCore panel, and on request the
 * `videocore:doctor` checks. The doctor asks the live server, so it runs only from its action, never on page
 * load; its results are plain strings.
 */
final class ConnectionPage extends VideoCorePage
{
    protected static ?string $slug = 'videocore/connection';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSignal;

    protected static ?int $navigationSort = 3;

    protected string $view = 'videocore::filament.pages.connection';

    /** @var list<array{status: string, label: string, detail: string}> */
    #[Locked]
    public array $doctorResults = [];

    public static function getNavigationLabel(): string
    {
        return (string) __('videocore::common.menu.connection');
    }

    public function getTitle(): string
    {
        return (string) __('videocore::connection.title');
    }

    #[Computed]
    public function status(): ConnectionStatus
    {
        return ConnectionStatus::check(resolve(VideoCoreApi::class));
    }

    /**
     * @return array{url: bool, api_key: bool, embed_secret: bool, origins: bool}
     */
    #[Unexposed]
    public function settings(): array
    {
        return ConnectionLinks::settings();
    }

    #[Unexposed]
    public function account(): ?Account
    {
        return $this->status()->account;
    }

    /**
     * The link to show next to the status: the API's own action link when it points at the configured
     * VideoCore host, else the panel once the connection works.
     *
     * @return array{url: string, label: string}|null
     */
    #[Unexposed]
    public function panelLink(): ?array
    {
        $status = $this->status();
        $action = ConnectionLinks::sameSiteUrl($status->actionUrl);

        if ($action !== null) {
            return ['url' => $action, 'label' => $status->actionLabel ?? (string) __('videocore::connection.live.open_panel')];
        }

        $panel = ConnectionLinks::panelUrl();

        return $panel !== null && $status->account instanceof Account
            ? ['url' => $panel, 'label' => (string) __('videocore::connection.live.open_panel')]
            : null;
    }

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('checkAgain')
                ->label((string) __('videocore::connection.live.check_again'))
                ->icon(Heroicon::OutlinedArrowPath)
                ->visible(fn (): bool => self::canManage())
                ->action(function (): void {
                    AdminAbilities::authorizeManage();
                    resolve(VideoCoreApi::class)->forgetCache();
                    unset($this->status);
                }),
            Action::make('runDoctor')
                ->label((string) __('videocore::filament.connection.run_doctor'))
                ->icon(Heroicon::OutlinedWrenchScrewdriver)
                ->color('gray')
                ->visible(fn (): bool => self::canManage())
                ->action(function (): void {
                    AdminAbilities::authorizeManage();
                    $this->doctorResults = $this->runDoctor();
                }),
        ];
    }

    /**
     * The tagged doctor checks, as `videocore:doctor` runs them (never from the cache). A check's detail never
     * holds a secret.
     *
     * @return list<array{status: string, label: string, detail: string}>
     */
    private function runDoctor(): array
    {
        resolve(VideoCoreApi::class)->forgetCache();
        unset($this->status);

        $context = resolve(DoctorContext::class);
        $results = [];

        foreach (app()->tagged(DoctorCommand::CHECK_TAG) as $check) {
            if (! $check instanceof Check) {
                continue;
            }

            $result = $check->run($context);
            $results[] = ['status' => $result->status->value, 'label' => $check->label(), 'detail' => $result->detail];
        }

        return $results;
    }
}
