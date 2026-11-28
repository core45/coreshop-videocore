<?php

declare(strict_types=1);

use Core45\VideoCore\Contracts\ScheduledTask;
use Core45\VideoCore\Data\Account;
use Core45\VideoCore\Doctor\Check;
use Core45\VideoCore\Support\ClassDiscovery;
use Core45\VideoCore\Testing\FakeVideoCoreApi;
use Core45\VideoCore\VideoCoreServiceProvider;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;

/**
 * Where the package keeps its files, to check them against docs/architecture.md.
 */
function videoCorePackagePath(string $path = ''): string
{
    return dirname(__DIR__, 3).'/'.$path;
}

/**
 * @return list<string>
 */
function flattenedKeys(array $translations): array
{
    return array_keys(Arr::dot($translations));
}

it('discovers the console commands from src/Console', function (): void {
    expect(array_keys(Artisan::all()))->toContain('videocore:doctor');
});

it('tags the doctor checks in their documented order', function (): void {
    $order = array_map(
        fn (object $check): string => (new ReflectionClass($check))->getShortName(),
        iterator_to_array(app()->tagged('videocore.doctor.checks'), false),
    );

    expect($order)->toBe([
        'ConfigurationCheck', 'HttpsUrlCheck', 'ServerReachableCheck', 'KeyAcceptedCheck',
        'KeyAbilitiesCheck', 'ClockSkewCheck', 'OriginsCheck', 'EmbedSecretCheck', 'SigningOriginCheck', 'UnsignedProtectedVideosCheck', 'SyncFreshnessCheck',
        'LessonAccessCheck', 'AdminDriverCheck', 'PermissionsCheck', 'DripReleaseCheck', 'ShieldPermissionsCheck', 'SpatieTeamsCheck',
        'CoreShop9ProfileCheck', 'WebhooksCheck',
    ]);
});

it('skips interfaces, abstract classes and files without their class when discovering', function (): void {
    $found = ClassDiscovery::in(videoCorePackagePath('src/Doctor'), 'Core45\\VideoCore\\Doctor', Check::class);

    expect($found)->toBe([]);
});

it('adds tagged scheduled tasks when the Schedule is resolved', function (): void {
    app()->bind('videocore.test.task', fn (): ScheduledTask => new class implements ScheduledTask
    {
        public function schedule(Schedule $schedule): void
        {
            $schedule->command('videocore:doctor')->daily();
        }
    });
    app()->tag(['videocore.test.task'], VideoCoreServiceProvider::SCHEDULE_TAG);
    app()->forgetInstance(Schedule::class);

    $events = app(Schedule::class)->events();

    expect(collect($events)->contains(fn ($event): bool => str_contains((string) $event->command, 'videocore:doctor')))->toBeTrue();
});

it('registers the package routes uncached, with the middleware the admin config names', function (): void {
    $connection = Route::getRoutes()->getByName('admin.videocore.connection');

    expect(app()->routesAreCached())->toBeFalse()
        ->and($connection)->not->toBeNull()
        ->and($connection->uri())->toBe('admin/videocore/connection')
        ->and($connection->gatherMiddleware())->toEqualCanonicalizing(config('videocore.admin.middleware'));
});

it('has the same translation keys in every locale file and an empty stub per area', function (): void {
    $areas = array_map(
        static fn (string $file): string => basename($file, '.php'),
        glob(videoCorePackagePath('resources/lang/en/*.php')) ?: [],
    );

    expect($areas)->toContain('videos', 'library', 'sync', 'analytics', 'uploads', 'common');

    foreach ($areas as $area) {
        $english = require videoCorePackagePath("resources/lang/en/{$area}.php");
        $polish = require videoCorePackagePath("resources/lang/pl/{$area}.php");

        expect(flattenedKeys($polish))->toEqualCanonicalizing(flattenedKeys($english), $area);
    }

    expect(file_exists(videoCorePackagePath('resources/lang/en/videocore.php')))->toBeFalse()
        ->and(__('videocore::common.menu.videos'))->not->toBe('videocore::common.menu.videos');
});

it('renders the package flash messages and the quota cards', function (): void {
    session()->flash('videocore_status', 'Saved to VideoCore');
    session()->flash('videocore_error', 'Could not reach VideoCore');
    $account = Account::fromArray(FakeVideoCoreApi::defaultAccountData());

    $flash = view('videocore::admin.partials.flash')->render();
    $cards = view('videocore::admin.partials.quota-cards', ['account' => $account])->render();

    expect($flash)->toContain('alert-success')->toContain('Saved to VideoCore')
        ->toContain('alert-danger')->toContain('Could not reach VideoCore')
        ->and($cards)->toContain(__('videocore::common.quota.labels.storage'))
        ->toContain(__('videocore::common.quota.labels.transfer'))
        ->toContain('progress-bar');
});
