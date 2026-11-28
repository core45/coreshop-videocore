<?php

declare(strict_types=1);

use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Library\CurrentAccount;
use Core45\VideoCore\Models\VideoCoreVideo;
use Core45\VideoCore\Testing\FakeVideoCoreApi;
use Core45\VideoCore\Tests\Feature\VideoCoreFixtures;
use Core45\VideoCore\Tests\Fixtures\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;

const PICKER_ACCOUNT = '0198c7a2-0000-7000-8000-0000000000ff';

beforeEach(function (): void {
    config(['app.key' => 'base64:'.base64_encode(str_repeat('k', 32))]);
    Http::preventStrayRequests();
    config(['videocore.url' => VideoCoreFixtures::URL]);
    CurrentAccount::remember(PICKER_ACCOUNT);
    $this->fake = new FakeVideoCoreApi;
    app()->instance(VideoCoreApi::class, $this->fake);
});

function pickerId(int $number): string
{
    return sprintf('0198c7a2-0000-7000-8000-%012d', $number);
}

/**
 * @param  array<string, mixed>  $attributes
 */
function pickerVideo(int $number, array $attributes = []): VideoCoreVideo
{
    return VideoCoreVideo::factory()->create(array_replace(['video_id' => pickerId($number), 'account_id' => PICKER_ACCOUNT], $attributes));
}

function pickerUser(bool $allowed = true): User
{
    Gate::define('videocore_access', static fn (?User $user = null): bool => $allowed);
    Gate::define('videocore_manage', static fn (?User $user = null): bool => $allowed);

    return User::query()->create(['name' => 'Staff', 'email' => 'staff-'.uniqid().'@example.test']);
}

it('searches the mirror by title with paging and never calls the API', function (): void {
    foreach (range(1, 12) as $number) {
        pickerVideo($number, ['title' => $number <= 3 ? 'Yoga basics '.$number : 'Other '.$number]);
    }

    $this->actingAs(pickerUser());

    $found = $this->getJson(route('videocore.api.picker.search', ['q' => 'yoga']))->assertOk()->json();
    expect($found['total'])->toBe(3)->and($found['data'])->toHaveCount(3);

    $first = $this->getJson(route('videocore.api.picker.search'))->json();
    expect($first['data'])->toHaveCount(10)->and($first['last_page'])->toBe(2);
    expect($this->getJson(route('videocore.api.picker.search', ['page' => 2]))->json('data'))->toHaveCount(2);

    $this->fake->assertNothingCalled();
});

it('filters by state and hides deleted videos from the list', function (): void {
    pickerVideo(1, ['state' => 'failed']);
    pickerVideo(2);
    VideoCoreVideo::factory()->tombstone()->create(['video_id' => pickerId(3), 'account_id' => PICKER_ACCOUNT]);

    $this->actingAs(pickerUser());

    expect($this->getJson(route('videocore.api.picker.search', ['state' => 'failed']))->json('data.0.id'))->toBe(pickerId(1));
    expect(collect($this->getJson(route('videocore.api.picker.search'))->json('data'))->pluck('id')->all())->not->toContain(pickerId(3));
});

it('is scoped to the current account', function (): void {
    pickerVideo(1);
    pickerVideo(2, ['account_id' => '0198c7a2-0000-7000-8000-0000000000aa']);

    $this->actingAs(pickerUser());

    expect($this->getJson(route('videocore.api.picker.search'))->json('total'))->toBe(1);
    expect($this->getJson(route('videocore.api.picker.search', ['video' => pickerId(2)]))->json('data'))->toBe([]);
});

it('disables rows the context forbids and gives the reason', function (): void {
    pickerVideo(1, ['require_signed_embed' => true]);
    pickerVideo(2, ['state' => 'failed']);

    $this->actingAs(pickerUser());
    $public = collect($this->getJson(route('videocore.api.picker.search', ['context' => 'public']))->json('data'))->keyBy('id');
    $lesson = collect($this->getJson(route('videocore.api.picker.search', ['context' => 'lesson']))->json('data'))->keyBy('id');

    expect($public[pickerId(1)]['selectable'])->toBeFalse()->and($public[pickerId(1)]['reason'])->toBe(__('videocore::attachment.protected_public'))
        ->and($lesson[pickerId(1)]['selectable'])->toBeTrue()
        ->and($lesson[pickerId(2)]['selectable'])->toBeFalse();
});

it('returns canonical embed urls and no signed url or poster url', function (): void {
    pickerVideo(1);

    $this->actingAs(pickerUser());
    $response = $this->getJson(route('videocore.api.picker.search'));

    expect($response->json('data.0.embed_url'))->toBe(VideoCoreFixtures::URL.'/embed/'.pickerId(1));
    expect($response->getContent())->not->toContain('vc_sig')->not->toContain('X-Amz');
});

it('requires the videocore access permission', function (): void {
    $this->actingAs(pickerUser(false));

    $this->getJson(route('videocore.api.picker.search'))->assertForbidden();
});

it('renders the same field name and value with a summary of the current video', function (): void {
    pickerVideo(1, ['title' => 'Morning <flow>']);
    $this->actingAs(pickerUser());

    $html = Blade::render('<x-videocore::picker name="iframe[pl]" :value="$value" context="lesson" id="field-pl" label="Video" :multiline="true" />', ['value' => VideoCoreFixtures::URL.'/embed/'.pickerId(1)]);

    expect($html)->toContain('<textarea id="field-pl" name="iframe[pl]"')
        ->toContain(VideoCoreFixtures::URL.'/embed/'.pickerId(1))
        ->toContain('Morning &lt;flow&gt;')
        ->not->toContain('Morning <flow>')
        ->not->toContain('vc_sig');
});

it('renders a plain input and a warning for an unknown or deleted video', function (): void {
    VideoCoreVideo::factory()->tombstone()->create(['video_id' => pickerId(2), 'account_id' => PICKER_ACCOUNT]);
    $this->actingAs(pickerUser());

    $unknown = Blade::render('<x-videocore::picker name="video[pl]" :value="$value" />', ['value' => VideoCoreFixtures::URL.'/embed/'.pickerId(9)]);
    $deleted = Blade::render('<x-videocore::picker name="video[pl]" :value="$value" />', ['value' => VideoCoreFixtures::URL.'/embed/'.pickerId(2)]);
    $youtube = Blade::render('<x-videocore::picker name="video[pl]" :value="$value" />', ['value' => 'https://www.youtube.com/embed/abc']);

    expect($unknown)->toContain('<input type="text"')->toContain('name="video[pl]"')->toContain(__('videocore::picker.unknown_video'))
        ->and($deleted)->toContain(__('videocore::picker.deleted_video'))
        ->and($youtube)->not->toContain('<div class="alert alert-warning')->toContain('value="https://www.youtube.com/embed/abc"');
});

it('renders one modal and one script for several pickers', function (): void {
    $this->actingAs(pickerUser());

    $html = Blade::render('<x-videocore::picker name="iframe[pl]" context="lesson" /><x-videocore::picker name="iframe[en]" context="lesson" />');

    expect(substr_count($html, 'id="videocore-picker-modal"'))->toBe(1)
        ->and(substr_count($html, 'id="videocore-picker-config"'))->toBe(1)
        ->and(substr_count($html, 'data-videocore-picker data-context'))->toBe(2);
});

it('renders only the plain field for a user without access', function (): void {
    $this->actingAs(pickerUser(false));

    $html = Blade::render('<x-videocore::picker name="video[pl]" />');

    expect($html)->toContain('name="video[pl]"')->not->toContain('videocore-picker-modal')->not->toContain('data-role="choose"');
});

it('keeps the language files complete', function (string $file): void {
    $en = require dirname(__DIR__, 3).'/resources/lang/en/'.$file.'.php';
    $pl = require dirname(__DIR__, 3).'/resources/lang/pl/'.$file.'.php';

    expect(array_keys(Arr::dot($pl)))->toBe(array_keys(Arr::dot($en)));
})->with(['attachment', 'picker']);
