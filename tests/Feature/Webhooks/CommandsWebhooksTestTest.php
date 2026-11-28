<?php

declare(strict_types=1);

use Core45\VideoCore\Api\Reason;
use Core45\VideoCore\Data\WebhookEndpoint;
use Core45\VideoCore\Library\CurrentAccount;
use Core45\VideoCore\Testing\FakeVideoCoreApi;
use Core45\VideoCore\Tests\Feature\Webhooks\WebhookCommandFixtures as Webhooks;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Sleep;

beforeEach(function (): void {
    Sleep::fake();
    config(['videocore.webhooks.enabled' => true, 'videocore.webhooks.secret' => 'vcwh_'.str_repeat('b', 48)]);
});

function whtRegisteredFake(): FakeVideoCoreApi
{
    $fake = Webhooks::fake();
    $fake->seedWebhookEndpoint(['url' => Webhooks::RECEIVER_URL]);

    return $fake;
}

function whtReceive(FakeVideoCoreApi $fake, string $outcome): void
{
    DB::table('videocore_webhook_events')->insert([
        'event_id' => $fake->lastWebhookTestEventId(),
        'event_type' => 'webhook.test',
        'outcome' => $outcome,
        'received_at' => now()->utc()->format('Y-m-d H:i:s'),
    ]);
}

it('succeeds when the receiver records the test event within the wait', function (): void {
    $fake = whtRegisteredFake();
    Sleep::whenFakingSleep(function () use ($fake): void {
        if (DB::table('videocore_webhook_events')->count() === 0) {
            whtReceive($fake, 'test');
        }
    });

    [$code, $output] = Webhooks::run('videocore:webhooks:test');

    expect($code)->toBe(0)->and($output)->toContain('Success')->and($output)->toContain((string) $fake->lastWebhookTestEventId());
    $fake->assertCalled('sendWebhookTest', 1);
});

it('waits at most twenty seconds and reports that nothing arrived', function (): void {
    $fake = whtRegisteredFake();

    [$code, $output] = Webhooks::run('videocore:webhooks:test');

    expect($code)->toBe(1)
        ->and($output)->toContain('did not accept the test event within 20 seconds')
        ->and($output)->toContain('has not tried to deliver the event yet');
    Sleep::assertSleptTimes(20);
});

it('gives a clear hint from the delivery log when the receiver rejected the signature', function (int $status, string $hint): void {
    $fake = whtRegisteredFake();
    Sleep::whenFakingSleep(function () use ($fake, $status): void {
        $fake->updateWebhookDelivery((string) $fake->lastWebhookTestEventId(), ['attempts' => 1, 'last_status_code' => $status]);
    });

    [$code, $output] = Webhooks::run('videocore:webhooks:test');

    expect($code)->toBe(1)->and($output)->toContain($hint);
})->with([
    '401' => [401, 'signature did not verify'],
    '404' => [404, 'switched off or has no secret'],
    '500' => [500, 'answered HTTP 500'],
]);

it('hints at a network problem from the delivery error class', function (): void {
    $fake = whtRegisteredFake();
    Sleep::whenFakingSleep(function () use ($fake): void {
        $fake->updateWebhookDelivery((string) $fake->lastWebhookTestEventId(), ['attempts' => 1, 'last_error_class' => 'connection_error']);
    });

    [$code, $output] = Webhooks::run('videocore:webhooks:test');

    expect($code)->toBe(1)->and($output)->toContain('could not connect to the shop');
});

it('reports an event that arrived but was not accepted as a test', function (): void {
    $fake = whtRegisteredFake();
    Sleep::whenFakingSleep(function () use ($fake): void {
        if (DB::table('videocore_webhook_events')->count() === 0) {
            whtReceive($fake, 'ignored');
        }
    });

    [$code, $output] = Webhooks::run('videocore:webhooks:test');

    expect($code)->toBe(1)->and($output)->toContain('recorded as "ignored"');
});

it('warns when the receiver here is switched off but still sends the test', function (): void {
    $fake = whtRegisteredFake();
    config(['videocore.webhooks.enabled' => false]);

    [$code, $output] = Webhooks::run('videocore:webhooks:test');

    expect($code)->toBe(1)->and($output)->toContain('switched off');
    $fake->assertCalled('sendWebhookTest', 1);
});

it('refuses when this shop is not registered', function (): void {
    $fake = Webhooks::fake();

    [$code, $output] = Webhooks::run('videocore:webhooks:test');

    expect($code)->toBe(1)->and($output)->toContain('not registered')->and($output)->toContain('videocore:webhooks:register');
    $fake->assertNotCalled('sendWebhookTest');
});

it('refuses a disabled endpoint with its reason and sends nothing', function (): void {
    $fake = Webhooks::fake();
    $fake->seedWebhookEndpoint(['url' => Webhooks::RECEIVER_URL, 'active' => false, 'disabled_reason' => WebhookEndpoint::DISABLED_SECRET_UNREADABLE]);

    [$code, $output] = Webhooks::run('videocore:webhooks:test');

    expect($code)->toBe(1)->and($output)->toContain('disabled')->and($output)->toContain('rotate');
    $fake->assertNotCalled('sendWebhookTest');
});

it('says when to retry after the action rate limit', function (): void {
    $fake = whtRegisteredFake();
    $fake->failMethodWithReason('sendWebhookTest', Reason::WebhookActionRateLimited, retryAfterSeconds: 30);

    [$code, $output] = Webhooks::run('videocore:webhooks:test');

    expect($code)->toBe(1)->and($output)->toContain('Try again in 30 seconds')->and($output)->not->toContain('Waiting');
    Sleep::assertNeverSlept();
});

it('says a disabled endpoint was refused by VideoCore itself', function (): void {
    $fake = whtRegisteredFake();
    $fake->failMethodWithReason('sendWebhookTest', Reason::WebhookEndpointInactive);

    [$code, $output] = Webhooks::run('videocore:webhooks:test');

    expect($code)->toBe(1)->and($output)->toContain('Reactivate it');
});

it('turns an unreachable VideoCore into one plain sentence', function (): void {
    Webhooks::fake()->failNextAsUnavailable();

    [$code, $output] = Webhooks::run('videocore:webhooks:test');

    expect($code)->toBe(1)->and($output)->toContain('could not be reached')->and($output)->not->toContain('Stack trace');
});

it('says how to fix a key without the ability', function (): void {
    Webhooks::fake(withAbility: false);

    [$code, $output] = Webhooks::run('videocore:webhooks:test');

    expect($code)->toBe(1)->and($output)->toContain('webhooks:manage');
});

it('keeps waiting while the receiver is still processing the event and then succeeds', function (): void {
    $fake = whtRegisteredFake();
    $sleeps = 0;
    Sleep::whenFakingSleep(function () use ($fake, &$sleeps): void {
        $sleeps++;

        if ($sleeps === 1) {
            whtReceive($fake, 'pending');
        }

        if ($sleeps === 3) {
            DB::table('videocore_webhook_events')->where('event_id', $fake->lastWebhookTestEventId())->update(['outcome' => 'test']);
        }
    });

    [$code, $output] = Webhooks::run('videocore:webhooks:test');

    expect($code)->toBe(0)->and($output)->toContain('Success');
});

it('reports an event that stays pending until the wait ends', function (): void {
    $fake = whtRegisteredFake();
    Sleep::whenFakingSleep(function () use ($fake): void {
        if (DB::table('videocore_webhook_events')->count() === 0) {
            whtReceive($fake, 'pending');
        }
    });

    [$code, $output] = Webhooks::run('videocore:webhooks:test');

    expect($code)->toBe(1)->and($output)->toContain('did not finish processing');
});

it('makes the account known to the receiver before the test event is sent', function (): void {
    $fake = whtRegisteredFake();

    Webhooks::run('videocore:webhooks:test');

    expect(CurrentAccount::lastKnown())->toBe('0198c7a2-0000-7000-8000-0000000000ff');
    $fake->assertCalled('account', 1);
});

it('explains the delivery error classes that are not network faults of the shop', function (string $errorClass, string $hint): void {
    $fake = whtRegisteredFake();
    Sleep::whenFakingSleep(function () use ($fake, $errorClass): void {
        $fake->updateWebhookDelivery((string) $fake->lastWebhookTestEventId(), ['attempts' => 1, 'last_error_class' => $errorClass]);
    });

    [$code, $output] = Webhooks::run('videocore:webhooks:test');

    expect($code)->toBe(1)
        ->and($output)->toContain($hint)
        ->and($output)->not->toContain('has not managed a delivery attempt yet');
})->with([
    'dns_error' => ['dns_error', 'could not resolve the shop host name'],
    'internal_error' => ['internal_error', 'failed inside VideoCore'],
    'worker_lost' => ['worker_lost', 'worker stopped during the attempt'],
    'secret_unreadable' => ['secret_unreadable', 'could not read the signing secret'],
]);
