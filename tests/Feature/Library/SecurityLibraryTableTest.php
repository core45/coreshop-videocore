<?php

declare(strict_types=1);

use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Library\CurrentAccount;
use Core45\VideoCore\Models\VideoCoreVideo;
use Core45\VideoCore\Testing\FakeVideoCoreApi;
use Core45\VideoCore\Tests\Feature\Library\LibraryRoutes;
use Core45\VideoCore\Tests\Feature\VideoCoreFixtures;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

const SECURITY_ACCOUNT_A = '0198c7a2-0000-7000-8000-0000000000aa';
const SECURITY_ACCOUNT_B = '0198c7a2-0000-7000-8000-0000000000bb';

beforeEach(function (): void {
    LibraryRoutes::register();
    config(['app.key' => 'base64:'.base64_encode(str_repeat('k', 32))]);
    Http::preventStrayRequests();
    Cache::flush();
    DB::statement('PRAGMA defer_foreign_keys = ON');
    app()->instance(VideoCoreApi::class, new FakeVideoCoreApi);

    VideoCoreVideo::factory()->forAccount(SECURITY_ACCOUNT_A)->create(['video_id' => '0198c7a2-0000-7000-8000-000000000a01', 'title' => 'Alpha own video']);
    VideoCoreVideo::factory()->forAccount(SECURITY_ACCOUNT_B)->create(['video_id' => '0198c7a2-0000-7000-8000-000000000b01', 'title' => 'Beta foreign video', 'state' => 'failed', 'failure_reason' => 'foreign-secret-failure']);
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function securityTableParams(array $overrides = []): array
{
    $names = ['poster', 'title', 'state', 'duration_seconds', 'source_bytes', 'require_signed_embed', 'used_in', 'remote_updated_at'];
    $data = ['poster', 'title', 'state', 'duration', 'size', 'protection', 'used_in', 'updated'];
    $columns = [];

    foreach ($names as $index => $name) {
        $columns[] = ['data' => $data[$index], 'name' => $name, 'searchable' => 'true', 'orderable' => 'true', 'search' => ['value' => '', 'regex' => 'false']];
    }

    return array_replace(['draw' => 1, 'start' => 0, 'length' => 25, 'columns' => $columns], $overrides);
}

function securityUser(): mixed
{
    return VideoCoreFixtures::admin(false);
}

it('lists nothing in the table and the picker when the current account is not known', function (): void {
    $table = $this->actingAs(securityUser())->getJson(route('admin.videocore.library.data', securityTableParams()))->assertOk();
    $picker = $this->getJson(route('videocore.api.picker.search'))->assertOk();

    expect($table->json('data'))->toBe([])
        ->and($picker->json('data'))->toBe([])
        ->and($table->getContent().$picker->getContent())->not->toContain('Beta foreign video')->not->toContain('Alpha own video');
});

it('lists only the remembered account in the table and the picker', function (): void {
    CurrentAccount::remember(SECURITY_ACCOUNT_A);

    $table = $this->actingAs(securityUser())->getJson(route('admin.videocore.library.data', securityTableParams()))->assertOk();
    $picker = $this->getJson(route('videocore.api.picker.search'))->assertOk();

    expect($table->getContent())->toContain('Alpha own video')->not->toContain('Beta foreign video')->not->toContain('foreign-secret-failure')
        ->and($picker->getContent())->toContain('Alpha own video')->not->toContain('Beta foreign video');
});

it('does not guess the account from the most recently synced mirror row', function (): void {
    expect(CurrentAccount::lastKnown())->toBeNull();

    CurrentAccount::remember(SECURITY_ACCOUNT_B);
    CurrentAccount::remember(SECURITY_ACCOUNT_A);

    expect(CurrentAccount::lastKnown())->toBe(SECURITY_ACCOUNT_A);
});

it('keeps the remembered account durably after the cache expired, for the same key only', function (): void {
    config(['videocore.api_key' => 'sk_key_one']);
    CurrentAccount::remember(SECURITY_ACCOUNT_A);

    $this->travel(7)->hours();

    expect(CurrentAccount::lastKnown())->toBe(SECURITY_ACCOUNT_A);

    config(['videocore.api_key' => 'sk_key_two']);
    Cache::flush();

    expect(CurrentAccount::lastKnown())->toBeNull();
});

it('ignores a search on a column that is not displayed', function (): void {
    CurrentAccount::remember(SECURITY_ACCOUNT_A);
    VideoCoreVideo::factory()->forAccount(SECURITY_ACCOUNT_A)->create(['video_id' => '0198c7a2-0000-7000-8000-000000000a02', 'title' => 'Alpha hidden', 'state' => 'failed', 'failure_reason' => 'secret-oracle']);
    $params = securityTableParams();
    $params['columns'][] = ['data' => 'failure_reason', 'name' => 'failure_reason', 'searchable' => 'true', 'orderable' => 'true', 'search' => ['value' => 'secret-oracle', 'regex' => 'false']];

    $json = $this->actingAs(securityUser())->getJson(route('admin.videocore.library.data', $params))->assertOk()->json();

    expect($json['recordsFiltered'])->toBe(2);
});

it('ignores a per-column search on a displayed column and a regex global search', function (): void {
    CurrentAccount::remember(SECURITY_ACCOUNT_A);
    $params = securityTableParams(['search' => ['value' => '^Alpha.*$', 'regex' => 'true']]);
    $params['columns'][2]['search'] = ['value' => 'failed', 'regex' => 'true'];

    $json = $this->actingAs(securityUser())->getJson(route('admin.videocore.library.data', $params))->assertOk()->json();

    expect($json['data'])->toBe([]);
});

it('does not order by a column that is not displayed', function (): void {
    CurrentAccount::remember(SECURITY_ACCOUNT_A);
    $params = securityTableParams(['order' => [['column' => 8, 'dir' => 'asc']]]);
    $params['columns'][] = ['data' => 'failure_reason', 'name' => 'failure_reason', 'searchable' => 'false', 'orderable' => 'true'];
    DB::enableQueryLog();

    $this->actingAs(securityUser())->getJson(route('admin.videocore.library.data', $params))->assertOk();
    $sql = collect(DB::getQueryLog());

    expect($sql->pluck('query')->implode(' '))->not->toContain('failure_reason');
})->skip(fn (): bool => false);

it('still orders by a displayed column', function (): void {
    CurrentAccount::remember(SECURITY_ACCOUNT_A);
    VideoCoreVideo::factory()->forAccount(SECURITY_ACCOUNT_A)->create(['video_id' => '0198c7a2-0000-7000-8000-000000000a02', 'title' => 'Zulu video']);

    $json = $this->actingAs(securityUser())->getJson(route('admin.videocore.library.data', securityTableParams(['order' => [['column' => 1, 'dir' => 'desc']]])))->assertOk()->json();

    expect(trim(strip_tags($json['data'][0]['title'])))->toContain('Zulu video');
});
