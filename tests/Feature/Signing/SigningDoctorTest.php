<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Core45\VideoCore\Sync\SyncStateStore;
use Core45\VideoCore\Tests\Feature\VideoCoreFixtures as Fixtures;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    Fixtures::configure();
    config(['videocore.origins' => ['https://shop.example'], 'videocore.embed_secret' => null]);
    CarbonImmutable::setTestNow('2026-11-22T14:00:00Z');
    Http::preventStrayRequests();
    app(SyncStateStore::class)->update(['last_success_at' => CarbonImmutable::now()->subMinutes(2)]);
    Fixtures::grantAdminPermissions();
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

/**
 * Runs the doctor against a server whose key has these abilities (plus the five the package needs).
 *
 * @param  list<string>  $extraAbilities
 */
function doctorOutputFor(array $extraAbilities): string
{
    $account = Fixtures::fixture('account');
    $account['api_key']['abilities'] = [...$account['api_key']['abilities'], ...$extraAbilities];

    Http::fake(['*' => Http::response($account, 200, ['Date' => CarbonImmutable::now()->utc()->format('D, d M Y H:i:s').' GMT'])]);
    Artisan::call('videocore:doctor');

    return Artisan::output();
}

it('requires the embed:sign ability in server mode', function (): void {
    config(['videocore.sign.mode' => 'server']);

    $output = doctorOutputFor([]);

    expect($output)->toContain('FAIL  API key abilities: sign.mode=server needs the embed:sign ability')
        ->and($output)->toContain('OK    Embed signing secret: not needed: sign.mode=server');
});

it('is satisfied in server mode with embed:sign and no local secret, and still checks the origins', function (): void {
    config(['videocore.sign.mode' => 'server']);

    $output = doctorOutputFor(['embed:sign']);

    expect($output)->toContain('OK    API key abilities')
        ->and($output)->toContain('OK    Signed lesson embeds: sign.mode=server (VideoCore signs): signs only for https://shop.example')
        ->and($output)->not->toContain('FAIL');

    config(['videocore.origins' => []]);

    expect(doctorOutputFor(['embed:sign']))->toContain('FAIL  Signed lesson embeds: no shop origin configured');
});

it('does not ask for embed:sign in local mode or in auto mode', function (string $mode, ?string $secret): void {
    config(['videocore.sign.mode' => $mode, 'videocore.embed_secret' => $secret]);

    expect(doctorOutputFor([]))->not->toContain('embed:sign')->not->toContain('FAIL');
})->with([['local', 'vcsk_secret'], ['auto', 'vcsk_secret'], ['auto', null]]);

it('fails local mode without a secret and keeps the level 1 wording', function (): void {
    config(['videocore.sign.mode' => 'local']);

    $output = doctorOutputFor([]);

    expect($output)->toContain('FAIL  Embed signing secret: not set, but sign.mode=local signs with it')
        ->and($output)->toContain('level 1 needs no secret');
});

it('keeps auto without a secret at level 1, which is not a problem', function (): void {
    config(['videocore.sign.mode' => 'auto']);

    $output = doctorOutputFor([]);

    expect($output)->toContain('OK    Embed signing secret: not set: level 1 only')
        ->and($output)->toContain('OK    Signed lesson embeds: signed lesson embeds are off: level 1')
        ->and($output)->not->toContain('FAIL')->not->toContain('WARN');
});

it('treats an unknown mode like auto', function (): void {
    config(['videocore.sign.mode' => 'whatever']);

    expect(doctorOutputFor([]))->toContain('OK    Embed signing secret: not set: level 1 only')->not->toContain('FAIL');
});
