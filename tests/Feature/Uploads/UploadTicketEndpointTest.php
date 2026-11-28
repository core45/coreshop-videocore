<?php

declare(strict_types=1);

use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Testing\FakeVideoCoreApi;
use Core45\VideoCore\Tests\Feature\VideoCoreFixtures;
use Core45\VideoCore\Tests\Fixtures\Models\User;
use Core45\VideoCore\Uploads\UploadTicketThrottle;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;

beforeEach(function (): void {
    config(['app.key' => 'base64:'.base64_encode(str_repeat('k', 32))]);
    Http::preventStrayRequests();

    config([
        'videocore.url' => FakeVideoCoreApi::BASE_URL,
        'videocore.api_key' => 'configured-in-test',
        'videocore.origins' => ['https://shop.example', 'https://www.shop.example'],
    ]);

    $this->api = new FakeVideoCoreApi;
    app()->instance(VideoCoreApi::class, $this->api);
});

function uploadsAdmin(bool $manage = true): User
{
    return VideoCoreFixtures::admin($manage);
}

/**
 * The ticket endpoint's URL as the browser sees it: https on the shop's admin host.
 */
function uploadsTicketUrl(string $host = 'shop.example'): string
{
    return 'https://'.$host.route('videocore.api.uploads.ticket', absolute: false);
}

it('creates a ticket and returns only what the page needs', function (): void {
    $response = $this->actingAs(uploadsAdmin())->postJson(uploadsTicketUrl(), ['title' => '  Lesson 1  ']);

    $response->assertOk();
    $json = $response->json();

    expect(array_keys($json))->toEqualCanonicalizing(['ticket_id', 'widget_url', 'videocore_origin', 'expires_at', 'resume_video_id'])
        ->and($json['videocore_origin'])->toBe('https://app.videocore.test')
        ->and($json['widget_url'])->toStartWith('https://app.videocore.test/upload-widget/'.$json['ticket_id'].'#code=')
        ->and($json['resume_video_id'])->toBeNull();

    expect($this->api->calls('createUploadTicket')[0]['arguments']['title'])->toBe('Lesson 1');
});

it('takes parent_origin from the request and never from input', function (): void {
    $this->actingAs(uploadsAdmin())
        ->postJson(uploadsTicketUrl('admin.shop.example'), ['parent_origin' => 'https://evil.example', 'origins' => ['https://evil.example']])
        ->assertOk();

    $call = $this->api->calls('createUploadTicket')[0]['arguments'];
    expect($call['parentOrigin'])->toBe('https://admin.shop.example')
        ->and($call['origins'])->toBe(['https://shop.example', 'https://www.shop.example']);
});

it('refuses an admin page that is not served over https', function (): void {
    $this->actingAs(uploadsAdmin())
        ->postJson('http://shop.example'.route('videocore.api.uploads.ticket', absolute: false))
        ->assertUnprocessable()
        ->assertJsonPath('reason', 'not_https');

    $this->api->assertNothingCalled();
});

it('answers no-store and logs nothing', function (): void {
    Log::spy();

    $response = $this->actingAs(uploadsAdmin())->postJson(uploadsTicketUrl());

    $response->assertOk();
    expect($response->headers->get('Cache-Control'))->toContain('no-store');

    foreach (['emergency', 'alert', 'critical', 'error', 'warning', 'notice', 'info', 'debug', 'log'] as $level) {
        Log::shouldNotHaveReceived($level);
    }
});

it('does not log a refusal and does not let it be cached', function (): void {
    Log::spy();
    $this->api->failNextWithReason('billing_inactive');

    $response = $this->actingAs(uploadsAdmin())->postJson(uploadsTicketUrl());

    expect($response->headers->get('Cache-Control'))->toContain('no-store');

    foreach (['error', 'warning', 'info', 'debug'] as $level) {
        Log::shouldNotHaveReceived($level);
    }
});

it('refuses a widget URL that is not on the configured VideoCore origin', function (): void {
    config(['videocore.url' => 'https://other-videocore.example']);

    $this->actingAs(uploadsAdmin())->postJson(uploadsTicketUrl())
        ->assertStatus(502)
        ->assertJsonPath('reason', 'unexpected_widget')
        ->assertJsonMissingPath('widget_url');
});

it('passes a resume video id to the API and rejects a non canonical one', function (): void {
    $video = $this->api->seedVideo(['state' => 'uploading']);

    $this->actingAs(uploadsAdmin())->postJson(uploadsTicketUrl(), ['resume_video_id' => $video->id])
        ->assertOk()
        ->assertJsonPath('resume_video_id', $video->id);

    $this->actingAs(uploadsAdmin())->postJson(uploadsTicketUrl(), ['resume_video_id' => strtoupper($video->id)])
        ->assertUnprocessable();
    $this->actingAs(uploadsAdmin())->postJson(uploadsTicketUrl(), ['resume_video_id' => 'not-a-uuid'])
        ->assertUnprocessable();
});

it('maps every refusal to its own translated message', function (string $apiReason, string $key, int $status): void {
    $this->api->failNextWithReason($apiReason);

    $this->actingAs(uploadsAdmin())->postJson(uploadsTicketUrl())
        ->assertStatus($status)
        ->assertJsonPath('reason', $key)
        ->assertJsonPath('message', __('videocore::uploads.reasons.'.$key));
})->with([
    'open tickets' => ['too_many_open_tickets', 'too_many_open_tickets', 422],
    'billing' => ['billing_inactive', 'billing_inactive', 422],
    'no period' => ['no_current_billing_period', 'no_current_billing_period', 422],
    'ability' => ['ability_missing', 'ability_missing', 422],
    'suspended' => ['account_suspended', 'account_suspended', 422],
    'rate limited' => ['rate_limited', 'rate_limited', 429],
    'key revoked' => ['api_key_revoked', 'key_rejected', 502],
    'not resumable' => ['upload_not_resumable', 'upload_not_resumable', 422],
    'maintenance' => ['maintenance', 'maintenance', 503],
    'unknown code' => ['something_new', 'unknown', 503],
]);

it('maps not configured and unreachable', function (): void {
    $this->api->failNextAsNotConfigured();
    $this->actingAs(uploadsAdmin())->postJson(uploadsTicketUrl())
        ->assertStatus(503)
        ->assertJsonPath('reason', 'not_configured');

    $this->api->failNextAsUnavailable();
    $this->actingAs(uploadsAdmin())->postJson(uploadsTicketUrl())
        ->assertStatus(503)
        ->assertJsonPath('reason', 'unreachable');
});

it('never passes the server message to the page', function (): void {
    $this->api->failNextWithReason('billing_inactive', 'SECRET-SERVER-TEXT vcak_leak');

    $this->actingAs(uploadsAdmin())->postJson(uploadsTicketUrl())
        ->assertJsonMissing(['message' => 'SECRET-SERVER-TEXT vcak_leak']);
});

it('stops an admin after the per-minute ticket limit without calling the API again', function (): void {
    $admin = uploadsAdmin();

    for ($i = 0; $i < UploadTicketThrottle::MAX_PER_MINUTE; $i++) {
        $this->api->releaseTickets();
        $this->actingAs($admin)->postJson(uploadsTicketUrl())->assertOk();
    }

    $this->actingAs($admin)->postJson(uploadsTicketUrl())
        ->assertStatus(429)
        ->assertJsonPath('reason', 'local_throttle')
        ->assertHeader('Retry-After');

    $this->api->assertCalled('createUploadTicket', UploadTicketThrottle::MAX_PER_MINUTE);
});

it('requires videocore_manage', function (): void {
    $this->actingAs(uploadsAdmin(false))->postJson(uploadsTicketUrl())->assertForbidden();
    $this->postJson(uploadsTicketUrl())->assertForbidden();

    $this->api->assertNothingCalled();
});

it('is a POST route in the web group, which carries CSRF protection', function (): void {
    $route = Route::getRoutes()->getByName('videocore.api.uploads.ticket');
    $webGroup = app('router')->getMiddlewareGroups()['web'];

    expect($route->methods())->toContain('POST')
        ->and($route->gatherMiddleware())->toContain('web', 'auth')
        ->and($webGroup)->toContain(PreventRequestForgery::class);
});

it('keys the ticket throttle on the identifier as a string so non-numeric ids do not share a bucket', function (): void {
    expect(UploadTicketThrottle::hit('0198c7a2-aaaa'))->toBeNull();

    for ($i = 1; $i < UploadTicketThrottle::MAX_PER_MINUTE; $i++) {
        UploadTicketThrottle::hit('0198c7a2-aaaa');
    }

    expect(UploadTicketThrottle::hit('0198c7a2-aaaa'))->toBeInt()
        ->and(UploadTicketThrottle::hit('0198c7a2-bbbb'))->toBeNull()
        ->and(UploadTicketThrottle::hit(0))->toBeNull();
});
