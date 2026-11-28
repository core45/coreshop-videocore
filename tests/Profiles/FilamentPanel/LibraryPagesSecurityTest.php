<?php

declare(strict_types=1);

use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Enums\VideoState;
use Core45\VideoCore\Exceptions\VideoCoreApiException;
use Core45\VideoCore\Filament\Pages\AnalyticsPage;
use Core45\VideoCore\Filament\Pages\ConnectionPage;
use Core45\VideoCore\Filament\Pages\UploadPage;
use Core45\VideoCore\Filament\Pages\VideoCorePage;
use Core45\VideoCore\Filament\Pages\VideoPage;
use Core45\VideoCore\Filament\Pages\VideosPage;
use Core45\VideoCore\Library\CurrentAccount;
use Core45\VideoCore\Mirror\VideoMirror;
use Core45\VideoCore\Models\VideoCoreVideo;
use Core45\VideoCore\Testing\FakeVideoCoreApi;
use Core45\VideoCore\Tests\Feature\VideoCoreFixtures;
use Core45\VideoCore\Videos\ActionResult;
use Core45\VideoCore\Videos\UsedInReference;
use Core45\VideoCore\Videos\UsedInReferences;
use Filament\Actions\Testing\TestAction;
use Filament\Notifications\Livewire\Notifications;
use Filament\Notifications\Notification;
use Filament\Notifications\NotificationMailbox;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

const FILAMENT_ACCOUNT = '0198c7a2-0000-7000-8000-0000000000ff';
const OTHER_ACCOUNT = '0198c7a2-0000-7000-8000-0000000000aa';

beforeEach(function (): void {
    Http::preventStrayRequests();
    VideoCoreFixtures::configure();
    config(['videocore.library.used_in_cache_seconds' => 0]);

    $this->fake = new FakeVideoCoreApi;
    app()->instance(VideoCoreApi::class, $this->fake);
    CurrentAccount::remember(FILAMENT_ACCOUNT);

    $this->own = $this->fake->seedVideo(['title' => 'Own lesson']);
    VideoMirror::forAccount(FILAMENT_ACCOUNT)->applyItem($this->own);

    // The other account's row: the fake API would accept writes to it (it has no notion of accounts), so
    // only the account scope of the pages keeps it out of reach.
    $this->foreign = $this->fake->seedVideo(['title' => 'Foreign lesson']);
    VideoMirror::forAccount(OTHER_ACCOUNT)->applyItem($this->foreign);
});

function ownRow(): VideoCoreVideo
{
    return VideoCoreVideo::query()->forAccount(FILAMENT_ACCOUNT)->firstOrFail();
}

function foreignRow(): VideoCoreVideo
{
    return VideoCoreVideo::query()->forAccount(OTHER_ACCOUNT)->firstOrFail();
}

it('refuses every page without videocore_access', function (string $page, array $parameters): void {
    Gate::define('videocore_access', static fn (): bool => false);
    Gate::define('videocore_manage', static fn (): bool => false);
    $this->actingAs(VideoCoreFixtures::admin(false));
    Gate::define('videocore_access', static fn (): bool => false);

    Livewire::test($page, $parameters)->assertForbidden();
})->with([
    'library' => [VideosPage::class, []],
    'video' => [VideoPage::class, ['video' => VideoCoreFixtures::VIDEO_ID]],
    'upload' => [UploadPage::class, []],
    'analytics' => [AnalyticsPage::class, []],
    'connection' => [ConnectionPage::class, []],
]);

it('refuses the upload page to an access-only user', function (): void {
    $this->actingAs(VideoCoreFixtures::admin(false));

    Livewire::test(UploadPage::class)->assertForbidden();
});

it('lists only the current account\'s mirror rows', function (): void {
    $this->actingAs(VideoCoreFixtures::admin());

    Livewire::test(VideosPage::class)
        ->assertOk()
        ->assertCanSeeTableRecords([ownRow()])
        ->assertCanNotSeeTableRecords([foreignRow()]);
});

it('lists nothing while the account is unknown', function (): void {
    $this->actingAs(VideoCoreFixtures::admin());
    foreach (range(1, 5) as $call) {
        $this->fake->failMethodWithReason('account', 'api_key_invalid');
    }
    cache()->flush();
    DB::table('videocore_sync_state')->delete();

    Livewire::test(VideosPage::class)
        ->assertCanNotSeeTableRecords([ownRow(), foreignRow()]);
});

it('archives an own video through the API for a manager', function (): void {
    $this->actingAs(VideoCoreFixtures::admin());

    Livewire::test(VideosPage::class)
        ->callAction(TestAction::make('archive')->table(ownRow()))
        ->assertNotified();

    $this->fake->assertCalled('archiveVideo', 1);
    expect(ownRow()->state)->toBe(VideoState::Archived);
});

it('never acts on another account\'s row, even called by its key', function (string $action): void {
    $this->actingAs(VideoCoreFixtures::admin());
    $foreign = foreignRow();
    $foreign->forceFill(['state' => VideoState::Failed])->save();

    Livewire::test(VideosPage::class)
        ->call('mountAction', $action, [], ['table' => true, 'recordKey' => (string) $foreign->getKey()])
        ->call('callMountedAction');

    $this->fake->assertNotCalled($action.'Video');
    expect(foreignRow()->state)->toBe(VideoState::Failed);
})->with(['archive', 'delete', 'reprocess']);

it('refuses the table actions to an access-only user, also when called directly', function (string $action): void {
    $this->actingAs(VideoCoreFixtures::admin(false));
    $row = ownRow();

    Livewire::test(VideosPage::class)
        ->assertActionHidden(TestAction::make($action)->table($row))
        ->call('mountAction', $action, [], ['table' => true, 'recordKey' => (string) $row->getKey()])
        ->call('callMountedAction');

    $this->fake->assertNotCalled($action.'Video');
})->with(['archive', 'delete']);

it('refuses the video page actions to an access-only user, also when called directly', function (string $action): void {
    $this->actingAs(VideoCoreFixtures::admin(false));

    Livewire::test(VideoPage::class, ['video' => $this->own->id])
        ->assertOk()
        ->assertActionHidden($action)
        ->call('mountAction', $action, $action === 'removeRule' ? ['rule' => VideoCoreFixtures::RULE_ID] : [])
        ->call('callMountedAction');

    $this->fake->assertNotCalled('updateVideo');
    $this->fake->assertNotCalled('archiveVideo');
    $this->fake->assertNotCalled('deleteVideo');
    $this->fake->assertNotCalled('addEmbedRule');
    $this->fake->assertNotCalled('removeEmbedRule');
})->with(['editDetails', 'playerOptions', 'protection', 'addRule', 'removeRule', 'allowShopOrigins', 'archive', 'delete']);

it('saves the details of an own video through the API', function (): void {
    $this->actingAs(VideoCoreFixtures::admin());

    Livewire::test(VideoPage::class, ['video' => $this->own->id])
        ->callAction('editDetails', ['title' => 'Renamed', 'description' => 'About'])
        ->assertHasNoActionErrors()
        ->assertNotified();

    expect($this->fake->video($this->own->id)->title)->toBe('Renamed')
        ->and(ownRow()->title)->toBe('Renamed');
});

it('lists the allowed websites and removes one for a manager', function (): void {
    $this->actingAs(VideoCoreFixtures::admin());
    $rule = $this->fake->seedRule($this->own->id, 'https://shop.example');

    Livewire::test(VideoPage::class, ['video' => $this->own->id])
        ->assertSee('https://shop.example')
        ->assertActionVisible(TestAction::make('removeRule')->arguments(['rule' => $rule->id]))
        ->callAction(TestAction::make('removeRule')->arguments(['rule' => $rule->id]))
        ->assertNotified();

    $this->fake->assertCalled('removeEmbedRule', 1);
    expect($this->fake->listEmbedRules($this->own->id))->toBe([]);
});

it('allows another website for a manager', function (): void {
    $this->actingAs(VideoCoreFixtures::admin());

    Livewire::test(VideoPage::class, ['video' => $this->own->id])
        ->callAction('addRule', ['origin' => 'https://www.example.com', 'path_mode' => 'prefix', 'path_rule' => '/lessons'])
        ->assertHasNoActionErrors()
        ->assertNotified();

    $this->fake->assertCalled('addEmbedRule', 1);
    expect(array_map(static fn ($rule): string => $rule->origin, $this->fake->listEmbedRules($this->own->id)))->toBe(['https://www.example.com']);
});

it('refuses a website address with a path before any API call', function (): void {
    $this->actingAs(VideoCoreFixtures::admin());

    Livewire::test(VideoPage::class, ['video' => $this->own->id])
        ->callAction('addRule', ['origin' => 'https://www.example.com/lessons', 'path_mode' => 'off'])
        ->assertHasActionErrors(['origin']);

    $this->fake->assertNotCalled('addEmbedRule');
});

it('refuses protection while the video is used on public content', function (): void {
    $this->actingAs(VideoCoreFixtures::admin());
    config(['videocore.embed_secret' => str_repeat('s', 64)]);
    app()->instance(UsedInReferences::class, new class extends UsedInReferences
    {
        public function for(string $videoId): array
        {
            return [new UsedInReference('Spring sale', null, true)];
        }
    });

    Livewire::test(VideoPage::class, ['video' => $this->own->id])
        ->callAction('protection', ['require_signed_embed' => true]);

    $this->fake->assertNotCalled('updateVideo');
    expect($this->fake->video($this->own->id)->embed->requireSignedEmbed)->toBeFalse();
});

it('keeps the video id locked', function (): void {
    $this->actingAs(VideoCoreFixtures::admin());

    Livewire::test(VideoPage::class, ['video' => $this->own->id])
        ->set('video', $this->foreign->id);
})->throws(CannotUpdateLockedPropertyException::class);

it('answers 404 for a video the API does not know', function (): void {
    $this->actingAs(VideoCoreFixtures::admin());

    Livewire::test(VideoPage::class, ['video' => VideoCoreFixtures::VIDEO_ID])->assertNotFound();
});

it('answers 404 for an id that is not canonical', function (): void {
    $this->actingAs(VideoCoreFixtures::admin());

    Livewire::test(VideoPage::class, ['video' => strtoupper($this->own->id)])->assertNotFound();
});

/**
 * The notifications the page sent, as the notifications component would show them.
 *
 * @return Collection<string, Notification>
 */
function sentNotifications(): Collection
{
    app(NotificationMailbox::class)->flush();

    $component = new Notifications;
    $component->mount();
    $component->pullNotifications();

    return $component->notifications;
}

it('shows API field messages escaped in the notification', function (): void {
    $link = '<a href="https://evil.example">Click here</a>';
    $failure = new VideoCoreApiException(422, 'validation_failed', 'x', errors: ['title' => [$link]]);
    $page = new class extends VideoCorePage
    {
        public function show(ActionResult $result): bool
        {
            return $this->notifyResult($result);
        }
    };

    expect($page->show(ActionResult::fromFormFailure($failure, ['title'])))->toBeFalse();

    $notification = sentNotifications()->last();

    expect($notification)->toBeInstanceOf(Notification::class)
        ->and($notification->getBody())->toBe(e($link))
        ->and($notification->toHtml())->toContain('&lt;a href')->not->toContain('<a href')->not->toContain('&amp;lt;');
});

it('shows an unknown API reason as a generic one in the notification', function (): void {
    $this->actingAs(VideoCoreFixtures::admin());

    $page = Livewire::test(VideosPage::class);
    $this->fake->failNextWith(new VideoCoreApiException(409, '<a href="https://evil.example">x</a>', 'x'));
    $page->callAction(TestAction::make('archive')->table(ownRow()));

    $notification = sentNotifications()->last();

    expect($notification)->toBeInstanceOf(Notification::class)
        ->and($notification->getTitle())->toBe(e(__('videocore::videos.errors.generic', ['reason' => 'unknown', 'status' => 409])))
        ->and($notification->toHtml())->not->toContain('evil.example');
});
