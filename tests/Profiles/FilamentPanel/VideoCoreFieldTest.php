<?php

declare(strict_types=1);

use Core45\VideoCore\Attachment\AttachmentContext;
use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Enums\VideoState;
use Core45\VideoCore\Filament\Forms\VideoCoreField;
use Core45\VideoCore\Library\CurrentAccount;
use Core45\VideoCore\Mirror\VideoMirror;
use Core45\VideoCore\Testing\FakeVideoCoreApi;
use Core45\VideoCore\Tests\Feature\VideoCoreFixtures;
use Core45\VideoCore\Tests\Fixtures\Filament\VideoFieldForm;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

const FIELD_ACCOUNT = '0198c7a2-0000-7000-8000-0000000000ff';

beforeEach(function (): void {
    Http::preventStrayRequests();
    VideoCoreFixtures::configure();
    $this->fake = new FakeVideoCoreApi;
    app()->instance(VideoCoreApi::class, $this->fake);
    CurrentAccount::remember(FIELD_ACCOUNT);
    $this->actingAs(VideoCoreFixtures::admin());

    $mirror = VideoMirror::forAccount(FIELD_ACCOUNT);
    $this->ready = $this->fake->seedVideo(['title' => 'Ready lesson']);
    $this->other = $this->fake->seedVideo(['title' => 'Second lesson']);
    $this->protected = $this->fake->seedVideo(['title' => 'Protected lesson', 'embed' => ['require_signed_embed' => true]]);
    $this->failed = $this->fake->seedVideo(['title' => 'Broken upload', 'state' => VideoState::Failed]);

    foreach ([$this->ready, $this->other, $this->protected, $this->failed] as $video) {
        $mirror->applyItem($video);
    }
});

function fieldUrl(string $videoId, string $suffix = ''): string
{
    return VideoCoreFixtures::URL.'/embed/'.$videoId.$suffix;
}

it('hydrates and dehydrates two locales independently', function (): void {
    Livewire::test(VideoFieldForm::class, ['initial' => ['pl' => ['iframe' => fieldUrl($this->ready->id)], 'en' => ['iframe' => 'https://vimeo.com/123']]])
        ->assertSchemaStateSet(['pl.iframe' => fieldUrl($this->ready->id), 'en.iframe' => 'https://vimeo.com/123'])
        ->fillForm(['en' => ['iframe' => fieldUrl($this->other->id, '?vc_exp=1900000000&vc_sig='.str_repeat('ab', 32))]])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertSet('saved', [
            'pl' => ['iframe' => fieldUrl($this->ready->id)],
            'en' => ['iframe' => fieldUrl($this->other->id)],
        ]);
});

it('saves a pasted external URL unchanged and a cleared field as null', function (): void {
    Livewire::test(VideoFieldForm::class, ['initial' => ['pl' => ['iframe' => fieldUrl($this->ready->id)]]])
        ->fillForm(['pl' => ['iframe' => ''], 'en' => ['iframe' => 'https://www.youtube.com/embed/abc']])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertSet('saved', ['pl' => ['iframe' => null], 'en' => ['iframe' => 'https://www.youtube.com/embed/abc']]);
});

it('refuses a value that is not a URL', function (): void {
    Livewire::test(VideoFieldForm::class)
        ->fillForm(['pl' => ['iframe' => 'not a url']])
        ->call('save')
        ->assertHasFormErrors(['pl.iframe'])
        ->assertHasNoFormErrors(['en.iframe']);
});

it('refuses a video that cannot be stored, with the attachment message', function (): void {
    Livewire::test(VideoFieldForm::class)
        ->fillForm(['pl' => ['iframe' => fieldUrl($this->failed->id)]])
        ->call('save')
        ->assertHasFormErrors(['pl.iframe' => [__('videocore::attachment.failed')]]);
});

it('refuses a protected video in a public context and accepts it in a lesson', function (): void {
    Livewire::test(VideoFieldForm::class, ['lesson' => false])
        ->fillForm(['pl' => ['iframe' => fieldUrl($this->protected->id)]])
        ->call('save')
        ->assertHasFormErrors(['pl.iframe' => [__('videocore::attachment.protected_public')]]);

    Livewire::test(VideoFieldForm::class, ['lesson' => true])
        ->fillForm(['pl' => ['iframe' => fieldUrl($this->protected->id)]])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertSet('saved.pl.iframe', fieldUrl($this->protected->id));
});

it('makes the attached videos playable on the shop after saving', function (): void {
    $outcomes = VideoCoreField::afterStored(
        ['pl' => ['iframe' => fieldUrl($this->ready->id)], 'en' => ['iframe' => 'https://vimeo.com/1'], 'de' => ['iframe' => fieldUrl($this->other->id)]],
        'iframe',
        AttachmentContext::lesson(),
    );

    // Only the configured locales (pl, en) are read: the de value is not one of this shop's locales.
    expect(array_keys($outcomes))->toBe([$this->ready->id])
        ->and($outcomes[$this->ready->id]->ok)->toBeTrue()
        ->and(array_map(static fn ($rule): string => $rule->origin, $this->fake->listEmbedRules($this->ready->id)))->toBe(['https://shop.example']);
});

it('knows its context', function (): void {
    expect(VideoCoreField::make('video')->getAttachmentContext()->isLesson)->toBeFalse()
        ->and(VideoCoreField::make('video')->lesson()->getAttachmentContext()->isLesson)->toBeTrue()
        ->and(VideoCoreField::make('video')->lesson()->public()->getAttachmentContext()->isLesson)->toBeFalse();
});

it('sets only its own locale when a video is chosen in the picker', function (): void {
    Livewire::test(VideoFieldForm::class, ['initial' => ['en' => ['iframe' => 'https://vimeo.com/1']]])
        ->callAction(TestAction::make(VideoCoreField::PICKER_ACTION)->schemaComponent('pl.iframe'), ['mode' => 'library', 'video' => $this->ready->id])
        ->assertHasNoActionErrors()
        ->assertSchemaStateSet(['pl.iframe' => fieldUrl($this->ready->id), 'en.iframe' => 'https://vimeo.com/1']);
});

it('pastes a URL through the picker', function (): void {
    Livewire::test(VideoFieldForm::class)
        ->callAction(TestAction::make(VideoCoreField::PICKER_ACTION)->schemaComponent('en.iframe'), ['mode' => 'url', 'url' => 'https://vimeo.com/42'])
        ->assertHasNoActionErrors()
        ->assertSchemaStateSet(['en.iframe' => 'https://vimeo.com/42', 'pl.iframe' => null]);
});

it('does not offer an unselectable video and refuses it when forced', function (): void {
    Livewire::test(VideoFieldForm::class)
        ->callAction(TestAction::make(VideoCoreField::PICKER_ACTION)->schemaComponent('pl.iframe'), ['mode' => 'library', 'video' => $this->failed->id])
        ->assertHasActionErrors(['video'])
        ->assertSchemaStateSet(['pl.iframe' => null]);
});

it('refuses a video of another account chosen by its id', function (): void {
    $foreign = $this->fake->seedVideo(['title' => 'Foreign lesson']);
    VideoMirror::forAccount('0198c7a2-0000-7000-8000-0000000000aa')->applyItem($foreign);

    Livewire::test(VideoFieldForm::class)
        ->callAction(TestAction::make(VideoCoreField::PICKER_ACTION)->schemaComponent('pl.iframe'), ['mode' => 'library', 'video' => $foreign->id])
        ->assertHasActionErrors(['video'])
        ->assertSchemaStateSet(['pl.iframe' => null]);
});

it('offers no picker without videocore_access', function (): void {
    $this->actingAs(VideoCoreFixtures::admin(false));
    Gate::define('videocore_access', static fn (): bool => false);

    Livewire::test(VideoFieldForm::class)
        ->assertActionHidden(TestAction::make(VideoCoreField::PICKER_ACTION)->schemaComponent('pl.iframe'));
});

it('works inside an inline action form and keeps the state paths', function (): void {
    Livewire::test(VideoFieldForm::class)
        ->callAction('editPart', ['pl' => ['iframe' => fieldUrl($this->ready->id, '?t=1')], 'en' => ['iframe' => '']])
        ->assertHasNoActionErrors()
        ->assertSet('savedFromAction', ['pl' => fieldUrl($this->ready->id), 'en' => null]);
});

it('validates inside an inline action form', function (): void {
    Livewire::test(VideoFieldForm::class)
        ->callAction('editPart', ['pl' => ['iframe' => fieldUrl($this->failed->id)]])
        ->assertHasActionErrors(['pl.iframe'])
        ->assertSet('savedFromAction', []);
});

it('opens the picker from inside an inline action form', function (): void {
    Livewire::test(VideoFieldForm::class)
        ->mountAction('editPart')
        ->callAction(TestAction::make(VideoCoreField::PICKER_ACTION)->schemaComponent('pl.iframe'), ['mode' => 'library', 'video' => $this->other->id])
        ->assertHasNoActionErrors()
        ->callMountedAction()
        ->assertSet('savedFromAction', ['pl' => fieldUrl($this->other->id), 'en' => null]);
});

it('never saves a refused value, even when the host skips validation', function (): void {
    expect(VideoCoreField::make('iframe')->canonicalState(fieldUrl($this->failed->id)))->toBeNull()
        ->and(VideoCoreField::make('iframe')->canonicalState(fieldUrl($this->protected->id)))->toBeNull()
        ->and(VideoCoreField::make('iframe')->lesson()->canonicalState(fieldUrl($this->protected->id)))->toBe(fieldUrl($this->protected->id));
});
