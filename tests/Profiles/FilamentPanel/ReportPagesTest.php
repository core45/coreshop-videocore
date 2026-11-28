<?php

declare(strict_types=1);

use Carbon\Carbon;
use Core45\VideoCore\Contracts\VideoCoreAnalyticsApi;
use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Filament\Pages\AnalyticsPage;
use Core45\VideoCore\Filament\Pages\ConnectionPage;
use Core45\VideoCore\Filament\Pages\UploadPage;
use Core45\VideoCore\Filament\Pages\VideoPage;
use Core45\VideoCore\Filament\Widgets\AnalyticsChart;
use Core45\VideoCore\Library\CurrentAccount;
use Core45\VideoCore\Models\VideoCoreVideo;
use Core45\VideoCore\Testing\FakeVideoCoreAnalyticsApi;
use Core45\VideoCore\Testing\FakeVideoCoreApi;
use Core45\VideoCore\Tests\Feature\VideoCoreFixtures;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

beforeEach(function (): void {
    Http::preventStrayRequests();
    VideoCoreFixtures::configure();
    Carbon::setTestNow('2026-11-22 10:00:00');
    $this->api = new FakeVideoCoreApi;
    $this->analytics = new FakeVideoCoreAnalyticsApi;
    app()->instance(VideoCoreApi::class, $this->api);
    app()->instance(VideoCoreAnalyticsApi::class, $this->analytics);
    CurrentAccount::remember('0198c7a2-0000-7000-8000-0000000000ff');
});

afterEach(function (): void {
    Carbon::setTestNow();
});

it('renders every analytics section from the analytics API', function (string $section): void {
    $this->actingAs(VideoCoreFixtures::admin(false));

    Livewire::test(AnalyticsPage::class)
        ->set('section', $section)
        ->assertOk()
        ->assertSee(__('videocore::analytics.nav.'.$section));
})->with(AnalyticsPage::SECTIONS);

it('names the videos of the reports and links the ones in the library to their page', function (): void {
    $this->actingAs(VideoCoreFixtures::admin(false));
    [$inLibrary] = $this->analytics->videoIds();
    VideoCoreVideo::factory()->create(['video_id' => $inLibrary, 'title' => 'Lesson 1']);

    Livewire::test(AnalyticsPage::class)
        ->assertSee('Lesson 1')
        ->assertSee(VideoPage::getUrl(['video' => $inLibrary]))
        ->set('section', 'videos')
        ->assertSee('Lesson 1')
        ->assertSee('Lesson 2')
        ->assertSee(VideoPage::getUrl(['video' => $inLibrary]))
        ->set('section', 'retention')
        ->assertSee('Lesson 1');
});

it('shows the overview tiles and draws the daily chart with Filament\'s chart widget', function (): void {
    $this->actingAs(VideoCoreFixtures::admin(false));

    Livewire::test(AnalyticsPage::class)
        ->assertSee(__('videocore::analytics.metrics.views'))
        ->assertSeeLivewire(AnalyticsChart::class)
        ->assertDontSee('cdnjs');

    $this->analytics->assertCalled('overview');
});

it('sends the filters to the API and leaves out the video filter for bandwidth', function (): void {
    $this->actingAs(VideoCoreFixtures::admin(false));

    Livewire::test(AnalyticsPage::class)
        ->set('section', 'bandwidth')
        ->set('videoId', VideoCoreFixtures::VIDEO_ID)
        ->set('range', '7d')
        ->assertOk();

    expect($this->analytics->lastQuery()?->range)->toBe('7d')
        ->and($this->analytics->lastQuery()?->videoId)->toBeNull();
});

it('shows a failure instead of figures', function (): void {
    $this->actingAs(VideoCoreFixtures::admin(false));
    $this->analytics->failNextAsUnavailable();

    Livewire::test(AnalyticsPage::class)->assertSee(__('videocore::analytics.failure.unreachable'));
});

it('draws no chart for a user without access', function (): void {
    $this->actingAs(VideoCoreFixtures::admin(false));
    Gate::define('videocore_access', static fn (): bool => false);

    Livewire::test(AnalyticsChart::class, ['report' => 'overview', 'filters' => []])
        ->assertForbidden();

    $this->analytics->assertNotCalled('overview');
});

it('shows the settings, the account and the plan, never a secret', function (): void {
    $this->actingAs(VideoCoreFixtures::admin(false));

    Livewire::test(ConnectionPage::class)
        ->assertOk()
        ->assertSee('Example Shop')
        ->assertSee('Creator')
        ->assertDontSee(VideoCoreFixtures::apiKey())
        ->assertActionHidden('checkAgain')
        ->assertActionHidden('runDoctor');
});

it('runs the doctor only on request, for a manager', function (): void {
    $this->actingAs(VideoCoreFixtures::admin());
    Http::fake(['*' => Http::response(VideoCoreFixtures::fixture('account'), 200)]);

    Livewire::test(ConnectionPage::class)
        ->assertSet('doctorResults', [])
        ->callAction('runDoctor')
        ->assertSet('doctorResults', fn (array $results): bool => $results !== [] && isset($results[0]['status'], $results[0]['label'], $results[0]['detail']))
        ->assertSee(__('videocore::filament.connection.doctor_heading'));
});

it('renders the upload widget container without any widget URL', function (): void {
    $this->actingAs(VideoCoreFixtures::admin());

    $page = Livewire::test(UploadPage::class)
        ->assertOk()
        ->assertSeeHtml('data-videocore-filament-upload')
        ->assertSeeHtml('wire:ignore')
        ->assertSee(route('videocore.api.uploads.ticket', absolute: false))
        ->assertDontSee('upload-widget');

    expect(array_keys($page->instance()->all()))->not->toContain('widgetUrl', 'ticket', 'code');
});

it('explains a missing configuration instead of offering the widget', function (): void {
    $this->actingAs(VideoCoreFixtures::admin());
    config(['videocore.api_key' => null]);

    Livewire::test(UploadPage::class)
        ->assertSee(__('videocore::uploads.not_configured_hint'))
        ->assertDontSeeHtml('data-videocore-filament-upload');
});

it('draws the chart without polling the API', function (): void {
    $this->actingAs(VideoCoreFixtures::admin(false));

    Livewire::test(AnalyticsChart::class, ['report' => 'overview', 'filters' => []])
        ->assertOk()
        ->assertDontSeeHtml('wire:poll');
});
