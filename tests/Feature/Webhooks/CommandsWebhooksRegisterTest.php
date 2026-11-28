<?php

declare(strict_types=1);

use Core45\VideoCore\Api\Reason;
use Core45\VideoCore\Data\SubscribableWebhookEvents;
use Core45\VideoCore\Data\WebhookEndpoint;
use Core45\VideoCore\Library\CurrentAccount;
use Core45\VideoCore\Tests\Feature\Webhooks\WebhookCommandFixtures as Webhooks;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Route;

it('registers the receiver for every subscribable event and prints the secret once with the env lines', function (): void {
    $fake = Webhooks::fake();
    $log = Webhooks::captureLog();

    [$code, $output] = Webhooks::run('videocore:webhooks:register');

    $endpoint = $fake->webhookEndpoints()[0];
    $secret = $fake->webhookSecretOf($endpoint->id);

    expect($code)->toBe(0)
        ->and($endpoint->url)->toBe(Webhooks::RECEIVER_URL)
        ->and($endpoint->events)->toBe(SubscribableWebhookEvents::all())
        ->and($endpoint->events)->not->toContain('webhook.test')
        ->and($output)->toContain("VIDEOCORE_WEBHOOKS_ENABLED=true\n")
        ->and($output)->toContain("VIDEOCORE_WEBHOOK_SECRET={$secret}\n")
        ->and(substr_count($output, $secret))->toBe(1)
        ->and($output)->not->toContain('VIDEOCORE_WEBHOOK_PREVIOUS_SECRET')
        ->and($output)->toContain('never edits')
        ->and(implode("\n", $log->getArrayCopy()))->not->toContain($secret);
});

it('refuses a receiver address that is not https outside local and testing', function (): void {
    $fake = Webhooks::fake();
    config(['app.url' => 'http://shop.example']);
    app()->detectEnvironment(static fn (): string => 'production');

    [$code, $output] = Webhooks::run('videocore:webhooks:register');

    expect($code)->toBe(1)
        ->and($output)->toContain('is not https')
        ->and($output)->toContain('APP_URL');
    $fake->assertNothingCalled();
});

it('lets VideoCore refuse a non https address in the testing environment and says so plainly', function (): void {
    $fake = Webhooks::fake();
    config(['app.url' => 'http://shop.example']);

    [$code, $output] = Webhooks::run('videocore:webhooks:register');

    expect($code)->toBe(1)
        ->and($output)->toContain('it is not https')
        ->and($fake->webhookEndpoints())->toBe([]);
});

it('refuses when the receiver route is unknown', function (): void {
    $fake = Webhooks::fake();
    Route::setRoutes(new RouteCollection);

    [$code, $output] = Webhooks::run('videocore:webhooks:register');

    expect($code)->toBe(1)->and($output)->toContain('receiver route');
    $fake->assertNothingCalled();
});

it('refuses without a public shop url', function (): void {
    $fake = Webhooks::fake();
    config(['app.url' => '']);

    [$code, $output] = Webhooks::run('videocore:webhooks:register');

    expect($code)->toBe(1)->and($output)->toContain('APP_URL');
    $fake->assertNothingCalled();
});

it('says how to fix a key that lacks the webhooks:manage ability and creates nothing', function (): void {
    $fake = Webhooks::fake(withAbility: false);

    [$code, $output] = Webhooks::run('videocore:webhooks:register');

    expect($code)->toBe(1)
        ->and($output)->toContain('webhooks:manage')
        ->and($output)->toContain('VIDEOCORE_API_KEY');
    $fake->assertNotCalled('createWebhookEndpoint');
    $fake->assertNotCalled('listWebhookEndpoints');
});

it('does nothing and says so when the address is already registered', function (): void {
    $fake = Webhooks::fake();
    $existing = $fake->seedWebhookEndpoint(['url' => Webhooks::RECEIVER_URL]);

    [$code, $output] = Webhooks::run('videocore:webhooks:register');

    expect($code)->toBe(0)
        ->and($output)->toContain('already registered')
        ->and($output)->toContain($existing->secretHint)
        ->and($output)->toContain('--rotate')
        ->and($output)->not->toContain('VIDEOCORE_WEBHOOK_SECRET=')
        ->and($fake->webhookEndpoints())->toHaveCount(1);
    $fake->assertNotCalled('createWebhookEndpoint');
    $fake->assertNotCalled('rotateWebhookSecret');
});

it('warns when the already registered endpoint is disabled', function (): void {
    $fake = Webhooks::fake();
    $fake->seedWebhookEndpoint(['url' => Webhooks::RECEIVER_URL, 'active' => false, 'disabled_reason' => WebhookEndpoint::DISABLED_SECRET_UNREADABLE]);

    [$code, $output] = Webhooks::run('videocore:webhooks:register');

    expect($code)->toBe(0)->and($output)->toContain('disabled')->and($output)->toContain('rotate');
});

it('rotates the secret of the existing endpoint with --rotate and explains the switch', function (): void {
    $fake = Webhooks::fake();
    $existing = $fake->seedWebhookEndpoint(['url' => Webhooks::RECEIVER_URL]);
    $old = $fake->webhookSecretOf($existing->id);
    $log = Webhooks::captureLog();

    [$code, $output] = Webhooks::run('videocore:webhooks:register', ['--rotate' => true]);

    $new = $fake->webhookSecretOf($existing->id);

    expect($code)->toBe(0)
        ->and($new)->not->toBe($old)
        ->and($fake->webhookEndpoints())->toHaveCount(1)
        ->and($output)->toContain("VIDEOCORE_WEBHOOK_SECRET={$new}\n")
        ->and(substr_count($output, $new))->toBe(1)
        ->and($output)->not->toContain($old)
        ->and($output)->toContain('VIDEOCORE_WEBHOOK_PREVIOUS_SECRET')
        ->and($output)->toContain('stopped signing with the old secret')
        ->and(implode("\n", $log->getArrayCopy()))->not->toContain($new);
    $fake->assertNotCalled('createWebhookEndpoint');
});

it('has nothing to rotate when no endpoint has the address', function (): void {
    $fake = Webhooks::fake();
    $fake->seedWebhookEndpoint(['url' => 'https://other.example/hook']);

    [$code, $output] = Webhooks::run('videocore:webhooks:register', ['--rotate' => true]);

    expect($code)->toBe(1)->and($output)->toContain('no secret to rotate');
    $fake->assertNotCalled('rotateWebhookSecret');
    $fake->assertNotCalled('createWebhookEndpoint');
});

it('turns an unreachable VideoCore into one plain sentence', function (): void {
    Webhooks::fake()->failNextAsUnavailable('curl error 28 at /vendor/guzzle/Handler.php:42');

    [$code, $output] = Webhooks::run('videocore:webhooks:register');

    expect($code)->toBe(1)
        ->and($output)->toContain('could not be reached')
        ->and($output)->not->toContain('curl error')
        ->and($output)->not->toContain('Stack trace')
        ->and($output)->not->toContain('.php');
});

it('turns a missing configuration into one plain sentence', function (): void {
    Webhooks::fake()->failNextAsNotConfigured();

    [$code, $output] = Webhooks::run('videocore:webhooks:register');

    expect($code)->toBe(1)->and($output)->toContain('VIDEOCORE_URL');
});

it('says when to retry after a rate limit', function (): void {
    Webhooks::fake()->failMethodWithReason('createWebhookEndpoint', Reason::RateLimited, retryAfterSeconds: 42);

    [$code, $output] = Webhooks::run('videocore:webhooks:register');

    expect($code)->toBe(1)->and($output)->toContain('42 seconds');
});

it('says when the account has reached the endpoint limit', function (): void {
    $fake = Webhooks::fake();

    foreach (range(1, 10) as $number) {
        $fake->seedWebhookEndpoint(['url' => 'https://other.example/hook-'.$number]);
    }

    [$code, $output] = Webhooks::run('videocore:webhooks:register');

    expect($code)->toBe(1)->and($output)->toContain('maximum number of webhook endpoints');
});

it('escapes API supplied text so it cannot inject console markup', function (): void {
    Webhooks::fake()->failNextWithReason('strange<info>reason', status: 418);

    [$code, $output] = Webhooks::run('videocore:webhooks:register');

    expect($code)->toBe(1)->and($output)->toContain('strange<info>reason');
});

it('makes the account known to the receiver', function (): void {
    Webhooks::fake();

    Webhooks::run('videocore:webhooks:register');

    expect(CurrentAccount::lastKnown())->toBe('0198c7a2-0000-7000-8000-0000000000ff');
});

it('says a refused host may simply not resolve, because webhook_url_not_public is the one answer for every unusable host', function (): void {
    Webhooks::fake()->failMethodWithReason('createWebhookEndpoint', Reason::WebhookUrlNotPublic);

    [$code, $output] = Webhooks::run('videocore:webhooks:register');

    expect($code)->toBe(1)
        ->and($output)->toContain('not a public address')
        ->and($output)->toContain('does not resolve')
        ->and($output)->toContain('VideoCore itself');
});

it('keeps a plain sentence for webhook_url_unresolvable in case an older server still returns it', function (): void {
    Webhooks::fake()->failMethodWithReason('createWebhookEndpoint', Reason::WebhookUrlUnresolvable);

    [$code, $output] = Webhooks::run('videocore:webhooks:register');

    expect($code)->toBe(1)->and($output)->toContain('host name does not resolve');
});
