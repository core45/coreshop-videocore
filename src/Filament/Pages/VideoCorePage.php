<?php

declare(strict_types=1);

namespace Core45\VideoCore\Filament\Pages;

use Core45\VideoCore\Filament\VideoCorePlugin;
use Core45\VideoCore\Library\CurrentAccount;
use Core45\VideoCore\Mirror\VideoMirror;
use Core45\VideoCore\Models\VideoCoreVideo;
use Core45\VideoCore\Support\AdminAbilities;
use Core45\VideoCore\Videos\ActionResult;
use Core45\VideoCore\Videos\ActionStatus;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Gate;
use UnitEnum;

/**
 * What every VideoCore page shares: access through `videocore_access` (Filament's own hook re-checks it on
 * every Livewire request), the plugin's navigation options, the account-scoped mirror, and turning a shared
 * service's {@see ActionResult} into a notification.
 *
 * Livewire can call any public method of a page, so everything here that is not meant to be called from the
 * browser is protected.
 */
abstract class VideoCorePage extends Page
{
    public static function canAccess(): bool
    {
        return Gate::allows(AdminAbilities::access());
    }

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        $plugin = VideoCorePlugin::current();

        return $plugin instanceof VideoCorePlugin ? $plugin->getNavigationGroup() : (string) __('videocore::filament.navigation.group');
    }

    public static function getNavigationSort(): ?int
    {
        $first = VideoCorePlugin::current()?->getNavigationSort();

        return $first === null ? static::$navigationSort : $first + (int) static::$navigationSort;
    }

    protected static function canManage(): bool
    {
        return Gate::allows(AdminAbilities::manage());
    }

    /**
     * The mirror of the account the shop is configured for, as last confirmed by the API. Unknown account: an
     * empty account id, which matches no row.
     */
    protected static function mirror(): VideoMirror
    {
        return VideoMirror::forAccount(CurrentAccount::lastKnown() ?? '');
    }

    /**
     * The mirror row of a video under the current account only, or null (another account's row never matches).
     */
    protected static function ownVideo(string $videoId): ?VideoCoreVideo
    {
        return static::mirror()->find($videoId);
    }

    /**
     * Shows the outcome of a shared service call. A refusal or an invalid input halts the action, so its modal
     * stays open with the message. Messages may carry API text (a reason code, 422 field messages) and Filament
     * renders notification text as HTML, so every message is escaped.
     */
    protected function notifyResult(ActionResult $result, ?Action $action = null): bool
    {
        if ($result->status === ActionStatus::Succeeded) {
            Notification::make()->success()->title(e((string) $result->message))->send();

            return true;
        }

        $messages = array_merge(...array_values($result->errors));
        $body = $messages === [] ? null : e(implode(' ', $messages));

        Notification::make()
            ->danger()
            ->title(e($result->message ?? (string) __('videocore::videos.errors.validation_failed')))
            ->body($body)
            ->send();

        $action?->halt();

        return false;
    }

    protected function refuse(string $message, ?Action $action = null): void
    {
        Notification::make()->danger()->title(e($message))->send();

        $action?->halt();
    }
}
