<?php

declare(strict_types=1);

use Core45\VideoCore\Attachment\AttachmentContext;
use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Enums\EmbedSizing;
use Core45\VideoCore\Enums\PathMode;
use Core45\VideoCore\Library\CurrentAccount;
use Core45\VideoCore\Library\PosterRedirect;
use Core45\VideoCore\Mirror\VideoMirror;
use Core45\VideoCore\Models\VideoCoreVideo;
use Core45\VideoCore\Picker\PickerSearch;
use Core45\VideoCore\Testing\FakeVideoCoreApi;
use Core45\VideoCore\Tests\Feature\VideoCoreFixtures;
use Core45\VideoCore\Tests\Fixtures\Models\Product;
use Core45\VideoCore\Uploads\UploadCompletion;
use Core45\VideoCore\Uploads\UploadTickets;
use Core45\VideoCore\Videos\ActionStatus;
use Core45\VideoCore\Videos\EmbedRules;
use Core45\VideoCore\Videos\VideoEditor;
use Core45\VideoCore\Videos\VideoLifecycle;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

const OTHER_ACCOUNT = '0198c7a2-0000-7000-8000-00000000aaaa';

beforeEach(function (): void {
    VideoCoreFixtures::configure();
    $this->api = new FakeVideoCoreApi;
    $this->app->instance(VideoCoreApi::class, $this->api);
    $this->accountId = $this->api->account()->accountId;
    CurrentAccount::remember($this->accountId);
});

/**
 * A video that exists only in another account: VideoCore does not know it under this shop's key, and the
 * local mirror holds it under the other account id (left over from a key change).
 */
function videoOfAnotherAccount(): string
{
    $fake = new FakeVideoCoreApi;
    $video = $fake->seedVideo(['title' => 'Not ours']);
    VideoMirror::forAccount(OTHER_ACCOUNT)->applyItem($video);

    return $video->id;
}

describe('authorization', function (): void {
    it('refuses every write to a user without videocore_manage', function (Closure $call): void {
        $this->actingAs(VideoCoreFixtures::admin(manage: false));
        $video = $this->api->seedVideo();

        expect(fn () => $call($video->id))->toThrow(AuthorizationException::class);
        $this->api->assertNotCalled('updateVideo');
    })->with([
        'details' => [fn (string $id) => resolve(VideoEditor::class)->updateDetails($id, 'New', null)],
        'player' => [fn (string $id) => resolve(VideoEditor::class)->updatePlayerOptions($id, EmbedSizing::Responsive, 640, 360, false, false, false)],
        'protection' => [fn (string $id) => resolve(VideoEditor::class)->setProtection($id, false)],
        'add rule' => [fn (string $id) => resolve(EmbedRules::class)->add($id, 'https://shop.example', PathMode::Off, null)],
        'remove rule' => [fn (string $id) => resolve(EmbedRules::class)->remove($id, (string) Str::uuid())],
        'shop origins' => [fn (string $id) => resolve(EmbedRules::class)->addShopOrigins($id)],
        'reprocess' => [fn (string $id) => resolve(VideoLifecycle::class)->reprocess($id)],
        'archive' => [fn (string $id) => resolve(VideoLifecycle::class)->archive($id)],
        'delete' => [fn (string $id) => resolve(VideoLifecycle::class)->delete($id)],
        'upload ticket' => [fn (string $id) => resolve(UploadTickets::class)->create('https://shop.example', true, '1', null, null)],
        'upload completed' => [fn (string $id) => resolve(UploadCompletion::class)->complete($id, '1')],
    ]);

    it('refuses the reads to a user without videocore_access', function (Closure $call): void {
        $this->actingAs(VideoCoreFixtures::admin());
        Gate::define('videocore_access', fn (): bool => false);

        expect(fn () => $call())->toThrow(AuthorizationException::class);
    })->with([
        'poster' => [fn () => resolve(PosterRedirect::class)->resolve(VideoCoreFixtures::VIDEO_ID, 1)],
        'picker' => [fn () => resolve(PickerSearch::class)->respond(AttachmentContext::lesson(), '', null, null, 1)],
    ]);

    it('refuses a guest', function (): void {
        VideoCoreFixtures::grantAdminPermissions();
        Gate::define('videocore_manage', fn ($user): bool => $user !== null);

        resolve(VideoEditor::class)->updateDetails($this->api->seedVideo()->id, 'New', null);
    })->throws(AuthorizationException::class);
});

describe('account scoping', function (): void {
    beforeEach(function (): void {
        $this->actingAs(VideoCoreFixtures::admin());
    });

    it('refuses to change a video of another account and leaves its mirror row alone', function (Closure $call): void {
        $foreign = videoOfAnotherAccount();

        $result = $call($foreign);

        expect($result->status)->toBe(ActionStatus::Refused)
            ->and($result->message)->toBe(__('videocore::videos.errors.video_not_found'))
            ->and(VideoCoreVideo::query()->forAccount(OTHER_ACCOUNT)->where('video_id', $foreign)->value('title'))->toBe('Not ours')
            ->and(VideoCoreVideo::query()->forAccount($this->accountId)->where('video_id', $foreign)->exists())->toBeFalse();
    })->with([
        'details' => [fn (string $id) => resolve(VideoEditor::class)->updateDetails($id, 'Taken over', null)],
        'protection' => [fn (string $id) => resolve(VideoEditor::class)->setProtection($id, false)],
        'add rule' => [fn (string $id) => resolve(EmbedRules::class)->add($id, 'https://shop.example', PathMode::Off, null)],
        'reprocess' => [fn (string $id) => resolve(VideoLifecycle::class)->reprocess($id)],
        'archive' => [fn (string $id) => resolve(VideoLifecycle::class)->archive($id)],
        'delete' => [fn (string $id) => resolve(VideoLifecycle::class)->delete($id)],
    ]);

    it('refuses an id that is not a canonical video id without calling the API', function (): void {
        $result = resolve(VideoEditor::class)->updateDetails('../../videos', 'x', null);

        expect($result->status)->toBe(ActionStatus::Refused);
        $this->api->assertNotCalled('updateVideo');
    });

    it('refuses an upload id that is not a canonical video id without calling the API', function (string $id): void {
        $completion = resolve(UploadCompletion::class)->complete($id, '1');
        $ticket = resolve(UploadTickets::class)->create('https://shop.example', true, '1', null, $id);

        expect($completion->isRefused())->toBeTrue()
            ->and($completion->refusal?->reasonKey)->toBe('video_not_found')
            ->and($completion->refusal?->status)->toBe(404)
            ->and($ticket->isRefused())->toBeTrue()
            ->and($ticket->refusal?->reasonKey)->toBe('validation_failed')
            ->and($ticket->refusal?->status)->toBe(422);
        $this->api->assertNotCalled('getVideo');
        $this->api->assertNotCalled('createUploadTicket');
    })->with([
        'path' => ['../../videos'],
        'upper case' => ['0198C7A2-0000-7000-8000-000000000001'],
        'trailing newline' => ["0198c7a2-0000-7000-8000-000000000001\n"],
        'empty' => [''],
    ]);

    it('does not mirror an upload completion for a video of another account', function (): void {
        $foreign = videoOfAnotherAccount();

        $outcome = resolve(UploadCompletion::class)->complete($foreign, '1');

        expect($outcome->isRefused())->toBeTrue()
            ->and($outcome->refusal?->status)->toBe(404)
            ->and(VideoCoreVideo::query()->forAccount($this->accountId)->count())->toBe(0);
    });

    it('answers "not found" for the poster of a video of another account', function (): void {
        expect(resolve(PosterRedirect::class)->resolve(videoOfAnotherAccount(), 1))->toBe(PosterRedirect::NOT_FOUND);
        $this->api->assertNotCalled('posterUrl');
    });

    it('shows only the current account in the picker', function (): void {
        $foreign = videoOfAnotherAccount();
        $ours = $this->api->seedVideo(['title' => 'Ours']);
        VideoMirror::forAccount($this->accountId)->applyItem($ours);

        $page = resolve(PickerSearch::class)->respond(AttachmentContext::lesson(), '', null, null, 1);
        $byId = resolve(PickerSearch::class)->respond(AttachmentContext::lesson(), $foreign, null, null, 1);

        expect(array_column($page['data'], 'id'))->toBe([$ours->id])
            ->and($byId['total'])->toBe(0);
    });
});

describe('results', function (): void {
    beforeEach(function (): void {
        $this->actingAs(VideoCoreFixtures::admin());
    });

    it('saves the details through the API and the mirror', function (): void {
        $video = $this->api->seedVideo(['title' => 'Old']);

        $result = resolve(VideoEditor::class)->updateDetails($video->id, '  New title  ', '');

        expect($result->isSuccess())->toBeTrue()
            ->and($this->api->video($video->id)->title)->toBe('New title')
            ->and($this->api->video($video->id)->description)->toBeNull()
            ->and(VideoCoreVideo::query()->forAccount($this->accountId)->where('video_id', $video->id)->value('title'))->toBe('New title');
    });

    it('refuses a blank title and a malformed origin as local validation', function (): void {
        $video = $this->api->seedVideo();

        $title = resolve(VideoEditor::class)->updateDetails($video->id, '   ', null);
        $origin = resolve(EmbedRules::class)->add($video->id, 'http://shop.example/path', PathMode::Off, null);
        $path = resolve(EmbedRules::class)->add($video->id, 'https://shop.example', PathMode::Prefix, 'no-slash');

        expect($title->status)->toBe(ActionStatus::Invalid)
            ->and($title->isLocalValidation)->toBeTrue()
            ->and(array_keys($title->errors))->toBe(['title'])
            ->and(array_keys($origin->errors))->toBe(['origin'])
            ->and(array_keys($path->errors))->toBe(['path_rule']);
        $this->api->assertNotCalled('updateVideo');
        $this->api->assertNotCalled('addEmbedRule');
    });

    it('refuses protection while the video is used on public content', function (): void {
        config(['videocore.embed_secret' => 'vcsk_service_test_secret_0123456789abcdef', 'videocore.library.used_in_cache_seconds' => 0]);
        $video = $this->api->seedVideo();
        $product = Product::query()->create();
        $product->translateOrNew('pl')->fill(['name' => 'Mat', 'video' => VideoCoreFixtures::URL.'/embed/'.$video->id]);
        $product->save();

        $result = resolve(VideoEditor::class)->setProtection($video->id, true);

        expect($result->status)->toBe(ActionStatus::Refused)
            ->and($result->message)->toContain('Mat');
        $this->api->assertNotCalled('updateVideo');
    });

    it('counts an archive retry after a lost answer as success', function (): void {
        $video = $this->api->seedVideo();
        $this->api->archiveVideo($video->id);

        expect(resolve(VideoLifecycle::class)->archive($video->id)->isSuccess())->toBeTrue();
    });

    it('creates an upload ticket only for an https page origin', function (): void {
        config(['videocore.url' => FakeVideoCoreApi::BASE_URL]);
        $refused = resolve(UploadTickets::class)->create(null, false, '1', 'Clip', null);
        $created = resolve(UploadTickets::class)->create('https://shop.example', true, '1', 'Clip', null);

        expect($refused->refusal?->reasonKey)->toBe('not_https')
            ->and($created->refusal?->reasonKey)->toBeNull()
            ->and($created->data)->toHaveKeys(['ticket_id', 'widget_url', 'videocore_origin', 'expires_at']);
    });
});
