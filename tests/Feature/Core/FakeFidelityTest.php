<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Core45\VideoCore\Api\Reason;
use Core45\VideoCore\Enums\PathMode;
use Core45\VideoCore\Enums\VideoState;
use Core45\VideoCore\Exceptions\VideoCoreApiException;
use Core45\VideoCore\Testing\FakeVideoCoreApi;

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

/**
 * @return string the reason of the API error the call raised
 */
function fidelityReason(Closure $call): string
{
    try {
        $call();
    } catch (VideoCoreApiException $exception) {
        return $exception->reason;
    }

    throw new RuntimeException('Expected a VideoCoreApiException.');
}

const FIDELITY_ADMIN = 'https://admin.shop.example';

it('refuses to reprocess a deleted video with already_deleted', function (): void {
    $fake = new FakeVideoCoreApi;
    $video = $fake->seedVideo(['state' => 'failed']);
    $fake->deleteVideo($video->id);

    expect(fidelityReason(fn () => $fake->reprocessVideo($video->id)))->toBe(Reason::AlreadyDeleted);
});

it('seeds null duration, size and processing time for every state that was never published', function (string $state): void {
    $video = (new FakeVideoCoreApi)->seedVideo(['state' => $state]);

    expect($video->durationSeconds)->toBeNull()
        ->and($video->width)->toBeNull()
        ->and($video->height)->toBeNull()
        ->and($video->lastProcessedAt)->toBeNull();
})->with(['uploading', 'validating', 'queued', 'processing', 'failed']);

it('seeds duration, size and processing time for published states and lets the caller override', function (): void {
    $fake = new FakeVideoCoreApi;

    foreach (['ready', 'archived', 'deleted'] as $state) {
        $video = $fake->seedVideo(['state' => $state]);

        expect($video->durationSeconds)->toBe(120.5)
            ->and($video->width)->toBe(1920)
            ->and($video->lastProcessedAt)->not->toBeNull();
    }

    $failed = $fake->seedVideo(['state' => 'failed', 'duration_seconds' => 9.5, 'width' => 640, 'height' => 360]);

    expect($failed->durationSeconds)->toBe(9.5)->and($failed->width)->toBe(640);
});

it('accepts a resume ticket only for an upload this key opened', function (): void {
    $fake = new FakeVideoCoreApi;
    $mine = $fake->seedVideo(['state' => 'uploading']);
    $other = $fake->seedVideo(['state' => 'uploading', 'upload_opened_by_key' => false]);

    expect($fake->createUploadTicket(FIDELITY_ADMIN, resumeVideoId: $mine->id)->resumeVideoId)->toBe($mine->id)
        ->and(fidelityReason(fn () => $fake->createUploadTicket(FIDELITY_ADMIN, resumeVideoId: $other->id)))->toBe(Reason::UploadNotResumable);
});

it('refuses a new ticket but issues a resume ticket on a billing-inactive account', function (): void {
    $fake = (new FakeVideoCoreApi)->seedAccount(['entitlement' => ['state' => 'billing_inactive'], 'uploads_allowed' => false]);
    $mine = $fake->seedVideo(['state' => 'uploading']);
    $other = $fake->seedVideo(['state' => 'uploading', 'upload_opened_by_key' => false]);

    expect(fidelityReason(fn () => $fake->createUploadTicket(FIDELITY_ADMIN)))->toBe(Reason::BillingInactive)
        ->and($fake->createUploadTicket(FIDELITY_ADMIN, resumeVideoId: $mine->id)->resumeVideoId)->toBe($mine->id)
        ->and(fidelityReason(fn () => $fake->createUploadTicket(FIDELITY_ADMIN, resumeVideoId: $other->id)))->toBe(Reason::UploadNotResumable);
});

it('expires an open ticket after 300 seconds and counts only unexpired ones', function (): void {
    CarbonImmutable::setTestNow('2026-11-22T10:00:00Z');
    $fake = new FakeVideoCoreApi;

    $ticket = $fake->createUploadTicket(FIDELITY_ADMIN);
    $fake->seedOpenTickets(9);

    expect($ticket->expiresAt->toIso8601ZuluString())->toBe('2026-11-22T10:05:00Z')
        ->and(fidelityReason(fn () => $fake->createUploadTicket(FIDELITY_ADMIN)))->toBe(Reason::TooManyOpenTickets);

    CarbonImmutable::setTestNow('2026-11-22T10:05:01Z');

    expect($fake->createUploadTicket(FIDELITY_ADMIN)->ticketId)->not->toBe('');
});

it('limits the account to 20 open tickets across keys', function (): void {
    $fake = new FakeVideoCoreApi;
    $fake->seedOpenTickets(20, ofAnotherKey: true);

    expect(fidelityReason(fn () => $fake->createUploadTicket(FIDELITY_ADMIN)))->toBe(Reason::TooManyOpenTickets);

    $perKey = new FakeVideoCoreApi;
    $perKey->seedOpenTickets(10, ofAnotherKey: true);

    expect($perKey->createUploadTicket(FIDELITY_ADMIN)->ticketId)->not->toBe('');
});

it('throws InvalidArgumentException before any call for every client guard', function (Closure $call): void {
    $fake = new FakeVideoCoreApi;
    $video = $fake->seedVideo();
    $fake->failNextAsUnavailable();

    expect(fn () => $call($fake, $video->id))->toThrow(InvalidArgumentException::class);

    $fake->assertNothingCalled();
})->with([
    'unknown state filter' => [fn (FakeVideoCoreApi $fake, string $id) => $fake->listVideos(state: VideoState::Unknown)],
    'unknown path mode' => [fn (FakeVideoCoreApi $fake, string $id) => $fake->addEmbedRule($id, 'https://shop.example', PathMode::Unknown)],
    'empty patch' => [fn (FakeVideoCoreApi $fake, string $id) => $fake->updateVideo($id, [])],
    'empty embed' => [fn (FakeVideoCoreApi $fake, string $id) => $fake->updateVideo($id, ['embed' => []])],
]);

it('normalises a seeded rule origin so a duplicate collides', function (): void {
    $fake = new FakeVideoCoreApi;
    $video = $fake->seedVideo();

    $rule = $fake->seedRule($video->id, 'https://Shop.Example:443/');

    expect($rule->origin)->toBe('https://shop.example')
        ->and(fidelityReason(fn () => $fake->addEmbedRule($video->id, 'https://shop.example')))->toBe(Reason::EmbedRuleExists);
});

it('carries the contract retry-after on rate limit failures', function (): void {
    $fake = new FakeVideoCoreApi;
    $fake->failNextWithReason(Reason::RateLimited)->failNextWithReason(Reason::RateLimiterUnavailable)->failNextWithReason(Reason::Maintenance);
    $seconds = [];

    foreach (range(1, 3) as $ignored) {
        try {
            $fake->account();
        } catch (VideoCoreApiException $exception) {
            $seconds[] = $exception->retryAfterSeconds;
        }
    }

    expect($seconds)->toBe([60, 5, null]);
});

it('can return a cursor together with a full last page', function (): void {
    $fake = new FakeVideoCoreApi;
    $fake->seedVideo();
    $fake->seedVideo();

    expect($fake->listVideos(limit: 2)->nextCursor)->toBeNull();

    $fake->withCursorOnFullLastPage();
    $first = $fake->listVideos(limit: 2);
    $trailing = $fake->listVideos(limit: 2, cursor: $first->nextCursor);

    expect($first->nextCursor)->not->toBeNull()
        ->and($first->items)->toHaveCount(2)
        ->and($trailing->items)->toBe([])
        ->and($trailing->nextCursor)->toBeNull();
});
