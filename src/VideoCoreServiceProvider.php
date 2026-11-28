<?php

declare(strict_types=1);

namespace Core45\VideoCore;

use Core45\VideoCore\Admin\AdminDriver;
use Core45\VideoCore\Api\VideoCoreAnalyticsClient;
use Core45\VideoCore\Api\VideoCoreClient;
use Core45\VideoCore\Console\DoctorCommand;
use Core45\VideoCore\Contracts\ContentEditUrl;
use Core45\VideoCore\Contracts\LessonAccess;
use Core45\VideoCore\Contracts\ModelListener;
use Core45\VideoCore\Contracts\ScheduledTask;
use Core45\VideoCore\Contracts\VideoCoreAnalyticsApi;
use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Doctor\Check;
use Core45\VideoCore\Doctor\CheckOrder;
use Core45\VideoCore\Host\BladeContentEditUrl;
use Core45\VideoCore\Host\DefaultLessonAccess;
use Core45\VideoCore\Host\FilamentContentEditUrl;
use Core45\VideoCore\Permissions\PermissionDriver;
use Core45\VideoCore\Permissions\PermissionDrivers;
use Core45\VideoCore\Support\ClassDiscovery;
use Core45\VideoCore\Support\InstalledPackages;
use Core45\VideoCore\Webhooks\WebhookSettings;
use Illuminate\Console\Command;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull;
use Illuminate\Foundation\Http\Middleware\TrimStrings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use ReflectionClass;
use RuntimeException;

/**
 * Registers the VideoCore integration: config, views, translations, migrations, routes, and the
 * things that are discovered from directories so that no area has to edit this file:
 *
 * - console commands: `src/Console/*Command.php` (Illuminate\Console\Command subclasses);
 * - doctor checks: `src/Doctor/Checks/*.php` (Check implementations), tagged `videocore.doctor.checks`;
 * - scheduled tasks: `src/Schedule/*.php` (ScheduledTask implementations), tagged `videocore.schedule`;
 * - model listeners: `src/Listeners/*.php` (ModelListener implementations), attached to `saved` and
 *   `deleted` of the host models they name;
 * - routes: `routes/admin/*.php` (Blade pages, `blade` admin driver only), `routes/endpoints/*.php` (shared
 *   admin endpoints, `blade` and `filament`), `routes/customer/*.php` (always); `routes/webhooks.php` at the
 *   top level, outside every group. The admin driver ({@see AdminDriver}) is resolved in boot().
 *
 * Auto-discovered (composer.json extra.laravel.providers), so it registers before the host's own
 * providers and a host overrides a contract by binding it in its own provider.
 */
final class VideoCoreServiceProvider extends ServiceProvider
{
    public const string SCHEDULE_TAG = 'videocore.schedule';

    public function register(): void
    {
        $this->mergeConfigFrom(self::configPath(), 'videocore');

        $this->registerDefaultBindings();
        $this->registerDiscoveredServices();
    }

    /**
     * The place for contracts a host may override: each default is bound with bindIf(), so a host
     * (or a test) that binds the contract first or later keeps its own. Not a singleton: the client
     * reads config on every call and holds no state besides the cache.
     */
    private function registerDefaultBindings(): void
    {
        $this->app->bindIf(VideoCoreApi::class, VideoCoreClient::class);
        $this->app->bindIf(VideoCoreAnalyticsApi::class, VideoCoreAnalyticsClient::class);
        $this->app->singletonIf(InstalledPackages::class);
        $this->app->bindIf(LessonAccess::class, DefaultLessonAccess::class);
        $this->app->bindIf(PermissionDriver::class, static fn (Application $app): PermissionDriver => $app->make(PermissionDrivers::class)->resolve());
        $this->app->bindIf(ContentEditUrl::class, static fn (Application $app): ContentEditUrl => $app->bound(AdminDriver::class) && $app->make(AdminDriver::class) === AdminDriver::Filament
            ? $app->make(FilamentContentEditUrl::class)
            : $app->make(BladeContentEditUrl::class));
    }

    private function registerDiscoveredServices(): void
    {
        $checks = ClassDiscovery::in(__DIR__.'/Doctor/Checks', __NAMESPACE__.'\\Doctor\\Checks', Check::class);
        usort($checks, static fn (string $a, string $b): int => [self::checkOrder($a), $a] <=> [self::checkOrder($b), $b]);

        $this->app->tag($checks, DoctorCommand::CHECK_TAG);
        $this->app->tag(
            ClassDiscovery::in(__DIR__.'/Schedule', __NAMESPACE__.'\\Schedule', ScheduledTask::class),
            self::SCHEDULE_TAG,
        );

        $this->callAfterResolving(Schedule::class, $this->scheduleTasks(...));
    }

    public function boot(): void
    {
        $this->loadViewsFrom(self::resourcesPath().'/views', 'videocore');
        $this->loadTranslationsFrom(self::resourcesPath().'/lang', 'videocore');
        $this->loadMigrationsFrom(self::migrationsPath());

        $this->publishes([
            self::configPath() => config_path('videocore.php'),
        ], 'videocore-config');

        $this->commands(ClassDiscovery::in(__DIR__.'/Console', __NAMESPACE__.'\\Console', Command::class, '*Command.php'));

        // In boot(), never in booted(): these routes must be registered before the host's web
        // catch-all Route::any('{link}') (routes/web.php), which the routing callback loads later.
        $driver = AdminDriver::resolve($this->app->make(InstalledPackages::class));
        $this->app->instance(AdminDriver::class, $driver);

        if ($driver->loadsBladePages()) {
            $this->ensureBladeDriverCanRun();
            $this->loadRoutesFrom(self::adminRoutesPath());
        }

        if ($driver->loadsEndpoints()) {
            $this->loadRoutesFrom(self::endpointRoutesPath());
        }

        $this->loadRoutesFrom(self::customerRoutesPath());
        $this->loadRoutesFrom(self::webhookRoutesPath());

        $this->registerWebhookRequestHandling();
        $this->registerModelListeners();
    }

    /**
     * The Blade library table is served by yajra/laravel-datatables-oracle, which the package only suggests.
     */
    private function ensureBladeDriverCanRun(): void
    {
        if (! $this->app->make(InstalledPackages::class)->hasDataTables()) {
            throw new RuntimeException('VideoCore: videocore.admin.driver is "blade", but the Blade admin needs yajra/laravel-datatables-oracle. Run composer require yajra/laravel-datatables-oracle, or set VIDEOCORE_ADMIN_DRIVER to filament or none.');
        }
    }

    /**
     * Keeps the global input-trimming middleware off the webhook receiver's path, so the raw body is
     * verified untouched. The receiver has no throttle middleware: it limits only refused requests
     * itself (`WebhookController`), so a validly signed delivery is never refused because of others.
     */
    private function registerWebhookRequestHandling(): void
    {
        $isWebhook = static fn (Request $request): bool => $request->is(WebhookSettings::path());
        TrimStrings::skipWhen($isWebhook);
        ConvertEmptyStringsToNull::skipWhen($isWebhook);
    }

    /**
     * Attaches every discovered ModelListener to the `saved` and `deleted` events of its models. A model
     * class that does not exist in this shop is skipped, and the listener is built only when the first
     * event fires.
     */
    private function registerModelListeners(): void
    {
        $listeners = ClassDiscovery::in(__DIR__.'/Listeners', __NAMESPACE__.'\\Listeners', ModelListener::class);

        foreach ($listeners as $listener) {
            foreach ($listener::models() as $model) {
                if (! class_exists($model)) {
                    continue;
                }

                foreach (['saved', 'deleted'] as $event) {
                    Event::listen("eloquent.{$event}: {$model}", function (Model $changed) use ($listener): void {
                        $this->app->make($listener)->handle($changed);
                    });
                }
            }
        }
    }

    /**
     * Lets every tagged ScheduledTask add its events. Called once, when the host's Schedule is first
     * resolved.
     */
    public function scheduleTasks(Schedule $schedule): void
    {
        foreach ($this->app->tagged(self::SCHEDULE_TAG) as $task) {
            if ($task instanceof ScheduledTask) {
                $task->schedule($schedule);
            }
        }
    }

    /**
     * @param  class-string  $class
     */
    private static function checkOrder(string $class): int
    {
        $attributes = new ReflectionClass($class)->getAttributes(CheckOrder::class);

        return $attributes === [] ? CheckOrder::DEFAULT : $attributes[0]->newInstance()->order;
    }

    public static function configPath(): string
    {
        return __DIR__.'/../config/videocore.php';
    }

    public static function resourcesPath(): string
    {
        return __DIR__.'/../resources';
    }

    public static function migrationsPath(): string
    {
        return __DIR__.'/../database/migrations';
    }

    public static function adminRoutesPath(): string
    {
        return __DIR__.'/../routes/admin.php';
    }

    public static function endpointRoutesPath(): string
    {
        return __DIR__.'/../routes/endpoints.php';
    }

    public static function customerRoutesPath(): string
    {
        return __DIR__.'/../routes/customer.php';
    }

    public static function webhookRoutesPath(): string
    {
        return __DIR__.'/../routes/webhooks.php';
    }
}
