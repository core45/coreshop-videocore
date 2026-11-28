<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Core45\VideoCore\Models\VideoCoreVideo;
use Core45\VideoCore\Sync\SyncStateStore;
use Core45\VideoCore\Tests\Feature\VideoCoreFixtures as Fixtures;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;

const PROTECTED_DOCTOR_ACCOUNT = '0198c7a2-0000-7000-8000-0000000000ff';

beforeEach(function (): void {
    Fixtures::configure();
    config(['videocore.origins' => ['https://shop.example'], 'videocore.embed_secret' => null, 'videocore.sign.mode' => 'auto']);
    CarbonImmutable::setTestNow('2026-11-22T14:00:00Z');
    Http::preventStrayRequests();
    app(SyncStateStore::class)->update(['last_success_at' => CarbonImmutable::now()->subMinutes(2), 'account_id' => PROTECTED_DOCTOR_ACCOUNT]);
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

function protectedDoctorOutput(): string
{
    $account = Fixtures::fixture('account');
    $account['api_key']['abilities'] = [...$account['api_key']['abilities'], 'embed:sign'];

    Http::fake(['*' => Http::response($account, 200, ['Date' => CarbonImmutable::now()->utc()->format('D, d M Y H:i:s').' GMT'])]);
    Artisan::call('videocore:doctor');

    return Artisan::output();
}

it('warns with a count when protected videos cannot be signed on the lesson page', function (): void {
    VideoCoreVideo::factory()->forAccount(PROTECTED_DOCTOR_ACCOUNT)->count(2)->create(['require_signed_embed' => true]);
    VideoCoreVideo::factory()->forAccount(PROTECTED_DOCTOR_ACCOUNT)->create(['require_signed_embed' => false]);
    VideoCoreVideo::factory()->forAccount('0198c7a2-0000-7000-8000-0000000000aa')->create(['require_signed_embed' => true]);

    $output = protectedDoctorOutput();

    expect($output)->toContain('WARN  Protected videos: 2 video(s) require a signed embed')
        ->and($output)->toContain('VIDEOCORE_SIGN_MODE=server');
});

it('is quiet when no mirrored video of the account is protected', function (): void {
    VideoCoreVideo::factory()->forAccount(PROTECTED_DOCTOR_ACCOUNT)->create(['require_signed_embed' => false]);

    expect(protectedDoctorOutput())->toContain('OK    Protected videos: no synced video requires a signed embed');
});

it('is satisfied when a secret is set or the server mode is on', function (array $config): void {
    config($config);
    VideoCoreVideo::factory()->forAccount(PROTECTED_DOCTOR_ACCOUNT)->create(['require_signed_embed' => true]);

    expect(protectedDoctorOutput())->toContain('OK    Protected videos: lesson embeds are signed');
})->with([
    'secret' => [['videocore.embed_secret' => 'vcsk_test_secret']],
    'server mode' => [['videocore.sign.mode' => 'server']],
]);

it('skips when nothing was synced yet', function (): void {
    app(SyncStateStore::class)->update(['account_id' => null]);

    expect(protectedDoctorOutput())->toContain('SKIP  Protected videos: no video has been synced yet');
});
