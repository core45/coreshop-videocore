<?php

declare(strict_types=1);

use Core45\VideoCore\Data\WebhookEndpoint;
use Core45\VideoCore\Tests\Feature\Webhooks\WebhookCommandFixtures as Webhooks;

it('says so when the account has no endpoints', function (): void {
    Webhooks::fake();

    [$code, $output] = Webhooks::run('videocore:webhooks:status');

    expect($code)->toBe(0)->and($output)->toContain('No webhook endpoints are registered')->and($output)->toContain('videocore:webhooks:register');
});

it('lists the endpoints with state, events, last success and failures, and marks this shop', function (): void {
    $fake = Webhooks::fake();
    $own = $fake->seedWebhookEndpoint(['url' => Webhooks::RECEIVER_URL, 'consecutive_failures' => 2]);
    $fake->seedWebhookDelivery($own->id, ['status' => 'failed', 'succeeded_at' => null, 'last_status_code' => 500, 'event_type' => 'video.failed']);
    $fake->seedWebhookDelivery($own->id, ['succeeded_at' => '2026-11-22T14:03:10Z']);
    $fake->seedWebhookEndpoint(['url' => 'https://other.example/hook', 'events' => ['video.ready'], 'active' => false, 'disabled_reason' => WebhookEndpoint::DISABLED_SECRET_UNREADABLE, 'consecutive_failures' => 15]);

    [$code, $output] = Webhooks::run('videocore:webhooks:status');

    expect($code)->toBe(0)
        ->and($output)->toContain(Webhooks::RECEIVER_URL.' (this shop)')
        ->and($output)->toContain('all')
        ->and($output)->toContain('active')
        ->and($output)->toContain('2026-11-22')
        ->and($output)->toContain('https://other.example/hook')
        ->and($output)->toContain('video.ready')
        ->and($output)->toContain('disabled: VideoCore could not read its signing secret')
        ->and($output)->toContain('update VIDEOCORE_WEBHOOK_SECRET')
        ->and($output)->toContain('then reactivate the endpoint in VideoCore')
        ->and($output)->toContain('none recently')
        ->and($output)->toContain('15');
});

it('shows only the last ten deliveries of this shop endpoint, newest first', function (): void {
    $fake = Webhooks::fake();
    $own = $fake->seedWebhookEndpoint(['url' => Webhooks::RECEIVER_URL]);

    foreach (range(1, 12) as $number) {
        $fake->seedWebhookDelivery($own->id, ['event_type' => 'video.ready', 'attempts' => $number]);
    }

    [, $output] = Webhooks::run('videocore:webhooks:status');
    $afterHeading = substr($output, (int) strpos($output, 'Latest deliveries'));

    expect($afterHeading)->toContain('Latest deliveries to this shop')
        ->and(substr_count($afterHeading, 'video.ready'))->toBe(10);
});

it('warns when no endpoint has this shop address', function (): void {
    $fake = Webhooks::fake();
    $fake->seedWebhookEndpoint(['url' => 'https://other.example/hook']);

    [$code, $output] = Webhooks::run('videocore:webhooks:status');

    expect($code)->toBe(0)->and($output)->toContain('None of these endpoints has this shop');
});

it('says how to fix a key without the ability', function (): void {
    Webhooks::fake(withAbility: false);

    [$code, $output] = Webhooks::run('videocore:webhooks:status');

    expect($code)->toBe(1)->and($output)->toContain('webhooks:manage')->and($output)->toContain('VIDEOCORE_API_KEY');
});

it('turns an unreachable VideoCore into one plain sentence', function (): void {
    Webhooks::fake()->failNextAsUnavailable();

    [$code, $output] = Webhooks::run('videocore:webhooks:status');

    expect($code)->toBe(1)->and($output)->toContain('could not be reached')->and($output)->not->toContain('Stack trace');
});

it('escapes the endpoint address supplied by the API', function (): void {
    $fake = Webhooks::fake();
    $fake->seedWebhookEndpoint(['url' => 'https://evil.example/<fg=red>boom</>']);

    [, $output] = Webhooks::run('videocore:webhooks:status');

    expect($output)->toContain('<fg=red>boom</>');
});

it('shows whether the receiver here is on', function (): void {
    Webhooks::fake();
    config(['videocore.webhooks.enabled' => true, 'videocore.webhooks.secret' => 'vcwh_'.str_repeat('a', 48)]);

    [, $output] = Webhooks::run('videocore:webhooks:status');

    expect($output)->toContain('Receiver here: enabled, secret set')->and($output)->not->toContain(str_repeat('a', 48));
});
