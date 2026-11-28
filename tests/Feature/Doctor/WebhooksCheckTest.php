<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Core45\VideoCore\Tests\Feature\VideoCoreFixtures as Fixtures;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;

const WEBHOOK_DOCTOR_SECRET = 'vcwh_cccccccccccccccccccccccccccccccccccccccccccccccc';

beforeEach(function (): void {
    Fixtures::configure();
    CarbonImmutable::setTestNow('2026-11-22T14:00:00Z');
    Http::preventStrayRequests();
    URL::forceRootUrl('https://shop.example');
    config([
        'app.timezone' => 'Europe/Warsaw',
        'videocore.webhooks.enabled' => true,
        'videocore.webhooks.secret' => WEBHOOK_DOCTOR_SECRET,
    ]);
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
    URL::forceRootUrl(null);
});

function webhooksDoctorOutput(): string
{
    Http::fake(['*' => Http::response(Fixtures::fixture('account'), 200, ['Date' => CarbonImmutable::now()->utc()->format('D, d M Y H:i:s').' GMT'])]);
    Artisan::call('videocore:doctor');

    return Artisan::output();
}

function webhooksDoctorEvent(int $ageSeconds, string $outcome = 'refreshed'): void
{
    DB::table('videocore_webhook_events')->insert([
        'event_id' => 'evt_doctor_'.$ageSeconds.$outcome,
        'event_type' => 'video.ready',
        'outcome' => $outcome,
        'received_at' => CarbonImmutable::now('UTC')->subSeconds($ageSeconds)->format('Y-m-d H:i:s'),
    ]);
}

it('is fine and says so when webhooks are disabled', function (): void {
    config(['videocore.webhooks.enabled' => false]);

    expect(webhooksDoctorOutput())->toContain('OK    Webhooks: webhooks are disabled; the shop syncs by schedule only');
});

it('fails when webhooks are enabled without a secret', function (?string $secret): void {
    config(['videocore.webhooks.secret' => $secret]);

    expect(webhooksDoctorOutput())->toContain('FAIL  Webhooks: webhooks are enabled but no secret is set');
})->with([null, '  ']);

it('fails when the receiver address is not https outside local and testing', function (): void {
    URL::forceRootUrl('http://shop.example');
    URL::forceScheme('http');
    app()->instance('env', 'production');

    expect(webhooksDoctorOutput())->toContain('FAIL  Webhooks: the receiver address http://shop.example/videocore/webhook is not https');
});

it('accepts an http address in the local environment', function (): void {
    URL::forceRootUrl('http://shop.test');
    URL::forceScheme('http');
    app()->instance('env', 'local');
    webhooksDoctorEvent(60);

    expect(webhooksDoctorOutput())->toContain('OK    Webhooks: last event received');
});

it('warns when no event was ever received', function (): void {
    $output = webhooksDoctorOutput();

    expect($output)->toContain('WARN  Webhooks: no event received yet')
        ->and($output)->toContain('VideoCore may have disabled the endpoint after repeated failures: check the Webhooks page in VideoCore and send a test event');
});

it('warns when the last accepted event is older than a day', function (): void {
    webhooksDoctorEvent(3600 * 25);

    expect(webhooksDoctorOutput())->toContain('WARN  Webhooks: last event received 2026-11-21 14:00 CET, more than a day ago')
        ->and(webhooksDoctorOutput())->toContain('send a test event');
});

it('does not count ignored, pending or failed events as a sign of life', function (string $outcome): void {
    webhooksDoctorEvent(60, $outcome);

    expect(webhooksDoctorOutput())->toContain('WARN  Webhooks: no event received yet');
})->with(['ignored', 'pending', 'deferred']);

it('shows the time of the last event in the shop timezone and never prints the secret', function (): void {
    webhooksDoctorEvent(3600);

    $output = webhooksDoctorOutput();

    expect($output)->toContain('OK    Webhooks: last event received 2026-11-22 14:00 CET')
        ->and($output)->not->toContain(WEBHOOK_DOCTOR_SECRET);
});
